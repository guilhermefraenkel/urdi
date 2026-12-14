<?php

declare(strict_types=1);

namespace App\Suporte\Seguranca;

/**
 * Senha só como hash seguro: Argon2id quando o PHP tem, senão bcrypt.
 * Sem regras exóticas: só um tamanho mínimo, porque senha difícil afasta as pessoas.
 */
final class Senhas
{
    public const TAMANHO_MINIMO = 8;
    public const TAMANHO_MAXIMO = 200;

    /** Hash usado quando a conta não existe ou não tem senha, para o tempo de resposta ser parecido. */
    private static ?string $hashFalso = null;

    public static function algoritmo(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    public function gerarHash(string $senha): string
    {
        return password_hash($senha, self::algoritmo());
    }

    public function confere(?string $hash, string $senha): bool
    {
        if ($hash === null || $hash === '') {
            self::$hashFalso ??= password_hash(bin2hex(random_bytes(16)), self::algoritmo());
            password_verify($senha, self::$hashFalso);
            return false;
        }
        return password_verify($senha, $hash);
    }

    public function precisaRefazer(string $hash): bool
    {
        return password_needs_rehash($hash, self::algoritmo());
    }

    /** null = válida; senão o código do problema. */
    public function problema(string $senha): ?string
    {
        $tamanho = mb_strlen($senha);
        if ($tamanho < self::TAMANHO_MINIMO) {
            return 'senha_curta';
        }
        if ($tamanho > self::TAMANHO_MAXIMO) {
            return 'senha_longa';
        }
        return null;
    }
}
