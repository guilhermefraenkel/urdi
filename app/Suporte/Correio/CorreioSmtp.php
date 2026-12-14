<?php

declare(strict_types=1);

namespace App\Suporte\Correio;

use App\Suporte\Log;
use PHPMailer\PHPMailer\Exception as ErroPhpMailer;
use PHPMailer\PHPMailer\PHPMailer;

/** E-mail de verdade, pelo SMTP configurado no .env (como no Midgard). */
final class CorreioSmtp implements Correio
{
    /** @param array{host: string, porta: int, usuario: string, senha: string, criptografia: string, remetente: string} $config */
    public function __construct(
        private readonly array $config,
        private readonly string $nomeRemetente,
        private readonly Log $log,
    ) {
    }

    public function enviar(Mensagem $mensagem): void
    {
        $email = new PHPMailer(true);
        try {
            $email->isSMTP();
            $email->Host = $this->config['host'];
            $email->Port = $this->config['porta'];
            $email->SMTPAuth = $this->config['usuario'] !== '';
            $email->Username = $this->config['usuario'];
            $email->Password = $this->config['senha'];
            $email->SMTPSecure = match (strtolower($this->config['criptografia'])) {
                'ssl', 'smtps' => PHPMailer::ENCRYPTION_SMTPS,
                '', 'nenhuma', 'none' => '',
                default => PHPMailer::ENCRYPTION_STARTTLS,
            };
            $email->CharSet = PHPMailer::CHARSET_UTF8;
            $email->setFrom($this->config['remetente'], $this->nomeRemetente);
            $email->addAddress($mensagem->para, $mensagem->nome);
            $email->isHTML(true);
            $email->Subject = $mensagem->assunto;
            $email->Body = $mensagem->html;
            $email->AltBody = $mensagem->texto;
            $email->send();
        } catch (ErroPhpMailer $erro) {
            // Não expõe o endereço no registro técnico; o tipo basta para investigar.
            $this->log->registrar('email', "Falha ao enviar ({$mensagem->tipo}): " . $erro->getMessage());
            throw new \RuntimeException('Falha no envio de e-mail', 0, $erro);
        }
    }
}
