<?php

declare(strict_types=1);

namespace App\Suporte\Banco;

use PDO;

/**
 * Conexão PDO com o MySQL da Urdi: utf8mb4 e sessão em UTC (+00:00), porque
 * todas as datas e horas são guardadas em UTC e mostradas no fuso do usuário.
 */
final class Conexao
{
    /**
     * @param array{host: string, porta: int, banco: string, usuario: string, senha: string} $db
     * @param string|null $banco outro banco (ex.: o de testes); '' = conectar sem escolher banco
     * @param int|null $espera segundos até desistir de conectar
     */
    public static function criar(array $db, ?string $banco = null, ?int $espera = null): PDO
    {
        $banco ??= $db['banco'];
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['porta']);
        if ($banco !== '') {
            $dsn .= ';dbname=' . $banco;
        }
        $pdo = new PDO($dsn, $db['usuario'], $db['senha'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ] + ($espera === null ? [] : [PDO::ATTR_TIMEOUT => $espera]));
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        return $pdo;
    }

    /** Cria o banco, se ainda não existir (máquina de desenvolvimento e testes). */
    public static function criarBanco(array $db, string $banco): void
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $banco)) {
            throw new \InvalidArgumentException("Nome de banco inválido: {$banco}");
        }
        self::criar($db, '')->exec(
            "CREATE DATABASE IF NOT EXISTS `{$banco}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
    }
}
