<?php

declare(strict_types=1);

namespace App\Models;

use App\Suporte\Banco\Datas;
use App\Suporte\Relogio;
use PDO;

/**
 * A conta em si (quem é a pessoa). Não é "dado da esteira": é lida antes da autenticação
 * (pelo e-mail) e por isso não passa pela camada DaConta.
 */
final class Contas
{
    public const PAPEIS = ['usuario', 'atendente', 'administrador'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
    ) {
    }

    public static function normalizarEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function emailValido(string $email): bool
    {
        return mb_strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** @return array<string, mixed>|null */
    public function porId(int $id): ?array
    {
        $consulta = $this->pdo->prepare('SELECT * FROM conta WHERE id = ?');
        $consulta->execute([$id]);
        return $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return array<string, mixed>|null */
    public function porEmail(string $email): ?array
    {
        $consulta = $this->pdo->prepare('SELECT * FROM conta WHERE email = ?');
        $consulta->execute([self::normalizarEmail($email)]);
        return $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Cria a conta (sempre sem senha) com as linhas que toda conta tem: preferências,
     * configuração da prioridade e sequência dos códigos únicos.
     */
    public function criar(string $nome, string $email, string $papel, string $idioma, string $fuso): int
    {
        $agora = Datas::paraBanco($this->relogio->agora());
        $this->pdo->prepare(
            'INSERT INTO conta (nome, email, papel, idioma, fuso_horario, situacao_assinatura, criada_em)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([trim($nome), self::normalizarEmail($email), $papel, $idioma, $fuso, 'convidado', $agora]);
        $id = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare('INSERT INTO preferencia (conta_id, atualizado_em) VALUES (?, ?)')->execute([$id, $agora]);
        $this->pdo->prepare('INSERT INTO config_prioridade (conta_id, atualizado_em) VALUES (?, ?)')->execute([$id, $agora]);
        $this->pdo->prepare('INSERT INTO sequencia_conta (conta_id) VALUES (?)')->execute([$id]);
        return $id;
    }

    public function confirmarEmail(int $id): void
    {
        $this->pdo->prepare('UPDATE conta SET email_confirmado_em = ? WHERE id = ? AND email_confirmado_em IS NULL')
            ->execute([Datas::paraBanco($this->relogio->agora()), $id]);
    }

    public function definirSenhaHash(int $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE conta SET senha_hash = ? WHERE id = ?')->execute([$hash, $id]);
    }

    public function registrarAcesso(int $id): void
    {
        $this->pdo->prepare('UPDATE conta SET ultimo_acesso_em = ? WHERE id = ?')
            ->execute([Datas::paraBanco($this->relogio->agora()), $id]);
    }

    public function definirPapel(int $id, string $papel): void
    {
        $this->pdo->prepare('UPDATE conta SET papel = ? WHERE id = ?')->execute([$papel, $id]);
    }

    public function definirIdiomaEFuso(int $id, string $idioma, string $fuso): void
    {
        $this->pdo->prepare('UPDATE conta SET idioma = ?, fuso_horario = ? WHERE id = ?')->execute([$idioma, $fuso, $id]);
    }

    public function transacao(callable $trabalho): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $resultado = $trabalho();
            $this->pdo->commit();
            return $resultado;
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();
            throw $erro;
        }
    }
}
