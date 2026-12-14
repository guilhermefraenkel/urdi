<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Rotas que só existem fora de produção, para conferir o esqueleto à mão.
 */
final class DesenvolvimentoController
{
    public function __construct(private readonly Tradutor $tradutor)
    {
    }

    /** Responde "ok" a um POST que passou pela proteção CSRF. Não grava nada. */
    public function eco(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $resposta->getBody()->write((string) json_encode(
            ['ok' => true, 'mensagem' => $this->tradutor->t('inicio.csrf.aceito')],
            JSON_UNESCAPED_UNICODE,
        ));
        return $resposta->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
