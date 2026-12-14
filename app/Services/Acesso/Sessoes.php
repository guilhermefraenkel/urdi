<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Models\Contas;
use App\Services\Emails;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;
use App\Suporte\Seguranca\Segredos;
use PDO;

/**
 * Sessões próprias da Urdi, guardadas na tabela sessao (o cookie leva só um token aleatório).
 * - "Lembrar este aparelho": 7 dias renovados a cada uso, com teto de 30 dias desde a entrada.
 * - Sem lembrar: o cookie some ao fechar o navegador (e o servidor encerra após algumas horas sem uso).
 * - Encerrada ou vencida deixa de valer na hora, em qualquer requisição.
 * Nada de localização: nem IP nem cidade.
 */
final class Sessoes
{
    private const PROPOSITO = 'sessao';
    /** Grava o último uso no máximo a cada 5 minutos, para não escrever no banco a cada clique. */
    private const INTERVALO_RENOVACAO = 300;

    /** @param array{lembrar_dias: int, teto_dias: int, sem_lembrar_horas: int} $prazos */
    public function __construct(
        private readonly PDO $pdo,
        private readonly Contas $contas,
        private readonly Segredos $segredos,
        private readonly Relogio $relogio,
        private readonly DaConta $daConta,
        private readonly NomeDoAparelho $nomes,
        private readonly Emails $emails,
        private readonly array $prazos,
    ) {
    }

    /**
     * Abre uma sessão nova (o token muda a cada entrada).
     * @return array{token: string, id: int, max_idade: int|null}
     */
    public function criar(int $contaId, string $jeito, bool $lembrar, ?string $agenteUsuario, ?string $navegadorId): array
    {
        $conta = $this->contas->porId($contaId) ?? throw new ErroDominio('nao_encontrado', 404);
        $agora = $this->relogio->agora();
        $maximo = $agora->modify('+' . $this->prazos['teto_dias'] . ' days');
        $expira = $this->proximaExpiracao($lembrar, $maximo);
        $token = $this->segredos->token();
        $navegadorHash = $navegadorId === null ? null : $this->segredos->hash('navegador', $navegadorId);
        $nome = $this->nomes->nome($agenteUsuario, (string) $conta['idioma']);

        $novoAparelho = $this->novoAparelho($contaId, $navegadorHash);

        $this->pdo->prepare(
            'INSERT INTO sessao (conta_id, token_hash, nome, agente_usuario, navegador_hash, jeito_entrada, lembrar,
                                 criada_em, ultimo_uso_em, expira_em, expira_no_maximo_em)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $contaId,
            $this->segredos->hash(self::PROPOSITO, $token),
            $nome,
            $agenteUsuario === null ? null : mb_substr($agenteUsuario, 0, 255),
            $navegadorHash,
            $jeito,
            $lembrar ? 1 : 0,
            Datas::paraBanco($agora),
            Datas::paraBanco($agora),
            Datas::paraBanco($expira),
            Datas::paraBanco($maximo),
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $this->contas->registrarAcesso($contaId);

        if ($novoAparelho) {
            $this->emails->novoAcesso($conta, $nome, $agora);
        }

        return ['token' => $token, 'id' => $id, 'max_idade' => $lembrar ? $expira->getTimestamp() - $agora->getTimestamp() : null];
    }

    /**
     * Confere o token do cookie. Devolve a sessão e a conta, ou null se não vale mais.
     * 'max_idade' vem preenchido quando o cookie de "lembrar" precisa ser renovado.
     * @return array{sessao: array<string, mixed>, conta: array<string, mixed>, renovar_cookie: int|null}|null
     */
    public function validar(string $token): ?array
    {
        if ($token === '' || strlen($token) > 100) {
            return null;
        }
        $consulta = $this->pdo->prepare('SELECT * FROM sessao WHERE token_hash = ? AND encerrada_em IS NULL');
        $consulta->execute([$this->segredos->hash(self::PROPOSITO, $token)]);
        $sessao = $consulta->fetch(PDO::FETCH_ASSOC);
        if ($sessao === false) {
            return null;
        }

        $agora = $this->relogio->agora();
        $maximo = Datas::doBanco($sessao['expira_no_maximo_em']);
        if (Datas::doBanco($sessao['expira_em']) <= $agora || $maximo <= $agora) {
            $this->pdo->prepare('UPDATE sessao SET encerrada_em = ?, encerrada_por = ? WHERE id = ? AND encerrada_em IS NULL')
                ->execute([Datas::paraBanco($agora), 'expiracao', $sessao['id']]);
            return null;
        }

        $conta = $this->contas->porId((int) $sessao['conta_id']);
        if ($conta === null) {
            return null;
        }

        $renovarCookie = null;
        $ultimoUso = Datas::doBanco($sessao['ultimo_uso_em']);
        if ($agora->getTimestamp() - $ultimoUso->getTimestamp() >= self::INTERVALO_RENOVACAO) {
            $lembrar = (bool) $sessao['lembrar'];
            $expira = $this->proximaExpiracao($lembrar, $maximo);
            $this->pdo->prepare('UPDATE sessao SET ultimo_uso_em = ?, expira_em = ? WHERE id = ?')
                ->execute([Datas::paraBanco($agora), Datas::paraBanco($expira), $sessao['id']]);
            $sessao['ultimo_uso_em'] = Datas::paraBanco($agora);
            $sessao['expira_em'] = Datas::paraBanco($expira);
            $this->contas->registrarAcesso((int) $conta['id']);
            if ($lembrar) {
                $renovarCookie = $expira->getTimestamp() - $agora->getTimestamp();
            }
        }

        return ['sessao' => $sessao, 'conta' => $conta, 'renovar_cookie' => $renovarCookie];
    }

