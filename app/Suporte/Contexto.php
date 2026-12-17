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

    /** Conta autenticada (por sessão ou por token da API). */
    public ?int $contaId = null;

    /** @var array<string, mixed>|null a linha da conta autenticada */
    public ?array $conta = null;

    /** Sessão da tela (nulo na API). */
    public ?int $sessaoId = null;

    /** Língua gravada na conta; vale sobre a do navegador. */
    public ?string $idiomaConta = null;

    /** Modo de mostrar os nomes da identidade: both | titles | alternatives. */
    public string $modoNomes = 'both';

    /** @var array<string, mixed> a linha de preferências da conta (vazio para visitantes) */
    public array $preferencia = [];

    private readonly string $idiomaInicial;
    private readonly string $fusoInicial;

    public function __construct(
        public string $idioma,
        public string $fuso,
    ) {
        $this->idiomaInicial = $idioma;
        $this->fusoInicial = $fuso;
    }

    /** Volta ao estado de visitante: nada da requisição anterior vale para a próxima. */
    public function reiniciar(): void
    {
        $this->origemRegistro = 'tela';
        $this->contaId = null;
        $this->conta = null;
        $this->sessaoId = null;
        $this->idiomaConta = null;
        $this->modoNomes = 'both';
        $this->preferencia = [];
        $this->idioma = $this->idiomaInicial;
        $this->fuso = $this->fusoInicial;
    }

    public function papel(): ?string
    {
        return $this->conta === null ? null : (string) $this->conta['papel'];
    }
}
