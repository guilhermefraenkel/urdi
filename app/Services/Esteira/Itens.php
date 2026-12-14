<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;

/**
 * ACs, projetos e agrupadores (regras 3 a 8).
 * - Padrão 1 para prioridade, complexidade e peso da AC que faltarem, e a resposta diz quais.
 * - Agrupador só reúne projetos: sem tarefas, nota, prioridade, complexidade nem peso.
 * - Agrupador e AC vinculada podem ser de qualquer área; o tipo não muda depois de criado.
 * - Encerrar ou descartar com tarefas abertas exige a decisão (cancelar ou manter).
 */
final class Itens
{
    public const TIPOS = ['ac', 'projeto', 'agrupador'];
    public const STATUS = ['ativo', 'pausado', 'ideia', 'encerrado', 'descartado'];
    public const DECISOES = ['cancelar', 'manter'];
    public const ORDENS = [
        'codigo' => "a.numero, FIELD(i.tipo, 'ac', 'projeto', 'agrupador'), i.numero",
        'nome' => 'i.nome, i.id',
        'nota' => 'i.nota IS NULL, i.nota DESC, i.id',
        'movimentacao' => 'i.ultima_movimentacao DESC, i.id',
        'criacao' => 'i.criado_em DESC, i.id DESC',
        'uso_recente' => 'uso_recente IS NULL, uso_recente DESC, i.nome',
    ];

