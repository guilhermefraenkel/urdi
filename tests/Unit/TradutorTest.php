<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Suporte\Contexto;
use App\Suporte\Idioma\ChaveDeTraducaoInexistente;
use App\Suporte\Idioma\Tradutor;
use PHPUnit\Framework\TestCase;

final class TradutorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/urdi-lang-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/pt-BR', 0777, true);
        mkdir($this->dir . '/en', 0777, true);
        file_put_contents($this->dir . '/pt-BR/_idioma.json', '{"locale":"pt_BR","nome":"Português (Brasil)"}');
        file_put_contents($this->dir . '/pt-BR/teste.json', json_encode([
            'ola' => 'Olá, {nome}',
            'so_pt' => 'Só em português',
            'tarefas' => '{n, plural, one {# tarefa} other {# tarefas}}',
            'grupo' => ['interno' => 'Aninhado'],
        ]));
        file_put_contents($this->dir . '/en/_idioma.json', '{"locale":"en_US","nome":"English"}');
        file_put_contents($this->dir . '/en/teste.json', json_encode(['ola' => 'Hello, {nome}']));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*/*') as $f) {
            unlink($f);
        }
        foreach (glob($this->dir . '/*') as $d) {
            rmdir($d);
        }
        rmdir($this->dir);
    }

    private function tradutor(string $idioma = 'pt-BR', bool $estrito = true): Tradutor
    {
        return new Tradutor($this->dir, 'pt-BR', $estrito, new Contexto($idioma, 'America/Sao_Paulo'));
    }

    public function testTraduzComParametrosNaLinguaDaRequisicao(): void
    {
        $this->assertSame('Olá, Ana', $this->tradutor()->t('teste.ola', ['nome' => 'Ana']));
        $this->assertSame('Hello, Ana', $this->tradutor('en')->t('teste.ola', ['nome' => 'Ana']));
    }

    public function testChaveSemTraducaoCaiNoPtBr(): void
    {
        $this->assertSame('Só em português', $this->tradutor('en')->t('teste.so_pt'));
    }

    public function testChaveInexistenteEErroDeDesenvolvimento(): void
    {
        $this->expectException(ChaveDeTraducaoInexistente::class);
        $this->tradutor()->t('teste.nao_existe');
    }

    public function testEmProducaoChaveInexistenteNaoDerrubaATela(): void
    {
        $this->assertSame('teste.nao_existe', $this->tradutor('pt-BR', false)->t('teste.nao_existe'));
    }

    public function testPluralNoFormatoIcuENumerosNaLinguaDoUsuario(): void
    {
        $t = $this->tradutor();
        $this->assertSame('1 tarefa', $t->t('teste.tarefas', ['n' => 1]));
        $this->assertSame('1.200 tarefas', $t->t('teste.tarefas', ['n' => 1200]));
        $this->assertSame('1,200 tarefas', $t->t('teste.tarefas', ['n' => 1200], 'en'));
    }

    public function testArquivoAninhadoViraChaveComPontos(): void
    {
        $this->assertSame('Aninhado', $this->tradutor()->t('teste.grupo.interno'));
        $this->assertSame(['en', 'pt-BR'], $this->tradutor()->idiomasDisponiveis());
        $this->assertSame('en_US', $this->tradutor()->locale('en'));
    }

    public function testCatalogoDoJavascriptVemCompletoComOPtBr(): void
    {
        $catalogo = $this->tradutor()->catalogoCompleto('en');
        $this->assertSame('Hello, {nome}', $catalogo['teste.ola']);
        $this->assertSame('Só em português', $catalogo['teste.so_pt']);
    }
}
