<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Validar;
use DateTimeImmutable;

/** Um período dos indicadores, em dias do calendário da pessoa. A semana vai de segunda a domingo. */
final class Periodo
{
    public const TIPOS = ['dia', 'semana', 'mes'];

    private function __construct(
        public readonly string $tipo,
        public readonly string $inicio,
        public readonly string $fim,
    ) {
    }

    /** O período que contém um dia. */
    public static function de(mixed $tipo, string $data): self
    {
        $tipo = Validar::opcao($tipo, 'periodo', self::TIPOS);
        $dia = new DateTimeImmutable($data);
        [$inicio, $fim] = match ($tipo) {
            'dia' => [$dia, $dia],
            'semana' => [$segunda = new DateTimeImmutable(Vetores::segunda($data)), $segunda->modify('+6 days')],
            'mes' => [$dia->modify('first day of this month'), $dia->modify('last day of this month')],
        };
        return new self($tipo, $inicio->format('Y-m-d'), $fim->format('Y-m-d'));
    }

    public function anterior(): self
    {
        return self::de($this->tipo, self::somar($this->inicio, -1));
    }

    public function seguinte(): self
    {
        return self::de($this->tipo, self::somar($this->fim, 1));
    }

    public function contem(string $data): bool
    {
        return $data >= $this->inicio && $data <= $this->fim;
    }

    /** O dia depois do último: onde o período termina. */
    public function diaSeguinte(): string
    {
        return self::somar($this->fim, 1);
    }

    private static function somar(string $data, int $dias): string
    {
        return (new DateTimeImmutable($data))->modify("{$dias} days")->format('Y-m-d');
    }
}
