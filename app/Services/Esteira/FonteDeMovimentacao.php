<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use DateTimeImmutable;

/**
 * Gancho para os módulos seguintes (ex.: anotações): mais uma fonte de data que movimenta
 * um item (regra 19), sem mudar o núcleo. Registre a fonte no contêiner, em 'esteira.fontes_movimentacao'.
 */
interface FonteDeMovimentacao
{
    /** O movimento mais recente do item (e das suas tarefas) nesta fonte, em UTC, ou null. */
    public function maisRecente(int $contaId, int $itemId): ?DateTimeImmutable;
}
