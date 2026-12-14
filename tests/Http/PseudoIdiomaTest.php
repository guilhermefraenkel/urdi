<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Aplicacao;
use App\Suporte\Idioma\PseudoIdioma;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Tests\CasoDeTeste;

/**
 * Critério 2: "uma língua de teste troca todos os textos". A página é montada na
 * pseudo-língua e todo texto visível precisa vir dela (⟦...⟧). Ficam de fora só os
 * valores formatados (<time>, <data>) e o que é marcado translate="no" (códigos).
 */
final class PseudoIdiomaTest extends CasoDeTeste
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/urdi-qps-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/pt-BR', 0777, true);
        foreach (glob(Aplicacao::raiz() . '/lang/pt-BR/*.json') as $arquivo) {
            copy($arquivo, $this->dir . '/pt-BR/' . basename($arquivo));
        }
        PseudoIdioma::gerar($this->dir);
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

    public function testTodosOsTextosDaPaginaTrocamNaLinguaDeTeste(): void
    {
        $app = $this->app(['caminhos' => ['idiomas' => $this->dir]]);
        $resposta = $app->handle($this->pedido('GET', '/?idioma=qps'));
        $this->assertSame('qps', $resposta->getHeaderLine('Content-Language'));

        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $resposta->getBody());
        libxml_clear_errors();

        $fixos = [];
        foreach ((new DOMXPath($doc))->query('//body//text()') as $texto) {
            $conteudo = trim($texto->textContent);
            if ($conteudo === '' || !preg_match('/\p{L}/u', $conteudo) || $this->ignorado($texto)) {
                continue;
            }
            if (!str_contains($conteudo, '⟦')) {
                $fixos[] = $conteudo;
            }
        }
        $this->assertSame([], $fixos, 'Textos que não vieram dos arquivos de tradução');

        $titulo = $doc->getElementsByTagName('title')->item(0)?->textContent ?? '';
        $this->assertStringContainsString('⟦', $titulo);
    }

    public function testDatasENumerosSeguemOFormatoDaLingua(): void
    {
        $app = $this->app(['caminhos' => ['idiomas' => $this->dir]]);
        $html = (string) $app->handle($this->pedido('GET', '/?idioma=qps'))->getBody();
        $this->assertStringContainsString('1,234,567.89', $html);
        $ptBr = (string) $this->app()->handle($this->pedido('GET', '/'))->getBody();
        $this->assertStringContainsString('1.234.567,89', $ptBr);
    }

    private function ignorado(DOMNode $no): bool
    {
        for ($pai = $no->parentNode; $pai instanceof DOMElement; $pai = $pai->parentNode) {
            if (in_array($pai->tagName, ['script', 'style', 'time', 'data'], true) || $pai->getAttribute('translate') === 'no') {
                return true;
            }
        }
        return false;
    }
}
