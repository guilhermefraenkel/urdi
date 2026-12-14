<?php

declare(strict_types=1);

namespace App\Suporte\Correio;

/** Testes: guarda os e-mails em memória para conferir o que saiu. */
final class CorreioMemoria implements Correio
{
    /** @var list<Mensagem> */
    public array $enviadas = [];

    public function enviar(Mensagem $mensagem): void
    {
        $this->enviadas[] = $mensagem;
    }

    public function ultima(?string $tipo = null): ?Mensagem
    {
        for ($i = count($this->enviadas) - 1; $i >= 0; $i--) {
            if ($tipo === null || $this->enviadas[$i]->tipo === $tipo) {
                return $this->enviadas[$i];
            }
        }
        return null;
    }

    /** @return list<Mensagem> */
    public function doTipo(string $tipo): array
    {
        return array_values(array_filter($this->enviadas, static fn (Mensagem $m) => $m->tipo === $tipo));
    }
}
