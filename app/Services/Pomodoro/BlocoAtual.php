<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Erros\ErroDominio;

/**
 * O bloco aberto da conta (só há um por vez) e as ações que esperam destino.
 * Também segura a vez: toda gravação do Pomodoro trava a conta, para que dois toques
 * ao mesmo tempo (duas abas, celular e computador) não se atropelem.
 */
final class BlocoAtual
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly RelogioDaConta $tempo,
    ) {
    }

    /** Chamar como primeira coisa dentro da transação. */
    public function travar(): void
    {
        $this->daConta->consultar('SELECT id FROM conta WHERE id = :conta_id FOR UPDATE');
    }

    /** @return array<string, mixed>|null */
    public function aberto(?string $estado = null): ?array
    {
        $bloco = $this->daConta->buscarUm('bloco', ['aberto' => 1]);
        return $bloco === null || ($estado !== null && $bloco['estado'] !== $estado) ? null : $bloco;
    }

    /** A linha da ação no bloco, se ela está nele agora. @return array<string, mixed>|null */
    public function linhaAtiva(int $blocoId, int $acaoId): ?array
    {
        return $this->daConta->buscarUm('bloco_acao', ['bloco_id' => $blocoId, 'acao_id' => $acaoId, 'retirada_em' => null]);
    }

    /**
     * A triagem (regra 8, passo 1): o que ficou de um bloco anterior (não concluídas e Fugas)
     * e as sobras do Backlog de outro dia.
     * @return list<array<string, mixed>>
     */
    public function pendentes(): array
    {
        return $this->daConta->consultar(
            "SELECT a.* FROM acao a
              WHERE a.conta_id = :conta_id AND (
                    (a.lugar = 'backlog_dia' AND a.backlog_data < :hoje)
                 OR (a.lugar = 'bloco' AND NOT EXISTS (
                        SELECT 1 FROM bloco_acao ba JOIN bloco b ON b.id = ba.bloco_id
                         WHERE ba.acao_id = a.id AND ba.conta_id = :conta_id AND ba.retirada_em IS NULL AND b.estado <> 'fechado')))
              ORDER BY a.id",
            ['hoje' => $this->tempo->hoje()],
        );
    }

    /** "Não se avança com ação sem destino." */
    public function exigirTriagemFeita(): void
    {
        $pendentes = $this->pendentes();
        if ($pendentes !== []) {
            throw new ErroDominio('triagem_pendente', 409, [], ['acoes' => array_map(static fn (array $a) => (int) $a['id'], $pendentes)]);
        }
    }
}
