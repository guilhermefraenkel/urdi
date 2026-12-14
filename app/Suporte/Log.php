<?php

declare(strict_types=1);

namespace App\Suporte;

/**
 * Registro técnico simples em storage/logs/{canal}-AAAA-MM.log (fora da pasta pública).
 * Não registra dados do usuário além do necessário para entender um erro.
 */
final class Log
{
    public function __construct(private readonly string $diretorio)
    {
    }

    public function registrar(string $canal, string $mensagem): void
    {
        if (!is_dir($this->diretorio)) {
            @mkdir($this->diretorio, 0775, true);
        }
        $canal = preg_replace('/[^a-z0-9_-]/', '', strtolower($canal)) ?: 'geral';
        $arquivo = sprintf('%s/%s-%s.log', $this->diretorio, $canal, gmdate('Y-m'));
        @file_put_contents($arquivo, '[' . gmdate('Y-m-d H:i:s') . " UTC] {$mensagem}\n", FILE_APPEND | LOCK_EX);
    }
}
