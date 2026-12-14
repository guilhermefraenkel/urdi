<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Models\Contas;
use App\Services\Emails;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;
use App\Suporte\Seguranca\Segredos;
use PDO;

/**
 * Entrar com código por e-mail (o jeito principal):
 * 6 dígitos, 10 minutos, uso único, só no navegador que pediu, anulado por um pedido novo
 * ou por 5 tentativas erradas. A resposta ao pedido é sempre a mesma, exista a conta ou não:
 * por isso o pedido de um e-mail sem conta também vira uma linha (sem envio).
 */
final class CodigosDeAcesso
{
    public const DIGITOS = 6;
    public const VALIDADE_MINUTOS = 10;
    public const TENTATIVAS = 5;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Contas $contas,
        private readonly Segredos $segredos,
        private readonly Relogio $relogio,
        private readonly LimiteTentativas $limite,
        private readonly Emails $emails,
    ) {
    }

    public function pedir(string $email, string $navegadorId, ?string $origem): void
    {
        $email = Contas::normalizarEmail($email);
        if (!Contas::emailValido($email)) {
            throw new ErroDominio('email_invalido', 422);
        }
        $origemHash = $this->limite->origemHash($origem);
        $this->limite->verificar('pedido_codigo', $email, $origemHash);
        $this->limite->registrar('pedido_codigo', $email, $origemHash, true);

        $conta = $this->contas->porEmail($email);
        $codigo = $this->segredos->codigoNumerico(self::DIGITOS);
        $agora = $this->relogio->agora();

        $this->contas->transacao(function () use ($email, $conta, $codigo, $navegadorId, $agora): void {
            // Um pedido novo anula o anterior.
            $this->pdo->prepare('UPDATE codigo_acesso SET anulado_em = ? WHERE email = ? AND usado_em IS NULL AND anulado_em IS NULL')
                ->execute([Datas::paraBanco($agora), $email]);
            $this->pdo->prepare(
                'INSERT INTO codigo_acesso (conta_id, email, codigo_hash, navegador_hash, canal, criado_em, valido_ate)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $conta['id'] ?? null,
                $email,
                $this->hashCodigo($email, $codigo),
                $this->segredos->hash('navegador', $navegadorId),
                'email',
                Datas::paraBanco($agora),
                Datas::paraBanco($agora->modify('+' . self::VALIDADE_MINUTOS . ' minutes')),
            ]);
        });

        // E-mail sem conta não recebe nada (o cadastro aberto está desligado).
        if ($conta !== null) {
            $this->emails->codigoAcesso($conta, $codigo, self::VALIDADE_MINUTOS);
        }
    }

    /** @return int id da conta que entrou */
    public function confirmar(string $email, string $codigo, string $navegadorId, ?string $origem): int
    {
        $email = Contas::normalizarEmail($email);
        $codigo = (string) preg_replace('/\D/', '', $codigo);
        $origemHash = $this->limite->origemHash($origem);
        $this->limite->verificar('codigo', $email, $origemHash);

        $agora = $this->relogio->agora();
        $resultado = $this->contas->transacao(function () use ($email, $codigo, $navegadorId, $agora): int|string {
            $consulta = $this->pdo->prepare(
                'SELECT * FROM codigo_acesso WHERE email = ? AND usado_em IS NULL AND anulado_em IS NULL AND valido_ate > ?
                 ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $consulta->execute([$email, Datas::paraBanco($agora)]);
            $linha = $consulta->fetch(PDO::FETCH_ASSOC);
            if ($linha === false) {
                return 'codigo_nao_confere';
            }

            $confere = $linha['conta_id'] !== null
                && strlen($codigo) === self::DIGITOS
                && hash_equals($linha['navegador_hash'], $this->segredos->hash('navegador', $navegadorId))
                && hash_equals($linha['codigo_hash'], $this->hashCodigo($email, $codigo));

            if (!$confere) {
                $tentativas = (int) $linha['tentativas'] + 1;
                $anular = $tentativas >= self::TENTATIVAS;
                $this->pdo->prepare('UPDATE codigo_acesso SET tentativas = ?, anulado_em = ? WHERE id = ?')
                    ->execute([$tentativas, $anular ? Datas::paraBanco($agora) : null, $linha['id']]);
                return $anular ? 'codigo_anulado' : 'codigo_nao_confere';
            }

            $this->pdo->prepare('UPDATE codigo_acesso SET usado_em = ? WHERE id = ?')->execute([Datas::paraBanco($agora), $linha['id']]);
            return (int) $linha['conta_id'];
        });

        $this->limite->registrar('codigo', $email, $origemHash, is_int($resultado));
        if (is_string($resultado)) {
            throw new ErroDominio($resultado, 422, ['tentativas' => self::TENTATIVAS]);
        }
        // Entrar com código confirma o e-mail.
        $this->contas->confirmarEmail($resultado);
        return $resultado;
    }

    private function hashCodigo(string $email, string $codigo): string
    {
        return $this->segredos->hash('codigo_acesso', $email . '|' . $codigo);
    }
}
