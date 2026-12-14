<?php

declare(strict_types=1);

namespace App\Suporte\Correio;

/** Um e-mail pronto para sair: textos já traduzidos na língua de quem recebe. */
final class Mensagem
{
    public function __construct(
        public readonly string $para,
        public readonly string $nome,
        public readonly string $assunto,
        public readonly string $html,
        public readonly string $texto,
        public readonly string $tipo,
    ) {
    }
}
