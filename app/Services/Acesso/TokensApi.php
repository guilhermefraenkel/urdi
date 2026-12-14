<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Models\Contas;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;
use App\Suporte\Seguranca\Segredos;
use PDO;

/**
 * Tokens da API (Bearer). O token aparece uma vez só; guarda-se só o hash.
 * O prefixo "urdi_" ajuda os detectores de segredos vazados a reconhecê-lo.
 */
final class TokensApi
{
    public const PERMISSOES = ['so_ver', 'ver_e_mudar'];
    public const PREFIXO = 'urdi_';
    private const PROPOSITO = 'token_api';
    private const INTERVALO_USO = 300;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Contas $contas,
        private readonly Segredos $segredos,
        private readonly Relogio $relogio,
        private readonly DaConta $daConta,
    ) {
    }

    /** @return array{id: int, token: string} */
    public function criar(int $contaId, string $nome, string $permissao = 'so_ver', ?int $dias = null): array
    {
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 80) {
            throw new ErroDominio('nome_token_invalido', 422);
        }
        if (!in_array($permissao, self::PERMISSOES, true)) {
            throw new ErroDominio('permissao_invalida', 422);
        }
        $agora = $this->relogio->agora();
        $token = self::PREFIXO . $this->segredos->token();
        $id = $this->daConta->daConta($contaId)->inserir('token_api', [
            'nome' => $nome,
            'token_hash' => $this->segredos->hash(self::PROPOSITO, $token),
            'permissao' => $permissao,
            'criado_em' => Datas::paraBanco($agora),
            'valido_ate' => $dias === null ? null : Datas::paraBanco($agora->modify("+{$dias} days")),
        ]);
        return ['id' => $id, 'token' => $token];
    }

    /** @return array{token: array<string, mixed>, conta: array<string, mixed>}|null */
    public function validar(string $token): ?array
    {
        if (!str_starts_with($token, self::PREFIXO) || strlen($token) > 120) {
            return null;
        }
        $agora = $this->relogio->agora();
        $consulta = $this->pdo->prepare(
            'SELECT * FROM token_api WHERE token_hash = ? AND revogado_em IS NULL AND (valido_ate IS NULL OR valido_ate > ?)'
        );
        $consulta->execute([$this->segredos->hash(self::PROPOSITO, $token), Datas::paraBanco($agora)]);
        $linha = $consulta->fetch(PDO::FETCH_ASSOC);
        if ($linha === false) {
            return null;
        }
        $conta = $this->contas->porId((int) $linha['conta_id']);
        if ($conta === null) {
            return null;
        }
        $ultimo = Datas::doBanco($linha['ultimo_uso_em']);
        if ($ultimo === null || $agora->getTimestamp() - $ultimo->getTimestamp() >= self::INTERVALO_USO) {
            $this->pdo->prepare('UPDATE token_api SET ultimo_uso_em = ? WHERE id = ?')->execute([Datas::paraBanco($agora), $linha['id']]);
        }
        return ['token' => $linha, 'conta' => $conta];
    }

    /** @return list<array<string, mixed>> */
    public function listar(int $contaId): array
    {
        return $this->daConta->daConta($contaId)->consultar(
            'SELECT id, nome, permissao, criado_em, valido_ate, revogado_em, ultimo_uso_em FROM token_api WHERE conta_id = :conta_id ORDER BY id'
        );
    }

    public function revogar(int $contaId, int $id): void
    {
        $escopo = $this->daConta->daConta($contaId);
        $escopo->obter('token_api', ['id' => $id, 'revogado_em' => null]);
        $escopo->atualizar('token_api', ['id' => $id], ['revogado_em' => Datas::paraBanco($this->relogio->agora())]);
    }
}
