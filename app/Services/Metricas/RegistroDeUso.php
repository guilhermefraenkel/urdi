<?php

declare(strict_types=1);

namespace App\Services\Metricas;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Log;
use App\Suporte\Relogio;
use PDO;
use Throwable;

/**
 * O registro de eventos de uso da Urdi inteira: escuta os eventos de domínio e grava só os do
 * catálogo (config/metricas.php), com um pseudônimo no lugar da conta.
 * - Com "Ajudar a melhorar" desligada, nenhum evento é gravado; só os erros técnicos, sem pseudônimo.
 * - Nunca atrapalha a pessoa: se o banco das métricas não responder, o evento se perde e a vida segue.
 */
final class RegistroDeUso
{
    private bool $indisponivel = false;

    /** @param array<string, array<string, mixed>> $catalogo */
    public function __construct(
        private readonly BancoDeMetricas $banco,
        private readonly DaConta $daConta,
        private readonly Relogio $relogio,
        private readonly Log $log,
        private readonly array $catalogo,
    ) {
    }

    /** Para Eventos::ouvirTudo. @param array<string, mixed> $dados precisa de conta_id */
    public function ouvir(string $evento, array $dados): void
    {
        if (!isset($this->catalogo[$evento], $dados['conta_id'])) {
            return;
        }
        $this->tentar(function () use ($evento, $dados): void {
            $contaId = (int) $dados['conta_id'];
            if (!$this->podeRegistrar($contaId)) {
                return;
            }
            $propriedades = self::filtrar($this->catalogo[$evento], $dados);
            $this->inserir('evento_recente', [
                'pseudonimo' => $this->pseudonimo($contaId),
                'evento' => $evento,
                'propriedades' => $propriedades === [] ? null : json_encode($propriedades, JSON_THROW_ON_ERROR),
                'ocorrido_em' => $this->agora(),
            ]);
        });
    }

    /** Um erro inesperado: o tipo e o lugar no código, nunca a mensagem nem o endereço pedido. */
    public function erro(Throwable $erro, ?int $contaId): void
    {
        $this->tentar(function () use ($erro, $contaId): void {
            $pseudonimo = null;
            try {
                $pseudonimo = $contaId !== null && $this->podeRegistrar($contaId) ? $this->pseudonimo($contaId) : null;
            } catch (Throwable) {
                // Sem saber a escolha da pessoa, o erro fica sem pseudônimo.
            }
            $this->inserir('erro_tecnico', [
                'pseudonimo' => $pseudonimo,
                'tipo' => mb_substr($erro::class, 0, 190),
                'detalhe' => mb_substr(basename($erro->getFile()) . ':' . $erro->getLine(), 0, 255),
                'ocorrido_em' => $this->agora(),
            ]);
        });
    }

    /** Só o que o catálogo combina passa. @param array<string, mixed> $regras @param array<string, mixed> $dados @return array<string, bool|int|string> */
    private static function filtrar(array $regras, array $dados): array
    {
        $aceitas = [];
        foreach ($regras as $nome => $regra) {
            $valor = $dados[$nome] ?? null;
            $serve = match (true) {
                $regra === 'sim_nao' => is_bool($valor),
                isset($regra['de']) => is_int($valor) && $valor >= $regra['de'] && $valor <= $regra['ate'],
                default => is_string($valor) && in_array($valor, $regra, true),
            };
            if ($serve) {
                $aceitas[$nome] = $valor;
            }
        }
        return $aceitas;
    }

    private function podeRegistrar(int $contaId): bool
    {
        $preferencia = $this->daConta->daConta($contaId)->buscarUm('preferencia', []);
        return $preferencia !== null && (int) $preferencia['ajudar_melhorar'] === 1;
    }

    private function pseudonimo(int $contaId): string
    {
        $pdo = $this->banco->pdo();
        // Dois pedidos ao mesmo tempo: o primeiro cria, o outro lê.
        $pdo->prepare('INSERT IGNORE INTO pseudonimo (conta_id, pseudonimo) VALUES (?, ?)')->execute([$contaId, bin2hex(random_bytes(16))]);
        $consulta = $pdo->prepare('SELECT pseudonimo FROM pseudonimo WHERE conta_id = ?');
        $consulta->execute([$contaId]);
        return (string) $consulta->fetch(PDO::FETCH_COLUMN);
    }

    /** @param array<string, string|null> $linha */
    private function inserir(string $tabela, array $linha): void
    {
        $this->banco->pdo()->prepare(sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $tabela,
            implode(', ', array_keys($linha)),
            implode(', ', array_fill(0, count($linha), '?')),
        ))->execute(array_values($linha));
    }

    private function agora(): string
    {
        return Datas::paraBanco($this->relogio->agora());
    }

    private function tentar(callable $gravar): void
    {
        if ($this->indisponivel || !$this->banco->ligado()) {
            return;
        }
        try {
            $gravar();
        } catch (Throwable $erro) {
            $this->indisponivel = true; // uma tentativa por pedido
            $this->log->registrar('metricas', $erro::class . ': ' . $erro->getMessage());
        }
    }
}
