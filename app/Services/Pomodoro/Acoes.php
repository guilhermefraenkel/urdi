<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Autoria;
use App\Services\Esteira\Registro;
use App\Services\Esteira\Validar;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;

/**
 * As ações do Pomodoro: nascer, mudar de lugar, desdobrar, receber marca e desfazer.
 * Nenhuma ação some: toda ação tem um lugar, e toda mudança passa por Movimentos.
 * As gravações devolvem {acao, auditoria_id, sugestao}; auditoria_id é null quando nada mudou.
 */
final class Acoes
{
    public const DESTINOS = ['bloco', 'backlog_dia', 'roe', 'descartada'];
    public const MARCAS = ['concluida', 'andou', 'nao_tocada'];
    private const NASCE_COMO = ['bloco' => 'programada', 'backlog_dia' => 'backlog', 'roe' => 'roe'];

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly RelogioDaConta $tempo,
        private readonly Registro $registro,
        private readonly Movimentos $movimentos,
        private readonly BlocoAtual $atual,
        private readonly Vetores $vetores,
        private readonly Ligacoes $ligacoes,
        private readonly Eventos $eventos,
    ) {
    }

    // ---------------------------------------------------------------- nascer

    /**
     * programar_acao: cria no bloco aberto (padrão), no Backlog do dia ou no ROE.
     * @param array<string, mixed> $dados texto, lugar, item (código), energia, vetores
     * @return array<string, mixed>
     */
    public function criar(array $dados): array
    {
        Validar::soCampos($dados, ['texto', 'lugar', 'item', 'energia', 'vetores']);
        $lugar = Validar::opcao($dados['lugar'] ?? 'bloco', 'lugar', Movimentos::ABERTOS);
        $texto = Validar::texto($dados['texto'] ?? null, 'texto', 500, 'texto_obrigatorio');
        $vetores = $this->vetores->validarLigacoes($dados['vetores'] ?? []);
        $valores = ['texto' => $texto] + $this->ligacoes->valores($dados, true);
        return $this->fazer(function () use ($lugar, $valores, $vetores): array {
            $bloco = $lugar === 'bloco' ? $this->blocoProgramavel() : null;
            return $this->nascer($valores + ['origem_inicial' => self::NASCE_COMO[$lugar]], $lugar, $vetores, $bloco, 'programada');
        });
    }

    /**
     * Huginn (regras 12 e 13a): um texto e nada mais. Com um bloco em execução, vira Fuga nele;
     * fora disso, vai para o ROE. Nasce sem energia.
     * @return array<string, mixed>
     */
    public function capturar(mixed $texto): array
    {
        $texto = Validar::texto($texto, 'texto', 500, 'texto_obrigatorio');
        $resultado = $this->fazer(function () use ($texto): array {
            $bloco = $this->atual->aberto('em_execucao');
            return $bloco !== null
                ? $this->nascer(['texto' => $texto, 'origem_inicial' => 'fuga'], 'bloco', [], $bloco, 'fuga')
                : $this->nascer(['texto' => $texto, 'origem_inicial' => 'captura'], 'roe', [], null, null);
        });
        $this->eventos->emitir('pomodoro.captura', ['conta_id' => $this->daConta->contaId(), 'dentro_do_bloco' => $resultado['acao']['lugar'] === 'bloco']);
        return $resultado;
    }

    /**
     * A ação do dia de uma Ação Recorrente, já programada no bloco (regra 8, passo 2).
     * Chamar dentro da transação da programação.
     * @param array<string, mixed> $recorrente
     * @param array<string, mixed> $bloco
     */
    public function nascerDeRecorrente(array $recorrente, array $bloco): void
    {
        $this->nascer([
            'texto' => $recorrente['texto'],
            'origem_inicial' => 'recorrente',
            'item_esteira_id' => $recorrente['item_esteira_id'],
            'energia' => $recorrente['energia'],
            'acao_recorrente_id' => $recorrente['id'],
            'recorrente_data' => $bloco['data'],
        ], 'bloco', [], $bloco, 'programada');
    }

    // ---------------------------------------------------------------- editar

    /**
     * Texto, item, energia e vetores de uma ação aberta. Não muda o lugar, por isso não gera movimento.
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    public function editar(int $id, array $dados): array
    {
        Validar::soCampos($dados, ['texto', 'item', 'energia', 'vetores']);
        $mudancas = $this->ligacoes->valores($dados, false);
        if (array_key_exists('texto', $dados)) {
            $mudancas['texto'] = Validar::texto($dados['texto'], 'texto', 500, 'texto_obrigatorio');
        }
        $vetores = array_key_exists('vetores', $dados) ? $this->vetores->validarLigacoes($dados['vetores'] ?? []) : null;
        return $this->fazer(function () use ($id, $mudancas, $vetores): array {
            $antes = $this->apresentar($this->aberta($id));
            if ($mudancas === [] && $vetores === null) {
                return [$id, null];
            }
            if ($mudancas !== []) {
                $this->daConta->atualizar('acao', ['id' => $id], $mudancas + $this->autoria->alteracao());
            }
            if ($vetores !== null) {
                $this->daConta->executar('DELETE FROM acao_vetor WHERE conta_id = :conta_id AND acao_id = :acao', ['acao' => $id]);
                $this->ligarVetores($id, $vetores);
            }
            return [$id, $this->auditoria->registrar('acao', $id, 'editar', $antes, $this->ver($id))];
        });
    }

    /** definir_energia_acao: baixa, media, alta ou null. @return array<string, mixed> */
    public function definirEnergia(int $id, mixed $energia): array
    {
        return $this->editar($id, ['energia' => $energia]);
    }

    // ---------------------------------------------------------------- mover e triar

    /**
     * Muda o lugar de uma ação aberta. Para o bloco aberto, entra como Programada; uma Fuga do
     * próprio bloco vira Programada ali mesmo (regra 13). Descartar a partir do ROE é espurgo.
     * @return array<string, mixed>
     */
    public function mover(int $id, mixed $destino, ?string $observacao = null): array
    {
        $destino = Validar::opcao($destino, 'destino', self::DESTINOS);
        return $this->fazer(fn (): array => $this->moverPara($this->aberta($id), $destino, $observacao, false));
    }

    /** triar_acao: só para o que espera a triagem, com a programação aberta. @return array<string, mixed> */
    public function triar(int $id, mixed $destino): array
    {
        $destino = Validar::opcao($destino, 'destino', self::DESTINOS);
        $resultado = $this->fazer(function () use ($id, $destino): array {
            $acao = $this->aberta($id);
            if ($this->atual->aberto('programando') === null) {
                throw new ErroDominio('sem_programacao', 409);
            }
            if (!in_array($id, array_map(static fn (array $a) => (int) $a['id'], $this->atual->pendentes()), true)) {
                throw new ErroDominio('acao_nao_esta_na_triagem', 409);
            }
            return $this->moverPara($acao, $destino, null, true);
        });
        if ($this->atual->pendentes() === []) {
            $this->eventos->emitir('pomodoro.triagem_concluida', ['conta_id' => $this->daConta->contaId()]);
        }
        return $resultado;
    }

    // ---------------------------------------------------------------- desdobrar (regra 8a)

    /**
     * Cada filha é uma ação completa, no lugar da mãe, e herda item, energia e vetores.
     * @param mixed $filhas textos, ou {texto, item, energia, vetores} para mudar o herdado
     * @return array<string, mixed> o resultado traz a mãe; as filhas vêm por arvore()
     */
    public function desdobrar(int $id, mixed $filhas): array
    {
        if (!is_array($filhas) || $filhas === []) {
            throw new ErroDominio('desdobrar_sem_filhas', 422, [], ['campo' => 'filhas']);
        }
        $novas = [];
        foreach (array_values($filhas) as $filha) {
            $filha = is_array($filha) ? $filha : ['texto' => $filha];
            Validar::soCampos($filha, ['texto', 'item', 'energia', 'vetores']);
            $novas[] = [
                ['texto' => Validar::texto($filha['texto'] ?? null, 'filhas', 500, 'texto_obrigatorio')] + $this->ligacoes->valores($filha, true),
                isset($filha['vetores']) ? $this->vetores->validarLigacoes($filha['vetores']) : null,
            ];
        }
        $resultado = $this->fazer(function () use ($id, $novas): array {
            $mae = $this->aberta($id);
            $bloco = $mae['lugar'] === 'bloco' ? $this->atual->aberto() : null;
            $linha = $bloco === null ? null : $this->atual->linhaAtiva((int) $bloco['id'], $id);
            $vetores = $this->vetoresDe($id);
            $auditoriaId = $this->movimentos->registrar($id, 'desdobrar', (string) $mae['lugar'], 'desdobrada', $linha === null ? null : (int) $bloco['id'], function () use ($id): array {
                $this->daConta->atualizar('acao', ['id' => $id], ['lugar' => 'desdobrada', 'backlog_data' => null] + $this->autoria->alteracao());
                return [];
            });
            foreach ($novas as [$valores, $proprios]) {
                $this->nascer($valores + [
                    'origem_inicial' => $mae['origem_inicial'],
                    'acao_pai_id' => $id,
                    'item_esteira_id' => $mae['item_esteira_id'],
                    'energia' => $mae['energia'],
                    'backlog_data' => $mae['backlog_data'],
                ], (string) $mae['lugar'], $proprios ?? $vetores, $linha === null ? null : $bloco, $linha['origem'] ?? null, (int) ($linha['nasceu_fuga'] ?? 0));
            }
            return [$id, $auditoriaId];
        });
        $this->eventos->emitir('pomodoro.acao_desdobrada', ['conta_id' => $this->daConta->contaId()]);
        return $resultado;
    }

    /** Conclui a mãe, depois que a pessoa confirma a sugestão. O item já andou com as filhas. @return array<string, mixed> */
    public function concluirMae(int $id): array
    {
        return $this->fazer(function () use ($id): array {
            $mae = $this->daConta->obter('acao', ['id' => $id]);
            if ($mae['lugar'] !== 'desdobrada') {
                throw new ErroDominio('acao_nao_desdobrada', 409);
            }
            if ($this->filhasEmAberto($id) > 0) {
                throw new ErroDominio('filhas_em_aberto', 409);
            }
            return [$id, $this->movimentos->registrar($id, 'concluir_mae', 'desdobrada', 'concluida', null, function () use ($id): array {
                $this->daConta->atualizar('acao', ['id' => $id], ['lugar' => 'concluida'] + $this->autoria->alteracao());
                return [];
            })];
        });
    }

    // ---------------------------------------------------------------- marcar (regras 11, 14 e 17)

    /**
     * marcar_acao: Concluída durante a execução ou no fechamento; Andou e Não tocada só no fechamento.
     * Concluída e Andou movimentam o item da esteira. Trocar a marca desfaz a anterior.
     * @return array<string, mixed>
     */
    public function marcar(int $id, mixed $marca): array
    {
        $marca = Validar::opcao($marca, 'marca', self::MARCAS);
        return $this->fazer(function () use ($id, $marca): array {
            $bloco = $this->atual->aberto();
            if ($bloco === null || $bloco['estado'] === 'programando') {
                throw new ErroDominio('sem_bloco_em_execucao', 409);
            }
            if ($marca !== 'concluida' && $bloco['estado'] !== 'fechando') {
                throw new ErroDominio('marca_so_no_fechamento', 409);
            }
            $blocoId = (int) $bloco['id'];
            $acao = $this->daConta->obter('acao', ['id' => $id]);
            $linha = $this->atual->linhaAtiva($blocoId, $id) ?? throw new ErroDominio('acao_fora_do_bloco', 409);
            if ($linha['origem'] !== 'programada') {
                throw new ErroDominio('acao_nao_programada', 409);
            }
            if ($linha['marca'] === $marca) {
                return [$id, null];
            }
            if ($linha['marca'] !== null && in_array($acao['lugar'], ['bloco', 'concluida'], true)) {
                $this->movimentos->desfazerUltimo($id);
            }
            $this->aberta($id);
            return [$id, $this->movimentos->registrar($id, 'marcar', 'bloco', $marca, $blocoId, function () use ($id, $acao, $marca, $blocoId): array {
                $this->daConta->atualizar('bloco_acao', ['bloco_id' => $blocoId, 'acao_id' => $id], ['marca' => $marca, 'marcada_em' => $this->autoria->agora()]);
                if ($marca === 'concluida') {
                    $this->daConta->atualizar('acao', ['id' => $id], ['lugar' => 'concluida'] + $this->autoria->alteracao());
                }
                if ($marca === 'nao_tocada' || $acao['item_esteira_id'] === null) {
                    return [];
                }
                return ['registro_id' => $this->registro->registrarPomodoro('#' . $acao['item_esteira_id'], $id)['registro']['id']];
            })];
        });
    }

    /** Desfaz o último movimento da ação (regra 23). @return array<string, mixed> */
    public function desfazer(int $id): array
    {
        $resultado = $this->fazer(fn (): array => [$id, $this->movimentos->desfazerUltimo($id)]);
        $this->eventos->emitir('pomodoro.desfazer', ['conta_id' => $this->daConta->contaId()]);
        return $resultado;
    }

    // ---------------------------------------------------------------- ler

    /** @return array<string, mixed> */
    public function ver(int $id): array
    {
        return $this->apresentar($this->daConta->obter('acao', ['id' => $id]));
    }

    /**
     * listar_backlog e listar_roe. O filtro de energia mostra o nível pedido e as ações sem energia (regra 8b).
     * @return list<array<string, mixed>>
     */
    public function listar(string $lugar, mixed $energia = null, int $limite = 1000, int $pular = 0): array
    {
        [$onde, $parametros] = $this->filtroDoLugar($lugar, $energia);
        return array_map($this->apresentar(...), $this->daConta->consultar(
            "SELECT * FROM acao WHERE {$onde} ORDER BY id LIMIT {$limite} OFFSET {$pular}",
            $parametros,
        ));
    }

    public function contar(string $lugar, mixed $energia = null): int
    {
        [$onde, $parametros] = $this->filtroDoLugar($lugar, $energia);
        return (int) $this->daConta->consultar("SELECT COUNT(*) AS n FROM acao WHERE {$onde}", $parametros)[0]['n'];
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function filtroDoLugar(string $lugar, mixed $energia): array
    {
        $onde = 'conta_id = :conta_id AND lugar = :lugar';
        $parametros = ['lugar' => Validar::opcao($lugar, 'lugar', ['backlog_dia', 'roe'])];
        if ($energia !== null && $energia !== '') {
            $onde .= ' AND (energia = :energia OR energia IS NULL)';
            $parametros['energia'] = Validar::opcao($energia, 'energia', Ligacoes::ENERGIAS);
        }
        return [$onde, $parametros];
    }

    /** A ação com as filhas, e as filhas delas, em "arvore". @return array<string, mixed> */
    public function arvore(int $id): array
    {
        return $this->ver($id) + ['arvore' => array_map(fn (array $f) => $this->arvore((int) $f['id']), $this->filhas($id))];
    }

    /** @param array<string, mixed> $acao @return array<string, mixed> */
    public function apresentar(array $acao): array
    {
        $id = (int) $acao['id'];
        $filhas = $this->filhas($id);
        return [
            'id' => $id,
            'texto' => (string) $acao['texto'],
            'lugar' => (string) $acao['lugar'],
            'origem_inicial' => (string) $acao['origem_inicial'],
            'energia' => $acao['energia'],
            'item' => $this->ligacoes->apresentar($acao['item_esteira_id']),
            'vetores' => array_map(static fn (array $v) => ['tipo' => $v['tipo'], 'id' => $v['vetor_id']], $this->vetoresDe($id)),
            'mae' => $acao['acao_pai_id'] === null ? null : [
                'id' => (int) $acao['acao_pai_id'],
                'texto' => (string) $this->daConta->obter('acao', ['id' => (int) $acao['acao_pai_id']])['texto'],
            ],
            'filhas' => $filhas === [] ? null : [
                'total' => count($filhas),
                'concluidas' => count(array_filter($filhas, static fn (array $f) => $f['lugar'] === 'concluida')),
            ],
            'backlog_data' => $acao['backlog_data'],
            'espurgada' => (int) $acao['espurgada'] === 1,
            'promovida_para' => $this->ligacoes->apresentar($acao['promovida_para_id']),
            'origem_registro' => (string) $acao['origem_registro'],
            'criado_em' => $this->tempo->iso((string) $acao['criado_em']),
        ];
    }

    // ---------------------------------------------------------------- por dentro

    /**
     * Trava, executa e monta o resultado, com a sugestão de concluir a mãe quando couber.
     * @param callable(): array{0: int, 1: int|null} $trabalho
     * @return array<string, mixed>
     */
    private function fazer(callable $trabalho): array
    {
        return $this->transacao->executar(function () use ($trabalho): array {
            $this->atual->travar();
            [$id, $auditoriaId] = $trabalho();
            return ['acao' => $this->ver($id), 'auditoria_id' => $auditoriaId, 'sugestao' => $this->sugestao($id)];
        });
    }

    /**
     * Quando a última filha tem desfecho, sugere concluir a mãe; quem decide é a pessoa.
     * @return array{tipo: string, acao: array<string, mixed>}|null
     */
    public function sugestao(int $id): ?array
    {
        $acao = $this->daConta->obter('acao', ['id' => $id]);
        if ($acao['acao_pai_id'] === null) {
            return null;
        }
        $maeId = (int) $acao['acao_pai_id'];
        $mae = $this->daConta->obter('acao', ['id' => $maeId]);
        return $mae['lugar'] === 'desdobrada' && $this->filhas($maeId) !== [] && $this->filhasEmAberto($maeId) === 0
            ? ['tipo' => 'concluir_mae', 'acao' => $this->apresentar($mae)]
            : null;
    }

    /** @param array<string, mixed> $acao @return array{0: int, 1: int|null} */
    private function moverPara(array $acao, string $destino, ?string $observacao, bool $naTriagem): array
    {
        $id = (int) $acao['id'];
        $aberto = $this->atual->aberto();
        $linha = $aberto === null ? null : $this->atual->linhaAtiva((int) $aberto['id'], $id);
        if ($linha !== null && $aberto['estado'] === 'fechando') {
            throw new ErroDominio('bloco_a_fechar', 409);
        }
        if ($destino === 'bloco') {
            return $this->levarAoBloco($acao, $linha, $observacao, $naTriagem);
        }
        $hoje = $this->tempo->hoje();
        if ($acao['lugar'] === $destino && ($destino !== 'backlog_dia' || $acao['backlog_data'] === $hoje)) {
            return [$id, null];
        }
        $blocoId = $linha === null ? null : (int) $aberto['id'];
        $mudancas = [
            'lugar' => $destino,
            'backlog_data' => $destino === 'backlog_dia' ? $hoje : null,
            'espurgada' => $destino === 'descartada' && $acao['lugar'] === 'roe' ? 1 : 0,
        ];
        return [$id, $this->movimentos->registrar($id, 'mover', (string) $acao['lugar'], $destino, $blocoId, function () use ($id, $blocoId, $mudancas): array {
            $this->daConta->atualizar('acao', ['id' => $id], $mudancas + $this->autoria->alteracao());
            if ($blocoId !== null) {
                $this->daConta->atualizar('bloco_acao', ['bloco_id' => $blocoId, 'acao_id' => $id], ['retirada_em' => $this->autoria->agora()]);
            }
            return [];
        }, $observacao)];
    }

    /**
     * @param array<string, mixed> $acao
     * @param array<string, mixed>|null $linha a linha da ação no bloco aberto, se já está nele
     * @return array{0: int, 1: int|null}
     */
    private function levarAoBloco(array $acao, ?array $linha, ?string $observacao, bool $naTriagem): array
    {
        $id = (int) $acao['id'];
        if ($linha !== null && $linha['origem'] === 'programada') {
            return [$id, null];
        }
        $blocoId = (int) $this->blocoProgramavel($naTriagem)['id'];
        $eraFuga = $linha !== null;
        return [$id, $this->movimentos->registrar(
            $id,
            $eraFuga ? 'programar' : 'mover',
            $eraFuga ? 'fuga' : (string) $acao['lugar'],
            $eraFuga ? 'programada' : 'bloco',
            $blocoId,
            function () use ($id, $blocoId): array {
                $this->daConta->atualizar('acao', ['id' => $id], ['lugar' => 'bloco', 'backlog_data' => null] + $this->autoria->alteracao());
                $this->programarNoBloco($blocoId, $id);
                return [];
            },
            $observacao,
        )];
    }

    private function programarNoBloco(int $blocoId, int $acaoId): void
    {
        $chave = ['bloco_id' => $blocoId, 'acao_id' => $acaoId];
        $existente = $this->daConta->buscarUm('bloco_acao', $chave);
        if ($existente === null) {
            $this->daConta->inserir('bloco_acao', $chave + ['origem' => 'programada', 'criado_em' => $this->autoria->agora()]);
            return;
        }
        $this->daConta->atualizar('bloco_acao', $chave, [
            'origem' => 'programada',
            'nasceu_fuga' => $existente['origem'] === 'fuga' || (int) $existente['nasceu_fuga'] === 1 ? 1 : 0,
            'retirada_em' => null,
            'desfeito_em' => null,
        ]);
    }

    /**
     * O bloco que aceita programação: o que está sendo programado (com a triagem feita) ou o que está em execução.
     * @return array<string, mixed>
     */
    private function blocoProgramavel(bool $naTriagem = false): array
    {
        $bloco = $this->atual->aberto() ?? throw new ErroDominio('sem_bloco_aberto', 409);
        if ($bloco['estado'] === 'fechando') {
            throw new ErroDominio('bloco_a_fechar', 409);
        }
        if ($bloco['estado'] === 'programando' && !$naTriagem) {
            $this->atual->exigirTriagemFeita();
        }
        return $bloco;
    }

    /**
     * @param array<string, scalar|null> $valores
     * @param list<array{tipo: string, vetor_id: int}> $vetores
     * @param array<string, mixed>|null $bloco
     * @return array{0: int, 1: int}
     */
    private function nascer(array $valores, string $lugar, array $vetores, ?array $bloco, ?string $origemNoBloco, int $nasceuFuga = 0): array
    {
        $valores += ['backlog_data' => $lugar === 'backlog_dia' ? $this->tempo->hoje() : null];
        $id = $this->daConta->inserir('acao', $valores + ['lugar' => $lugar] + $this->autoria->nova());
        $this->ligarVetores($id, $vetores);
        $blocoId = $bloco === null ? null : (int) $bloco['id'];
        return [$id, $this->movimentos->registrar($id, 'nascer', null, $lugar, $blocoId, function () use ($id, $blocoId, $origemNoBloco, $nasceuFuga): array {
            if ($blocoId !== null) {
                $this->daConta->inserir('bloco_acao', [
                    'bloco_id' => $blocoId,
                    'acao_id' => $id,
                    'origem' => $origemNoBloco,
                    'nasceu_fuga' => $nasceuFuga,
                    'criado_em' => $this->autoria->agora(),
                ]);
            }
            return [];
        })];
    }

    /** @return array<string, mixed> */
    private function aberta(int $id): array
    {
        $acao = $this->daConta->obter('acao', ['id' => $id]);
        if (!in_array($acao['lugar'], Movimentos::ABERTOS, true)) {
            throw new ErroDominio('acao_nao_aberta', 409, [], ['lugar' => $acao['lugar']]);
        }
        return $acao;
    }

    /** @param list<array{tipo: string, vetor_id: int}> $vetores */
    private function ligarVetores(int $id, array $vetores): void
    {
        foreach ($vetores as $vetor) {
            $this->daConta->inserir('acao_vetor', ['acao_id' => $id] + $vetor);
        }
    }

    /** @return list<array{tipo: string, vetor_id: int}> */
    private function vetoresDe(int $id): array
    {
        return array_map(
            static fn (array $v) => ['tipo' => (string) $v['tipo'], 'vetor_id' => (int) $v['vetor_id']],
            $this->daConta->buscar('acao_vetor', ['acao_id' => $id]),
        );
    }

    /** As filhas que valem (sem as de um desdobramento desfeito). @return list<array<string, mixed>> */
    private function filhas(int $maeId): array
    {
        return $this->daConta->consultar(
            "SELECT a.* FROM acao a WHERE a.conta_id = :conta_id AND a.acao_pai_id = :mae
                AND EXISTS (SELECT 1 FROM acao_movimento m WHERE m.acao_id = a.id AND m.tipo = 'nascer' AND m.desfeito_em IS NULL)
              ORDER BY a.id",
            ['mae' => $maeId],
        );
    }

    /** Filhas sem desfecho: abertas, ou desdobradas que ainda não foram concluídas. */
    private function filhasEmAberto(int $maeId): int
    {
        return count(array_filter(
            $this->filhas($maeId),
            static fn (array $f) => in_array($f['lugar'], [...Movimentos::ABERTOS, 'desdobrada'], true),
        ));
    }
}
