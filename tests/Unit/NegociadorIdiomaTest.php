<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Suporte\Idioma\NegociadorIdioma;
use PHPUnit\Framework\TestCase;

final class NegociadorIdiomaTest extends TestCase
{
    private const DISPONIVEIS = ['en', 'es', 'pt-BR'];

    public function testEscolheALinguaDoNavegador(): void
    {
        $this->assertSame('pt-BR', NegociadorIdioma::escolher('pt-BR,pt;q=0.9', self::DISPONIVEIS, 'pt-BR'));
        $this->assertSame('en', NegociadorIdioma::escolher('en-GB,en;q=0.9', self::DISPONIVEIS, 'pt-BR'));
        $this->assertSame('pt-BR', NegociadorIdioma::escolher('pt-PT', self::DISPONIVEIS, 'pt-BR'));
        $this->assertSame('es', NegociadorIdioma::escolher('fr;q=0.9, es;q=0.8', self::DISPONIVEIS, 'pt-BR'));
    }

    public function testRespeitaOPesoQ(): void
    {
        $this->assertSame('es', NegociadorIdioma::escolher('en;q=0.5, es;q=0.9', self::DISPONIVEIS, 'pt-BR'));
    }

    public function testSemCorrespondenciaUsaOPtBr(): void
    {
        $this->assertSame('pt-BR', NegociadorIdioma::escolher('de-DE', self::DISPONIVEIS, 'pt-BR'));
        $this->assertSame('pt-BR', NegociadorIdioma::escolher('', self::DISPONIVEIS, 'pt-BR'));
        $this->assertSame('pt-BR', NegociadorIdioma::escolher(null, ['pt-BR'], 'pt-BR'));
    }
}
