<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Registro;
use App\Suporte\Banco\DaConta;

/**
 * Skald · Resumo do dia: só o que andou, nunca o que faltou. As ações que foram Concluídas ou
 * que Andaram nos blocos do dia (o bloco pertence ao dia em que começou) e os itens tocados.
 */
final class ResumoDoDia
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Acoes $acoes,
        private readonly Ligacoes $ligacoes,
        private readonly Registro $registro,
    ) {
    }

    /** @return array{data: string, concluidas: list<array<string, mixed>>, andaram: list<array<string, mixed>>, itens_tocados: list<array<string, mixed>>} */
    public function doDia(string $data): array
    {
        // Uma ação que andou num bloco e foi concluída em outro aparece uma vez, como concluída.
        $linhas = $this->daConta->consultar(
            "SELECT a.*, MAX(ba.marca = 'concluida') AS terminou
               FROM bloco_acao ba JOIN bloco b ON b.id = ba.bloco_id JOIN acao a ON a.id = ba.acao_id
              WHERE ba.conta_id = :conta_id AND b.data = :data AND ba.retirada_em IS NULL AND ba.marca IN ('concluida', 'andou')
              GROUP BY a.id ORDER BY MAX(ba.marcada_em), a.id",
            ['data' => $data],
        );
        $resumo = ['data' => $data, 'concluidas' => [], 'andaram' => [], 'itens_tocados' => []];
        $itens = [];
        foreach ($linhas as $linha) {
            $resumo[(int) $linha['terminou'] === 1 ? 'concluidas' : 'andaram'][] = $this->acoes->apresentar($linha);
            if ($linha['item_esteira_id'] !== null) {
                // Tarefas e rotinas contam pelo item dono, uma vez só.
                $dono = (int) $this->registro->donoComRegistro('#' . $linha['item_esteira_id'])['codigo_unico'];
                $itens[$dono] ??= $this->ligacoes->apresentar($dono);
            }
        }
        $resumo['itens_tocados'] = array_values($itens);
        return $resumo;
    }
}
