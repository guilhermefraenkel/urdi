<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Contexto;
use App\Suporte\Relogio;
use DateTimeZone;
use PDO;

/**
 * Recálculo diário das notas (regra 28; critério 15): roda por cron, de hora em hora, e
 * recalcula as contas cuja madrugada local já passou (a partir de HORA_PADRAO no fuso de
 * cada pessoa) e que ainda não foram recalculadas naquele dia. Uma vez por dia por conta.
 *
 * É uma tarefa do sistema: lê a lista de contas direto (sem dados da esteira) e depois
 * trabalha conta a conta pela camada de separação (Notas usa DaConta com a conta da vez).
 */
final class RecalculoDiario
{
    public const HORA_PADRAO = 3;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Contexto $contexto,
        private readonly Notas $notas,
        private readonly Relogio $relogio,
    ) {
    }

    /** @return array{verificadas: int, recalculadas: int} */
    public function executar(int $hora = self::HORA_PADRAO): array
    {
        $contas = $this->pdo->query('SELECT id, fuso_horario, notas_recalculadas_dia FROM conta ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $recalculadas = 0;
        $anterior = $this->contexto->contaId;
        try {
            foreach ($contas as $conta) {
                $local = $this->relogio->agora()->setTimezone(new DateTimeZone((string) $conta['fuso_horario']));
                if ((int) $local->format('G') < $hora || $conta['notas_recalculadas_dia'] === $local->format('Y-m-d')) {
                    continue;
                }
                $this->contexto->contaId = (int) $conta['id'];
                $this->notas->recalcularConta();
                $recalculadas++;
            }
        } finally {
            $this->contexto->contaId = $anterior;
        }
        return ['verificadas' => count($contas), 'recalculadas' => $recalculadas];
    }
}
