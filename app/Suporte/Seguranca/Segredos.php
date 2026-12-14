<?php

declare(strict_types=1);

namespace App\Suporte\Seguranca;

use InvalidArgumentException;

/**
 * Tokens aleatórios e os hashes que o banco guarda no lugar deles.
 * Tokens, códigos e identificadores nunca vão para o banco: só o HMAC com o APP_SECRET.
 * Assim um código de 6 dígitos vazado do banco não pode ser descoberto por força bruta.
 */
final class Segredos
{
    public function __construct(private readonly string $segredo)
    {
        if (strlen($segredo) < 32) {
            throw new InvalidArgumentException('APP_SECRET ausente ou curto demais (mínimo de 32 caracteres).');
        }
    }

    /** Token para cookies e links: 32 bytes aleatórios em base64url. */
    public function token(int $bytes = 32): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    /** Código numérico com zeros à esquerda (ex.: 6 dígitos). */
    public function codigoNumerico(int $digitos = 6): string
    {
        return str_pad((string) random_int(0, 10 ** $digitos - 1), $digitos, '0', STR_PAD_LEFT);
    }

    /** Hash de um valor para um propósito (o mesmo valor em propósitos diferentes dá hashes diferentes). */
    public function hash(string $proposito, string $valor): string
    {
        return hash_hmac('sha256', $proposito . "\0" . $valor, $this->segredo);
    }

    public function confere(string $hashGuardado, string $proposito, string $valor): bool
    {
        return hash_equals($hashGuardado, $this->hash($proposito, $valor));
    }
}
