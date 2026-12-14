<?php

declare(strict_types=1);

namespace App\Suporte;

use DateTimeImmutable;
use DateTimeZone;

final class RelogioSistema implements Relogio
{
    public function agora(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
