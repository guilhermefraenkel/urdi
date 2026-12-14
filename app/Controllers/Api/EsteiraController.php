<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Esteira\Areas;
use App\Services\Esteira\Itens;
use App\Services\Esteira\Registro;
use App\Services\Esteira\Tags;
use App\Services\Esteira\Tarefas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/**
 * Áreas, ACs, projetos, agrupadores, tags, registro e "vi hoje" (API e MCP -v3, 3.2).
 * Toda a regra está nos serviços: aqui só se traduz o pedido HTTP.
 */
final class EsteiraController extends ControladorApi
{
    public function __construct(
        Tradutor $tradutor,
        private readonly Areas $areas,
        private readonly Itens $itens,
        private readonly Tarefas $tarefas,
        private readonly Registro $registro,
        private readonly Tags $tags,
    ) {
        parent::__construct($tradutor);
    }

    // ---- áreas ----

    public function listarAreas(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->areas->listar($this->marcado($pedido, 'arquivadas')));
    }

    public function areasSugeridas(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->areas->sugeridas());
    }

    /** @param array<string, string> $args */
    public function verArea(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->dados($resposta, $this->areas->apresentar($this->areas->porCodigo($this->arg($args, 'codigo'))));
    }

    public function criarArea(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->areas->criar($this->corpo($pedido)), 'area', 201);
    }

    /** @param array<string, string> $args */
    public function editarArea(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->areas->editar($this->arg($args, 'codigo'), $this->corpo($pedido)), 'area');
    }

    // ---- itens ----

    public function listarItens(Pedido $pedido, Resposta $resposta): Resposta
    {
        [$pagina, $porPagina] = $this->paginacao($pedido);
        $q = $pedido->getQueryParams();
        $filtros = array_intersect_key($q, array_flip(['tipo', 'status', 'area', 'tag', 'agrupador', 'ac_vinculada', 'busca', 'area_primeiro']));
        $resultado = $this->itens->listar($filtros, (string) ($q['ordem'] ?? 'codigo'), $pagina, $porPagina);
        return $this->lista($resposta, $resultado['itens'], $pagina, $porPagina, $resultado['total']);
    }

    /** ver_item: o item, as tarefas e o registro recente. @param array<string, string> $args */
    public function verItem(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $achado = $this->itens->porCodigo($this->arg($args, 'codigo'));
        $item = $this->itens->apresentar($achado['linha']);
        $id = (int) $achado['linha']['id'];
        $item['tarefas'] = $item['tipo'] === 'agrupador' ? [] : $this->tarefas->doItem($id);
        $item['registro'] = $item['tipo'] === 'agrupador' ? [] : $this->registro->doItem($id);
        if ($item['tipo'] === 'agrupador') {
            $item['projetos'] = $this->itens->listar(['agrupador' => (string) $item['codigo']], 'codigo', 1, self::POR_PAGINA_MAXIMO)['itens'];
        }
        return $this->json($resposta, [
            'dados' => $item,
            'avisos' => $this->avisos($this->avisoDeLugar($achado['mudou_de_lugar'], $achado['codigo_procurado'], $item['codigo_fragmentado'])),
        ]);
    }

    public function criarItem(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->itens->criar($this->corpo($pedido)), 'item', 201);
    }

    /** @param array<string, string> $args */
    public function editarItem(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->itens->editar($this->arg($args, 'codigo'), $this->corpo($pedido)), 'item');
    }

    /** @param array<string, string> $args */
    public function mudarStatusItem(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $corpo = $this->corpo($pedido);
        return $this->gravacao($resposta, $this->itens->mudarStatus($this->arg($args, 'codigo'), $corpo['status'] ?? null, $corpo['decisao_tarefas'] ?? null), 'item');
    }

    /** @param array<string, string> $args */
    public function moverItem(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->itens->mover($this->arg($args, 'codigo'), $this->corpo($pedido)), 'item');
    }

    /** @param array<string, string> $args */
    public function registrarAndamento(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->registro->registrarAndamento($this->arg($args, 'codigo'), $this->corpo($pedido)['texto'] ?? null), 'registro', 201);
    }

    /** "vi hoje" de uma AC, de um projeto ou de uma tarefa. @param array<string, string> $args */
    public function viHoje(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $resultado = $this->registro->viHoje($this->arg($args, 'codigo'));
        return $this->gravacao($resposta, $resultado, 'registro', $resultado['ja_registrado'] ? 200 : 201);
    }

    /** @param array<string, string> $args */
    public function marcarTags(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $corpo = $this->corpo($pedido);
        if (!array_key_exists('tags', $corpo)) {
            throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'tags']);
        }
        return $this->gravacao($resposta, $this->tags->marcar($this->arg($args, 'codigo'), $corpo['tags']), 'item');
    }

    // ---- tags ----

    public function listarTags(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->tags->listar($this->marcado($pedido, 'arquivadas')));
    }

    public function criarTag(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->tags->criar($this->corpo($pedido)), 'tag', 201);
    }

    /** @param array<string, string> $args */
    public function editarTag(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->tags->editar((int) $args['id'], $this->corpo($pedido)), 'tag');
    }

    /** @param array<string, string> $args */
    public function arquivarTag(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $corpo = $this->corpo($pedido);
        $arquivada = !array_key_exists('arquivada', $corpo) || filter_var($corpo['arquivada'], FILTER_VALIDATE_BOOL);
        return $this->gravacao($resposta, $this->tags->arquivar((int) $args['id'], $arquivada), 'tag');
    }
}