    /** Sessões ativas da conta da requisição, a mais usada primeiro. @return list<array<string, mixed>> */
    public function listar(): array
    {
        return $this->daConta->consultar(
            'SELECT id, nome, jeito_entrada, lembrar, criada_em, ultimo_uso_em, expira_em
             FROM sessao WHERE conta_id = :conta_id AND encerrada_em IS NULL AND expira_em > :agora1 AND expira_no_maximo_em > :agora2
             ORDER BY ultimo_uso_em DESC, id DESC',
            ['agora1' => $agora = Datas::paraBanco($this->relogio->agora()), 'agora2' => $agora],
        );
    }

    public function renomear(int $id, string $nome): void
    {
        $nome = trim($nome);
        if ($nome === '' || mb_strlen($nome) > 80) {
            throw new ErroDominio('nome_sessao_invalido', 422, ['maximo' => 80]);
        }
        $this->daConta->obter('sessao', ['id' => $id, 'encerrada_em' => null]);
        $this->daConta->atualizar('sessao', ['id' => $id], ['nome' => $nome]);
    }

    public function encerrar(int $id, string $motivo = 'usuario'): void
    {
        $this->daConta->obter('sessao', ['id' => $id, 'encerrada_em' => null]);
        $this->daConta->atualizar('sessao', ['id' => $id, 'encerrada_em' => null], [
            'encerrada_em' => Datas::paraBanco($this->relogio->agora()),
            'encerrada_por' => $motivo,
        ]);
    }

    /** Desconecta todas as outras sessões da conta. @return int quantas foram encerradas */
    public function encerrarOutras(int $sessaoAtual, string $motivo = 'outra_sessao'): int
    {
        return $this->daConta->executar(
            'UPDATE sessao SET encerrada_em = :agora, encerrada_por = :motivo
             WHERE conta_id = :conta_id AND id <> :atual AND encerrada_em IS NULL',
            ['agora' => Datas::paraBanco($this->relogio->agora()), 'motivo' => $motivo, 'atual' => $sessaoAtual],
        );
    }

    /** Depois de redefinir a senha pelo link (sem sessão aberta): encerra todas. */
    public function encerrarTodas(int $contaId, string $motivo): int
    {
        return $this->daConta->daConta($contaId)->executar(
            'UPDATE sessao SET encerrada_em = :agora, encerrada_por = :motivo WHERE conta_id = :conta_id AND encerrada_em IS NULL',
            ['agora' => Datas::paraBanco($this->relogio->agora()), 'motivo' => $motivo],
        );
    }

    private function proximaExpiracao(bool $lembrar, \DateTimeImmutable $maximo): \DateTimeImmutable
    {
        $agora = $this->relogio->agora();
        $expira = $lembrar
            ? $agora->modify('+' . $this->prazos['lembrar_dias'] . ' days')
            : $agora->modify('+' . $this->prazos['sem_lembrar_horas'] . ' hours');
        return $expira < $maximo ? $expira : $maximo;
    }

    /** Aparelho novo = a conta já tinha sessões, mas nunca neste navegador. */
    private function novoAparelho(int $contaId, ?string $navegadorHash): bool
    {
        $consulta = $this->pdo->prepare('SELECT COUNT(*), SUM(navegador_hash = ?) FROM sessao WHERE conta_id = ?');
        $consulta->execute([$navegadorHash ?? '', $contaId]);
        [$total, $mesmoNavegador] = $consulta->fetch(PDO::FETCH_NUM);
        return (int) $total > 0 && (int) $mesmoNavegador === 0;
    }
}
