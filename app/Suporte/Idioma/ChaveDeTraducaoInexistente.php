<?php

declare(strict_types=1);

namespace App\Suporte\Idioma;

use LogicException;

/** Chave que não existe nem no pt-BR: erro de desenvolvimento, pego pelos testes. */
final class ChaveDeTraducaoInexistente extends LogicException
{
    public function __construct(public readonly string $chave)
    {
        parent::__construct("Chave de tradução inexistente: {$chave}");
    }
}
