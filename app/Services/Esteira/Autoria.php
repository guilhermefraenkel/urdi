<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Contexto;
use App\Suporte\Relogio;

/**
 * Colunas de autoria e origem (Modelo de dados, convenções): quem, quando e por qual porta.
 * A origem vem sempre do servidor (Contexto), nunca do cliente.
 */
final class Autoria
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Contexto $contexto,
        private readonly Relogio $relogio,
    ) {
    }

    public function autor(): int
    {
        return $this->contexto->contaId ?? $this->daConta->contaId();
    }

    public function origem(): string
    {
        return $this->contexto->origemRegistro;
    }

    public function agora(): string
    {
        return Datas::paraBanco($this->relogio->agora());
    }

    /** @return array<string, scalar> */
    public function nova(): array
    {
        $agora = $this->agora();
        return [
            'origem_registro' => $this->origem(),
            'criado_em' => $agora,
            'atualizado_em' => $agora,
            'criado_por' => $this->autor(),
            'alterado_por' => $this->autor(),
        ];
    }

    /** @return array<string, scalar> */
    public function alteracao(): array
    {
        return ['atualizado_em' => $this->agora(), 'alterado_por' => $this->autor()];
    }
}
