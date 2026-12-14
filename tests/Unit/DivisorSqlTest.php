<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Suporte\Banco\DivisorSql;
use PHPUnit\Framework\TestCase;

final class DivisorSqlTest extends TestCase
{
    public function testDivideRespeitandoAspasEComentarios(): void
    {
        $sql = <<<'SQL'
            -- comentário; com ponto e vírgula
            CREATE TABLE a (x VARCHAR(10) DEFAULT 'a;b');
            /* bloco; de comentário */
            INSERT INTO a VALUES ('it''s; ok'), ("dupla;"), ('barra\'; ok');
            # outro comentário
            SELECT `col;una` FROM a
            SQL;
        $comandos = DivisorSql::dividir($sql);
        $this->assertCount(3, $comandos);
        $this->assertStringStartsWith('CREATE TABLE a', $comandos[0]);
        $this->assertStringContainsString("'a;b'", $comandos[0]);
        $this->assertStringContainsString("('it''s; ok'), (\"dupla;\"), ('barra\\'; ok')", $comandos[1]);
        $this->assertSame('SELECT `col;una` FROM a', $comandos[2]);
    }

    public function testIgnoraComandosVazios(): void
    {
        $this->assertSame(['SELECT 1'], DivisorSql::dividir(";;\n SELECT 1;\n;"));
    }
}
