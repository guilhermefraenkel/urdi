<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Erros\ManipuladorErros;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Rotas que exigem conta: nas telas, leva para a entrada; na API, 401 nao_autenticado. */
final class ExigeContaMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly Contexto $contexto,
        private readonly ResponseFactoryInterface $respostas,
    ) {
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        if ($this->contexto->contaId !== null) {
            return $proximo->handle($requisicao);
        }
        if ($requisicao->getMethod() === 'GET' && !ManipuladorErros::querJson($requisicao)) {
            return $this->respostas->createResponse(303)->withHeader('Location', '/entrar');
        }
        throw new ErroDominio('nao_autenticado', 401);
    }
}
