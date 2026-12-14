<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Services\Preferencias;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;

/**
 * Verdandi · filas e modo foco (regras 38 a 45).
 * - Filas de ACs e de PRJs separadas, da maior nota para a menor.
 * - Fila de tarefas: primeiro as rotinas na fila (pela nota da rotina), depois as tarefas
 *   abertas de itens ativos (pela nota do item; no mesmo item, prazo e depois criação).
 * - Filtros: energia (o nível e as sem energia), área, tag. Fila curta pela preferência.
 * - Modo foco: o primeiro da fila de tarefas, sem os adiados até o fim do dia local.
 * Antes de montar uma fila, garante o recálculo do dia (regra 28).
 */
final class Filas
{
    public const ENERGIAS = ['baixa', 'media', 'alta'];

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Notas $notas,
        private readonly Itens $itens,
        private readonly Tarefas $tarefas,
        private readonly Rotinas $rotinas,
        private readonly Areas $areas,
        private readonly Codigos $codigos,
        private readonly Preferencias $preferencias,
        private readonly Auditoria $auditoria,
        private readonly Transacao $transacao,
        private readonly RelogioDaConta $tempo,
    ) {
    }

    /**
     * fila_acs e fila_prjs (regras 38 e 39).
     * @param array<string, mixed> $filtros area, tag
     * @return array{dados: list<array<string, mixed>>, total: int, mostrando: int, alem: int}
     */
    public function itens(string $tipo, array $filtros, bool $tudo): array
    {
        $this->notas->garantirDoDia();
        [$onde, $parametros] = $this->filtrosDeItem($filtros, 'i');
        $onde[] = "i.status = 'ativo'";
        $onde[] = 'i.tipo = :tipo';
        $parametros['tipo'] = $tipo;
        $linhas = $this->daConta->consultar(
            Itens::SELECT . ' WHERE i.conta_id = :conta_id AND ' . implode(' AND ', $onde) . ' ORDER BY i.nota IS NULL, i.nota DESC, i.id',
            $parametros,
        );
        $lista = [];
        foreach ($this->itens->apresentarVarios($linhas) as $posicao => $item) {
            $lista[] = ['posicao' => $posicao + 1] + $item;
        }
        return $this->curta($lista, $tudo);
    }

    /**
     * fila_tarefas (regra 40): rotinas na fila e depois tarefas.
     * @param array<string, mixed> $filtros energia, area, tag
     * @return array{dados: list<array<string, mixed>>, total: int, mostrando: int, alem: int}
     */
    public function tarefas(array $filtros, bool $tudo): array
    {
        $this->notas->garantirDoDia();
        return $this->curta($this->montarTarefas($filtros, false), $tudo);
    }

    /**
     * proximo_item (regra 44): o primeiro da fila de tarefas, sem os adiados.
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>|null
     */
    public function proximo(array $filtros): ?array
    {
        $this->notas->garantirDoDia();
        return $this->montarTarefas($filtros, true)[0] ?? null;
    }

    /**
     * adiar (regra 45): a tarefa ou a rotina sai do modo foco até o fim do dia local.
     * Não muda a nota nem grava movimento.
     * @return array<string, mixed>
     */
    public function adiar(string $codigo): array
    {
        $achado = $this->codigos->resolver($codigo, ['tarefa', 'rotina']);
        $ate = $this->tempo->inicioDoDia((new \DateTimeImmutable($this->tempo->hoje()))->modify('+1 day')->format('Y-m-d'));
        $entidade = $achado['tipo'] === 'tarefa'
            ? $this->tarefas->apresentar($this->tarefas->linha($achado['id']))
            : $this->rotinas->apresentar($this->rotinas->linha($achado['id']));
        $auditoriaId = $this->transacao->executar(function () use ($achado, $ate, $entidade): int {
            $this->daConta->inserir('adiamento', [
                'entidade_tipo' => $achado['tipo'],
                'entidade_id' => $achado['id'],
                'ate' => Datas::paraBanco($ate),
                'criado_em' => Datas::paraBanco($this->tempo->agora()),
            ]);
            return $this->auditoria->registrar($achado['tipo'], $achado['id'], 'adiar', null, [
                'codigo' => $entidade['codigo'],
                'codigo_fragmentado' => $entidade['codigo_fragmentado'],
                'adiado_ate' => $this->tempo->iso(Datas::paraBanco($ate)),
            ]);
        });
        return [
            'dados' => ['tipo' => $achado['tipo'], 'codigo' => $entidade['codigo'], 'codigo_fragmentado' => $entidade['codigo_fragmentado'],
                'adiado_ate' => $this->tempo->iso(Datas::paraBanco($ate))],
            'auditoria_id' => $auditoriaId,
        ];
    }

    /**
     * @param array<string, mixed> $filtros
     * @return list<array<string, mixed>>
     */
    private function montarTarefas(array $filtros, bool $semAdiados): array
    {
        $energia = isset($filtros['energia']) && $filtros['energia'] !== ''
            ? Validar::opcao($filtros['energia'], 'energia', self::ENERGIAS)
            : null;
        $agora = Datas::paraBanco($this->tempo->agora());
        $adiado = static fn (string $tipo, string $alias) => "NOT EXISTS (SELECT 1 FROM adiamento ad WHERE ad.conta_id = {$alias}.conta_id
            AND ad.entidade_tipo = '{$tipo}' AND ad.entidade_id = {$alias}.id AND ad.ate > :agora)";

        // 1. Rotinas na fila. Não têm energia: entram com qualquer filtro de energia.
        [$ondeAc, $parametros] = $this->filtrosDeItem($filtros, 'i');
        $onde = ["r.status = 'ativa'", "r.status_agendamento = 'nao_feito'", 'r.entra_na_fila_em <= :agora', ...$ondeAc];
        if ($semAdiados) {
            $onde[] = $adiado('rotina', 'r');
        }
        $parametros['agora'] = $agora;
        $fila = [];
        foreach ($this->daConta->consultar(
            Rotinas::SELECT . ' WHERE r.conta_id = :conta_id AND ' . implode(' AND ', $onde) . ' ORDER BY r.nota IS NULL, r.nota DESC, r.id',
            $parametros,
        ) as $linha) {
            $fila[] = ['tipo' => 'rotina'] + $this->rotinas->apresentar($linha);
        }

        // 2. Tarefas abertas de itens ativos, pela nota do item; no item: prazo, depois criação.
        [$ondeItem, $parametros] = $this->filtrosDeItem($filtros, 'i');
        $onde = ["t.status IN ('a_fazer', 'em_andamento')", "i.status = 'ativo'", ...$ondeItem];
        if ($energia !== null) {
            $onde[] = '(t.energia = :energia OR t.energia IS NULL)';
            $parametros['energia'] = $energia;
        }
        if ($semAdiados) {
            $onde[] = $adiado('tarefa', 't');
            $parametros['agora'] = $agora;
        }
        $linhas = $this->daConta->consultar(
            str_replace('SELECT t.*,', 'SELECT t.*, i.nota AS item_nota, i.prioridade AS item_prioridade, i.complexidade AS item_complexidade, i.id AS item_id_dono,', Tarefas::SELECT)
            . ' WHERE t.conta_id = :conta_id AND ' . implode(' AND ', $onde)
            . ' ORDER BY i.nota IS NULL, i.nota DESC, i.id, t.prazo IS NULL, t.prazo, t.criada_em, t.id',
            $parametros,
        );
        $tags = [];
        foreach ($this->itens->apresentarVarios(array_map(
            fn (array $l) => $this->itens->linha((int) $l['item_id_dono']),
            array_values(array_column($linhas, null, 'item_id_dono')),
        )) as $item) {
            $tags[$item['codigo']] = $item['tags'];
        }
        foreach ($linhas as $linha) {
            $tarefa = $this->tarefas->apresentar($linha);
            $tarefa['item'] += [
                'prioridade' => $linha['item_prioridade'] === null ? null : (int) $linha['item_prioridade'],
                'complexidade' => $linha['item_complexidade'] === null ? null : (int) $linha['item_complexidade'],
                'nota' => $linha['item_nota'] === null ? null : (float) $linha['item_nota'],
                'tags' => $tags[$tarefa['item']['codigo']] ?? [],
            ];
            $fila[] = ['tipo' => 'tarefa'] + $tarefa;
        }
        foreach ($fila as $posicao => $entrada) {
            $fila[$posicao] = ['posicao' => $posicao + 1] + $entrada;
        }
        return $fila;
    }

    /**
     * Filtros de área e tag sobre o item (o dono da tarefa, a AC da rotina).
     * @param array<string, mixed> $filtros
     * @return array{0: list<string>, 1: array<string, scalar>}
     */
    private function filtrosDeItem(array $filtros, string $alias): array
    {
        $onde = [];
        $parametros = [];
        if (isset($filtros['area']) && $filtros['area'] !== '') {
            $onde[] = "{$alias}.area_id = :area";
            $parametros['area'] = (int) $this->areas->porCodigo((string) $filtros['area'])['id'];
        }
        if (isset($filtros['tag']) && $filtros['tag'] !== '') {
            $onde[] = "EXISTS (SELECT 1 FROM item_tag it JOIN tag tg ON tg.id = it.tag_id
                       WHERE it.item_id = {$alias}.id AND it.conta_id = {$alias}.conta_id AND tg.nome = :tag)";
            $parametros['tag'] = (string) $filtros['tag'];
        }
        return [$onde, $parametros];
    }

    /**
     * Fila curta (regra 43): a quantidade da preferência e quantas há além disso.
     * @param list<array<string, mixed>> $lista
     * @return array{dados: list<array<string, mixed>>, total: int, mostrando: int, alem: int}
     */
    private function curta(array $lista, bool $tudo): array
    {
        $total = count($lista);
        $quantos = $tudo ? $total : (int) $this->preferencias->paraApi()['fila_curta_qtd'];
        $dados = array_slice($lista, 0, $quantos);
        return ['dados' => $dados, 'total' => $total, 'mostrando' => count($dados), 'alem' => $total - count($dados)];
    }

    /** "Por que está aqui?" de um item ou de uma rotina. @return array<string, mixed> */
    public function porQue(string $codigo): array
    {
        $this->notas->garantirDoDia();
        $achado = $this->codigos->resolver($codigo, ['item', 'rotina']);
        $explicacao = $achado['tipo'] === 'item' ? $this->notas->explicarItem($achado['id']) : $this->notas->explicarRotina($achado['id']);
        if ($explicacao === null) {
            throw new ErroDominio('sem_nota', 422, [], ['tipo' => $achado['tipo']]);
        }
        $entidade = $achado['tipo'] === 'item'
            ? $this->itens->apresentar($this->itens->linha($achado['id']))
            : $this->rotinas->apresentar($this->rotinas->linha($achado['id']));
        return [
            'tipo' => $achado['tipo'],
            'codigo' => $entidade['codigo'],
            'codigo_fragmentado' => $entidade['codigo_fragmentado'],
            'nome' => $entidade['nome'],
        ] + $explicacao;
    }
}
