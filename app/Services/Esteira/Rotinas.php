<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;
use App\Suporte\Idioma\Formatador;
use App\Suporte\Idioma\Tradutor;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Orvalho · rotinas (regras 29 a 37).
 * - Um único agendamento aberto por vez (proxima_realizacao) e o "entra na fila em" guardado.
 * - Fechar: histórico, última realização (exceto abandonado), próxima pela frequência,
 *   volta a "não feito" e desmarca os passos.
 * - Escorregadias pendentes: sem próxima execução até o fechamento, com o sinal gentil.
 * - Fixas: a oferta "fechar como abandonado e seguir" na hora certa; nunca fecha sozinho.
 * Rotinas não têm tarefas nem "vi hoje" e não usam movimentação.
 */
final class Rotinas
{
    public const STATUS = ['ativa', 'pausada', 'encerrada'];
    public const FECHAMENTOS = ['feito', 'feito_parcialmente', 'abandonado'];
    public const DECISOES_RECALCULAR = ['recalcular', 'manter'];

    public const SELECT = "SELECT r.*, " . Codigos::SQL_ROTINA . " AS codigo_fragmentado,
            i.codigo_unico AS ac_codigo, i.nome AS ac_nome, " . Codigos::SQL_ITEM . " AS ac_fragmentado,
            a.codigo_unico AS area_codigo, a.numero AS area_numero, a.nome AS area_nome
        FROM rotina r JOIN item i ON i.id = r.item_id JOIN area a ON a.id = i.area_id";

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Codigos $codigos,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly Eventos $eventos,
        private readonly RelogioDaConta $tempo,
        private readonly Notas $notas,
        private readonly Itens $itens,
        private readonly Tradutor $tradutor,
        private readonly Formatador $formatador,
    ) {
    }

    /** @return array<string, mixed> */
    public function porCodigo(string $codigo): array
    {
        return $this->linha($this->codigos->resolver($codigo, ['rotina'])['id']);
    }

    /** @return array<string, mixed> */
    public function linha(int $id): array
    {
        return $this->daConta->consultar(self::SELECT . ' WHERE r.conta_id = :conta_id AND r.id = :id', ['id' => $id])[0]
            ?? throw new ErroDominio('nao_encontrado', 404);
    }

    /**
     * listar_rotinas (lista do Orvalho): filtros status, ac, area, na_fila.
     * @param array<string, mixed> $filtros
     * @return array{rotinas: list<array<string, mixed>>, total: int}
     */
    public function listar(array $filtros, int $pagina, int $porPagina): array
    {
        $onde = ['r.conta_id = :conta_id'];
        $parametros = [];
        if (isset($filtros['status'])) {
            $onde[] = 'r.status = :status';
            $parametros['status'] = Validar::opcao($filtros['status'], 'status', self::STATUS);
        }
        if (isset($filtros['ac'])) {
            $onde[] = 'r.item_id = :ac';
            $parametros['ac'] = (int) $this->itens->porCodigo((string) $filtros['ac'])['linha']['id'];
        }
        if (isset($filtros['area'])) {
            $onde[] = 'a.codigo_unico = :area';
            $parametros['area'] = (int) $this->codigoDaArea((string) $filtros['area']);
        }
        if (isset($filtros['na_fila']) && Validar::booleano($filtros['na_fila'], 'na_fila')) {
            $onde[] = "r.status = 'ativa' AND r.status_agendamento = 'nao_feito' AND r.entra_na_fila_em <= :agora";
            $parametros['agora'] = Datas::paraBanco($this->tempo->agora());
        }
        $sqlOnde = ' WHERE ' . implode(' AND ', $onde);
        $total = (int) $this->daConta->consultar(
            'SELECT COUNT(*) AS n FROM rotina r JOIN item i ON i.id = r.item_id JOIN area a ON a.id = i.area_id' . $sqlOnde,
            $parametros,
        )[0]['n'];
        $linhas = $this->daConta->consultar(
            self::SELECT . $sqlOnde . ' ORDER BY a.numero, i.numero, r.numero LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina),
            $parametros,
        );
        return ['rotinas' => array_map($this->apresentar(...), $linhas), 'total' => $total];
    }

    /**
     * criar_rotina: ac, nome, frequencia_tipo, frequencia_parametro, frequencia_antecedencia_dias
     * (só nos tipos "antes do dia X"; padrão 7), prioridade, complexidade,
     * proxima_realizacao (opcional: o primeiro agendamento informado), passos (textos).
     * @param array<string, mixed> $dados
     * @return array{rotina: array<string, mixed>, auditoria_id: int, avisos: list<array<string, mixed>>}
     */
    public function criar(array $dados): array
    {
        Validar::soCampos($dados, ['ac', 'nome', 'frequencia_tipo', 'frequencia_parametro', 'frequencia_antecedencia_dias', 'prioridade', 'complexidade', 'proxima_realizacao', 'passos', 'numero']);
        if (!isset($dados['ac']) || $dados['ac'] === '') {
            throw new ErroDominio('rotina_sem_ac', 422, [], ['campo' => 'ac']);
        }
        $ac = $this->itens->porCodigo((string) $dados['ac'])['linha'];
        if ($ac['tipo'] !== 'ac') {
            throw new ErroDominio('rotina_sem_ac', 422, [], ['campo' => 'ac']);
        }
        $nome = Validar::texto($dados['nome'] ?? null, 'nome', 200);
        [$tipo, $parametro] = Frequencias::validar($dados['frequencia_tipo'] ?? null, $dados['frequencia_parametro'] ?? null);
        $antecedencia = Frequencias::validarAntecedencia($tipo, $dados['frequencia_antecedencia_dias'] ?? null);
        $valores = [];
        $faltando = [];
        foreach (['prioridade', 'complexidade'] as $campo) {
            if (isset($dados[$campo])) {
                $valores[$campo] = Validar::faixa($dados[$campo], $campo, 1, 5);
            } else {
                $valores[$campo] = 1;
                $faltando[] = $campo;
            }
        }
        $passos = [];
        if (isset($dados['passos'])) {
            if (!is_array($dados['passos'])) {
                throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'passos']);
            }
            foreach ($dados['passos'] as $texto) {
                $passos[] = Validar::texto($texto, 'passos', 300, 'texto_obrigatorio');
            }
        }
        $agora = $this->local($this->tempo->agora());
        $proxima = isset($dados['proxima_realizacao'])
            ? $this->momento($dados['proxima_realizacao'], 'proxima_realizacao')
            : Frequencias::primeira($tipo, $parametro, $agora);
        $numeroDado = null;
        if (isset($dados['numero'])) {
            if ($this->autoria->origem() !== 'importacao') {
                throw new ErroDominio('campo_desconhecido', 422, ['campo' => 'numero'], ['campos' => ['numero']]);
            }
            $numeroDado = Validar::faixa($dados['numero'], 'numero', 1, 1000000000);
        }

        [$id, $auditoriaId] = $this->transacao->executar(function () use ($ac, $nome, $tipo, $parametro, $antecedencia, $valores, $passos, $proxima, $numeroDado): array {
            $codigo = $this->codigos->novoCodigoUnico();
            $autoria = $this->autoria->nova();
            $id = $this->daConta->inserir('rotina', [
                'codigo_unico' => $codigo,
                'item_id' => $ac['id'],
                'numero' => $this->codigos->proximoNumero('item', (int) $ac['id'], 'rotina', $numeroDado),
                'nome' => $nome,
                'status' => 'ativa',
                'status_agendamento' => 'nao_feito',
                'frequencia_tipo' => $tipo,
                'frequencia_parametro' => $parametro,
                'frequencia_antecedencia_dias' => $antecedencia,
                'cadastro_em' => $autoria['criado_em'],
                'proxima_realizacao' => Datas::paraBanco($proxima),
                'entra_na_fila_em' => Datas::paraBanco(Frequencias::entraNaFila($tipo, $proxima, $antecedencia)),
            ] + $valores + $autoria);
            $this->codigos->registrarCodigoUnico($codigo, 'rotina', $id);
            foreach ($passos as $ordem => $texto) {
                $this->inserirPasso($id, $texto, $ordem + 1);
            }
            $this->notas->recalcularRotina($id);
            return [$id, $this->auditoria->registrar('rotina', $id, 'criar', null, $this->apresentar($this->linha($id)))];
        });
        $rotina = $this->apresentar($this->linha($id));
        $this->eventos->emitir('rotina.criada', $this->evento($rotina));
        return ['rotina' => $rotina, 'auditoria_id' => $auditoriaId, 'avisos' => $faltando === [] ? [] : [['codigo' => 'padrao_aplicado', 'campos' => $faltando]]];
    }

    /**
     * editar_rotina: nome, prioridade, complexidade, frequência e o agendamento aberto.
     * Mudar a frequência mantém o agendamento aberto e recalcula o "entra na fila em".
     * @param array<string, mixed> $dados
     * @return array{rotina: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function editar(string $codigo, array $dados): array
    {
        Validar::soCampos($dados, ['nome', 'prioridade', 'complexidade', 'frequencia_tipo', 'frequencia_parametro', 'frequencia_antecedencia_dias', 'proxima_realizacao']);
        $linha = $this->porCodigo($codigo);
        $mudancas = [];
        if (array_key_exists('nome', $dados)) {
            $mudancas['nome'] = Validar::texto($dados['nome'], 'nome', 200);
        }
        foreach (['prioridade', 'complexidade'] as $campo) {
            if (array_key_exists($campo, $dados)) {
                $mudancas[$campo] = Validar::faixa($dados[$campo], $campo, 1, 5);
            }
        }
        $tipo = (string) $linha['frequencia_tipo'];
        $antecedencia = self::antecedencia($linha);
        if (array_key_exists('frequencia_tipo', $dados) || array_key_exists('frequencia_parametro', $dados)) {
            [$tipo, $parametro] = Frequencias::validar($dados['frequencia_tipo'] ?? $tipo, $dados['frequencia_parametro'] ?? null);
            $mudancas['frequencia_tipo'] = $tipo;
            $mudancas['frequencia_parametro'] = $parametro;
        }
        if (array_key_exists('frequencia_antecedencia_dias', $dados)) {
            $antecedencia = Frequencias::validarAntecedencia($tipo, $dados['frequencia_antecedencia_dias']);
            $mudancas['frequencia_antecedencia_dias'] = $antecedencia;
        } elseif (isset($mudancas['frequencia_tipo'])) {
            // Sem antecedência nova: a atual fica, se couber no tipo novo; senão, vale o padrão dele.
            $cabe = $antecedencia !== null && $antecedencia <= (Frequencias::ANTECEDENCIA_MAXIMA[$tipo] ?? 0);
            $antecedencia = Frequencias::validarAntecedencia($tipo, $cabe ? $antecedencia : null);
            $mudancas['frequencia_antecedencia_dias'] = $antecedencia;
        }
        $proxima = $this->local(Datas::doBanco((string) $linha['proxima_realizacao']));
        if (array_key_exists('proxima_realizacao', $dados)) {
            $proxima = $this->momento($dados['proxima_realizacao'], 'proxima_realizacao');
            $mudancas['proxima_realizacao'] = Datas::paraBanco($proxima);
        }
        if (array_key_exists('frequencia_antecedencia_dias', $mudancas) || isset($mudancas['proxima_realizacao'])) {
            $mudancas['entra_na_fila_em'] = Datas::paraBanco(Frequencias::entraNaFila($tipo, $proxima, $antecedencia));
        }
        $mudancas = array_filter($mudancas, static fn ($v, $k) => (string) $v !== (string) $linha[$k], ARRAY_FILTER_USE_BOTH);
        if ($mudancas === []) {
            return ['rotina' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $auditoriaId = $this->gravar($linha, $mudancas, 'editar');
        $rotina = $this->apresentar($this->linha((int) $linha['id']));
        if (isset($mudancas['nome'])) {
            $this->eventos->emitir('rotina.renomeada', $this->evento($rotina));
        }
        return ['rotina' => $rotina, 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /**
     * fechar_agendamento (regra 34): status, passos feitos (ids; sem a lista, valem os marcados)
     * e observação. Também pelo código único, para o planejamento do Pomodoro.
     * @param array<string, mixed> $dados
     * @return array<string, mixed> rotina, fechamento, proxima_realizacao, auditoria_id, avisos
     */
    public function fechar(string $codigo, array $dados): array
    {
        Validar::soCampos($dados, ['status', 'passos', 'observacao']);
        $status = Validar::opcao($dados['status'] ?? null, 'status', self::FECHAMENTOS);
        $observacao = isset($dados['observacao']) && trim((string) $dados['observacao']) !== ''
            ? Validar::textoLivre($dados['observacao'], 'observacao', 5000)
            : null;
        $linha = $this->porCodigo($codigo);
        if ($linha['status'] !== 'ativa') {
            throw new ErroDominio('rotina_nao_ativa', 422, [], ['status' => $linha['status']]);
        }
        $passos = $this->daConta->buscar('rotina_passo', ['rotina_id' => $linha['id'], 'arquivado' => 0], 'ordem, id');
        if (array_key_exists('passos', $dados)) {
            if (!is_array($dados['passos'])) {
                throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'passos']);
            }
            $feitos = array_map('intval', $dados['passos']);
            $existentes = array_map(static fn (array $p) => (int) $p['id'], $passos);
            if (array_diff($feitos, $existentes) !== []) {
                throw new ErroDominio('passo_nao_encontrado', 404, [], ['campo' => 'passos']);
            }
        } else {
            $feitos = array_map(static fn (array $p) => (int) $p['id'], array_filter($passos, static fn (array $p) => (int) $p['feito_neste_agendamento'] === 1));
        }
        return $this->fecharAgendamento($linha, $status, $feitos, $observacao, false);
    }

    /**
     * aceitar_oferta_abandono (regra 35a): só nas fixas e só quando a oferta está de pé.
     * @return array<string, mixed>
     */
    public function aceitarOferta(string $codigo): array
    {
        $linha = $this->porCodigo($codigo);
        if ($this->oferta($linha) === null) {
            throw new ErroDominio('sem_oferta_de_abandono', 409);
        }
        return $this->fecharAgendamento($linha, 'abandonado', [], null, true);
    }

    /**
     * @param array<string, mixed> $linha
     * @param list<int> $feitos ids dos passos feitos
     * @return array<string, mixed>
     */
    private function fecharAgendamento(array $linha, string $status, array $feitos, ?string $observacao, bool $daOferta): array
    {
        $antes = $this->apresentar($linha);
        $agoraUtc = $this->tempo->agora();
        $agendamento = Datas::doBanco($linha['proxima_realizacao'] === null ? null : (string) $linha['proxima_realizacao']);
        $proxima = Frequencias::proxima(
            (string) $linha['frequencia_tipo'],
            $linha['frequencia_parametro'] === null ? null : (string) $linha['frequencia_parametro'],
            $agendamento === null ? null : $this->local($agendamento),
            $this->local($agoraUtc),
        );
        $passosFeitos = [];
        foreach ($this->daConta->buscar('rotina_passo', ['rotina_id' => $linha['id']], 'ordem, id') as $passo) {
            if (in_array((int) $passo['id'], $feitos, true)) {
                $passosFeitos[] = ['numero' => (int) $passo['numero'], 'texto' => (string) $passo['texto']];
            }
        }

        [$fechamentoId, $auditoriaId] = $this->transacao->executar(function () use ($linha, $status, $observacao, $daOferta, $agoraUtc, $proxima, $passosFeitos, $antes): array {
            $agora = Datas::paraBanco($agoraUtc);
            $fechamentoId = $this->daConta->inserir('rotina_fechamento', [
                'rotina_id' => $linha['id'],
                'fechado_em' => $agora,
                'agendamento' => $linha['proxima_realizacao'],
                'status' => $status,
                'passos_feitos' => json_encode($passosFeitos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'observacao' => $observacao,
                'oferta_aceita' => $daOferta ? 1 : 0,
                'origem_registro' => $this->autoria->origem(),
                'criado_por' => $this->autoria->autor(),
            ]);
            $mudancas = [
                'status_agendamento' => 'nao_feito',
                'proxima_realizacao' => Datas::paraBanco($proxima),
                'entra_na_fila_em' => Datas::paraBanco(Frequencias::entraNaFila((string) $linha['frequencia_tipo'], $proxima, self::antecedencia($linha))),
            ];
            if ($status !== 'abandonado') {
                $mudancas['ultima_realizacao'] = $agora;
            }
            $this->daConta->atualizar('rotina', ['id' => $linha['id']], $mudancas + $this->autoria->alteracao());
            $this->daConta->executar(
                'UPDATE rotina_passo SET feito_neste_agendamento = 0 WHERE conta_id = :conta_id AND rotina_id = :rotina',
                ['rotina' => $linha['id']],
            );
            $this->notas->recalcularRotina((int) $linha['id']);
            $depois = $this->apresentar($this->linha((int) $linha['id'])) + [
                'fechamento' => ['status' => $status, 'agendamento' => $this->tempo->iso($linha['proxima_realizacao']), 'oferta_aceita' => $daOferta],
            ];
            return [$fechamentoId, $this->auditoria->registrar('rotina', (int) $linha['id'], $daOferta ? 'aceitar_oferta_abandono' : 'fechar_agendamento', $antes, $depois)];
        });
        $rotina = $this->apresentar($this->linha((int) $linha['id']));
        $this->eventos->emitir('rotina.fechada', $this->evento($rotina) + ['status_fechamento' => $status, 'oferta_aceita' => $daOferta]);
        return [
            'rotina' => $rotina,
            'fechamento' => $this->apresentarFechamento($this->daConta->obter('rotina_fechamento', ['id' => $fechamentoId])),
            'proxima_realizacao' => $rotina['proxima_realizacao'],
            'auditoria_id' => $auditoriaId,
            'avisos' => [],
        ];
    }

    /**
     * mudar_status_rotina (regra 36): pausar, retomar, encerrar. Ao retomar com a próxima
     * realização no passado, exige decisao_recalcular (recalcular a partir de agora ou manter).
     * @return array<string, mixed>
     */
    public function mudarStatus(string $codigo, mixed $status, mixed $decisao = null): array
    {
        $status = Validar::opcao($status, 'status', self::STATUS);
        $linha = $this->porCodigo($codigo);
        if ($linha['status'] === $status) {
            return ['rotina' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $mudancas = ['status' => $status];
        $proxima = Datas::doBanco($linha['proxima_realizacao'] === null ? null : (string) $linha['proxima_realizacao']);
        if ($status === 'ativa' && $proxima !== null && $proxima < $this->tempo->agora()) {
            if ($decisao === null || $decisao === '') {
                throw new ErroDominio('decisao_recalcular', 409, ['data' => $this->dataCurta($proxima)], [
                    'opcoes' => self::DECISOES_RECALCULAR,
                    'proxima_realizacao' => $this->tempo->iso((string) $linha['proxima_realizacao']),
                ]);
            }
            if (Validar::opcao($decisao, 'decisao_recalcular', self::DECISOES_RECALCULAR) === 'recalcular') {
                $nova = Frequencias::primeira(
                    (string) $linha['frequencia_tipo'],
                    $linha['frequencia_parametro'] === null ? null : (string) $linha['frequencia_parametro'],
                    $this->local($this->tempo->agora()),
                );
                $mudancas['proxima_realizacao'] = Datas::paraBanco($nova);
                $mudancas['entra_na_fila_em'] = Datas::paraBanco(Frequencias::entraNaFila((string) $linha['frequencia_tipo'], $nova, self::antecedencia($linha)));
            }
        }
        $auditoriaId = $this->gravar($linha, $mudancas, 'mudar_status');
        $rotina = $this->apresentar($this->linha((int) $linha['id']));
        $this->eventos->emitir(match ($status) {
            'ativa' => 'rotina.ativada',
            'pausada' => 'rotina.pausada',
            'encerrada' => 'rotina.encerrada',
        }, $this->evento($rotina) + ['status_anterior' => $linha['status']]);
        return ['rotina' => $rotina, 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /** Histórico de agendamentos fechados. @return array{fechamentos: list<array<string, mixed>>, total: int} */
    public function fechamentos(string $codigo, int $pagina, int $porPagina): array
    {
        $linha = $this->porCodigo($codigo);
        $total = $this->daConta->contar('rotina_fechamento', ['rotina_id' => $linha['id']]);
        $linhas = $this->daConta->consultar(
            'SELECT * FROM rotina_fechamento WHERE conta_id = :conta_id AND rotina_id = :rotina
              ORDER BY fechado_em DESC, id DESC LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina),
            ['rotina' => $linha['id']],
        );
        return ['fechamentos' => array_map($this->apresentarFechamento(...), $linhas), 'total' => $total];
    }

    // ---------------------------------------------------------------- checklist (regra 37)

    /** @return array<string, mixed> */
    public function criarPasso(string $codigo, mixed $texto): array
    {
        $linha = $this->porCodigo($codigo);
        $texto = Validar::texto($texto, 'texto', 300, 'texto_obrigatorio');
        $antes = $this->apresentar($linha);
        return $this->transacao->executar(function () use ($linha, $texto, $antes): array {
            $ordem = (int) $this->daConta->consultar(
                'SELECT COALESCE(MAX(ordem), 0) + 1 AS o FROM rotina_passo WHERE conta_id = :conta_id AND rotina_id = :rotina',
                ['rotina' => $linha['id']],
            )[0]['o'];
            $id = $this->inserirPasso((int) $linha['id'], $texto, $ordem);
            return $this->resultadoDoPasso($linha, $id, 'criar_passo', $antes);
        });
    }

    /** @return array<string, mixed> */
    public function editarPasso(string $codigo, int $passoId, mixed $texto): array
    {
        $texto = Validar::texto($texto, 'texto', 300, 'texto_obrigatorio');
        return $this->alterarPasso($this->porCodigo($codigo), $passoId, ['texto' => $texto], 'editar_passo');
    }

    /** Marca o passo como feito neste agendamento. @return array<string, mixed> */
    public function marcarPasso(string $codigo, int $passoId, mixed $feito): array
    {
        $feito = Validar::booleano($feito, 'feito');
        return $this->alterarPasso($this->porCodigo($codigo), $passoId, ['feito_neste_agendamento' => $feito ? 1 : 0], 'marcar_passo');
    }

    /** @return array<string, mixed> */
    public function arquivarPasso(string $codigo, int $passoId): array
    {
        return $this->alterarPasso($this->porCodigo($codigo), $passoId, ['arquivado' => 1], 'arquivar_passo');
    }

    /** @return array<string, mixed> */
    public function reordenarPassos(string $codigo, mixed $ids): array
    {
        $linha = $this->porCodigo($codigo);
        $atuais = array_map(static fn (array $p) => (int) $p['id'], $this->daConta->buscar('rotina_passo', ['rotina_id' => $linha['id'], 'arquivado' => 0], 'ordem, id'));
        $novos = is_array($ids) ? array_map(static fn ($id) => filter_var($id, FILTER_VALIDATE_INT), array_values($ids)) : [];
        $a = $novos;
        $b = $atuais;
        sort($a);
        sort($b);
        if ($a !== $b) {
            throw new ErroDominio('ordem_dos_passos_incompleta', 422, [], ['campo' => 'passos', 'esperados' => count($atuais)]);
        }
        if ($novos === $atuais) {
            return ['rotina' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $antes = $this->apresentar($linha);
        return $this->transacao->executar(function () use ($linha, $novos, $antes): array {
            foreach ($novos as $posicao => $id) {
                $this->daConta->atualizar('rotina_passo', ['id' => $id, 'rotina_id' => $linha['id']], ['ordem' => $posicao + 1]);
            }
            return $this->resultadoDoPasso($linha, null, 'reordenar_passos', $antes);
        });
    }

    /**
     * @param array<string, mixed> $linha
     * @param array<string, scalar|null> $mudancas
     * @return array<string, mixed>
     */
    private function alterarPasso(array $linha, int $passoId, array $mudancas, string $acao): array
    {
        $passo = $this->daConta->obter('rotina_passo', ['id' => $passoId, 'rotina_id' => $linha['id']]);
        if ((int) $passo['arquivado'] === 1 && $acao !== 'arquivar_passo') {
            throw new ErroDominio('passo_arquivado', 422);
        }
        $mudancas = array_filter($mudancas, static fn ($v, $k) => (string) $v !== (string) $passo[$k], ARRAY_FILTER_USE_BOTH);
        if ($mudancas === []) {
            return ['rotina' => $this->apresentar($linha), 'passo' => $this->apresentarPasso($passo, (string) $linha['codigo_fragmentado']), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $antes = $this->apresentar($linha);
        return $this->transacao->executar(function () use ($linha, $passoId, $mudancas, $acao, $antes): array {
            $this->daConta->atualizar('rotina_passo', ['id' => $passoId], $mudancas);
            return $this->resultadoDoPasso($linha, $passoId, $acao, $antes);
        });
    }

    /**
     * @param array<string, mixed> $linha
     * @param array<string, mixed> $antes
     * @return array<string, mixed>
     */
    private function resultadoDoPasso(array $linha, ?int $passoId, string $acao, array $antes): array
    {
        $this->daConta->atualizar('rotina', ['id' => $linha['id']], $this->autoria->alteracao());
        $rotina = $this->apresentar($this->linha((int) $linha['id']));
        $resultado = [
            'rotina' => $rotina,
            'auditoria_id' => $this->auditoria->registrar('rotina', (int) $linha['id'], $acao, $antes, $rotina),
            'avisos' => [],
        ];
        if ($passoId !== null) {
            $resultado['passo'] = $this->apresentarPasso($this->daConta->obter('rotina_passo', ['id' => $passoId]), (string) $linha['codigo_fragmentado']);
        }
        return $resultado;
    }

    private function inserirPasso(int $rotinaId, string $texto, int $ordem): int
    {
        return $this->daConta->inserir('rotina_passo', [
            'rotina_id' => $rotinaId,
            'numero' => $this->codigos->proximoNumero('rotina', $rotinaId, 'passo'),
            'texto' => $texto,
            'ordem' => $ordem,
            'feito_neste_agendamento' => 0,
            'arquivado' => 0,
        ]);
    }

    // ---------------------------------------------------------------- gravação e apresentação

    /**
     * @param array<string, mixed> $linha
     * @param array<string, scalar|null> $mudancas
     */
    private function gravar(array $linha, array $mudancas, string $acao): int
    {
        $antes = $this->apresentar($linha);
        return $this->transacao->executar(function () use ($linha, $mudancas, $acao, $antes): int {
            $this->daConta->atualizar('rotina', ['id' => $linha['id']], $mudancas + $this->autoria->alteracao());
            $this->notas->recalcularRotina((int) $linha['id']);
            return $this->auditoria->registrar('rotina', (int) $linha['id'], $acao, $antes, $this->apresentar($this->linha((int) $linha['id'])));
        });
    }

    /** "Na fila" (regra 33). @param array<string, mixed> $linha */
    public function naFila(array $linha): bool
    {
        $entra = Datas::doBanco($linha['entra_na_fila_em'] === null ? null : (string) $linha['entra_na_fila_em']);
        return $linha['status'] === 'ativa' && $linha['status_agendamento'] === 'nao_feito'
            && $entra !== null && $entra <= $this->tempo->agora();
    }

    /**
     * A oferta das fixas (regra 35a), ou null.
     * @param array<string, mixed> $linha
     * @return array{codigo: string, mensagem: string, agendamento: string|null}|null
     */
    public function oferta(array $linha): ?array
    {
        if (!$this->naFila($linha) || Frequencias::escorregadia((string) $linha['frequencia_tipo'])) {
            return null;
        }
        $agendamento = Datas::doBanco((string) $linha['proxima_realizacao']);
        $em = Frequencias::ofertaEm((string) $linha['frequencia_tipo'], (string) $linha['frequencia_parametro'], $this->local($agendamento), self::antecedencia($linha));
        if ($em === null || $em > $this->local($this->tempo->agora())) {
            return null;
        }
        return [
            'codigo' => 'oferta_abandono',
            'mensagem' => $this->tradutor->t('aviso.oferta_abandono', ['data' => $this->dataCurta($agendamento)]),
            'agendamento' => $this->tempo->iso((string) $linha['proxima_realizacao']),
        ];
    }

    /**
     * O sinal gentil das escorregadias que esperam desde um dia anterior (regra 35).
     * @param array<string, mixed> $linha
     * @return array{codigo: string, mensagem: string, desde: string}|null
     */
    public function sinal(array $linha): ?array
    {
        if (!$this->naFila($linha) || !Frequencias::escorregadia((string) $linha['frequencia_tipo'])) {
            return null;
        }
        $entra = Datas::doBanco((string) $linha['entra_na_fila_em']);
        if ($this->tempo->dataLocal($entra) >= $this->tempo->hoje()) {
            return null;
        }
        return [
            'codigo' => 'na_fila_desde',
            'mensagem' => $this->tradutor->t('aviso.na_fila_desde', ['data' => $this->dataCurta($entra)]),
            'desde' => $this->tempo->dataLocal($entra),
        ];
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    public function apresentar(array $linha): array
    {
        $fragmentado = (string) $linha['codigo_fragmentado'];
        $passos = array_map(
            fn (array $p) => $this->apresentarPasso($p, $fragmentado),
            $this->daConta->buscar('rotina_passo', ['rotina_id' => $linha['id'], 'arquivado' => 0], 'ordem, id'),
        );
        return [
            'codigo' => (int) $linha['codigo_unico'],
            'codigo_fragmentado' => $fragmentado,
            'nome' => (string) $linha['nome'],
            'status' => (string) $linha['status'],
            'status_agendamento' => (string) $linha['status_agendamento'],
            'ac' => ['codigo' => (int) $linha['ac_codigo'], 'codigo_fragmentado' => (string) $linha['ac_fragmentado'], 'nome' => (string) $linha['ac_nome']],
            'area' => ['codigo' => (int) $linha['area_codigo'], 'codigo_fragmentado' => 'AR' . $linha['area_numero'], 'nome' => (string) $linha['area_nome']],
            'frequencia' => [
                'tipo' => (string) $linha['frequencia_tipo'],
                'parametro' => $linha['frequencia_parametro'] === null ? null : (string) $linha['frequencia_parametro'],
                'antecedencia_dias' => self::antecedencia($linha),
                'escorregadia' => Frequencias::escorregadia((string) $linha['frequencia_tipo']),
                'descricao' => $this->descreverFrequencia((string) $linha['frequencia_tipo'], $linha['frequencia_parametro'] === null ? null : (string) $linha['frequencia_parametro'], self::antecedencia($linha)),
            ],
            'prioridade' => (int) $linha['prioridade'],
            'complexidade' => (int) $linha['complexidade'],
            'nota' => $linha['nota'] === null ? null : (float) $linha['nota'],
            'cadastro_em' => $this->tempo->iso((string) $linha['cadastro_em']),
            'ultima_realizacao' => $this->tempo->iso($linha['ultima_realizacao'] === null ? null : (string) $linha['ultima_realizacao']),
            'proxima_realizacao' => $this->tempo->iso($linha['proxima_realizacao'] === null ? null : (string) $linha['proxima_realizacao']),
            'entra_na_fila_em' => $this->tempo->iso($linha['entra_na_fila_em'] === null ? null : (string) $linha['entra_na_fila_em']),
            'na_fila' => $this->naFila($linha),
            'sinal' => $this->sinal($linha),
            'oferta' => $this->oferta($linha),
            'passos' => $passos,
            'andamento_passos' => [
                'feitos' => count(array_filter($passos, static fn (array $p) => $p['feito'])),
                'total' => count($passos),
            ],
            'origem_registro' => (string) $linha['origem_registro'],
        ];
    }

    /** @param array<string, mixed> $passo @return array<string, mixed> */
    private function apresentarPasso(array $passo, string $codigoRotina): array
    {
        return [
            'id' => (int) $passo['id'],
            'numero' => (int) $passo['numero'],
            'codigo_fragmentado' => $codigoRotina . '-P' . $passo['numero'],
            'texto' => (string) $passo['texto'],
            'ordem' => (int) $passo['ordem'],
            'feito' => (bool) $passo['feito_neste_agendamento'],
            'arquivado' => (bool) $passo['arquivado'],
        ];
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function apresentarFechamento(array $linha): array
    {
        return [
            'id' => (int) $linha['id'],
            'fechado_em' => $this->tempo->iso((string) $linha['fechado_em']),
            'agendamento' => $this->tempo->iso($linha['agendamento'] === null ? null : (string) $linha['agendamento']),
            'status' => (string) $linha['status'],
            'passos_feitos' => json_decode((string) ($linha['passos_feitos'] ?? '[]'), true),
            'observacao' => $linha['observacao'] === null ? null : (string) $linha['observacao'],
            'oferta_aceita' => (bool) $linha['oferta_aceita'],
            'origem_registro' => (string) $linha['origem_registro'],
        ];
    }

    /** A frequência em palavras, na língua da pessoa. */
    private function descreverFrequencia(string $tipo, ?string $parametro, ?int $antecedencia): string
    {
        $dia = $parametro !== null && isset(Frequencias::DIAS_SEMANA[$parametro]) ? $this->tradutor->t('esteira.dia_semana.' . $parametro) : (string) $parametro;
        $descricao = $this->tradutor->t('esteira.frequencia.' . $tipo, ['horas' => (int) $parametro, 'hora' => (string) $parametro, 'dia' => $dia]);
        return $antecedencia === null ? $descricao : $this->tradutor->t('esteira.antecedencia', ['frequencia' => $descricao, 'dias' => $antecedencia]);
    }

    /** @param array<string, mixed> $linha */
    private static function antecedencia(array $linha): ?int
    {
        return $linha['frequencia_antecedencia_dias'] === null ? null : (int) $linha['frequencia_antecedencia_dias'];
    }

    /** Um momento em UTC no fuso da pessoa. */
    private function local(DateTimeImmutable $momento): DateTimeImmutable
    {
        return $momento->setTimezone($this->tempo->fuso());
    }

    /** A data do momento no formato curto da língua da pessoa (dia certo no fuso dela). */
    private function dataCurta(DateTimeImmutable $momento): string
    {
        $meioDia = new DateTimeImmutable($this->tempo->dataLocal($momento) . ' 12:00:00', $this->tempo->fuso());
        return $this->formatador->data($meioDia, 'curta');
    }

    /** Data (AAAA-MM-DD, 00:00 local) ou data e hora (ISO 8601; sem fuso, o da pessoa). */
    private function momento(mixed $valor, string $campo): DateTimeImmutable
    {
        if (is_string($valor)) {
            $valor = trim($valor);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
                return new DateTimeImmutable(Validar::data($valor, $campo) . ' 00:00:00', $this->tempo->fuso());
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:?\d{2})?$/', $valor)) {
                try {
                    $momento = new DateTimeImmutable($valor, $this->tempo->fuso());
                    return $momento->setTimezone($this->tempo->fuso());
                } catch (\Exception) {
                    // cai no erro abaixo
                }
            }
        }
        throw new ErroDominio('data_nao_reconhecida', 422, [], ['campo' => $campo, 'formato' => 'AAAA-MM-DD ou AAAA-MM-DDTHH:MM']);
    }

    private function codigoDaArea(string $codigo): int
    {
        $achado = $this->codigos->resolver($codigo, ['area']);
        return (int) $this->daConta->obter('area', ['id' => $achado['id']])['codigo_unico'];
    }

    /** @param array<string, mixed> $rotina @return array<string, mixed> */
    private function evento(array $rotina): array
    {
        return ['conta_id' => $this->daConta->contaId(), 'tipo_entidade' => 'rotina'] + $rotina;
    }
}
