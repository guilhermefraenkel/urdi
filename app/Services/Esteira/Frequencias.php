<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Erros\ErroDominio;
use DateTimeImmutable;

/**
 * As 15 frequências das rotinas (regras 29 a 35a; as mensais fixas e a antecedência são da v1.1). Funções puras: recebem e devolvem
 * momentos no fuso da pessoa (quem chama converte de e para UTC).
 *
 * - Escorregadias: a próxima conta a partir do fechamento (agora).
 * - Fixas: a próxima é o próximo ponto do calendário depois do agendamento fechado e de agora.
 * - "Mensalmente" é o mesmo dia no mês de destino; sem esse dia, o último dia do mês.
 */
final class Frequencias
{
    public const ESCORREGADIAS = ['a_cada_x_horas', 'diaria', 'semanal', 'quinzenal', 'mensal', 'bimestral', 'trimestral', 'semestral', 'anual'];
    public const FIXAS = ['diaria_na_hora', 'diaria_antes_da_hora', 'semanal_no_dia', 'semanal_antes_do_dia', 'mensal_no_dia', 'mensal_antes_do_dia'];
    public const TIPOS = [...self::ESCORREGADIAS, ...self::FIXAS];

    /** Dias da semana como códigos neutros, na numeração ISO (segunda = 1). */
    public const DIAS_SEMANA = ['seg' => 1, 'ter' => 2, 'qua' => 3, 'qui' => 4, 'sex' => 5, 'sab' => 6, 'dom' => 7];

    /** Tipos "antes do dia X": a antecedência máxima, em dias, com que entram na fila. */
    public const ANTECEDENCIA_MAXIMA = ['semanal_antes_do_dia' => 7, 'mensal_antes_do_dia' => 28];
    public const ANTECEDENCIA_PADRAO = 7;

    private const MESES = ['mensal' => 1, 'bimestral' => 2, 'trimestral' => 3, 'semestral' => 6, 'anual' => 12];
    private const DIAS = ['semanal' => 7, 'quinzenal' => 14];

    public static function escorregadia(string $tipo): bool
    {
        return in_array($tipo, self::ESCORREGADIAS, true);
    }

