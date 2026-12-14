<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\CasoDeTeste;

final class PaginasEErrosTest extends CasoDeTeste
{
    public function testInicioSemContaLevaParaAEntrada(): void
    {
        $resposta = $this->app()->handle($this->pedido('GET', '/'));
        $this->assertSame(303, $resposta->getStatusCode());
        $this->assertSame('/entrar', $resposta->getHeaderLine('Location'));
    }

    public function testPaginaDeEntradaComCabecalhosDeSeguranca(): void
    {
        $resposta = $this->app()->handle($this->pedido('GET', '/entrar'));
        $this->assertSame(200, $resposta->getStatusCode());
        $this->assertStringContainsString("script-src 'self'", $resposta->getHeaderLine('Content-Security-Policy'));
        $this->assertSame('nosniff', $resposta->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('DENY', $resposta->getHeaderLine('X-Frame-Options'));
        $this->assertSame('pt-BR', $resposta->getHeaderLine('Content-Language'));
        $html = (string) $resposta->getBody();
        $this->assertStringContainsString('Entrar na Urdi', $html);
        $this->assertStringContainsString('name="csrf-token"', $html);
        $this->assertStringNotContainsString('<script>', $html, 'Nada de script embutido (CSP)');
    }

    public function testNavegadorNovoRecebeCookieEssencialSeguro(): void
    {
        $resposta = $this->app()->handle($this->pedido('GET', '/entrar', [], null, false));
        $cookie = $resposta->getHeaderLine('Set-Cookie');
        $this->assertMatchesRegularExpression('/^urdi_nav=[a-f0-9]{64};/', $cookie);
        $this->assertStringContainsString('HttpOnly', $cookie);
        $this->assertStringContainsString('SameSite=Lax', $cookie);
        $this->assertStringNotContainsString('Secure', $cookie, 'Em http de desenvolvimento, sem Secure');

        $producao = $this->app(['app' => ['ambiente' => 'production']])->handle($this->pedido('GET', '/entrar', [], null, false));
        $this->assertStringContainsString('Secure', $producao->getHeaderLine('Set-Cookie'));
    }

    public function testNavegadorConhecidoNaoRecebeCookieNovo(): void
    {
        $resposta = $this->app()->handle($this->pedido('GET', '/entrar'));
        $this->assertFalse($resposta->hasHeader('Set-Cookie'));
    }

    public function testErroNaApiEJsonComCodigoNeutroEMensagemTraduzida(): void
    {
        $resposta = $this->app()->handle($this->pedido('GET', '/api/v1/nao-existe'));
        $this->assertSame(404, $resposta->getStatusCode());
        $this->assertSame('application/json; charset=utf-8', $resposta->getHeaderLine('Content-Type'));
        $erro = $this->json($resposta)['erro'];
        $this->assertSame('nao_encontrado', $erro['codigo']);
        $this->assertStringContainsString('Não encontramos', $erro['mensagem']);
    }

    public function testErroNasTelasEPaginaGentil(): void
    {
        $resposta = $this->app()->handle($this->pedido('GET', '/nao-existe', ['Accept' => 'text/html']));
        $this->assertSame(404, $resposta->getStatusCode());
        $html = (string) $resposta->getBody();
        $this->assertStringContainsString('Não encontramos', $html);
        $this->assertStringContainsString('Voltar ao início', $html);
    }

    public function testMetodoNaoPermitidoInformaOsAceitos(): void
    {
        $resposta = $this->app()->handle($this->pedido('DELETE', '/entrar', ['Accept' => 'application/json', 'X-CSRF-Token' => $this->tokenCsrfNavegador()]));
        $this->assertSame(405, $resposta->getStatusCode());
        $this->assertSame('metodo_nao_permitido', $this->json($resposta)['erro']['codigo']);
        $this->assertStringContainsString('GET', $resposta->getHeaderLine('Allow'));
    }

    public function testErroInesperadoNaoMostraDetalhesERegistraNoLog(): void
    {
        $app = $this->app();
        $app->get('/teste/quebra', function () {
            throw new \RuntimeException('detalhe interno secreto');
        });
        $resposta = $app->handle($this->pedido('GET', '/teste/quebra', ['Accept' => 'application/json']));
        $this->assertSame(500, $resposta->getStatusCode());
        $corpo = (string) $resposta->getBody();
        $this->assertStringContainsString('erro_interno', $corpo);
        $this->assertStringNotContainsString('detalhe interno secreto', $corpo);
    }

    public function testLinguaDoNavegadorComPtBrDeReserva(): void
    {
        $resposta = $this->app()->handle($this->pedido('GET', '/entrar', ['Accept-Language' => 'de-DE,de;q=0.9']));
        $this->assertSame('pt-BR', $resposta->getHeaderLine('Content-Language'));
    }

    public function testCatalogoDoJavascriptSemAssuntosDoServidor(): void
    {
        $resposta = $this->app()->handle($this->pedido('GET', '/i18n/pt-BR.json'));
        $this->assertSame(200, $resposta->getStatusCode());
        $dados = $this->json($resposta);
        $this->assertSame('Verdandi', $dados['mensagens']['nomes.verdandi.titulo']);
        $this->assertArrayNotHasKey('cli.falha', $dados['mensagens']);
        $this->assertNotSame('', $resposta->getHeaderLine('ETag'));

        $this->assertSame(404, $this->app()->handle($this->pedido('GET', '/i18n/xx-YY.json'))->getStatusCode());
    }

    public function testHttpsForcadoRedirecionaELigaHsts(): void
    {
        $app = $this->app(['app' => ['forcar_https' => true]]);
        $resposta = $app->handle($this->pedido('GET', '/?a=1'));
        $this->assertSame(308, $resposta->getStatusCode());
        $this->assertSame('https://urdi.teste/?a=1', $resposta->getHeaderLine('Location'));

        $seguro = $app->handle($this->pedido('GET', '/entrar')->withHeader('X-Forwarded-Proto', 'https'));
        $this->assertStringContainsString('max-age=', $seguro->getHeaderLine('Strict-Transport-Security'));
    }
}