    public const SELECT = "SELECT i.*, a.codigo_unico AS area_codigo, a.numero AS area_numero, a.nome AS area_nome,
            " . Codigos::SQL_ITEM . " AS codigo_fragmentado,
            ag.codigo_unico AS ag_codigo, ag.nome AS ag_nome, CONCAT('AR', aga.numero, '-PRJ', ag.numero) AS ag_fragmentado,
            av.codigo_unico AS av_codigo, av.nome AS av_nome, CONCAT('AR', ava.numero, '-AC', av.numero) AS av_fragmentado
        FROM item i
        JOIN area a ON a.id = i.area_id
        LEFT JOIN item ag ON ag.id = i.agrupador_id LEFT JOIN area aga ON aga.id = ag.area_id
        LEFT JOIN item av ON av.id = i.ac_vinculada_id LEFT JOIN area ava ON ava.id = av.area_id";

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Codigos $codigos,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly Eventos $eventos,
        private readonly RelogioDaConta $tempo,
        private readonly Movimentacao $movimentacao,
        private readonly Areas $areas,
        private readonly Notas $notas,
    ) {
    }

    /** @return array{linha: array<string, mixed>, mudou_de_lugar: bool, codigo_procurado: string} */
    public function porCodigo(string $codigo): array
    {
        $achado = $this->codigos->resolver($codigo, ['item']);
        return ['linha' => $this->linha($achado['id']), 'mudou_de_lugar' => $achado['mudou_de_lugar'], 'codigo_procurado' => $achado['codigo_procurado']];
    }

    /** @return array<string, mixed> */
    public function linha(int $id): array
    {
        return $this->daConta->consultar(self::SELECT . ' WHERE i.conta_id = :conta_id AND i.id = :id', ['id' => $id])[0]
            ?? throw new ErroDominio('nao_encontrado', 404);
    }

    /**
     * listar_itens: filtros explícitos e paginação.
     * @param array<string, mixed> $filtros tipo, status, area, tag, agrupador, ac_vinculada, busca, area_primeiro
     * @return array{itens: list<array<string, mixed>>, total: int}
     */
    public function listar(array $filtros, string $ordem, int $pagina, int $porPagina): array
    {
        $onde = ['i.conta_id = :conta_id'];
        $parametros = [];
        if (isset($filtros['tipo'])) {
            $onde[] = 'i.tipo = :tipo';
            $parametros['tipo'] = Validar::opcao($filtros['tipo'], 'tipo', self::TIPOS);
        }
        if (isset($filtros['status'])) {
            $marcas = [];
            foreach (explode(',', (string) $filtros['status']) as $n => $status) {
                $marcas[] = ':status' . $n;
                $parametros['status' . $n] = Validar::opcao($status, 'status', self::STATUS);
            }
            $onde[] = 'i.status IN (' . implode(', ', $marcas) . ')';
        }
        if (isset($filtros['area'])) {
            $onde[] = 'i.area_id = :area';
            $parametros['area'] = (int) $this->areas->porCodigo((string) $filtros['area'])['id'];
        }
        if (isset($filtros['agrupador'])) {
            $onde[] = 'i.agrupador_id = :agrupador';
            $parametros['agrupador'] = (int) $this->porCodigo((string) $filtros['agrupador'])['linha']['id'];
        }
        if (isset($filtros['ac_vinculada'])) {
            $onde[] = 'i.ac_vinculada_id = :ac_vinculada';
            $parametros['ac_vinculada'] = (int) $this->porCodigo((string) $filtros['ac_vinculada'])['linha']['id'];
        }
        if (isset($filtros['tag'])) {
            $onde[] = 'EXISTS (SELECT 1 FROM item_tag it JOIN tag tg ON tg.id = it.tag_id
                               WHERE it.item_id = i.id AND it.conta_id = i.conta_id AND tg.nome = :tag)';
            $parametros['tag'] = (string) $filtros['tag'];
        }
        if (isset($filtros['busca']) && trim((string) $filtros['busca']) !== '') {
            $onde[] = 'i.nome LIKE :busca';
            $parametros['busca'] = '%' . addcslashes(trim((string) $filtros['busca']), '%_\\') . '%';
        }
        if (!isset(self::ORDENS[$ordem])) {
            throw new ErroDominio('opcao_desconhecida', 422, [], ['campo' => 'ordem', 'opcoes' => array_keys(self::ORDENS)]);
        }
        $ordenar = self::ORDENS[$ordem];
        $sqlOnde = ' WHERE ' . implode(' AND ', $onde);
        $total = (int) ($this->daConta->consultar('SELECT COUNT(*) AS n FROM item i' . $sqlOnde, $parametros)[0]['n']);

        // Para escolher agrupador ou AC vinculada: os da mesma área primeiro, depois "outros mundos".
        if (isset($filtros['area_primeiro'])) {
            $parametros['area_primeiro'] = (int) $this->areas->porCodigo((string) $filtros['area_primeiro'])['id'];
            $ordenar = 'i.area_id <> :area_primeiro, ' . $ordenar;
        }
        $usoRecente = 'SELECT i.*, (SELECT MAX(p.atualizado_em) FROM item p WHERE p.conta_id = i.conta_id
                          AND (p.agrupador_id = i.id OR p.ac_vinculada_id = i.id)) AS uso_recente,';
        $linhas = $this->daConta->consultar(
            str_replace('SELECT i.*,', $usoRecente, self::SELECT) . $sqlOnde
            . ' ORDER BY ' . $ordenar . ' LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina),
            $parametros,
        );
        return ['itens' => $this->apresentarVarios($linhas), 'total' => $total];
    }

    /**
     * @param array<string, mixed> $dados tipo, area, nome, status, prioridade, complexidade, peso_ac, agrupador, ac_vinculada
     * @return array{item: array<string, mixed>, auditoria_id: int, avisos: list<array<string, mixed>>}
     */
    public function criar(array $dados): array
    {
        Validar::soCampos($dados, ['tipo', 'area', 'nome', 'status', 'prioridade', 'complexidade', 'peso_ac', 'agrupador', 'ac_vinculada', 'numero']);
        $tipo = Validar::opcao($dados['tipo'] ?? null, 'tipo', self::TIPOS);
        if (!isset($dados['area'])) {
            throw new ErroDominio('area_obrigatoria', 422, [], ['campo' => 'area']);
        }
        $area = $this->areas->porCodigo((string) $dados['area']);
        $nome = Validar::texto($dados['nome'] ?? null, 'nome', 200);
        $status = isset($dados['status']) ? Validar::opcao($dados['status'], 'status', self::STATUS) : 'ativo';
        [$valores, $avisos] = $this->valoresDoTipo($tipo, $dados, null);
        $numeroDado = null;
        if (isset($dados['numero'])) {
            if ($this->autoria->origem() !== 'importacao') {
                throw new ErroDominio('campo_desconhecido', 422, ['campo' => 'numero'], ['campos' => ['numero']]);
            }
            $numeroDado = Validar::faixa($dados['numero'], 'numero', 1, 1000000000);
        }

        [$id, $auditoriaId] = $this->transacao->executar(function () use ($tipo, $area, $nome, $status, $valores, $numeroDado): array {
            $codigo = $this->codigos->novoCodigoUnico();
            $numero = $this->codigos->proximoNumero('area', (int) $area['id'], $tipo === 'ac' ? 'ac' : 'prj', $numeroDado);
            $hoje = $this->tempo->hoje();
            $id = $this->daConta->inserir('item', [
                'codigo_unico' => $codigo,
                'area_id' => $area['id'],
                'tipo' => $tipo,
                'numero' => $numero,
                'nome' => $nome,
                'status' => $status,
                'data_criacao' => $hoje,
                'data_referencia' => $hoje,
            ] + $valores + $this->autoria->nova());
            $this->codigos->registrarCodigoUnico($codigo, 'item', $id);
            $this->movimentacao->recalcular($id);
            return [$id, $this->auditoria->registrar('item', $id, 'criar', null, $this->apresentar($this->linha($id)))];
        });
        $item = $this->apresentar($this->linha($id));
        $this->eventos->emitir('item.criado', $this->evento($item));
        return ['item' => $item, 'auditoria_id' => $auditoriaId, 'avisos' => $avisos];
    }

    /**
     * editar_item: nome, prioridade, complexidade, peso da AC, AC vinculada, agrupador.
     * Editar não movimenta o item. O tipo não muda; área e status têm operações próprias.
     * @param array<string, mixed> $dados
     * @return array{item: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function editar(string $codigo, array $dados): array
    {
        if (array_key_exists('tipo', $dados)) {
            throw new ErroDominio('tipo_nao_muda', 422, [], ['campo' => 'tipo']);
        }
        Validar::soCampos($dados, ['nome', 'prioridade', 'complexidade', 'peso_ac', 'agrupador', 'ac_vinculada']);
        $linha = $this->porCodigo($codigo)['linha'];
        $mudancas = [];
        if (array_key_exists('nome', $dados)) {
            $mudancas['nome'] = Validar::texto($dados['nome'], 'nome', 200);
        }
        $mudancas += $this->valoresDoTipo((string) $linha['tipo'], $dados, $linha)[0];
        $mudancas = array_filter($mudancas, static fn ($v, $k) => (string) $v !== (string) $linha[$k], ARRAY_FILTER_USE_BOTH);
        if ($mudancas === []) {
            return ['item' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $antes = $this->apresentar($linha);
        $auditoriaId = $this->transacao->executar(function () use ($linha, $mudancas, $antes): int {
            $this->daConta->atualizar('item', ['id' => $linha['id']], $mudancas + $this->autoria->alteracao());
            $this->notas->recalcularItem((int) $linha['id']);
            return $this->auditoria->registrar('item', (int) $linha['id'], 'editar', $antes, $this->apresentar($this->linha((int) $linha['id'])));
        });
        $item = $this->apresentar($this->linha((int) $linha['id']));
        if (isset($mudancas['nome'])) {
            $this->eventos->emitir('item.renomeado', $this->evento($item));
        }
        if (array_diff(array_keys($mudancas), ['nome']) !== []) {
            $this->eventos->emitir('item.alterado', $this->evento($item) + ['campos' => array_keys($mudancas)]);
        }
        return ['item' => $item, 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /**
     * mudar_status_item (regra 7).
     * @return array<string, mixed> item, auditoria_id, avisos e, quando houve decisão, tarefas_canceladas
     */
    public function mudarStatus(string $codigo, mixed $status, mixed $decisaoTarefas = null): array
    {
        $status = Validar::opcao($status, 'status', self::STATUS);
        $linha = $this->porCodigo($codigo)['linha'];
        if ($linha['status'] === $status) {
            return ['item' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $abertas = [];
        if (in_array($status, ['encerrado', 'descartado'], true)) {
            $abertas = $this->daConta->consultar(
                'SELECT t.id, t.codigo_unico, t.texto, t.status, ' . Codigos::SQL_TAREFA . ' AS codigo_fragmentado
                   FROM tarefa t JOIN item i ON i.id = t.item_id JOIN area a ON a.id = i.area_id
                  WHERE t.conta_id = :conta_id AND t.item_id = :item AND t.status IN (\'a_fazer\', \'em_andamento\')
                  ORDER BY t.numero',
                ['item' => $linha['id']],
            );
            if ($abertas !== [] && ($decisaoTarefas === null || $decisaoTarefas === '')) {
                // Sem a decisão, nada é gravado: a resposta traz as tarefas para a pessoa escolher.
                throw new ErroDominio('decisao_tarefas_abertas', 409, ['quantidade' => count($abertas)], [
                    'opcoes' => self::DECISOES,
                    'tarefas' => array_map(static fn (array $t) => [
                        'codigo' => (int) $t['codigo_unico'],
                        'codigo_fragmentado' => (string) $t['codigo_fragmentado'],
                        'texto' => (string) $t['texto'],
                        'status' => (string) $t['status'],
                    ], $abertas),
                ]);
            }
            if ($abertas !== []) {
                $decisaoTarefas = Validar::opcao($decisaoTarefas, 'decisao_tarefas', self::DECISOES);
            } else {
                $decisaoTarefas = null;
            }
        } else {
            $decisaoTarefas = null;
        }

        $avisos = [];
        $mudancas = ['status' => $status];
        if ($status === 'ativo') {
            // Ativar: a referência passa a ser hoje e o padrão 1 completa o que faltar.
            $mudancas['data_referencia'] = $this->tempo->hoje();
            if ($linha['tipo'] !== 'agrupador') {
                $faltando = [];
                $campos = $linha['tipo'] === 'ac' ? ['prioridade', 'complexidade', 'peso_ac'] : ['prioridade', 'complexidade'];
                foreach ($campos as $campo) {
                    if ($linha[$campo] === null) {
                        $mudancas[$campo] = 1;
                        $faltando[] = $campo;
                    }
                }
                if ($faltando !== []) {
                    $avisos[] = ['codigo' => 'padrao_aplicado', 'campos' => $faltando];
                }
            }
        }

        $antes = $this->apresentar($linha);
        $canceladas = 0;
        $auditoriaId = $this->transacao->executar(function () use ($linha, $mudancas, $antes, $abertas, $decisaoTarefas, &$canceladas): int {
            $this->daConta->atualizar('item', ['id' => $linha['id']], $mudancas + $this->autoria->alteracao());
            if ($decisaoTarefas === 'cancelar') {
                foreach ($abertas as $tarefa) {
                    $this->daConta->atualizar('tarefa', ['id' => $tarefa['id']], [
                        'status' => 'cancelada',
                        'atualizada_em' => $this->autoria->agora(),
                        'alterado_por' => $this->autoria->autor(),
                    ]);
                    $this->auditoria->registrar('tarefa', (int) $tarefa['id'], 'mudar_status',
                        ['status' => $tarefa['status']], ['status' => 'cancelada', 'motivo' => 'item_' . $mudancas['status']]);
                    $canceladas++;
                }
            }
            $this->movimentacao->recalcular((int) $linha['id']);
            $depois = $this->apresentar($this->linha((int) $linha['id']));
            if ($decisaoTarefas !== null) {
                $depois['decisao_tarefas'] = $decisaoTarefas;
            }
            return $this->auditoria->registrar('item', (int) $linha['id'], 'mudar_status', $antes, $depois);
        });
        $item = $this->apresentar($this->linha((int) $linha['id']));
        $this->eventos->emitir(match ($status) {
            'ativo' => 'item.ativado',
            'pausado' => 'item.pausado',
            'ideia' => 'item.virou_ideia',
            'encerrado' => 'item.encerrado',
            'descartado' => 'item.descartado',
        }, $this->evento($item) + ['status_anterior' => $linha['status']]);
        $resultado = ['item' => $item, 'auditoria_id' => $auditoriaId, 'avisos' => $avisos];
        if ($decisaoTarefas !== null) {
            $resultado['decisao_tarefas'] = $decisaoTarefas;
            $resultado['tarefas_canceladas'] = $canceladas;
        }
        return $resultado;
    }

    /**
     * mover_item: para outra área (novo número no destino, histórico do código, inclusive dos
     * filhos) e/ou para outro agrupador (o código fragmentado não muda).
     * @param array<string, mixed> $dados area, agrupador (null tira do agrupador)
     * @return array<string, mixed>
     */
    public function mover(string $codigo, array $dados): array
    {
        Validar::soCampos($dados, ['area', 'agrupador']);
        if (!array_key_exists('area', $dados) && !array_key_exists('agrupador', $dados)) {
            throw new ErroDominio('destino_obrigatorio', 422, [], ['campos' => ['area', 'agrupador']]);
        }
        $linha = $this->porCodigo($codigo)['linha'];
        $mudancas = [];
        if (array_key_exists('area', $dados)) {
            $area = $this->areas->porCodigo((string) $dados['area']);
            if ((int) $area['id'] !== (int) $linha['area_id']) {
                $mudancas['area_id'] = (int) $area['id'];
            }
        }
        if (array_key_exists('agrupador', $dados)) {
            $valor = $this->valoresDoTipo((string) $linha['tipo'], ['agrupador' => $dados['agrupador']], $linha)[0]['agrupador_id'];
            if ((string) $valor !== (string) $linha['agrupador_id']) {
                $mudancas['agrupador_id'] = $valor;
            }
        }
        if ($mudancas === []) {
            return ['item' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }

        $antes = $this->apresentar($linha);
        $auditoriaId = $this->transacao->executar(function () use ($linha, $mudancas, $antes): int {
            if (isset($mudancas['area_id'])) {
                // O código de agora vai para o histórico, o do item e o dos filhos (que muda junto).
                $filhos = [['item', (int) $linha['id']]];
                foreach ($this->daConta->buscar('tarefa', ['item_id' => $linha['id']]) as $tarefa) {
                    $filhos[] = ['tarefa', (int) $tarefa['id']];
                }
                foreach ($this->daConta->buscar('rotina', ['item_id' => $linha['id']]) as $rotina) {
                    $filhos[] = ['rotina', (int) $rotina['id']];
                }
                $this->codigos->guardarHistorico($filhos);
                $mudancas['numero'] = $this->codigos->proximoNumero('area', $mudancas['area_id'], $linha['tipo'] === 'ac' ? 'ac' : 'prj');
            }
            $this->daConta->atualizar('item', ['id' => $linha['id']], $mudancas + $this->autoria->alteracao());
            $this->notas->recalcularItem((int) $linha['id']);
            return $this->auditoria->registrar('item', (int) $linha['id'], 'mover', $antes, $this->apresentar($this->linha((int) $linha['id'])));
        });
        $item = $this->apresentar($this->linha((int) $linha['id']));
        $this->eventos->emitir('item.movido', $this->evento($item) + ['codigo_anterior' => $antes['codigo_fragmentado']]);
        $resultado = ['item' => $item, 'auditoria_id' => $auditoriaId, 'avisos' => []];
        if ($item['codigo_fragmentado'] !== $antes['codigo_fragmentado']) {
            $resultado['codigo_anterior'] = $antes['codigo_fragmentado'];
            $resultado['avisos'][] = ['codigo' => 'codigo_mudou', 'anterior' => $antes['codigo_fragmentado'], 'atual' => $item['codigo_fragmentado']];
        }
        return $resultado;
    }

    /**
     * Valida os campos que dependem do tipo (regras 4, 6, 6a). Na criação ($linha null),
     * aplica o padrão 1 ao que faltar e devolve o aviso.
     * @param array<string, mixed> $dados
     * @param array<string, mixed>|null $linha
     * @return array{0: array<string, int|null>, 1: list<array<string, mixed>>}
     */
    private function valoresDoTipo(string $tipo, array $dados, ?array $linha): array
    {
        $valores = [];
        $avisos = [];
        if ($tipo === 'agrupador') {
            foreach (['prioridade', 'complexidade', 'peso_ac'] as $campo) {
                if (isset($dados[$campo])) {
                    throw new ErroDominio('agrupador_sem_prioridade', 422, [], ['campo' => $campo]);
                }
            }
        } else {
            if ($tipo !== 'ac' && isset($dados['peso_ac'])) {
                throw new ErroDominio('peso_ac_so_em_ac', 422, [], ['campo' => 'peso_ac']);
            }
            $faltando = [];
            $campos = ['prioridade' => 5, 'complexidade' => 5] + ($tipo === 'ac' ? ['peso_ac' => 3] : []);
            foreach ($campos as $campo => $maximo) {
                if (array_key_exists($campo, $dados) && $dados[$campo] !== null) {
                    $valores[$campo] = Validar::faixa($dados[$campo], $campo, 1, $maximo);
                } elseif ($linha === null) {
                    $valores[$campo] = 1;
                    $faltando[] = $campo;
                }
            }
            if ($faltando !== []) {
                $avisos[] = ['codigo' => 'padrao_aplicado', 'campos' => $faltando];
            }
        }
        foreach (['agrupador' => 'agrupador', 'ac_vinculada' => 'ac'] as $campo => $tipoAlvo) {
            if (!array_key_exists($campo, $dados)) {
                continue;
            }
            if ($tipo !== 'projeto') {
                throw new ErroDominio($campo . '_so_em_projeto', 422, [], ['campo' => $campo]);
            }
            if ($dados[$campo] === null || $dados[$campo] === '') {
                $valores[$campo . '_id'] = null;
                continue;
            }
            $alvo = $this->porCodigo((string) $dados[$campo])['linha'];
            if ($alvo['tipo'] !== $tipoAlvo) {
                throw new ErroDominio($campo . '_tipo_errado', 422, [], ['campo' => $campo]);
            }
            $valores[$campo . '_id'] = (int) $alvo['id'];
        }
        return [$valores, $avisos];
    }

    /**
     * @param list<array<string, mixed>> $linhas
     * @return list<array<string, mixed>>
     */
    public function apresentarVarios(array $linhas): array
    {
        $tags = $this->tagsDe(array_map(static fn (array $l) => (int) $l['id'], $linhas));
        return array_map(fn (array $l) => $this->apresentar($l, $tags[(int) $l['id']] ?? []), $linhas);
    }

    /**
     * @param array<string, mixed> $linha uma linha do SELECT deste serviço
     * @param list<array<string, mixed>>|null $tags
     * @return array<string, mixed>
     */
    public function apresentar(array $linha, ?array $tags = null): array
    {
        $tags ??= $this->tagsDe([(int) $linha['id']])[(int) $linha['id']] ?? [];
        $agrupador = $linha['tipo'] === 'agrupador';
        return [
            'codigo' => (int) $linha['codigo_unico'],
            'codigo_fragmentado' => (string) $linha['codigo_fragmentado'],
            'tipo' => (string) $linha['tipo'],
            'nome' => (string) $linha['nome'],
            'status' => (string) $linha['status'],
            'area' => [
                'codigo' => (int) $linha['area_codigo'],
                'codigo_fragmentado' => 'AR' . $linha['area_numero'],
                'nome' => (string) $linha['area_nome'],
            ],
            'prioridade' => $linha['prioridade'] === null ? null : (int) $linha['prioridade'],
            'complexidade' => $linha['complexidade'] === null ? null : (int) $linha['complexidade'],
            'peso_ac' => $linha['peso_ac'] === null ? null : (int) $linha['peso_ac'],
            'agrupador' => $linha['ag_codigo'] === null ? null : [
                'codigo' => (int) $linha['ag_codigo'],
                'codigo_fragmentado' => (string) $linha['ag_fragmentado'],
                'nome' => (string) $linha['ag_nome'],
            ],
            'ac_vinculada' => $linha['av_codigo'] === null ? null : [
                'codigo' => (int) $linha['av_codigo'],
                'codigo_fragmentado' => (string) $linha['av_fragmentado'],
                'nome' => (string) $linha['av_nome'],
            ],
            'data_criacao' => (string) $linha['data_criacao'],
            'data_referencia' => $linha['data_referencia'] === null ? null : (string) $linha['data_referencia'],
            'ultima_movimentacao' => $agrupador ? null : $this->tempo->iso($linha['ultima_movimentacao']),
            'nota' => $agrupador || $linha['nota'] === null ? null : (float) $linha['nota'],
            'tags' => $tags,
            'origem_registro' => (string) $linha['origem_registro'],
            'criado_em' => $this->tempo->iso($linha['criado_em']),
            'atualizado_em' => $this->tempo->iso($linha['atualizado_em']),
        ];
    }

    /**
     * @param list<int> $ids
     * @return array<int, list<array{nome: string, cor: string|null}>>
     */
    private function tagsDe(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marcas = [];
        $parametros = [];
        foreach (array_values(array_unique($ids)) as $n => $id) {
            $marcas[] = ':i' . $n;
            $parametros['i' . $n] = $id;
        }
        $porItem = [];
        foreach ($this->daConta->consultar(
            'SELECT it.item_id, tg.nome, tg.cor FROM item_tag it JOIN tag tg ON tg.id = it.tag_id
              WHERE it.conta_id = :conta_id AND it.item_id IN (' . implode(', ', $marcas) . ') ORDER BY tg.nome',
            $parametros,
        ) as $linha) {
            $porItem[(int) $linha['item_id']][] = ['nome' => (string) $linha['nome'], 'cor' => $linha['cor']];
        }
        return $porItem;
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function evento(array $item): array
    {
        return ['conta_id' => $this->daConta->contaId(), 'tipo_entidade' => 'item'] + $item;
    }
}
