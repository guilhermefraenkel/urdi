<?php

declare(strict_types=1);

namespace App\Suporte\Banco;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Aplica os scripts SQL versionados de database/migrations/ (NNNN_nome.sql), em ordem,
 * e registra os aplicados na tabela migracao_aplicada. Cada script roda uma vez só.
 * Um script já aplicado que mudou depois é apontado (nunca reaplicado).
 */
final class Migrador
{
    public const TABELA = 'migracao_aplicada';
    private const PADRAO_ARQUIVO = '/^\d{4}_[a-z0-9_]+\.sql$/';

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $diretorio,
    ) {
    }

    public function garantirTabela(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS ' . self::TABELA . ' (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                arquivo VARCHAR(190) NOT NULL,
                checksum CHAR(64) NOT NULL,
                aplicada_em DATETIME NOT NULL,
                duracao_ms INT UNSIGNED NOT NULL DEFAULT 0,
                UNIQUE KEY uq_migracao_arquivo (arquivo)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /** @return array<string, string> arquivo => checksum de todos os scripts da pasta, em ordem */
    public function scripts(): array
    {
        $scripts = [];
        foreach (glob($this->diretorio . '/*.sql') ?: [] as $caminho) {
            $nome = basename($caminho);
            if (!preg_match(self::PADRAO_ARQUIVO, $nome)) {
                throw new RuntimeException("Nome de script fora do padrão NNNN_nome.sql: {$nome}");
            }
            $scripts[$nome] = hash_file('sha256', $caminho);
        }
        ksort($scripts, SORT_STRING);
        return $scripts;
    }

    /** @return array<string, string> arquivo => checksum já aplicados */
    public function aplicados(): array
    {
        $this->garantirTabela();
        $linhas = $this->pdo->query('SELECT arquivo, checksum FROM ' . self::TABELA . ' ORDER BY arquivo')->fetchAll();
        return array_column($linhas, 'checksum', 'arquivo');
    }

    /** @return list<string> */
    public function pendentes(): array
    {
        return array_values(array_diff(array_keys($this->scripts()), array_keys($this->aplicados())));
    }

    /** @return list<string> scripts aplicados que mudaram desde então */
    public function alterados(): array
    {
        $aplicados = $this->aplicados();
        $alterados = [];
        foreach ($this->scripts() as $arquivo => $checksum) {
            if (isset($aplicados[$arquivo]) && $aplicados[$arquivo] !== $checksum) {
                $alterados[] = $arquivo;
            }
        }
        return $alterados;
    }

    /**
     * Aplica os pendentes, em ordem. Para no primeiro erro, dizendo o arquivo e o comando.
     *
     * @param callable(string): void|null $aoAplicar
     * @return list<string> arquivos aplicados agora
     */
    public function aplicarPendentes(?callable $aoAplicar = null): array
    {
        $scripts = $this->scripts();
        $aplicadosAgora = [];
        foreach ($this->pendentes() as $arquivo) {
            $inicio = hrtime(true);
            $comandos = DivisorSql::dividir((string) file_get_contents($this->diretorio . '/' . $arquivo));
            foreach ($comandos as $n => $comando) {
                try {
                    $this->pdo->exec($comando);
                } catch (Throwable $erro) {
                    throw new RuntimeException(sprintf(
                        "%s, comando %d de %d: %s\n%s",
                        $arquivo,
                        $n + 1,
                        count($comandos),
                        $erro->getMessage(),
                        mb_strimwidth($comando, 0, 300, '…'),
                    ), 0, $erro);
                }
            }
            $registro = $this->pdo->prepare(
                'INSERT INTO ' . self::TABELA . ' (arquivo, checksum, aplicada_em, duracao_ms) VALUES (?, ?, ?, ?)'
            );
            $registro->execute([$arquivo, $scripts[$arquivo], gmdate('Y-m-d H:i:s'), (int) ((hrtime(true) - $inicio) / 1e6)]);
            $aplicadosAgora[] = $arquivo;
            if ($aoAplicar !== null) {
                $aoAplicar($arquivo);
            }
        }
        return $aplicadosAgora;
    }
}
