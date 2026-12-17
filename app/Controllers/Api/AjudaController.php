<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Ajuda\Dicas;
use App\Services\Ajuda\Fichas;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/** Bragi · as fichas para o painel de ajuda (só pela porta das telas). */
final class AjudaController extends ControladorApi
{
    public function __construct(Tradutor $tradutor, private readonly Fichas $fichas, private readonly Dicas $dicas)
    {
        parent::__construct($tradutor);
    }

    public function buscar(Pedido $pedido, Resposta $resposta): Resposta
    {
        $q = $pedido->getQueryParams()['q'] ?? '';
        return $this->dados($resposta, $this->fichas->buscar(is_string($q) ? mb_substr($q, 0, 100) : ''));
    }

    /** @param array<string, string> $args */
    public function ver(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->dados($resposta, $this->fichas->ver($this->arg($args, 'chave')));
    }

    /** @param array<string, string> $args */
    public function marcarVista(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $this->dicas->marcarVista($this->arg($args, 'chave'));
        return $this->dados($resposta, ['vista' => true]);
    }
}
