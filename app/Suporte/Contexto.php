<?php

declare(strict_types=1);

namespace App\Suporte;

/**
 * Dados da requisição atual: quem é, em que língua, em que fuso, por qual porta entrou.
 * Preenchido pelos middlewares; lido pelos serviços. Uma instância por requisição.
 */
final class Contexto
{
    /** Porta de entrada, definida pelo servidor: tela | api | mcp | ia | importacao. */
    public string $origemRegistro = 'tela';

    /** Conta autenticada (Fase 2). */
    public ?int $contaId = null;

    /** Modo de mostrar os nomes da identidade: both | titles | alternatives. */
    public string $modoNomes = 'both';

    public function __construct(
        public string $idioma,
        public string $fuso,
    ) {
    }
}
