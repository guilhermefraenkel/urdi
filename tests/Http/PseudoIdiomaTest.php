<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\CasoDeTeste;
use Tests\VerificaPseudoIdioma;

/** Critério 2, telas de visitante. As telas com conta aberta estão em Integracao/Acesso/TelasNaLinguaDeTesteTest. */
final class PseudoIdiomaTest extends CasoDeTeste
{
    use VerificaPseudoIdioma;

    protected function tearDown(): void
    {
        $this->apagarPseudoIdioma();
    }

    public function testTodosOsTextosDasTelasDeVisitanteTrocamNaLinguaDeTeste(): void
    {
        $app = $this->app(['caminhos' => ['idiomas' => $this->pastaComPseudoIdioma()]]);
        foreach (['/entrar?idioma=qps', '/senha/esqueci?idioma=qps', '/dev/esqueleto?idioma=qps', '/nao-existe?idioma=qps'] as $caminho) {
            $resposta = $app->handle($this->pedido('GET', $caminho, ['Accept' => 'text/html']));
            $this->assertSame('qps', $resposta->getHeaderLine('Content-Language'), $caminho);
            $this->assertSame([], $this->textosFixos((string) $resposta->getBody()), "Textos fixos em {$caminho}");
        }
    }

    public function testEtapasDaEntradaTambemTrocam(): void
    {
        $app = $this->app(['caminhos' => ['idiomas' => $this->pastaComPseudoIdioma()]]);
        foreach (['opcoes', 'senha'] as $etapa) {
            $pedido = $this->pedido('POST', '/entrar?idioma=qps', ['Accept' => 'text/html', 'X-CSRF-Token' => $this->tokenCsrfNavegador()], ['email' => 'ana@exemplo.test', 'etapa' => $etapa]);
            $this->assertSame([], $this->textosFixos((string) $app->handle($pedido)->getBody()), "Textos fixos na etapa {$etapa}");
        }
        $semEmail = $this->pedido('POST', '/entrar?idioma=qps', ['Accept' => 'text/html', 'X-CSRF-Token' => $this->tokenCsrfNavegador()], ['email' => 'sem-arroba']);
        $this->assertSame([], $this->textosFixos((string) $app->handle($semEmail)->getBody()), 'Textos fixos na mensagem de erro');
    }

    public function testDatasENumerosSeguemOFormatoDaLingua(): void
    {
        $app = $this->app(['caminhos' => ['idiomas' => $this->pastaComPseudoIdioma()]]);
        $html = (string) $app->handle($this->pedido('GET', '/dev/esqueleto?idioma=qps'))->getBody();
        $this->assertStringContainsString('1,234,567.89', $html);
        $ptBr = (string) $this->app()->handle($this->pedido('GET', '/dev/esqueleto'))->getBody();
        $this->assertStringContainsString('1.234.567,89', $ptBr);
    }
}
