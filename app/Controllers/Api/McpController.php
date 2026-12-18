<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Mcp\ServidorMcp;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/**
 * Urdi Bifrost · a porta do MCP (POST /mcp, só por token Bearer).
 * Uma mensagem JSON-RPC por pedido; notificações recebem 202 sem corpo.
 */
final class McpController
{
    public function __construct(private readonly ServidorMcp $servidor)
    {
    }

    public function receber(Pedido $pedido, Resposta $resposta): Resposta
    {
        // O corpo JSON já vem lido pelo BodyParsingMiddleware; sem ele, tenta o texto cru.
        $mensagem = $pedido->getParsedBody();
        if (!is_array($mensagem)) {
            $mensagem = json_decode((string) $pedido->getBody(), true);
        }
        if ($mensagem === null) {
            return $this->json($resposta, ServidorMcp::erro(null, -32700, 'Parse error'));
        }

        $saida = $this->servidor->responder($mensagem, $pedido);
        if ($saida === null) {
            return $resposta->withStatus(202);
        }
        return $this->json($resposta, $saida);
    }

    /** @param array<string, mixed> $corpo */
    private function json(Resposta $resposta, array $corpo): Resposta
    {
        $resposta->getBody()->write((string) json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $resposta->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
