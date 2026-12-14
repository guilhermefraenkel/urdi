<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Models\Contas;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;
use App\Suporte\Seguranca\Segredos;
use PDO;

/**
 * Convites (v1: só entra quem tem convite). Uso único, com validade; guarda-se só o hash do token.
 * A conta nasce sem senha: o convite pede só nome e e-mail.
 */
final class Convites
{
    public const DIAS_PADRAO = 7;
    public const DIAS_MAXIMO = 60;
    private const PROPOSITO = 'convite';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Contas $contas,
        private readonly Segredos $segredos,
        private readonly Relogio $relogio,
        private readonly string $idiomaPadrao,
        private readonly string $fusoPadrao,
    ) {
    }

    /** @return array{id: int, token: string, valido_ate: \DateTimeImmutable} o token aparece só aqui */
    public function gerar(?int $criadoPor, ?string $email, int $dias = self::DIAS_PADRAO): array
    {
        $email = $email === null || trim($email) === '' ? null : Contas::normalizarEmail($email);
        if ($email !== null && !Contas::emailValido($email)) {
            throw new ErroDominio('email_invalido', 422);
        }
        if ($email !== null && $this->contas->porEmail($email) !== null) {
            throw new ErroDominio('convite_conta_existe', 422);
        }
        $dias = max(1, min(self::DIAS_MAXIMO, $dias));
        $agora = $this->relogio->agora();
        $validoAte = $agora->modify("+{$dias} days");
        $token = $this->segredos->token();

        $this->pdo->prepare('INSERT INTO convite (email, token_hash, criado_por, criado_em, valido_ate) VALUES (?, ?, ?, ?, ?)')
            ->execute([$email, $this->segredos->hash(self::PROPOSITO, $token), $criadoPor, Datas::paraBanco($agora), Datas::paraBanco($validoAte)]);
        return ['id' => (int) $this->pdo->lastInsertId(), 'token' => $token, 'valido_ate' => $validoAte];
    }

    /** Convite ainda aproveitável (não usado, no prazo) ou null. @return array<string, mixed>|null */
    public function valido(string $token): ?array
    {
        if ($token === '' || strlen($token) > 100) {
            return null;
        }
        $consulta = $this->pdo->prepare('SELECT * FROM convite WHERE token_hash = ? AND usado_em IS NULL AND valido_ate > ?');
        $consulta->execute([$this->segredos->hash(self::PROPOSITO, $token), Datas::paraBanco($this->relogio->agora())]);
        return $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Cria a conta (sem senha) e gasta o convite, numa transação com trava: dois cliques
     * ao mesmo tempo não criam duas contas.
     * @return int id da conta criada
     */
    public function aceitar(string $token, string $nome, string $email, ?string $idioma = null): int
    {
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 120) {
            throw new ErroDominio('nome_obrigatorio', 422);
        }

        return $this->contas->transacao(function () use ($token, $nome, $email, $idioma): int {
            $consulta = $this->pdo->prepare('SELECT * FROM convite WHERE token_hash = ? FOR UPDATE');
            $consulta->execute([$this->segredos->hash(self::PROPOSITO, $token)]);
            $convite = $consulta->fetch(PDO::FETCH_ASSOC);
            $agora = $this->relogio->agora();
            if ($convite === false || $convite['usado_em'] !== null || Datas::doBanco($convite['valido_ate']) <= $agora) {
                throw new ErroDominio('convite_invalido', 410);
            }

            // Convite com e-mail vale só para aquele e-mail.
            $email = Contas::normalizarEmail($convite['email'] ?? $email);
            if (!Contas::emailValido($email)) {
                throw new ErroDominio('email_invalido', 422);
            }
            if ($this->contas->porEmail($email) !== null) {
                throw new ErroDominio('convite_conta_existe', 422);
            }

            $contaId = $this->contas->criar($nome, $email, 'usuario', $idioma ?? $this->idiomaPadrao, $this->fusoPadrao);
            $this->pdo->prepare('UPDATE convite SET usado_em = ?, conta_criada_id = ? WHERE id = ?')
                ->execute([Datas::paraBanco($agora), $contaId, $convite['id']]);
            return $contaId;
        });
    }

    /** Convites para a tela do administrador, mais recentes primeiro. @return list<array<string, mixed>> */
    public function listar(int $limite = 50): array
    {
        $consulta = $this->pdo->prepare(
            'SELECT c.id, c.email, c.criado_em, c.valido_ate, c.usado_em, a.nome AS conta_nome
             FROM convite c LEFT JOIN conta a ON a.id = c.conta_criada_id
             ORDER BY c.id DESC LIMIT ' . max(1, min(200, $limite))
        );
        $consulta->execute();
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<string, mixed> $convite */
    public function situacao(array $convite): string
    {
        if ($convite['usado_em'] !== null) {
            return 'usado';
        }
        return Datas::doBanco($convite['valido_ate']) <= $this->relogio->agora() ? 'vencido' : 'aberto';
    }
}
