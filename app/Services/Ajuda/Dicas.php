<?php

declare(strict_types=1);

namespace App\Services\Ajuda;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;

/** Bragi · a dica da primeira visita a cada tela aparece uma vez só (tabela dica_vista). */
final class Dicas
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Fichas $fichas,
        private readonly Relogio $relogio,
    ) {
    }

    public function vista(string $chave): bool
    {
        return $this->daConta->contar('dica_vista', ['chave_dica' => $chave]) > 0;
    }

    public function marcarVista(string $chave): void
    {
        if (!$this->fichas->existe($chave)) {
            throw new ErroDominio('nao_encontrado', 404);
        }
        $this->daConta->executar(
            'INSERT IGNORE INTO dica_vista (conta_id, chave_dica, vista_em) VALUES (:conta_id, :chave, :agora)',
            ['chave' => $chave, 'agora' => Datas::paraBanco($this->relogio->agora())],
        );
    }
}
