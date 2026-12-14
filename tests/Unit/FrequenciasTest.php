<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Esteira\Frequencias;
use App\Suporte\Erros\ErroDominio;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Critério 12: as 13 frequências, com datas fixas, no fuso da pessoa. */
final class FrequenciasTest extends TestCase
{
    private static function em(string $momento): DateTimeImmutable
    {
        return new DateTimeImmutable($momento, new DateTimeZone('America/Sao_Paulo'));
    }

    private static function f(DateTimeImmutable $momento): string
    {
        return $momento->format('Y-m-d H:i');
    }

    /** @return array<string, array{0: string, 1: ?string, 2: string, 3: string, 4: string}> */
    public static function escorregadias(): array
    {
        // tipo, parâmetro, agora (fechamento), próxima, entra na fila
        return [
            'a cada 8 horas' => ['a_cada_x_horas', '8', '2026-12-14 09:30', '2026-12-14 17:30', '2026-12-14 17:30'],
            'a cada 36 horas' => ['a_cada_x_horas', '36', '2026-12-14 09:30', '2026-12-15 21:30', '2026-12-15 21:30'],
            'diária' => ['diaria', null, '2026-12-14 23:59', '2026-12-15 00:00', '2026-12-15 00:00'],
            'semanal' => ['semanal', null, '2026-12-14 09:00', '2026-12-21 00:00', '2026-12-21 00:00'],
            'quinzenal' => ['quinzenal', null, '2026-12-14 09:00', '2026-12-28 00:00', '2026-12-28 00:00'],
            'mensal' => ['mensal', null, '2026-12-14 09:00', '2027-01-14 00:00', '2027-01-14 00:00'],
            'mensal: 31/01 vira 28/02' => ['mensal', null, '2027-01-31 10:00', '2027-02-28 00:00', '2027-02-28 00:00'],
            'mensal: no bissexto, 29/02' => ['mensal', null, '2028-01-31 10:00', '2028-02-29 00:00', '2028-02-29 00:00'],
            'mensal: 31/03 vira 30/04' => ['mensal', null, '2027-03-31 10:00', '2027-04-30 00:00', '2027-04-30 00:00'],
            'bimestral' => ['bimestral', null, '2026-12-31 08:00', '2027-02-28 00:00', '2027-02-28 00:00'],
            'trimestral' => ['trimestral', null, '2026-11-30 08:00', '2027-02-28 00:00', '2027-02-28 00:00'],
            'semestral' => ['semestral', null, '2026-08-31 08:00', '2027-02-28 00:00', '2027-02-28 00:00'],
            'anual' => ['anual', null, '2028-02-29 08:00', '2029-02-28 00:00', '2029-02-28 00:00'],
        ];
    }

    #[DataProvider('escorregadias')]
    public function testEscorregadiasContamAPartirDeAgora(string $tipo, ?string $parametro, string $agora, string $proxima, string $entra): void
    {
        $this->assertTrue(Frequencias::escorregadia($tipo));
        // O agendamento fechado não importa: conta de agora.
        $calculada = Frequencias::proxima($tipo, $parametro, self::em('2026-01-01 00:00'), self::em($agora));
        $this->assertSame($proxima, self::f($calculada));
        $this->assertSame($entra, self::f(Frequencias::entraNaFila($tipo, $calculada)));
        $this->assertNull(Frequencias::ofertaEm($tipo, $parametro, $calculada), 'Escorregadias nunca têm oferta');
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}> */
    public static function fixas(): array
    {
        // tipo, parâmetro, agendamento fechado, agora, próxima, entra na fila
        return [
            'na hora, fechado no dia' => ['diaria_na_hora', '07:00', '2026-12-14 07:00', '2026-12-14 09:00', '2026-12-15 07:00', '2026-12-15 00:00'],
            'na hora, fechado antes da hora' => ['diaria_na_hora', '07:00', '2026-12-14 07:00', '2026-12-14 06:00', '2026-12-15 07:00', '2026-12-15 00:00'],
            'na hora, fechado dias depois' => ['diaria_na_hora', '07:00', '2026-12-10 07:00', '2026-12-14 09:00', '2026-12-15 07:00', '2026-12-15 00:00'],
            'na hora, fechado cedo no dia seguinte' => ['diaria_na_hora', '07:00', '2026-12-14 07:00', '2026-12-15 05:00', '2026-12-15 07:00', '2026-12-15 00:00'],
            'antes da hora' => ['diaria_antes_da_hora', '18:30', '2026-12-14 18:30', '2026-12-14 12:00', '2026-12-15 18:30', '2026-12-15 00:00'],
            'no dia (quarta)' => ['semanal_no_dia', 'qua', '2026-12-16 00:00', '2026-12-16 10:00', '2026-12-23 00:00', '2026-12-23 00:00'],
            'no dia, fechado antes' => ['semanal_no_dia', 'qua', '2026-12-16 00:00', '2026-12-14 09:00', '2026-12-23 00:00', '2026-12-23 00:00'],
            'no dia, fechado semanas depois' => ['semanal_no_dia', 'qua', '2026-11-25 00:00', '2026-12-14 09:00', '2026-12-16 00:00', '2026-12-16 00:00'],
            'antes do dia (sexta)' => ['semanal_antes_do_dia', 'sex', '2026-12-18 00:00', '2026-12-15 20:00', '2026-12-25 00:00', '2026-12-18 00:00'],
        ];
    }

