<?php

declare(strict_types=1);

namespace Tests;

use App\Aplicacao;
use App\Suporte\Http\Csrf;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Base dos testes: monta a aplicação com configuração de teste e faz pedidos em memória.
 */
abstract class CasoDeTeste extends TestCase
{
    protected const SEGREDO = 'segredo-de-teste-0123456789abcdef0123456789abcdef0123456789abcd';
    protected const NAVEGADOR = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    /** @param array<string, mixed> $sobrepor */
    protected function config(array $sobrepor = []): array
    {
        return Aplicacao::configuracao(array_replace_recursive([
            'app' => [
                'ambiente' => 'testing',
                'debug' => false,
                'segredo' => self::SEGREDO,
                'forcar_https' => false,
                'idioma_padrao' => 'pt-BR',
                'fuso_padrao' => 'America/Sao_Paulo',
            ],
            // Sem banco de métricas por padrão: os testes nunca escrevem no de desenvolvimento.
            'metricas' => ['ativas' => false],
            'cookies' => ['sessao' => 'urdi_sessao', 'navegador' => 'urdi_nav', 'dominio' => '', 'seguro' => 'auto'],
        ], $sobrepor));
    }

    /** @param array<string, mixed> $sobrepor */
    protected function app(array $sobrepor = [], array $definicoes = []): App
    {
        return Aplicacao::criar($this->config($sobrepor), $definicoes);
    }

    /** @param array<string, string> $cabecalhos */
    protected function pedido(string $metodo, string $caminho, array $cabecalhos = [], ?array $corpo = null, bool $comNavegador = true): ServerRequestInterface
    {
        $pedido = (new ServerRequestFactory())->createServerRequest($metodo, 'http://urdi.teste' . $caminho, ['REMOTE_ADDR' => '203.0.113.7']);
        parse_str((string) parse_url($caminho, PHP_URL_QUERY), $query);
        $pedido = $pedido->withQueryParams($query);
        foreach ($cabecalhos as $nome => $valor) {
            $pedido = $pedido->withHeader($nome, $valor);
        }
        if ($comNavegador) {
            $pedido = $pedido->withCookieParams(['urdi_nav' => self::NAVEGADOR]);
        }
        if ($corpo !== null) {
            $pedido = $pedido->withParsedBody($corpo);
        }
        return $pedido;
    }

    protected function tokenCsrfNavegador(): string
    {
        return (new Csrf(self::SEGREDO))->token('nav:' . self::NAVEGADOR);
    }

    /** @return array<string, mixed> */
    protected function json(ResponseInterface $resposta): array
    {
        return json_decode((string) $resposta->getBody(), true, 64, JSON_THROW_ON_ERROR);
    }
}
