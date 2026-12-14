<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Suporte\Contexto;
use App\Suporte\Idioma\Titulos;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Relogio;
use App\Suporte\Visao\Visao;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Rotas que só existem fora de produção, para conferir o esqueleto à mão.
 */
final class DesenvolvimentoController
{
    public function __construct(
        private readonly Tradutor $tradutor,
        private readonly Visao $visao,
        private readonly Contexto $contexto,
        private readonly Relogio $relogio,
    ) {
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

    /** A demonstração da Fase 1: títulos nos três modos, língua, formatos e CSRF. */
    public function esqueleto(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $modo = $requisicao->getQueryParams()['modo'] ?? null;
        if (is_string($modo) && Titulos::modoValido($modo)) {
            $this->contexto->modoNomes = $modo; // GET não grava nada: vale só para esta página
        }
        $idiomas = [];
        foreach ($this->tradutor->idiomasDisponiveis(true) as $codigo) {
            $idiomas[$codigo] = (string) ($this->tradutor->meta($codigo)['nome'] ?? $codigo);
        }
        return $this->visao->renderizar($resposta, $requisicao, 'inicio/esqueleto', [
            'agora' => $this->relogio->agora(),
            'scripts' => ['assets/js/paginas/esqueleto.js'],
            'idiomas' => $idiomas,
        ]);
    }
}
