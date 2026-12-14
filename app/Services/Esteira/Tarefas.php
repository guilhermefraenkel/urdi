<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;

/**
 * Tarefas e passos (regras 9 a 13).
 * - Toda tarefa tem item dono: AC ou projeto, nunca agrupador.
 * - Qualquer mudança na tarefa (inclusive nos passos) grava atualizada_em e movimenta o item.
 * - A tarefa nasce sem energia; energia e prazo não entram na nota.
 */
final class Tarefas
{
    public const STATUS = ['a_fazer', 'em_andamento', 'feita', 'cancelada'];
    public const ENERGIAS = ['baixa', 'media', 'alta'];

    public const SELECT = "SELECT t.*, " . Codigos::SQL_TAREFA . " AS codigo_fragmentado,
            i.codigo_unico AS item_codigo, i.nome AS item_nome, i.tipo AS item_tipo, i.status AS item_status,
            " . Codigos::SQL_ITEM . " AS item_fragmentado,
            (SELECT COUNT(*) FROM tarefa_passo p WHERE p.tarefa_id = t.id AND p.arquivado = 0) AS passos_total,
            (SELECT COUNT(*) FROM tarefa_passo p WHERE p.tarefa_id = t.id AND p.arquivado = 0 AND p.feito = 1) AS passos_feitos
        FROM tarefa t JOIN item i ON i.id = t.item_id JOIN area a ON a.id = i.area_id";

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Codigos $codigos,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly Eventos $eventos,
        private readonly RelogioDaConta $tempo,
        private readonly Movimentacao $movimentacao,
        private readonly Itens $itens,
    ) {
    }

    /** @return array<string, mixed> a linha da tarefa (com os campos do SELECT) */
    public function porCodigo(string $codigo): array
    {
        return $this->linha($this->codigos->resolver($codigo, ['tarefa'])['id']);
    }

    /** @return array<string, mixed> */
    public function linha(int $id): array
    {
        return $this->daConta->consultar(self::SELECT . ' WHERE t.conta_id = :conta_id AND t.id = :id', ['id' => $id])[0]
            ?? throw new ErroDominio('nao_encontrado', 404);
    }

    /** As tarefas de um item, na ordem dos números. @return list<array<string, mixed>> */
    public function doItem(int $itemId): array
    {
        return array_map(
            $this->apresentar(...),
            $this->daConta->consultar(self::SELECT . ' WHERE t.conta_id = :conta_id AND t.item_id = :item ORDER BY t.numero', ['item' => $itemId]),
        );
    }

    /**
     * criar_tarefa: item (código), texto; prazo, energia e status opcionais.
     * @param array<string, mixed> $dados
     * @return array{tarefa: array<string, mixed>, auditoria_id: int, avisos: list<array<string, mixed>>}
     */
    public function criar(array $dados): array
    {
        Validar::soCampos($dados, ['item', 'texto', 'prazo', 'energia', 'status', 'numero']);
        if (!isset($dados['item']) || $dados['item'] === '') {
            throw new ErroDominio('tarefa_sem_item_dono', 422, [], ['campo' => 'item']);
        }
        $item = $this->itemDono((string) $dados['item']);
        $texto = Validar::texto($dados['texto'] ?? null, 'texto', 500, 'texto_obrigatorio');
        $valores = $this->valores($dados);
        $status = isset($dados['status']) ? Validar::opcao($dados['status'], 'status', self::STATUS) : 'a_fazer';
        $numeroDado = null;
        if (isset($dados['numero'])) {
            if ($this->autoria->origem() !== 'importacao') {
                throw new ErroDominio('campo_desconhecido', 422, ['campo' => 'numero'], ['campos' => ['numero']]);
            }
            $numeroDado = Validar::faixa($dados['numero'], 'numero', 1, 1000000000);
        }

        [$id, $auditoriaId] = $this->transacao->executar(function () use ($item, $texto, $valores, $status, $numeroDado): array {
            $agora = $this->autoria->agora();
            $codigo = $this->codigos->novoCodigoUnico();
            $id = $this->daConta->inserir('tarefa', [
                'codigo_unico' => $codigo,
                'item_id' => $item['id'],
                'numero' => $this->codigos->proximoNumero('item', (int) $item['id'], 'tarefa', $numeroDado),
                'texto' => $texto,
                'status' => $status,
                'criada_em' => $agora,
                'atualizada_em' => $agora,
                'concluida_em' => $status === 'feita' ? $agora : null,
                'origem_registro' => $this->autoria->origem(),
                'criado_por' => $this->autoria->autor(),
                'alterado_por' => $this->autoria->autor(),
            ] + $valores);
            $this->codigos->registrarCodigoUnico($codigo, 'tarefa', $id);
            $this->movimentacao->recalcular((int) $item['id']);
            return [$id, $this->auditoria->registrar('tarefa', $id, 'criar', null, $this->apresentar($this->linha($id)))];
        });
        $tarefa = $this->apresentar($this->linha($id));
        $this->eventos->emitir('tarefa.criada', $this->evento($tarefa));
        return ['tarefa' => $tarefa, 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /**
     * editar_tarefa: texto, prazo, energia (null limpa prazo e energia).
     * @param array<string, mixed> $dados
     * @return array{tarefa: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function editar(string $codigo, array $dados): array
    {
        Validar::soCampos($dados, ['texto', 'prazo', 'energia']);
        $linha = $this->porCodigo($codigo);
        $mudancas = $this->valores($dados);
        if (array_key_exists('texto', $dados)) {
            $mudancas['texto'] = Validar::texto($dados['texto'], 'texto', 500, 'texto_obrigatorio');
        }
        $mudancas = array_filter($mudancas, static fn ($v, $k) => (string) $v !== (string) $linha[$k], ARRAY_FILTER_USE_BOTH);
        if ($mudancas === []) {
            return ['tarefa' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $auditoriaId = $this->gravar($linha, $mudancas, 'editar');
        $tarefa = $this->apresentar($this->linha((int) $linha['id']));
        if (isset($mudancas['texto'])) {
            $this->eventos->emitir('tarefa.renomeada', $this->evento($tarefa));
        }
        return ['tarefa' => $tarefa, 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /** @return array{tarefa: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>} */
    public function mudarStatus(string $codigo, mixed $status): array
    {
        $status = Validar::opcao($status, 'status', self::STATUS);
        $linha = $this->porCodigo($codigo);
        if ($linha['status'] === $status) {
            return ['tarefa' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $mudancas = ['status' => $status, 'concluida_em' => $status === 'feita' ? $this->autoria->agora() : null];
        $auditoriaId = $this->gravar($linha, $mudancas, 'mudar_status');
        $tarefa = $this->apresentar($this->linha((int) $linha['id']));
        $this->eventos->emitir('tarefa.' . $status, $this->evento($tarefa) + ['status_anterior' => $linha['status']]);
        return ['tarefa' => $tarefa, 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /**
     * mover_tarefa: para outro item (novo número no destino e histórico do código).
     * @return array<string, mixed>
     */
    public function mover(string $codigo, mixed $itemDestino): array
    {
        if (!is_scalar($itemDestino) || (string) $itemDestino === '') {
            throw new ErroDominio('tarefa_sem_item_dono', 422, [], ['campo' => 'item']);
        }
        $linha = $this->porCodigo($codigo);
        $destino = $this->itemDono((string) $itemDestino);
        if ((int) $destino['id'] === (int) $linha['item_id']) {
            return ['tarefa' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $antes = $this->apresentar($linha);
        $auditoriaId = $this->transacao->executar(function () use ($linha, $destino, $antes): int {
            $this->codigos->guardarHistorico([['tarefa', (int) $linha['id']]]);
            $this->daConta->atualizar('tarefa', ['id' => $linha['id']], [
                'item_id' => $destino['id'],
                'numero' => $this->codigos->proximoNumero('item', (int) $destino['id'], 'tarefa'),
                'atualizada_em' => $this->autoria->agora(),
                'alterado_por' => $this->autoria->autor(),
            ]);
            $this->movimentacao->recalcular((int) $linha['item_id']);
            $this->movimentacao->recalcular((int) $destino['id']);
            return $this->auditoria->registrar('tarefa', (int) $linha['id'], 'mover', $antes, $this->apresentar($this->linha((int) $linha['id'])));
        });
        $tarefa = $this->apresentar($this->linha((int) $linha['id']));
        $this->eventos->emitir('tarefa.movida', $this->evento($tarefa) + ['codigo_anterior' => $antes['codigo_fragmentado']]);
        return [
            'tarefa' => $tarefa,
            'auditoria_id' => $auditoriaId,
            'codigo_anterior' => $antes['codigo_fragmentado'],
            'avisos' => [['codigo' => 'codigo_mudou', 'anterior' => $antes['codigo_fragmentado'], 'atual' => $tarefa['codigo_fragmentado']]],
        ];
    }

    // ---- passos (regra 12): toda mudança é mudança na tarefa ----

    /** @return list<array<string, mixed>> */
    public function passos(int $tarefaId): array
    {
        return array_map($this->apresentarPasso(...), $this->daConta->buscar('tarefa_passo', ['tarefa_id' => $tarefaId], 'arquivado, ordem, id'));
    }

    /** @return array<string, mixed> */
    public function criarPasso(string $codigo, mixed $texto): array
    {
        $linha = $this->porCodigo($codigo);
        $texto = Validar::texto($texto, 'texto', 300, 'texto_obrigatorio');
        return $this->transacao->executar(function () use ($linha, $texto): array {
            $ordem = (int) ($this->daConta->consultar(
                'SELECT COALESCE(MAX(ordem), 0) + 1 AS o FROM tarefa_passo WHERE conta_id = :conta_id AND tarefa_id = :tarefa',
                ['tarefa' => $linha['id']],
            )[0]['o']);
            $id = $this->daConta->inserir('tarefa_passo', ['tarefa_id' => $linha['id'], 'texto' => $texto, 'ordem' => $ordem, 'feito' => 0, 'arquivado' => 0]);
            $passo = $this->apresentarPasso($this->daConta->obter('tarefa_passo', ['id' => $id]));
            return $this->resultadoDoPasso($linha, $passo, 'criar_passo', null, $passo);
        });
    }

    /** @return array<string, mixed> */
    public function editarPasso(string $codigo, int $passoId, mixed $texto): array
    {
        $linha = $this->porCodigo($codigo);
        $texto = Validar::texto($texto, 'texto', 300, 'texto_obrigatorio');
        return $this->alterarPasso($linha, $passoId, ['texto' => $texto], 'editar_passo');
    }

    /** @return array<string, mixed> */
    public function marcarPasso(string $codigo, int $passoId, mixed $feito): array
    {
        $linha = $this->porCodigo($codigo);
        $feito = Validar::booleano($feito, 'feito');
        return $this->alterarPasso($linha, $passoId, ['feito' => $feito ? 1 : 0, 'feito_em' => $feito ? $this->autoria->agora() : null], 'marcar_passo');
    }

    /** @return array<string, mixed> */
    public function arquivarPasso(string $codigo, int $passoId): array
    {
        return $this->alterarPasso($this->porCodigo($codigo), $passoId, ['arquivado' => 1], 'arquivar_passo');
    }

    /**
     * reordenar_passos: a lista com todos os passos não arquivados, na ordem nova.
     * @return array<string, mixed>
     */
    public function reordenarPassos(string $codigo, mixed $ids): array
    {
        $linha = $this->porCodigo($codigo);
        $atuais = array_map(static fn (array $p) => (int) $p['id'], $this->daConta->buscar('tarefa_passo', ['tarefa_id' => $linha['id'], 'arquivado' => 0], 'ordem, id'));
        $novos = is_array($ids) ? array_map(static fn ($id) => filter_var($id, FILTER_VALIDATE_INT), array_values($ids)) : [];
        $ordenados = $novos;
        sort($ordenados);
        $conferencia = $atuais;
        sort($conferencia);
        if ($ordenados !== $conferencia) {
            throw new ErroDominio('ordem_dos_passos_incompleta', 422, [], ['campo' => 'passos', 'esperados' => count($atuais)]);
        }
        if ($novos === $atuais) {
            return ['tarefa' => $this->apresentar($linha), 'passos' => $this->passos((int) $linha['id']), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        return $this->transacao->executar(function () use ($linha, $novos, $atuais): array {
            foreach ($novos as $posicao => $id) {
                $this->daConta->atualizar('tarefa_passo', ['id' => $id, 'tarefa_id' => $linha['id']], ['ordem' => $posicao + 1]);
            }
            return $this->resultadoDoPasso($linha, null, 'reordenar_passos', ['ordem' => $atuais], ['ordem' => $novos]);
        });
    }

    /**
     * @param array<string, mixed> $linha
     * @param array<string, scalar|null> $mudancas
     * @return array<string, mixed>
     */
    private function alterarPasso(array $linha, int $passoId, array $mudancas, string $acao): array
    {
        $passo = $this->daConta->obter('tarefa_passo', ['id' => $passoId, 'tarefa_id' => $linha['id']]);
        if ((int) $passo['arquivado'] === 1 && $acao !== 'arquivar_passo') {
            throw new ErroDominio('passo_arquivado', 422);
        }
        $mudancas = array_filter($mudancas, static fn ($v, $k) => (string) $v !== (string) $passo[$k], ARRAY_FILTER_USE_BOTH);
        if ($mudancas === [] || ($acao === 'marcar_passo' && !array_key_exists('feito', $mudancas))) {
            return ['tarefa' => $this->apresentar($linha), 'passo' => $this->apresentarPasso($passo), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        return $this->transacao->executar(function () use ($linha, $passo, $mudancas, $acao, $passoId): array {
            $this->daConta->atualizar('tarefa_passo', ['id' => $passoId], $mudancas);
            $depois = $this->apresentarPasso($this->daConta->obter('tarefa_passo', ['id' => $passoId]));
            return $this->resultadoDoPasso($linha, $depois, $acao, $this->apresentarPasso($passo), $depois);
        });
    }

    /**
     * A mudança no passo é mudança na tarefa: grava atualizada_em, movimenta o item e audita.
     * @param array<string, mixed> $linha
     * @param array<string, mixed>|null $passo
     * @param array<string, mixed>|null $antes
     * @param array<string, mixed>|null $depois
     * @return array<string, mixed>
     */
    private function resultadoDoPasso(array $linha, ?array $passo, string $acao, ?array $antes, ?array $depois): array
    {
        $this->daConta->atualizar('tarefa', ['id' => $linha['id']], ['atualizada_em' => $this->autoria->agora(), 'alterado_por' => $this->autoria->autor()]);
        $this->movimentacao->recalcular((int) $linha['item_id']);
        $auditoriaId = $this->auditoria->registrar('tarefa', (int) $linha['id'], $acao, $antes, $depois);
        $resultado = ['tarefa' => $this->apresentar($this->linha((int) $linha['id'])), 'auditoria_id' => $auditoriaId, 'avisos' => []];
        if ($passo !== null) {
            $resultado['passo'] = $passo;
        } else {
            $resultado['passos'] = $this->passos((int) $linha['id']);
        }
        return $resultado;
    }

    /**
     * @param array<string, mixed> $linha
     * @param array<string, scalar|null> $mudancas
     */
    private function gravar(array $linha, array $mudancas, string $acao): int
    {
        $antes = $this->apresentar($linha);
        return $this->transacao->executar(function () use ($linha, $mudancas, $acao, $antes): int {
            $this->daConta->atualizar('tarefa', ['id' => $linha['id']], $mudancas + [
                'atualizada_em' => $this->autoria->agora(),
                'alterado_por' => $this->autoria->autor(),
            ]);
            $this->movimentacao->recalcular((int) $linha['item_id']);
            return $this->auditoria->registrar('tarefa', (int) $linha['id'], $acao, $antes, $this->apresentar($this->linha((int) $linha['id'])));
        });
    }

    /** O item dono: AC ou projeto, nunca agrupador (regra 9). @return array<string, mixed> */
    private function itemDono(string $codigo): array
    {
        $item = $this->itens->porCodigo($codigo)['linha'];
        if ($item['tipo'] === 'agrupador') {
            throw new ErroDominio('agrupador_nao_tem_tarefas', 422, [], ['campo' => 'item']);
        }
        return $item;
    }

    /** @param array<string, mixed> $dados @return array<string, string|null> */
    private function valores(array $dados): array
    {
        $valores = [];
        if (array_key_exists('prazo', $dados)) {
            $valores['prazo'] = $dados['prazo'] === null || $dados['prazo'] === '' ? null : Validar::data($dados['prazo'], 'prazo');
        }
        if (array_key_exists('energia', $dados)) {
            $valores['energia'] = $dados['energia'] === null || $dados['energia'] === '' ? null : Validar::opcao($dados['energia'], 'energia', self::ENERGIAS);
        }
        return $valores;
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    public function apresentar(array $linha): array
    {
        return [
            'codigo' => (int) $linha['codigo_unico'],
            'codigo_fragmentado' => (string) $linha['codigo_fragmentado'],
            'texto' => (string) $linha['texto'],
            'status' => (string) $linha['status'],
            'prazo' => $linha['prazo'] === null ? null : (string) $linha['prazo'],
            'energia' => $linha['energia'] === null ? null : (string) $linha['energia'],
            'item' => [
                'codigo' => (int) $linha['item_codigo'],
                'codigo_fragmentado' => (string) $linha['item_fragmentado'],
                'tipo' => (string) $linha['item_tipo'],
                'nome' => (string) $linha['item_nome'],
                'status' => (string) $linha['item_status'],
            ],
            'passos' => ['feitos' => (int) $linha['passos_feitos'], 'total' => (int) $linha['passos_total']],
            'origem_registro' => (string) $linha['origem_registro'],
            'criada_em' => $this->tempo->iso($linha['criada_em']),
            'atualizada_em' => $this->tempo->iso($linha['atualizada_em']),
            'concluida_em' => $this->tempo->iso($linha['concluida_em']),
        ];
    }

    /** @param array<string, mixed> $passo @return array<string, mixed> */
    public function apresentarPasso(array $passo): array
    {
        return [
            'id' => (int) $passo['id'],
            'texto' => (string) $passo['texto'],
            'ordem' => (int) $passo['ordem'],
            'feito' => (bool) $passo['feito'],
            'feito_em' => $this->tempo->iso($passo['feito_em']),
            'arquivado' => (bool) $passo['arquivado'],
        ];
    }

    /** @param array<string, mixed> $tarefa @return array<string, mixed> */
    private function evento(array $tarefa): array
    {
        return ['conta_id' => $this->daConta->contaId(), 'tipo_entidade' => 'tarefa'] + $tarefa;
    }
}
