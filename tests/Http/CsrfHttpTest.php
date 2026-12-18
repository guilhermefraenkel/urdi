<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\CasoDeTeste;

/**
 * Critério 6: toda rota que altera dados recusa pedidos sem token CSRF válido (403, nada gravado).
 * O teste percorre TODAS as rotas registradas: rota nova entra no teste sozinha.
 * Exceção: o servidor MCP (POST /mcp), que só aceita token Bearer e nunca lê o cookie, como a API;
 * sem token ele responde 401 (o começo do OAuth do MCP), conferido em testMcpSemTokenRecusaSemCsrf.
 */
final class CsrfHttpTest extends CasoDeTeste
{
    private const METODOS_QUE_ALTERAM = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** @return list<array{0: string, 1: string}> */
    private function rotasQueAlteram(): array
    {
        $app = $this->app();
        $rotas = [];
        foreach ($app->getRouteCollector()->getRoutes() as $rota) {
            foreach ($rota->getMethods() as $metodo) {
                if (in_array($metodo, self::METODOS_QUE_ALTERAM, true) && $rota->getPattern() !== '/mcp') {
                    $caminho = self::preencher($rota->getPattern());
                    $rotas[] = [$metodo, $caminho];
                }
            }
        }
        return $rotas;
    }

    /** Troca cada {parametro:regra} por um valor que a regra aceita (a rota precisa existir). */
    private static function preencher(string $padrao): string
    {
        return (string) preg_replace_callback('/\{(\w+)(?::((?:[^{}]|\{[^{}]*\})+))?\}/', static function (array $m): string {
            $regra = $m[2] ?? '[^/]+';
            foreach (['1', str_repeat('a', 32), 'pt-BR'] as $valor) {
                if (preg_match('#^(?:' . $regra . ')$#', $valor)) {
                    return $valor;
                }
            }
            throw new \RuntimeException("Sem valor de teste para {$m[0]}");
        }, $padrao);
    }

    public function testTodaRotaQueAlteraDadosRecusaPedidoSemToken(): void
    {
        $rotas = $this->rotasQueAlteram();
        $this->assertNotEmpty($rotas);
        foreach ($rotas as [$metodo, $caminho]) {
            $resposta = $this->app()->handle($this->pedido($metodo, $caminho, ['Accept' => 'application/json'], []));
            $this->assertSame(403, $resposta->getStatusCode(), "{$metodo} {$caminho} sem token");
            $this->assertSame('csrf_invalido', $this->json($resposta)['erro']['codigo']);
        }
    }

    public function testTodaRotaQueAlteraDadosRecusaTokenInvalido(): void
    {
        $outro = (new \App\Suporte\Http\Csrf(self::SEGREDO))->token('nav:outro-navegador');
        foreach ($this->rotasQueAlteram() as [$metodo, $caminho]) {
            foreach (['abc', $outro] as $token) {
                $resposta = $this->app()->handle($this->pedido($metodo, $caminho, ['Accept' => 'application/json', 'X-CSRF-Token' => $token], []));
                $this->assertSame(403, $resposta->getStatusCode(), "{$metodo} {$caminho} token inválido");
            }
        }
    }

    public function testMcpSemTokenRecusaSemCsrf(): void
    {
        $ping = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];
        foreach ([[], ['X-CSRF-Token' => 'abc']] as $extra) {
            $resposta = $this->app()->handle($this->pedido('POST', '/mcp', ['Accept' => 'application/json'] + $extra, $ping));
            $this->assertSame(401, $resposta->getStatusCode());
            $this->assertSame('nao_autenticado', $this->json($resposta)['erro']['codigo']);
        }
    }

    public function testSemCookieDoNavegadorNaoHaComoValidar(): void
    {
        $resposta = $this->app()->handle($this->pedido('POST', '/dev/eco', ['X-CSRF-Token' => $this->tokenCsrfNavegador()], [], false));
        $this->assertSame(403, $resposta->getStatusCode());
    }

    public function testTokenValidoPeloCabecalhoOuPeloFormularioPassa(): void
    {
        $porCabecalho = $this->app()->handle($this->pedido('POST', '/dev/eco', ['X-CSRF-Token' => $this->tokenCsrfNavegador()], []));
        $this->assertSame(200, $porCabecalho->getStatusCode());
        $this->assertTrue($this->json($porCabecalho)['ok']);

        $porFormulario = $this->app()->handle($this->pedido('POST', '/dev/eco', [], ['_csrf' => $this->tokenCsrfNavegador()]));
        $this->assertSame(200, $porFormulario->getStatusCode());
    }

    public function testRecusaNaoExecutaARota(): void
    {
        $app = $this->app();
        $executou = false;
        $app->post('/teste/grava', function ($req, $res) use (&$executou) {
            $executou = true;
            return $res;
        });
        $resposta = $app->handle($this->pedido('POST', '/teste/grava', [], []));
        $this->assertSame(403, $resposta->getStatusCode());
        $this->assertFalse($executou, 'Nada pode ser gravado sem token');
    }

    public function testApiPorTokenBearerNaoUsaCsrfNemRecebeCookie(): void
    {
        $app = $this->app();
        $app->post('/api/v1/teste', function ($req, $res) {
            $res->getBody()->write('{"ok":true}');
            return $res;
        });
        // Sem CSRF: quem decide é o token (aqui, um token que não existe: 401, e não 403 de CSRF).
        $resposta = $app->handle($this->pedido('POST', '/api/v1/teste', ['Authorization' => 'Bearer qualquer', 'Accept' => 'application/json'], [], false));
        $this->assertSame(401, $resposta->getStatusCode());
        $this->assertSame('nao_autenticado', $this->json($resposta)['erro']['codigo']);
        $this->assertFalse($resposta->hasHeader('Set-Cookie'));
    }

    public function testBearerForaDaApiNaoDispensaOCsrf(): void
    {
        $resposta = $this->app()->handle($this->pedido('POST', '/dev/eco', ['Authorization' => 'Bearer qualquer'], []));
        $this->assertSame(403, $resposta->getStatusCode());
    }

    public function testRotaDeDesenvolvimentoNaoExisteEmProducao(): void
    {
        $app = $this->app(['app' => ['ambiente' => 'production']]);
        $padroes = array_map(static fn ($r) => $r->getPattern(), $app->getRouteCollector()->getRoutes());
        $this->assertNotContains('/dev/eco', $padroes);
    }
}
