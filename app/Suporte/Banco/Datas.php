<?php

declare(strict_types=1);

namespace App\Suporte\Banco;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/** Datas do banco: sempre DATETIME em UTC. */
final class Datas
{
    public const FORMATO = 'Y-m-d H:i:s';

    public static function paraBanco(DateTimeInterface $momento): string
    {
        return DateTimeImmutable::createFromInterface($momento)->setTimezone(new DateTimeZone('UTC'))->format(self::FORMATO);
    }

    public static function doBanco(?string $valor): ?DateTimeImmutable
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        return new DateTimeImmutable($valor, new DateTimeZone('UTC'));
    }
}
