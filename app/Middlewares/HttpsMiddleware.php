<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Suporte\Http\Cookies;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * HTTPS em todo o sistema (APP_FORCAR_HTTPS=true): redireciona o que chega por HTTP
 * e liga o HSTS nas respostas seguras.
 */
final class HttpsMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly ResponseFactoryInterface $respostas,
        private readonly bool $forcar,
    ) {
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        if (!$this->forcar) {
            return $proximo->handle($requisicao);
        }
        if (!Cookies::requisicaoSegura($requisicao)) {
            $destino = (string) $requisicao->getUri()->withScheme('https')->withPort(null);
            return $this->respostas->createResponse(308)->withHeader('Location', $destino);
        }
        return $proximo->handle($requisicao)
            ->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
