<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Esteira\ConfigPrioridade;
use App\Services\Esteira\Notas;
use PHPUnit\Framework\TestCase;

/**
 * Critério 10: com o perfil Equilíbrio, as notas reproduzem a fórmula da planilha
 * (peso da área × fator × prioridade² × complexidade × (1 + dias/365) × (1 + dias parado/90);
 * rotina: peso da área × peso da AC × prioridade² × (6 − complexidade)). Números conferidos à mão.
 */
final class FormulaDaNotaTest extends TestCase
{
    private const HOJE = '2026-12-14';

    /** @return array<string, mixed> */
    private static function config(string $perfil): array
    {
        return ['perfil' => $perfil] + ConfigPrioridade::PERFIS[$perfil];
    }

    /** @return array<string, mixed> */
    private static function ac(array $mudancas = []): array
    {
        // Área importante (2), AC essencial (3), prioridade 4, complexidade 3,
        // referência há 73 dias (02/10) e parada há 18 dias (26/11).
        return $mudancas + [
            'tipo' => 'ac', 'peso_area' => 2, 'peso_ac' => 3, 'peso_vinculada' => null,
            'prioridade' => 4, 'complexidade' => 3, 'referencia' => '2026-10-02', 'movimento' => '2026-11-26',
        ];
    }

    public function testEquilibrioReproduzAPlanilha(): void
    {
        $c = self::config('equilibrio');
        // 2 × 3 × 4² × 3 × (1 + 73/365) × (1 + 18/90) = 288 × 1,2 × 1,2
        $this->assertSame(414.72, Notas::calcularItem(self::ac(), $c, self::HOJE)['nota']);
        // Sem idade nem parada (criado e mexido hoje): 2 × 3 × 16 × 3
        $this->assertSame(288.0, Notas::calcularItem(self::ac(['referencia' => self::HOJE, 'movimento' => self::HOJE]), $c, self::HOJE)['nota']);
        // Projeto vinculado a uma AC de peso 2, área normal: 1 × 2 × 5² × 2 × (1 + 365/365) × (1 + 90/90)
        $prj = ['tipo' => 'projeto', 'peso_area' => 1, 'peso_ac' => null, 'peso_vinculada' => 2, 'prioridade' => 5,
            'complexidade' => 2, 'referencia' => '2025-12-14', 'movimento' => '2026-09-15'];
        $this->assertSame(400.0, Notas::calcularItem($prj, $c, self::HOJE)['nota']);
        // Projeto sem vínculo: fator 1.
        $this->assertSame(200.0, Notas::calcularItem(['peso_vinculada' => null] + $prj, $c, self::HOJE)['nota']);
        // Rotina: 3 × 2 × 3² × (6 − 2) = 216 (fixa, ou escorregadia fora da fila)
        $rotina = ['peso_area' => 3, 'peso_ac' => 2, 'prioridade' => 3, 'complexidade' => 2, 'escorregadia' => false, 'na_fila' => true, 'fila_desde' => '2026-10-30'];
        $this->assertSame(216.0, Notas::calcularRotina($rotina, $c, self::HOJE)['nota']);
    }

    public function testFatorDeEsperaSoNasEscorregadiasNaFila(): void
    {
        $c = self::config('equilibrio');
        $rotina = ['peso_area' => 3, 'peso_ac' => 2, 'prioridade' => 3, 'complexidade' => 2, 'escorregadia' => true, 'na_fila' => true, 'fila_desde' => '2026-10-30'];
        // Na fila há 45 dias: 216 × (1 + 45/90)
        $this->assertSame(324.0, Notas::calcularRotina($rotina, $c, self::HOJE)['nota']);
        $this->assertSame(216.0, Notas::calcularRotina(['na_fila' => false] + $rotina, $c, self::HOJE)['nota']);
        // "Nada fica para trás" (parada rápida, ÷ 30) também acelera a espera: 216 × (1 + 45/30)
        $this->assertSame(540.0, Notas::calcularRotina($rotina, self::config('nada_para_tras'), self::HOJE)['nota']);
        $desligado = ['divisor_parada' => null] + self::config('equilibrio');
        $this->assertSame(216.0, Notas::calcularRotina($rotina, $desligado, self::HOJE)['nota']);
    }

    public function testOsQuatroPerfisEOPersonalizado(): void
    {
        // Começar pelo mais leve: 6 − 3 = 3, a mesma conta para complexidade 3.
        $this->assertSame(414.72, Notas::calcularItem(self::ac(), self::config('comecar_leve'), self::HOJE)['nota']);
        // Com complexidade 5, o mais leve vira 1 e o mais complexo, 5.
        $this->assertSame(138.24, Notas::calcularItem(self::ac(['complexidade' => 5]), self::config('comecar_leve'), self::HOJE)['nota']);
        $this->assertSame(691.2, Notas::calcularItem(self::ac(['complexidade' => 5]), self::config('equilibrio'), self::HOJE)['nota']);
        // Nada fica para trás: 288 × 1,2 × (1 + 18/30)
        $this->assertSame(552.96, Notas::calcularItem(self::ac(), self::config('nada_para_tras'), self::HOJE)['nota']);
        // Só o que importa: 2 × 3 × 4³ × 1 × (1 + 73/730) × (1 + 18/180) = 384 × 1,1 × 1,1
        $this->assertSame(464.64, Notas::calcularItem(self::ac(), self::config('so_o_que_importa'), self::HOJE)['nota']);
        // Personalizado: prioridade suave, sem idade e sem parada: 2 × 3 × 4 × 3
        $personalizado = ['expoente_prioridade' => 1, 'divisor_idade' => null, 'divisor_parada' => null] + self::config('equilibrio');
        $this->assertSame(72.0, Notas::calcularItem(self::ac(), $personalizado, self::HOJE)['nota']);
        // Fator de vínculo desligado: o projeto vale como sem vínculo.
        $prj = ['tipo' => 'projeto', 'peso_area' => 1, 'peso_ac' => null, 'peso_vinculada' => 3, 'prioridade' => 1,
            'complexidade' => 1, 'referencia' => self::HOJE, 'movimento' => self::HOJE];
        $this->assertSame(3.0, Notas::calcularItem($prj, self::config('equilibrio'), self::HOJE)['nota']);
        $this->assertSame(1.0, Notas::calcularItem($prj, ['fator_vinculo_ligado' => false] + self::config('equilibrio'), self::HOJE)['nota']);
    }

    public function testCadaFatorComValorEEfeito(): void
    {
        $fatores = array_column(Notas::calcularItem(self::ac(), self::config('equilibrio'), self::HOJE)['fatores'], null, 'fator');
        $this->assertSame(['peso_area', 'peso_ac', 'prioridade', 'complexidade', 'idade', 'parada'], array_keys($fatores));
        $this->assertSame(16.0, $fatores['prioridade']['efeito']);
        $this->assertSame(2, $fatores['prioridade']['expoente']);
        $this->assertSame(['fator' => 'idade', 'dias' => 73, 'divisor' => 365, 'efeito' => 1.2], $fatores['idade']);
        $this->assertSame(18, $fatores['parada']['dias']);
        $this->assertSame(0, Notas::dias('2026-12-20', self::HOJE), 'Datas futuras contam zero');
    }
}
