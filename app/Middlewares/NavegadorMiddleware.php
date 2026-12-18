<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Suporte\Http\Cookies;
use App\Suporte\Http\Csrf;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Identificador aleatório do navegador, num cookie essencial (sem rastreio, sem IP).
 * Serve ao vínculo do CSRF antes do login e, na Fase 2, para ligar o código de acesso
 * ao navegador que o pediu. Pedidos da API por token não recebem cookie.
 */
final class NavegadorMiddleware implements MiddlewareInterface
{
    public const ATRIBUTO = 'navegador_id';
    private const VALIDADE = 400 * 86400;

    public function __construct(
        private readonly Cookies $cookies,
        private readonly string $nomeCookie,
    ) {
    }

    /** A API de integração e o servidor MCP: só por token Bearer, nunca pelo cookie. */
    public static function caminhoPorToken(ServerRequestInterface $requisicao): bool
    {
        $caminho = $requisicao->getUri()->getPath();
        return str_starts_with($caminho, '/api/') || $caminho === '/mcp';
    }

    public static function porToken(ServerRequestInterface $requisicao): bool
    {
        return self::caminhoPorToken($requisicao)
            && preg_match('/^Bearer\s+\S/i', $requisicao->getHeaderLine('Authorization')) === 1;
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        if (self::porToken($requisicao)) {
            return $proximo->handle($requisicao);
        }

        $id = $this->cookies->ler($requisicao, $this->nomeCookie);
        $novo = $id === null || preg_match('/^[a-f0-9]{64}$/', $id) !== 1;
        if ($novo) {
            $id = bin2hex(random_bytes(32));
        }

        $requisicao = $requisicao
            ->withAttribute(self::ATRIBUTO, $id)
            ->withAttribute(Csrf::ATRIBUTO_VINCULO, 'nav:' . $id);

        $resposta = $proximo->handle($requisicao);
        return $novo
            ? $this->cookies->definir($resposta, $requisicao, $this->nomeCookie, $id, self::VALIDADE)
            : $resposta;
    }
}
