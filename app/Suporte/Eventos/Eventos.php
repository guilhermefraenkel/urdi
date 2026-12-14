<?php

declare(strict_types=1);

namespace App\Suporte\Eventos;

/**
 * Eventos de domínio (Ganchos): o núcleo avisa quando áreas, itens, tarefas e rotinas
 * nascem, mudam de nome, de lugar ou de status. No núcleo ninguém escuta; o módulo do
 * Drive, o de métricas e o recálculo da nota (Fase 4) se penduram aqui.
 *
 * Os eventos são emitidos depois da gravação. Quem escuta não deve lançar exceção
 * para desfazer a operação: o que já foi gravado está gravado.
 */
final class Eventos
{
    /** @var array<string, list<callable(string, array<string, mixed>): void>> */
    private array $ouvintes = [];

    /** @var list<callable(string, array<string, mixed>): void> */
    private array $deTudo = [];

    /** @param callable(string, array<string, mixed>): void $ouvinte */
    public function ouvir(string $evento, callable $ouvinte): void
    {
        $this->ouvintes[$evento][] = $ouvinte;
    }

    /** O ponto único para quem quer tudo (métricas). @param callable(string, array<string, mixed>): void $ouvinte */
    public function ouvirTudo(callable $ouvinte): void
    {
        $this->deTudo[] = $ouvinte;
    }

    /** @param array<string, mixed> $dados */
    public function emitir(string $evento, array $dados): void
    {
        foreach ([...($this->ouvintes[$evento] ?? []), ...$this->deTudo] as $ouvinte) {
            $ouvinte($evento, $dados);
        }
    }
}
