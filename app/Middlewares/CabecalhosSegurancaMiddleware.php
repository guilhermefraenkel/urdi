<?php

declare(strict_types=1);

namespace App\Middlewares;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Cabeçalhos de segurança em todas as respostas. A política de conteúdo só aceita
 * arquivos da própria Urdi: nenhum script, estilo ou fonte de terceiros, nada embutido.
 */
final class CabecalhosSegurancaMiddleware implements MiddlewareInterface
{
    private const POLITICA = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
        . "font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        $resposta = $proximo->handle($requisicao)
            ->withHeader('Content-Security-Policy', self::POLITICA)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'same-origin')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), interest-cohort=()')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin');

        if (!$resposta->hasHeader('Cache-Control')) {
            $resposta = $resposta->withHeader('Cache-Control', 'no-store');
        }
        return $resposta;
    }
}