    #[DataProvider('fixas')]
    public function testFixasSeguemOCalendario(string $tipo, string $parametro, string $agendamento, string $agora, string $proxima, string $entra): void
    {
        $this->assertFalse(Frequencias::escorregadia($tipo));
        $calculada = Frequencias::proxima($tipo, $parametro, self::em($agendamento), self::em($agora));
        $this->assertSame($proxima, self::f($calculada));
        $this->assertSame($entra, self::f(Frequencias::entraNaFila($tipo, $calculada)));
    }

    public function testPrimeiroAgendamentoAPartirDoCadastro(): void
    {
        $segunda = self::em('2026-12-14 09:00');
        $this->assertSame('2026-12-14 10:00', self::f(Frequencias::primeira('diaria_na_hora', '10:00', $segunda)));
        $this->assertSame('2026-12-15 08:00', self::f(Frequencias::primeira('diaria_na_hora', '08:00', $segunda)));
        $this->assertSame('2026-12-21 00:00', self::f(Frequencias::primeira('semanal_no_dia', 'seg', $segunda)));
        $this->assertSame('2026-12-15 00:00', self::f(Frequencias::primeira('diaria', null, $segunda)));
    }

    public function testOfertaQuandoOAgendamentoSeguinteEntrariaNaFila(): void
    {
        $this->assertSame('2026-12-15 00:00', self::f(Frequencias::ofertaEm('diaria_na_hora', '07:00', self::em('2026-12-14 07:00'))));
        $this->assertSame('2026-12-23 00:00', self::f(Frequencias::ofertaEm('semanal_no_dia', 'qua', self::em('2026-12-16 00:00'))));
        // "Antes do dia": o seguinte entra na fila 7 dias antes do dia-limite dele, isto é, no dia-limite do anterior.
        $this->assertSame('2026-12-18 00:00', self::f(Frequencias::ofertaEm('semanal_antes_do_dia', 'sex', self::em('2026-12-18 00:00'))));
    }

    public function testParametros(): void
    {
        $this->assertSame(['a_cada_x_horas', '12'], Frequencias::validar('a_cada_x_horas', '012'));
        $this->assertSame(['diaria_na_hora', '07:05'], Frequencias::validar('diaria_na_hora', '7:05'));
        $this->assertSame(['semanal_no_dia', 'sab'], Frequencias::validar('semanal_no_dia', 'SAB'));
        $this->assertSame(['mensal', null], Frequencias::validar('mensal', null));
        $this->assertCount(13, Frequencias::TIPOS);
        foreach ([['a_cada_x_horas', null], ['a_cada_x_horas', '0'], ['diaria_na_hora', '25:00'], ['semanal_no_dia', 'segunda'], ['diaria', '3']] as [$tipo, $parametro]) {
            try {
                Frequencias::validar($tipo, $parametro);
                $this->fail("{$tipo} {$parametro}");
            } catch (ErroDominio $erro) {
                $this->assertSame('frequencia_parametro', $erro->codigo);
            }
        }
    }
}
