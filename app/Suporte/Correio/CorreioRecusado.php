<?php

declare(strict_types=1);

namespace App\Suporte\Correio;

use RuntimeException;

/**
 * Produção sem SMTP configurado: recusa o envio (o registro em arquivo guardaria códigos de acesso).
 * Só falha na hora de mandar um e-mail; o resto da Urdi continua no ar.
 */
final class CorreioRecusado implements Correio
{
    public function enviar(Mensagem $mensagem): void
    {
        throw new RuntimeException('MAIL_DRIVER=log não é permitido em produção; configure o SMTP no .env.');
    }
}
