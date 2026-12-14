<?php

declare(strict_types=1);

namespace App\Suporte\Erros;

use RuntimeException;

/**
 * Erro previsto pelas regras da Urdi, com código neutro e estável
 * (ex.: tarefa_sem_item_dono). A mensagem para a pessoa vem de "erro.{codigo}"
 * nos arquivos de tradução, na língua dela, sempre em linguagem gentil.
 */
class ErroDominio extends RuntimeException
{
    /**
     * @param array<string, mixed> $parametros valores para a mensagem traduzida
     * @param array<string, mixed> $detalhes   dados estruturados devolvidos na API
     * @param array<string, string> $cabecalhos cabeçalhos HTTP da resposta (ex.: Retry-After)
     */
    public function __construct(
        public readonly string $codigo,
        public readonly int $status = 422,
        public readonly array $parametros = [],
        public readonly array $detalhes = [],
        public readonly array $cabecalhos = [],
    ) {
        parent::__construct($codigo);
    }
}