    /**
     * Confere o tipo e o parâmetro e devolve o parâmetro normalizado (ou null).
     * @return array{0: string, 1: string|null}
     */
    public static function validar(mixed $tipo, mixed $parametro): array
    {
        $tipo = Validar::opcao($tipo, 'frequencia_tipo', self::TIPOS);
        $parametro = is_scalar($parametro) ? trim((string) $parametro) : null;
        $erro = static fn () => new ErroDominio('frequencia_parametro', 422, ['tipo' => $tipo], ['campo' => 'frequencia_parametro', 'tipo' => $tipo]);
        switch ($tipo) {
            case 'a_cada_x_horas':
                if ($parametro === null || !preg_match('/^\d{1,4}$/', $parametro) || (int) $parametro < 1 || (int) $parametro > 8760) {
                    throw $erro();
                }
                return [$tipo, (string) (int) $parametro];
            case 'diaria_na_hora':
            case 'diaria_antes_da_hora':
                if ($parametro === null || !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $parametro, $m)) {
                    throw $erro();
                }
                return [$tipo, sprintf('%02d:%02d', (int) $m[1], (int) $m[2])];
            case 'semanal_no_dia':
            case 'semanal_antes_do_dia':
                $parametro = $parametro === null ? null : strtolower($parametro);
                if ($parametro === null || !isset(self::DIAS_SEMANA[$parametro])) {
                    throw $erro();
                }
                return [$tipo, $parametro];
            case 'mensal_no_dia':
            case 'mensal_antes_do_dia':
                if ($parametro === null || !preg_match('/^\d{1,2}$/', $parametro) || (int) $parametro < 1 || (int) $parametro > 31) {
                    throw $erro();
                }
                return [$tipo, (string) (int) $parametro];
            default:
                if ($parametro !== null && $parametro !== '') {
                    throw $erro();
                }
                return [$tipo, null];
        }
    }

    /**
     * A antecedência dos tipos "antes do dia X" (sem valor, o padrão); null nos outros tipos.
     */
    public static function validarAntecedencia(string $tipo, mixed $dias): ?int
    {
        $maximo = self::ANTECEDENCIA_MAXIMA[$tipo] ?? null;
        $vazio = $dias === null || $dias === '';
        if ($maximo === null) {
            if (!$vazio) {
                throw new ErroDominio('antecedencia_sem_uso', 422, [], ['campo' => 'frequencia_antecedencia_dias', 'tipo' => $tipo]);
            }
            return null;
        }
        if ($vazio) {
            return self::ANTECEDENCIA_PADRAO;
        }
        if ((!is_int($dias) && !is_string($dias)) || !preg_match('/^\d{1,2}$/', (string) $dias) || (int) $dias < 1 || (int) $dias > $maximo) {
            throw new ErroDominio('frequencia_antecedencia', 422, ['maximo' => $maximo], ['campo' => 'frequencia_antecedencia_dias', 'minimo' => 1, 'maximo' => $maximo]);
        }
        return (int) $dias;
    }

    /**
     * A próxima realização depois de um fechamento (regra 34, passo 3).
     * Escorregadias: a partir de agora. Fixas: depois do agendamento fechado e de agora.
     */
    public static function proxima(string $tipo, ?string $parametro, ?DateTimeImmutable $agendamento, DateTimeImmutable $agora): DateTimeImmutable
    {
        if (self::escorregadia($tipo)) {
            $hoje = $agora->setTime(0, 0);
            return match (true) {
                $tipo === 'a_cada_x_horas' => $agora->modify('+' . (int) $parametro . ' hours'),
                $tipo === 'diaria' => $hoje->modify('+1 day'),
                isset(self::DIAS[$tipo]) => $hoje->modify('+' . self::DIAS[$tipo] . ' days'),
                default => self::somarMeses($hoje, self::MESES[$tipo]),
            };
        }
        $base = $agendamento !== null && $agendamento > $agora ? $agendamento : $agora;
        return self::proximoPonto($tipo, (string) $parametro, $base);
    }

    /**
     * O primeiro agendamento de uma rotina nova (ou ao retomar recalculando): pela regra da
     * frequência a partir do cadastro. Nas fixas, o primeiro ponto do calendário depois de agora.
     */
    public static function primeira(string $tipo, ?string $parametro, DateTimeImmutable $agora): DateTimeImmutable
    {
        return self::proxima($tipo, $parametro, null, $agora);
    }

    /** "Entra na fila em" (regra 32). A antecedência só conta nos tipos "antes do dia X". */
    public static function entraNaFila(string $tipo, DateTimeImmutable $proxima, ?int $antecedencia = null): DateTimeImmutable
    {
        return match ($tipo) {
            'a_cada_x_horas' => $proxima,
            'semanal_antes_do_dia', 'mensal_antes_do_dia' => $proxima->setTime(0, 0)->modify('-' . ($antecedencia ?? self::ANTECEDENCIA_PADRAO) . ' days'),
            default => $proxima->setTime(0, 0),
        };
    }

    /**
     * Fixas (regra 35a): o momento em que o agendamento seguinte entraria na fila. Passado
     * esse momento com o agendamento ainda aberto, a rotina traz a oferta de abandono.
     */
    public static function ofertaEm(string $tipo, ?string $parametro, DateTimeImmutable $agendamento, ?int $antecedencia = null): ?DateTimeImmutable
    {
        if (self::escorregadia($tipo)) {
            return null;
        }
        return self::entraNaFila($tipo, self::proximoPonto($tipo, (string) $parametro, $agendamento), $antecedencia);
    }

    /** O próximo ponto do calendário estritamente depois de $base. */
    private static function proximoPonto(string $tipo, string $parametro, DateTimeImmutable $base): DateTimeImmutable
    {
        if ($tipo === 'diaria_na_hora' || $tipo === 'diaria_antes_da_hora') {
            [$hora, $minuto] = array_map('intval', explode(':', $parametro));
            $candidato = $base->setTime($hora, $minuto);
            return $candidato > $base ? $candidato : $candidato->modify('+1 day')->setTime($hora, $minuto);
        }
        if ($tipo === 'mensal_no_dia' || $tipo === 'mensal_antes_do_dia') {
            $candidato = self::diaDoMes($base, (int) $parametro);
            return $candidato > $base ? $candidato : self::diaDoMes(self::somarMeses($base, 1), (int) $parametro);
        }
        $dia = self::DIAS_SEMANA[$parametro];
        $candidato = $base->setTime(0, 0);
        $diferenca = ($dia - (int) $candidato->format('N') + 7) % 7;
        $candidato = $candidato->modify("+{$diferenca} days");
        return $candidato > $base ? $candidato : $candidato->modify('+7 days');
    }

    /** O dia X no mês da data, à 00:00; sem esse dia no mês, o último dia. */
    private static function diaDoMes(DateTimeImmutable $data, int $dia): DateTimeImmutable
    {
        return $data->setDate((int) $data->format('Y'), (int) $data->format('n'), min($dia, (int) $data->format('t')))->setTime(0, 0);
    }

    /** Soma meses mantendo o dia; sem esse dia no mês de destino, o último dia do mês. */
    public static function somarMeses(DateTimeImmutable $data, int $meses): DateTimeImmutable
    {
        $ano = (int) $data->format('Y');
        $mes = (int) $data->format('n') + $meses;
        $ano += intdiv($mes - 1, 12);
        $mes = ($mes - 1) % 12 + 1;
        $ultimo = (int) $data->setDate($ano, $mes, 1)->format('t');
        return $data->setDate($ano, $mes, min((int) $data->format('j'), $ultimo));
    }
}
