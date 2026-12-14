<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Esteira\Rotinas;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/** Orvalho · rotinas e o checklist (API e MCP -v3, 3.4). */
final class RotinasController extends ControladorApi
{
    public function __construct(Tradutor $tradutor, private readonly Rotinas $rotinas)
    {
        parent::__construct($tradutor);
    }

    public function listar(Pedido $pedido, Resposta $resposta): Resposta
    {
        [$pagina, $porPagina] = $this->paginacao($pedido);
        $filtros = array_intersect_key($pedido->getQueryParams(), array_flip(['status', 'ac', 'area', 'na_fila']));
        $resultado = $this->rotinas->listar($filtros, $pagina, $porPagina);
        return $this->lista($resposta, $resultado['rotinas'], $pagina, $porPagina, $resultado['total']);
    }

    /** @param array<string, string> $args */
    public function ver(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->dados($resposta, $this->rotinas->apresentar($this->rotinas->porCodigo($this->arg($args, 'codigo'))));
    }

    public function criar(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->criar($this->corpo($pedido)), 'rotina', 201);
    }

    /** @param array<string, string> $args */
    public function editar(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->editar($this->arg($args, 'codigo'), $this->corpo($pedido)), 'rotina');
    }

    /** @param array<string, string> $args */
    public function fechar(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->fechar($this->arg($args, 'codigo'), $this->corpo($pedido)), 'rotina');
    }

    /** @param array<string, string> $args */
    public function aceitarOferta(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->aceitarOferta($this->arg($args, 'codigo')), 'rotina');
    }

    /** @param array<string, string> $args */
    public function mudarStatus(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $corpo = $this->corpo($pedido);
        return $this->gravacao($resposta, $this->rotinas->mudarStatus($this->arg($args, 'codigo'), $corpo['status'] ?? null, $corpo['decisao_recalcular'] ?? null), 'rotina');
    }

    /** @param array<string, string> $args */
    public function fechamentos(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        [$pagina, $porPagina] = $this->paginacao($pedido);
        $resultado = $this->rotinas->fechamentos($this->arg($args, 'codigo'), $pagina, $porPagina);
        return $this->lista($resposta, $resultado['fechamentos'], $pagina, $porPagina, $resultado['total']);
    }

    /** @param array<string, string> $args */
    public function criarPasso(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->criarPasso($this->arg($args, 'codigo'), $this->corpo($pedido)['texto'] ?? null), 'passo', 201);
    }

    /** @param array<string, string> $args */
    public function editarPasso(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->editarPasso($this->arg($args, 'codigo'), (int) $args['passo'], $this->corpo($pedido)['texto'] ?? null), 'passo');
    }

    /** @param array<string, string> $args */
    public function marcarPasso(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->marcarPasso($this->arg($args, 'codigo'), (int) $args['passo'], $this->corpo($pedido)['feito'] ?? true), 'passo');
    }

    /** @param array<string, string> $args */
    public function arquivarPasso(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->arquivarPasso($this->arg($args, 'codigo'), (int) $args['passo']), 'passo');
    }

    /** @param array<string, string> $args */
    public function reordenarPassos(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->rotinas->reordenarPassos($this->arg($args, 'codigo'), $this->corpo($pedido)['passos'] ?? null), 'rotina');
    }
}
