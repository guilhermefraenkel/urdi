<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Aplicacao;
use App\Suporte\Contexto;
use App\Suporte\Idioma\Titulos;
use App\Suporte\Idioma\Tradutor;
use PHPUnit\Framework\TestCase;

final class TitulosTest extends TestCase
{
    private Titulos $titulos;
    private Contexto $contexto;

    protected function setUp(): void
    {
        $this->contexto = new Contexto('pt-BR', 'America/Sao_Paulo');
        $tradutor = new Tradutor(Aplicacao::raiz() . '/lang', 'pt-BR', true, $this->contexto);
        $this->titulos = new Titulos($tradutor, $this->contexto);
    }

    public function testModoPadraoMostraOsDoisComADescricaoNaDica(): void
    {
        $p = $this->titulos->partes('verdandi');
        $this->assertSame('both', $p['modo']);
        $this->assertSame('Verdandi · Agora', $this->titulos->texto('verdandi'));
        $this->assertSame('o que está sendo', $p['dica']);
        $this->assertSame('Verdandi (Agora): o que está sendo', $p['rotulo']);
    }

    public function testSoTitulosMostraADescricaoEOAlternativoNaDica(): void
    {
        $p = $this->titulos->partes('verdandi', 'titles');
        $this->assertSame('Verdandi — o que está sendo', $this->titulos->texto('verdandi', 'titles'));
        $this->assertSame('Agora', $p['dica']);
    }

    public function testSoAlternativosMostraOAlternativoEOTituloNaDica(): void
    {
        $p = $this->titulos->partes('verdandi', 'alternatives');
        $this->assertSame('Agora', $this->titulos->texto('verdandi', 'alternatives'));
        $this->assertSame('Verdandi — o que está sendo', $p['dica']);
    }

    public function testSegueOModoDaPessoaEIgnoraModoInvalido(): void
    {
        $this->contexto->modoNomes = 'alternatives';
        $this->assertSame('Rotinas', $this->titulos->texto('orvalho'));
        $this->assertSame('Rotinas', $this->titulos->texto('orvalho', 'qualquer'));
    }

    public function testHtmlTrazRotuloAcessivelDicaEFoco(): void
    {
        $html = $this->titulos->html('urd', 'both');
        $this->assertStringContainsString('<span class="visually-hidden">Urd (Como foi): o que foi</span>', $html);
        $this->assertStringContainsString('data-bs-title="o que foi"', $html);
        $this->assertStringContainsString('tabindex="0"', $html);
        $this->assertStringContainsString('aria-hidden="true">Urd</span>', $html);
        $this->assertStringNotContainsString('tabindex', $this->titulos->html('urd', 'both', false));
    }

    public function testTodosOsNomesTemAsTresCamadas(): void
    {
        foreach (Titulos::CHAVES as $chave) {
            foreach (Titulos::MODOS as $modo) {
                $p = $this->titulos->partes($chave, $modo);
                $this->assertNotSame('', $p['principal']);
                $this->assertNotSame('', $p['dica']);
            }
        }
    }
}
