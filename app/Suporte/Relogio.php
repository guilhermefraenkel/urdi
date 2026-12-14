<?php

declare(strict_types=1);

namespace App\Suporte;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Fonte única do "agora", sempre em UTC. Os testes trocam por um relógio fixo.
 */
interface Relogio
{
    public function agora(): DateTimeImmutable;
}
