<?php

declare(strict_types=1);

namespace App\Suporte\Idioma;

use App\Suporte\Contexto;
use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;
use NumberFormatter;

/**
 * Datas, horas e números no formato da língua e no fuso do usuário.
 * As datas chegam em UTC (como são guardadas) e saem no fuso da pessoa.
 */
final class Formatador
{
    private const ESTILOS = [
        'curta' => IntlDateFormatter::SHORT,
        'media' => IntlDateFormatter::MEDIUM,
        'longa' => IntlDateFormatter::LONG,
        'completa' => IntlDateFormatter::FULL,
        'nenhuma' => IntlDateFormatter::NONE,
    ];

    public function __construct(
        private readonly Tradutor $tradutor,
        private readonly Contexto $contexto,
    ) {
    }

    public function dataHora(DateTimeInterface $momento, string $estiloData = 'media', string $estiloHora = 'curta'): string
    {
        $formatador = new IntlDateFormatter(
            $this->tradutor->locale(),
            self::ESTILOS[$estiloData] ?? IntlDateFormatter::MEDIUM,
            self::ESTILOS[$estiloHora] ?? IntlDateFormatter::SHORT,
            $this->contexto->fuso,
            IntlDateFormatter::GREGORIAN,
        );
        return (string) $formatador->format($momento);
    }

    public function data(DateTimeInterface $momento, string $estilo = 'media'): string
    {
        return $this->dataHora($momento, $estilo, 'nenhuma');
    }

    public function hora(DateTimeInterface $momento): string
    {
        return $this->dataHora($momento, 'nenhuma', 'curta');
    }

    /** Data e hora em ISO 8601 no fuso do usuário (para atributos datetime e para a API). */
    public function iso(DateTimeInterface $momento): string
    {
        return \DateTimeImmutable::createFromInterface($momento)
            ->setTimezone(new DateTimeZone($this->contexto->fuso))
            ->format(DateTimeInterface::ATOM);
    }

    /** Uma parte do todo (0,5) em porcentagem, sem casas decimais. */
    public function porcentagem(float $parte): string
    {
        return (string) (new NumberFormatter($this->tradutor->locale(), NumberFormatter::PERCENT))->format($parte);
    }

    public function numero(int|float $valor, ?int $casas = null): string
    {
        $formatador = new NumberFormatter($this->tradutor->locale(), NumberFormatter::DECIMAL);
        if ($casas !== null) {
            $formatador->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $casas);
            $formatador->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $casas);
        }
        return (string) $formatador->format($valor);
    }
}
