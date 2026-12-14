<?php

declare(strict_types=1);

namespace App\Suporte\Correio;

use App\Suporte\Log;

/**
 * Desenvolvimento (MAIL_DRIVER=log): o e-mail vai para storage/logs/emails-AAAA-MM.log,
 * com o texto inteiro (inclusive o código de acesso), para testar sem servidor de e-mail.
 * Nunca use em produção.
 */
final class CorreioRegistro implements Correio
{
    public function __construct(private readonly Log $log)
    {
    }

    public function enviar(Mensagem $mensagem): void
    {
        $this->log->registrar('emails', sprintf(
            "Para: %s <%s>\nTipo: %s\nAssunto: %s\n\n%s\n%s",
            $mensagem->nome,
            $mensagem->para,
            $mensagem->tipo,
            $mensagem->assunto,
            $mensagem->texto,
            str_repeat('-', 60),
        ));
    }
}
