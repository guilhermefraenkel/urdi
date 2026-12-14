<?php

declare(strict_types=1);

namespace App\Suporte;

use DateTimeImmutable;
use DateTimeZone;

final class RelogioFixo implements Relogio
{
    private DateTimeImmutable $momento;

    public function __construct(string|DateTimeImmutable $momento)
    {
        $this->definir($momento);
    }

    public function definir(string|DateTimeImmutable $momento): void
    {
        $utc = new DateTimeZone('UTC');
        $this->momento = is_string($momento)
            ? new DateTimeImmutable($momento, $utc)
            : $momento->setTimezone($utc);
        $this->momento = $this->momento->setTimezone($utc);
    }

    public function avancar(string $intervalo): void
    {
        $this->momento = $this->momento->modify($intervalo);
    }

    public function agora(): DateTimeImmutable
    {
        return $this->momento;
    }
}
