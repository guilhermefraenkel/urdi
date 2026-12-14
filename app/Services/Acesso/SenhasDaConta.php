<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Models\Contas;
use App\Services\Emails;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;
use App\Suporte\Seguranca\Segredos;
use App\Suporte\Seguranca\Senhas;
use PDO;

/**
 * Senha opcional: entrar com senha, criar ou trocar, e recuperar por link curto e de uso único.
 * As respostas não revelam se o e-mail existe nem se a conta tem senha.
 */
final class SenhasDaConta
{
    public const RECUPERACAO_MINUTOS = 30;
    private const PROPOSITO = 'recuperacao_senha';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Contas $contas,
        private readonly Senhas $senhas,
        private readonly Segredos $segredos,
        private readonly Relogio $relogio,
        private readonly LimiteTentativas $limite,
        private readonly Emails $emails,
    ) {
    }

    /** @return int id da conta */
    public function entrar(string $email, string $senha, ?string $origem): int
    {
        $email = Contas::normalizarEmail($email);
        $origemHash = $this->limite->origemHash($origem);
        $this->limite->verificar('senha', $email, $origemHash);

        $conta = $this->contas->porEmail($email);
        // Confere mesmo sem conta ou sem senha, para o tempo de resposta não denunciar nada.
        $confere = $this->senhas->confere($conta['senha_hash'] ?? null, $senha);
        $this->limite->registrar('senha', $email, $origemHash, $confere);
        if (!$confere || $conta === null) {
            throw new ErroDominio('senha_nao_confere', 422);
        }
        if ($this->senhas->precisaRefazer((string) $conta['senha_hash'])) {
            $this->contas->definirSenhaHash((int) $conta['id'], $this->senhas->gerarHash($senha));
        }
        return (int) $conta['id'];
    }

    /** Criar (conta sem senha) ou trocar a senha. Para trocar, pede a senha atual. */
    public function definir(int $contaId, ?string $senhaAtual, string $nova): void
    {
        $conta = $this->contas->porId($contaId) ?? throw new ErroDominio('nao_encontrado', 404);
        if ($conta['senha_hash'] !== null && !$this->senhas->confere($conta['senha_hash'], (string) $senhaAtual)) {
            throw new ErroDominio('senha_atual_nao_confere', 422);
        }
        $this->validar($nova);
        $this->contas->definirSenhaHash($contaId, $this->senhas->gerarHash($nova));
    }

    /** "Esqueci a senha": a resposta é a mesma exista o e-mail ou não. */
    public function pedirRecuperacao(string $email, ?string $origem): void
    {
        $email = Contas::normalizarEmail($email);
        if (!Contas::emailValido($email)) {
            throw new ErroDominio('email_invalido', 422);
        }
        $origemHash = $this->limite->origemHash($origem);
        $this->limite->verificar('recuperacao', $email, $origemHash);
        $this->limite->registrar('recuperacao', $email, $origemHash, true);

        $conta = $this->contas->porEmail($email);
        if ($conta === null || $conta['senha_hash'] === null) {
            return; // sem conta ou sem senha: nada a recuperar (quem não tem senha entra com código)
        }
        $agora = $this->relogio->agora();
        $token = $this->segredos->token();
        $this->pdo->prepare('UPDATE recuperacao_senha SET usado_em = ? WHERE conta_id = ? AND usado_em IS NULL')
            ->execute([Datas::paraBanco($agora), $conta['id']]);
        $this->pdo->prepare('INSERT INTO recuperacao_senha (conta_id, token_hash, criado_em, valido_ate) VALUES (?, ?, ?, ?)')
            ->execute([
                $conta['id'],
                $this->segredos->hash(self::PROPOSITO, $token),
                Datas::paraBanco($agora),
                Datas::paraBanco($agora->modify('+' . self::RECUPERACAO_MINUTOS . ' minutes')),
            ]);
        $this->emails->recuperacaoSenha($conta, $token, self::RECUPERACAO_MINUTOS);
    }

    public function recuperacaoValida(string $token): bool
    {
        return $this->buscarRecuperacao($token) !== null;
    }

    /** @return int id da conta cuja senha foi trocada */
    public function redefinir(string $token, string $nova): int
    {
        $this->validar($nova);
        return $this->contas->transacao(function () use ($token, $nova): int {
            $linha = $this->buscarRecuperacao($token, true) ?? throw new ErroDominio('recuperacao_invalida', 410);
            $this->pdo->prepare('UPDATE recuperacao_senha SET usado_em = ? WHERE id = ?')
                ->execute([Datas::paraBanco($this->relogio->agora()), $linha['id']]);
            $this->contas->definirSenhaHash((int) $linha['conta_id'], $this->senhas->gerarHash($nova));
            // Quem recebeu o link no e-mail provou que é dona ou dono do endereço.
            $this->contas->confirmarEmail((int) $linha['conta_id']);
            return (int) $linha['conta_id'];
        });
    }

    private function validar(string $senha): void
    {
        $problema = $this->senhas->problema($senha);
        if ($problema !== null) {
            throw new ErroDominio($problema, 422, ['minimo' => Senhas::TAMANHO_MINIMO, 'maximo' => Senhas::TAMANHO_MAXIMO]);
        }
    }

    /** @return array<string, mixed>|null */
    private function buscarRecuperacao(string $token, bool $travar = false): ?array
    {
        if ($token === '' || strlen($token) > 100) {
            return null;
        }
        $consulta = $this->pdo->prepare(
            'SELECT * FROM recuperacao_senha WHERE token_hash = ? AND usado_em IS NULL AND valido_ate > ?' . ($travar ? ' FOR UPDATE' : '')
        );
        $consulta->execute([$this->segredos->hash(self::PROPOSITO, $token), Datas::paraBanco($this->relogio->agora())]);
        return $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
