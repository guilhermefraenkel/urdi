<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Esteira\Tarefas;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/** Tarefas e passos (API e MCP -v3, 3.3). */
final class TarefasController extends ControladorApi
{
    public function __construct(Tradutor $tradutor, private readonly Tarefas $tarefas)
    {
        parent::__construct($tradutor);
    }

    public function criar(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->criar($this->corpo($pedido)), 'tarefa', 201);
    }

    /** @param array<string, string> $args */
    public function ver(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $linha = $this->tarefas->porCodigo($this->arg($args, 'codigo'));
        $tarefa = $this->tarefas->apresentar($linha);
        $tarefa['lista_de_passos'] = $this->tarefas->passos((int) $linha['id']);
        return $this->dados($resposta, $tarefa);
    }

    /** @param array<string, string> $args */
    public function editar(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->editar($this->arg($args, 'codigo'), $this->corpo($pedido)), 'tarefa');
    }

    /** @param array<string, string> $args */
    public function mudarStatus(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->mudarStatus($this->arg($args, 'codigo'), $this->corpo($pedido)['status'] ?? null), 'tarefa');
    }

    /** @param array<string, string> $args */
    public function mover(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->mover($this->arg($args, 'codigo'), $this->corpo($pedido)['item'] ?? null), 'tarefa');
    }

    /** @param array<string, string> $args */
    public function criarPasso(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->criarPasso($this->arg($args, 'codigo'), $this->corpo($pedido)['texto'] ?? null), 'passo', 201);
    }

    /** @param array<string, string> $args */
    public function editarPasso(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->editarPasso($this->arg($args, 'codigo'), (int) $args['passo'], $this->corpo($pedido)['texto'] ?? null), 'passo');
    }

    /** @param array<string, string> $args */
    public function marcarPasso(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->marcarPasso($this->arg($args, 'codigo'), (int) $args['passo'], $this->corpo($pedido)['feito'] ?? true), 'passo');
    }

    /** @param array<string, string> $args */
    public function arquivarPasso(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->arquivarPasso($this->arg($args, 'codigo'), (int) $args['passo']), 'passo');
    }

    /** @param array<string, string> $args */
    public function reordenarPassos(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tarefas->reordenarPassos($this->arg($args, 'codigo'), $this->corpo($pedido)['passos'] ?? null), 'passos');
    }
}
