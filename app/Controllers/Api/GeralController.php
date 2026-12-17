<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Acesso\Convites;
use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Busca;
use App\Services\Esteira\Historico;
use App\Services\Pomodoro\Movimentos;
use App\Services\Preferencias;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/** buscar, historico_item, desfazer, preferências e, só pelas telas, convites (API e MCP -v3, 3.1 e 3.8). */
final class GeralController extends ControladorApi
{
    public function __construct(
        Tradutor $tradutor,
        private readonly Busca $busca,
        private readonly Historico $historico,
        private readonly Auditoria $auditoria,
        private readonly Preferencias $preferencias,
        private readonly Convites $convites,
        private readonly Contexto $contexto,
        private readonly RelogioDaConta $tempo,
        private readonly Eventos $eventos,
        private readonly string $urlBase,
    ) {
        parent::__construct($tradutor);
    }

    public function buscar(Pedido $pedido, Resposta $resposta): Resposta
    {
        $q = $pedido->getQueryParams();
        $limite = filter_var($q['limite'] ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limite === false) {
            throw new ErroDominio('valor_fora_da_faixa', 422, ['minimo' => 1, 'maximo' => 100], ['campo' => 'limite']);
        }
        $resultado = $this->busca->buscar($q['q'] ?? null, $limite);
        return $this->json($resposta, ['dados' => $resultado['resultados'], 'por_codigo' => $resultado['por_codigo']]);
    }

    /** @param array<string, string> $args */
    public function historico(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        [$pagina, $porPagina] = $this->paginacao($pedido);
        $resultado = $this->historico->deCodigo($this->arg($args, 'codigo'), $pagina, $porPagina);
        return $this->json($resposta, [
            'dados' => ['entidade' => $resultado['entidade'], 'mudancas' => $resultado['mudancas'], 'codigos_anteriores' => $resultado['codigos_anteriores']],
            'paginacao' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $resultado['total']],
        ]);
    }

    public function desfazer(Pedido $pedido, Resposta $resposta): Resposta
    {
        $id = filter_var($this->corpo($pedido)['auditoria_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'auditoria_id']);
        }
        $resultado = $this->auditoria->desfazer($id);
        if ($resultado['desfeita']['acao'] === Movimentos::ACAO) {
            $this->eventos->emitir('pomodoro.desfazer', ['conta_id' => $this->contexto->contaId]);
        }
        return $this->json($resposta, ['dados' => $resultado['desfeita'], 'auditoria_id' => $resultado['auditoria_id'], 'avisos' => []]);
    }

    public function verPreferencias(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->preferencias->paraApi());
    }

    public function editarPreferencias(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->preferencias->editar($this->corpo($pedido)), 'preferencias');
    }

    /** Escolhas de privacidade: só pelas telas, nunca por token. */
    public function editarPrivacidade(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->preferencias->editarPrivacidade($this->corpo($pedido)), 'privacidade');
    }

    // ---- só administrador, só pelas telas (convites nunca por token) ----

    public function listarConvites(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, array_map(fn (array $c) => [
            'id' => (int) $c['id'],
            'email' => $c['email'],
            'situacao' => $this->convites->situacao($c),
            'criado_em' => $this->tempo->iso($c['criado_em']),
            'valido_ate' => $this->tempo->iso($c['valido_ate']),
            'usado_em' => $this->tempo->iso($c['usado_em']),
            'conta_nome' => $c['conta_nome'],
        ], $this->convites->listar()));
    }

    public function criarConvite(Pedido $pedido, Resposta $resposta): Resposta
    {
        $corpo = $this->corpo($pedido);
        $dias = filter_var($corpo['dias'] ?? Convites::DIAS_PADRAO, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => Convites::DIAS_MAXIMO]]);
        if ($dias === false) {
            throw new ErroDominio('valor_fora_da_faixa', 422, ['minimo' => 1, 'maximo' => Convites::DIAS_MAXIMO], ['campo' => 'dias']);
        }
        $email = isset($corpo['email']) && is_string($corpo['email']) ? $corpo['email'] : null;
        $convite = $this->convites->gerar($this->contexto->contaId, $email, $dias);
        $auditoriaId = $this->auditoria->registrar('convite', $convite['id'], 'criar', null, [
            'email' => $email === null || trim($email) === '' ? null : trim($email),
            'valido_ate' => $convite['valido_ate']->format(\DateTimeInterface::ATOM),
        ]);
        return $this->json($resposta, ['dados' => [
            'id' => $convite['id'],
            // O link aparece uma vez só.
            'link' => $this->urlBase . '/convite/' . rawurlencode($convite['token']),
            'valido_ate' => $convite['valido_ate']->setTimezone($this->tempo->fuso())->format(\DateTimeInterface::ATOM),
        ], 'auditoria_id' => $auditoriaId, 'avisos' => []], 201);
    }
}
