<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Aplicacao;
use App\Suporte\Contexto;
use App\Suporte\Idioma\Tradutor;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Todo código de erro e de aviso usado no código tem mensagem em pt-BR (erro.* e aviso.*),
 * para que a API nunca devolva um código sem a mensagem para a pessoa.
 */
final class CodigosDeErroTest extends TestCase
{
    /** Códigos montados a partir de um campo (Itens::valoresDoTipo). */
    private const MONTADOS = ['agrupador_so_em_projeto', 'ac_vinculada_so_em_projeto', 'agrupador_tipo_errado', 'ac_vinculada_tipo_errado'];

    public function testTodoErroDeDominioTemMensagem(): void
    {
        [$erros, $avisos] = $this->codigosUsados();
        $tradutor = new Tradutor(Aplicacao::raiz() . '/lang', 'pt-BR', true, new Contexto('pt-BR', 'UTC'));
        $this->assertGreaterThan(40, count($erros));
        foreach ([...$erros, ...self::MONTADOS] as $codigo) {
            $this->assertTrue($tradutor->existe("erro.{$codigo}"), "erro.{$codigo}");
        }
        $this->assertGreaterThan(3, count($avisos));
        foreach ($avisos as $codigo) {
            $this->assertTrue($tradutor->existe("aviso.{$codigo}"), "aviso.{$codigo}");
        }
    }

    /** @return array{0: list<string>, 1: list<string>} */
    private function codigosUsados(): array
    {
        $erros = [];
        $avisos = [];
        $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Aplicacao::raiz() . '/app'));
        foreach ($arquivos as $arquivo) {
            if ($arquivo->getExtension() !== 'php') {
                continue;
            }
            $codigo = (string) file_get_contents($arquivo->getPathname());
            preg_match_all("/new ErroDominio\\('([a-z_]+)'/", $codigo, $m);
            array_push($erros, ...$m[1]);
            preg_match_all("/\\['codigo' => '([a-z_]+)'/", $codigo, $m);
            array_push($avisos, ...$m[1]);
        }
        return [array_values(array_unique($erros)), array_values(array_unique($avisos))];
    }
}
