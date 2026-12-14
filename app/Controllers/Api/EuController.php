<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Middlewares\AutenticacaoMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** GET /api/v1/eu: a conta dona do token (serve para conferir se o token funciona). */
final class EuController
{
    public function eu(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $conta = $requisicao->getAttribute(AutenticacaoMiddleware::ATRIBUTO_CONTA);
        $token = $requisicao->getAttribute(AutenticacaoMiddleware::ATRIBUTO_TOKEN);
        $resposta->getBody()->write((string) json_encode([
            'conta' => [
                'nome' => $conta['nome'],
                'email' => $conta['email'],
                'idioma' => $conta['idioma'],
                'fuso_horario' => $conta['fuso_horario'],
            ],
            'token' => [
                'nome' => $token['nome'],
                'permissao' => $token['permissao'],
            ],
        ], JSON_UNESCAPED_UNICODE));
        return $resposta->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
