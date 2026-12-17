<?php

declare(strict_types=1);

namespace Tests;

use App\Aplicacao;
use App\Suporte\Idioma\PseudoIdioma;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Critério 2: "uma língua de teste troca todos os textos". Monta a pseudo-língua numa pasta
 * temporária e aponta os textos visíveis que não vieram dela (⟦...⟧). Ficam de fora só os
 * valores formatados (<time>, <data>), os dados da pessoa (translate="no") e scripts.
 */
trait VerificaPseudoIdioma
{
    private ?string $pastaIdiomas = null;

    protected function pastaComPseudoIdioma(): string
    {
        if ($this->pastaIdiomas !== null) {
            return $this->pastaIdiomas;
        }
        $dir = sys_get_temp_dir() . '/urdi-qps-' . bin2hex(random_bytes(4));
        mkdir($dir . '/pt-BR/ajuda', 0777, true);
        foreach (glob(Aplicacao::raiz() . '/lang/pt-BR/*.json') as $arquivo) {
            copy($arquivo, $dir . '/pt-BR/' . basename($arquivo));
        }
        foreach (glob(Aplicacao::raiz() . '/lang/pt-BR/ajuda/*.md') as $arquivo) {
            copy($arquivo, $dir . '/pt-BR/ajuda/' . basename($arquivo));
        }
        PseudoIdioma::gerar($dir);
        return $this->pastaIdiomas = $dir;
    }

    protected function apagarPseudoIdioma(): void
    {
        if ($this->pastaIdiomas === null) {
            return;
        }
        foreach ([...glob($this->pastaIdiomas . '/*/ajuda/*'), ...glob($this->pastaIdiomas . '/*/*.json')] as $f) {
            unlink($f);
        }
        foreach ([...glob($this->pastaIdiomas . '/*/ajuda'), ...glob($this->pastaIdiomas . '/*')] as $d) {
            rmdir($d);
        }
        rmdir($this->pastaIdiomas);
        $this->pastaIdiomas = null;
    }

    /** @return list<string> textos visíveis que não vieram dos arquivos de tradução */
    protected function textosFixos(string $html): array
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();

        $fixos = [];
        $xpath = new DOMXPath($doc);
        foreach ($xpath->query('//body//text()') as $texto) {
            $conteudo = trim($texto->textContent);
            if ($conteudo === '' || !preg_match('/\p{L}/u', $conteudo) || $this->ignorado($texto)) {
                continue;
            }
            if (!str_contains($conteudo, '⟦')) {
                $fixos[] = $conteudo;
            }
        }
        // Atributos lidos por pessoas: rótulos acessíveis, dicas e marcadores de campo.
        foreach ($xpath->query('//body//*[@aria-label or @title or @placeholder or @data-copiado]') as $elemento) {
            foreach (['aria-label', 'title', 'placeholder', 'data-copiado'] as $atributo) {
                $valor = trim($elemento->getAttribute($atributo));
                if ($valor !== '' && preg_match('/\p{L}/u', $valor) && !str_contains($valor, '⟦')) {
                    $fixos[] = "[{$atributo}] {$valor}";
                }
            }
        }
        $titulo = $doc->getElementsByTagName('title')->item(0)?->textContent ?? '';
        if (!str_contains($titulo, '⟦')) {
            $fixos[] = "[title] {$titulo}";
        }
        return $fixos;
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
