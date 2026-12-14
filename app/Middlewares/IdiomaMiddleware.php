<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Suporte\Contexto;
use App\Suporte\Idioma\NegociadorIdioma;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Define a língua da requisição: a gravada na conta; antes do login, a do navegador
 * (Accept-Language), com pt-BR como reserva. Fora de produção, ?idioma= permite
 * escolher qualquer língua instalada, inclusive a pseudo-língua de teste.
 */
final class IdiomaMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly Tradutor $tradutor,
        private readonly Contexto $contexto,
        private readonly bool $producao,
    ) {
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        $pedido = $requisicao->getQueryParams()['idioma'] ?? null;
        if (!$this->producao && is_string($pedido) && $this->tradutor->disponivel($pedido, true)) {
            $this->contexto->idioma = $pedido;
        } elseif ($this->contexto->idiomaConta !== null && $this->tradutor->disponivel($this->contexto->idiomaConta, !$this->producao)) {
            $this->contexto->idioma = $this->contexto->idiomaConta;
        } else {
            $this->contexto->idioma = NegociadorIdioma::escolher(
                $requisicao->getHeaderLine('Accept-Language'),
                $this->tradutor->idiomasDisponiveis(),
                $this->tradutor->padrao(),
            );
        }

        return $proximo->handle($requisicao)
            ->withHeader('Content-Language', $this->contexto->idioma)
            ->withAddedHeader('Vary', 'Accept-Language');
    }
}
