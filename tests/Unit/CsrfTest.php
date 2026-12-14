<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Suporte\Http\Csrf;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    private Csrf $csrf;

    protected function setUp(): void
    {
        $this->csrf = new Csrf(str_repeat('s', 64));
    }

    public function testTokenValeParaOVinculoQueOGerou(): void
    {
        $token = $this->csrf->token('nav:abc');
        $this->assertTrue($this->csrf->valido('nav:abc', $token));
    }

    public function testCadaPaginaRecebeUmMascaramentoDiferenteETodosValem(): void
    {
        $a = $this->csrf->token('nav:abc');
        $b = $this->csrf->token('nav:abc');
        $this->assertNotSame($a, $b);
        $this->assertTrue($this->csrf->valido('nav:abc', $b));
    }

    public function testTokenDeOutroVinculoNaoVale(): void
    {
        // Ex.: o token de antes do login não vale depois do login (o vínculo muda).
        $token = $this->csrf->token('nav:abc');
        $this->assertFalse($this->csrf->valido('sessao:xyz', $token));
        $this->assertFalse($this->csrf->valido('nav:abd', $token));
    }

    public function testRecusaAusenteOuMalformado(): void
    {
        $this->assertFalse($this->csrf->valido('nav:abc', null));
        $this->assertFalse($this->csrf->valido('nav:abc', ''));
        $this->assertFalse($this->csrf->valido('nav:abc', 'nao-e-um-token'));
        $this->assertFalse($this->csrf->valido('nav:abc', '!!!'));
        $this->assertFalse($this->csrf->valido(null, $this->csrf->token('nav:abc')));
    }

    public function testOutroSegredoNaoValida(): void
    {
        $token = (new Csrf(str_repeat('x', 64)))->token('nav:abc');
        $this->assertFalse($this->csrf->valido('nav:abc', $token));
    }

    public function testExigeSegredo(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Csrf('');
    }
}
