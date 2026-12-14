<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Contas;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Idioma\Titulos;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Relogio;
use DateTimeZone;

/**
 * Preferências da conta usadas pela página provisória: modo dos nomes, língua e fuso.
 * As preferências completas são de outro projeto (AR006-PRJ012).
 */
final class Preferencias
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Contas $contas,
        private readonly Tradutor $tradutor,
        private readonly Relogio $relogio,
    ) {
    }

    /** @return array<string, mixed> */
    public function obter(): array
    {
        return $this->daConta->obter('preferencia', []);
    }

    public function gravar(string $modoNomes, string $idioma, string $fuso, bool $permitirTeste = false): void
    {
        if (!Titulos::modoValido($modoNomes)) {
            throw new ErroDominio('requisicao_invalida', 422);
        }
        if (!$this->tradutor->disponivel($idioma, $permitirTeste)) {
            throw new ErroDominio('idioma_indisponivel', 422);
        }
        if (!in_array($fuso, DateTimeZone::listIdentifiers(), true)) {
            throw new ErroDominio('fuso_invalido', 422);
        }
        $this->daConta->atualizar('preferencia', [], [
            'modo_nomes' => $modoNomes,
            'atualizado_em' => Datas::paraBanco($this->relogio->agora()),
        ]);
        $this->contas->definirIdiomaEFuso($this->daConta->contaId(), $idioma, $fuso);
    }
}
