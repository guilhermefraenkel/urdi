<?php

declare(strict_types=1);

namespace Tests\Integracao;

use App\Aplicacao;
use App\Suporte\Banco\Conexao;
use App\Suporte\Banco\Migrador;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Migrador contra um MySQL de verdade, no banco de testes (DB_TESTE_DATABASE).
 * Fica de lado (skipped) se o MySQL não estiver no ar.
 */
final class MigradorTest extends TestCase
{
    private PDO $pdo;
    private string $dir;

    protected function setUp(): void
    {
        $config = Aplicacao::configuracao();
        $banco = $config['db']['banco_teste'] . '_migrador'; // banco só deste teste: os outros usam o urdi_teste
        try {
            $raiz = Conexao::criar($config['db'], '');
            $raiz->exec("DROP DATABASE IF EXISTS `{$banco}`");
            Conexao::criarBanco($config['db'], $banco);
            $this->pdo = Conexao::criar($config['db'], $banco);
        } catch (Throwable $e) {
            $this->markTestSkipped('MySQL indisponível: ' . $e->getMessage());
        }
        $this->dir = sys_get_temp_dir() . '/urdi-mig-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/0001_primeira.sql', "CREATE TABLE t1 (id INT PRIMARY KEY, txt VARCHAR(20) DEFAULT 'a;b');\nINSERT INTO t1 (id) VALUES (1);");
        file_put_contents($this->dir . '/0002_segunda.sql', "-- comentário\nCREATE TABLE t2 (id INT PRIMARY KEY);");
    }

    protected function tearDown(): void
    {
        foreach (glob(($this->dir ?? '/nao') . '/*') ?: [] as $f) {
            unlink($f);
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testAplicaEmOrdemERegistraUmaVezSo(): void
    {
        $migrador = new Migrador($this->pdo, $this->dir);
        $this->assertSame(['0001_primeira.sql', '0002_segunda.sql'], $migrador->pendentes());
        $this->assertSame(['0001_primeira.sql', '0002_segunda.sql'], $migrador->aplicarPendentes());
        $this->assertSame('a;b', $this->pdo->query('SELECT txt FROM t1')->fetchColumn());
        $this->assertSame([], $migrador->pendentes());
        $this->assertSame([], $migrador->aplicarPendentes(), 'Rodar de novo não aplica nada');

        file_put_contents($this->dir . '/0003_terceira.sql', 'CREATE TABLE t3 (id INT PRIMARY KEY);');
        $this->assertSame(['0003_terceira.sql'], $migrador->aplicarPendentes());
        $this->assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM migracao_aplicada')->fetchColumn());
    }

    public function testApontaScriptAlteradoDepoisDeAplicado(): void
    {
        $migrador = new Migrador($this->pdo, $this->dir);
        $migrador->aplicarPendentes();
        file_put_contents($this->dir . '/0002_segunda.sql', "CREATE TABLE t2 (id INT PRIMARY KEY, x INT);");
        $this->assertSame(['0002_segunda.sql'], $migrador->alterados());
        $this->assertSame([], $migrador->pendentes());
    }

    public function testErroDizOArquivoEOComandoENaoRegistra(): void
    {
        file_put_contents($this->dir . '/0003_quebrada.sql', "CREATE TABLE t3 (id INT PRIMARY KEY);\nCREATE TABLE t3 (id INT);");
        $migrador = new Migrador($this->pdo, $this->dir);
        try {
            $migrador->aplicarPendentes();
            $this->fail('Deveria ter parado no erro');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('0003_quebrada.sql, comando 2 de 2', $e->getMessage());
        }
        $this->assertSame(['0003_quebrada.sql'], $migrador->pendentes());
    }

    public function testRecusaNomeForaDoPadrao(): void
    {
        file_put_contents($this->dir . '/sem_numero.sql', 'SELECT 1;');
        $this->expectException(RuntimeException::class);
        (new Migrador($this->pdo, $this->dir))->pendentes();
    }

    public function testSessaoDoBancoEmUtc(): void
    {
        $this->assertSame('+00:00', $this->pdo->query('SELECT @@session.time_zone')->fetchColumn());
    }
}
