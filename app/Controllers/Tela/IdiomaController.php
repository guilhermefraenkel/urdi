<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Suporte\Erros\ErroDominio;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Entrega ao JavaScript o catálogo de traduções de uma língua, já completado com o pt-BR.
 */
final class IdiomaController
{
    public function __construct(private readonly Tradutor $tradutor)
    {
    }

    /** @param array<string, string> $args */
    public function catalogo(ServerRequestInterface $requisicao, ResponseInterface $resposta, array $args): ResponseInterface
    {
        $idioma = $args['idioma'];
        if (!$this->tradutor->disponivel($idioma, true)) {
            throw new ErroDominio('idioma_indisponivel', 404);
        }

        $mensagens = $this->tradutor->catalogoCompleto($idioma);
        $corpo = (string) json_encode(
            ['idioma' => $idioma, 'locale' => str_replace('_', '-', $this->tradutor->locale($idioma)), 'mensagens' => $mensagens],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
        $etag = '"' . substr(md5($corpo), 0, 16) . '"';

        if ($requisicao->getHeaderLine('If-None-Match') === $etag) {
            return $resposta->withStatus(304)->withHeader('ETag', $etag);
        }

        $resposta->getBody()->write($corpo);
        return $resposta
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('ETag', $etag)
            ->withHeader('Cache-Control', 'public, max-age=86400');
    }
}
