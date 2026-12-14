<?php

declare(strict_types=1);

namespace App\Services\Esteira;

/**
 * Gancho para os módulos seguintes (ex.: anotações): mais uma fonte de texto na busca.
 * Registre a fonte no contêiner, em 'esteira.fontes_busca'.
 */
interface FonteDeBusca
{
    /**
     * Entidades da conta cujo texto casa com a busca.
     * @return list<array{tipo: string, id: int, trecho: string}>
     */
    public function buscar(int $contaId, string $texto, int $limite): array;
}
