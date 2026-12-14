<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Papéis (RBAC): usuario | atendente | administrador. Use junto com ExigeContaMiddleware.
 * Nenhum papel dá acesso à esteira de outra conta: isso é garantido pela camada DaConta.
 */
final class ExigePapelMiddleware implements MiddlewareInterface
{
    /** @param list<string> $papeis */
    public function __construct(
        private readonly Contexto $contexto,
        private readonly array $papeis,
    ) {
    }

    public static function administrador(Contexto $contexto): self
    {
        return new self($contexto, ['administrador']);
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        if (!in_array($this->contexto->papel(), $this->papeis, true)) {
            throw new ErroDominio('sem_permissao', 403);
        }
        return $proximo->handle($requisicao);
    }
}
