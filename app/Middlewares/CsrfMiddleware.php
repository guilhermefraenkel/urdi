<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Suporte\Erros\ErroDominio;
use App\Suporte\Http\Csrf;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Toda requisição que altera dados (POST, PUT, PATCH, DELETE) precisa de token CSRF
 * válido, no cabeçalho X-CSRF-Token (JavaScript) ou no campo _csrf (formulários).
 * Sem token ou com token inválido: 403 e nada é gravado.
 * Exceção: a API de integração (/api/ com token Bearer), que não usa cookie de sessão
 * e por isso não é alcançável por CSRF; quem a autentica recusa o cookie (Fase 2).
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    private const METODOS_SEGUROS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly Csrf $csrf)
    {
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        if (in_array(strtoupper($requisicao->getMethod()), self::METODOS_SEGUROS, true)
            || NavegadorMiddleware::porToken($requisicao)
            || $requisicao->getUri()->getPath() === '/mcp') { // só por token: o cookie nem é lido
            return $proximo->handle($requisicao);
        }

        $token = $requisicao->getHeaderLine(Csrf::CABECALHO);
        if ($token === '') {
            $corpo = $requisicao->getParsedBody();
            $token = is_array($corpo) && is_string($corpo[Csrf::CAMPO] ?? null) ? $corpo[Csrf::CAMPO] : '';
        }

        $vinculo = $requisicao->getAttribute(Csrf::ATRIBUTO_VINCULO);
        if (!$this->csrf->valido(is_string($vinculo) ? $vinculo : null, $token)) {
            throw new ErroDominio('csrf_invalido', 403);
        }

        return $proximo->handle($requisicao);
    }
}
