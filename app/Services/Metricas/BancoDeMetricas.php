<?php

declare(strict_types=1);

namespace App\Services\Metricas;

use App\Suporte\Banco\Conexao;
use PDO;

/** O banco das métricas, separado do banco da pessoa. Só se conecta quando há o que gravar. */
final class BancoDeMetricas
{
    private const ESPERA_SEGUNDOS = 2;

    /** @param array<string, mixed> $config a parte "metricas" da configuração */
    public function __construct(
        private readonly array $config,
        private ?PDO $pdo = null,
    ) {
    }

    public function ligado(): bool
    {
        return (bool) $this->config['ativas'];
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= Conexao::criar($this->config, null, self::ESPERA_SEGUNDOS);
    }
}
