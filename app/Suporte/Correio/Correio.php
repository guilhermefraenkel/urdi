<?php

declare(strict_types=1);

namespace App\Suporte\Correio;

/** Saída dos e-mails: SMTP (PHPMailer), arquivo de registro (desenvolvimento) ou memória (testes). */
interface Correio
{
    public function enviar(Mensagem $mensagem): void;
}
