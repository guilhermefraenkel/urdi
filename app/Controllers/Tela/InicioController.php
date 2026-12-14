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
 * Fase 1: página que demonstra o esqueleto (títulos nos três modos, língua, fuso,
 * formatos e a proteção CSRF). Na Fase 2 vira a página inicial provisória.
 */
final class InicioController
{
    public function __construct(
        private readonly Visao $visao,
        private readonly Contexto $contexto,
        private readonly Tradutor $tradutor,
        private readonly Relogio $relogio,
    ) {
    }

    public function inicio(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $modo = $requisicao->getQueryParams()['modo'] ?? null;
        if (is_string($modo) && Titulos::modoValido($modo)) {
            // GET não grava nada: o modo vale só para esta página (as preferências chegam na Fase 2).
            $this->contexto->modoNomes = $modo;
        }

        // Cada língua aparece com o próprio nome (dado da língua, não texto de interface).
        $idiomas = [];
        foreach ($this->tradutor->idiomasDisponiveis(!$this->visao->producao()) as $codigo) {
            $idiomas[$codigo] = (string) ($this->tradutor->meta($codigo)['nome'] ?? $codigo);
        }

        return $this->visao->renderizar($resposta, $requisicao, 'inicio/esqueleto', [
            'agora' => $this->relogio->agora(),
            'scripts' => ['assets/js/paginas/esqueleto.js'],
            'idiomas' => $idiomas,
        ]);
    }
}
