<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Eventos\Eventos;
use DateTimeImmutable;

/**
 * Última movimentação do item (regras 19 a 21): a data mais recente entre a referência,
 * o registro de andamento (inclusive "vi hoje" e Pomodoro; o desfeito não conta) e a
 * criação, atualização e conclusão das tarefas do item. Recalculada no evento que a afeta.
 * Não movimentam: marcar tags, editar o item, adiar. Ao fim, recalcula a nota do item.
 */
final class Movimentacao
{
    /** @param iterable<FonteDeMovimentacao> $fontes */
    public function __construct(
        private readonly DaConta $daConta,
        private readonly RelogioDaConta $tempo,
        private readonly Eventos $eventos,
        private readonly Notas $notas,
        private readonly iterable $fontes = [],
    ) {
    }

    public function recalcular(int $itemId): void
    {
        $item = $this->daConta->obter('item', ['id' => $itemId]);
        $candidatos = [];
        if ($item['data_referencia'] !== null) {
            $candidatos[] = $this->tempo->inicioDoDia((string) $item['data_referencia']);
        }

        // Registro: o dia da linha; quando a linha foi escrita no próprio dia, a hora exata.
        $registro = $this->daConta->consultar(
            'SELECT data, MAX(criado_em) AS criado_em FROM registro_andamento
              WHERE conta_id = :conta_id AND item_id = :item AND desfeito_em IS NULL
              GROUP BY data ORDER BY data DESC LIMIT 1',
            ['item' => $itemId],
        )[0] ?? null;
        if ($registro !== null) {
            $criado = Datas::doBanco((string) $registro['criado_em']);
            $candidatos[] = ($criado !== null && $this->tempo->dataLocal($criado) === $registro['data'])
                ? $criado
                : $this->tempo->inicioDoDia((string) $registro['data']);
        }

        $tarefas = $this->daConta->consultar(
            'SELECT MAX(GREATEST(criada_em, atualizada_em, COALESCE(concluida_em, criada_em))) AS m
               FROM tarefa WHERE conta_id = :conta_id AND item_id = :item',
            ['item' => $itemId],
        )[0]['m'] ?? null;
        if ($tarefas !== null) {
            $candidatos[] = Datas::doBanco((string) $tarefas);
        }

        foreach ($this->fontes as $fonte) {
            $data = $fonte->maisRecente($this->daConta->contaId(), $itemId);
            if ($data !== null) {
                $candidatos[] = $data;
            }
        }

        $maior = $candidatos === [] ? null : max(array_filter($candidatos, static fn ($d) => $d instanceof DateTimeImmutable));
        $novo = $maior === null ? null : Datas::paraBanco($maior);
        if ($novo !== $item['ultima_movimentacao']) {
            $this->daConta->atualizar('item', ['id' => $itemId], ['ultima_movimentacao' => $novo]);
            $this->eventos->emitir('item.movimentado', ['conta_id' => $this->daConta->contaId(), 'item_id' => $itemId]);
        }
        // A nota depende da movimentação e de tudo o que passa por aqui (criar, status, tarefas, registro).
        $this->notas->recalcularItem($itemId);
    }
}
