<?php

declare(strict_types=1);

namespace App\Services\Ajuda;

use App\Suporte\Erros\ErroDominio;
use App\Suporte\Idioma\Titulos;
use App\Suporte\Idioma\Tradutor;

/**
 * Bragi · as fichas de ajuda: um Markdown por ficha e língua, em lang/{idioma}/ajuda/{chave}.md.
 * No cabeçalho: titulo, resumo, exemplo e relacionadas (chaves separadas por vírgula).
 * O texto aceita parágrafos, listas com "- " e **negrito**. Dentro dele, {marca} vira o nome do
 * produto e {nome:huginn}, o nome da identidade: na ajuda, sempre nos dois, em qualquer modo.
 * Ficha sem tradução cai na língua padrão, como os outros textos.
 */
final class Fichas
{
    private const LIMITE_DA_BUSCA = 10;

    public function __construct(
        private readonly string $diretorio,
        private readonly Tradutor $tradutor,
        private readonly Titulos $titulos,
    ) {
    }

    /** @return list<string> as chaves que existem na língua padrão */
    public function chaves(): array
    {
        $chaves = array_map(static fn (string $a) => basename($a, '.md'), glob($this->pasta($this->tradutor->padrao()) . '/*.md') ?: []);
        sort($chaves);
        return $chaves;
    }

    /**
     * As fichas de um prefixo (ex.: "conceito.") em Markdown corrido, na língua atual: o método da Urdi
     * explicado para uma IA (recurso urdi://regras do servidor MCP).
     */
    public function emTexto(string $prefixo): string
    {
        $partes = [];
        foreach ($this->chaves() as $chave) {
            if (!str_starts_with($chave, $prefixo)) {
                continue;
            }
            $ficha = $this->ler($chave);
            $partes[] = '## ' . $ficha['titulo'] . "\n\n" . trim($ficha['resumo'] . "\n\n" . $ficha['texto']);
        }
        return implode("\n\n", $partes);
    }

    public function existe(string $chave): bool
    {
        return $this->arquivo($chave) !== null;
    }

    /** @return array{chave: string, titulo: string, resumo: string, html: string, exemplo: string|null, relacionadas: list<array{chave: string, titulo: string}>} */
    public function ver(string $chave): array
    {
        $ficha = $this->ler($chave);
        return [
            'chave' => $chave,
            'titulo' => $ficha['titulo'],
            'resumo' => $ficha['resumo'],
            'html' => self::paraHtml($ficha['texto']),
            'exemplo' => $ficha['exemplo'] === '' ? null : $ficha['exemplo'],
            'relacionadas' => array_map(
                fn (string $c) => ['chave' => $c, 'titulo' => $this->ler($c)['titulo']],
                array_values(array_filter(array_map('trim', explode(',', $ficha['relacionadas'])))),
            ),
        ];
    }

    /** Procura no título, no resumo e no texto, sem ligar para acentos. @return list<array{chave: string, titulo: string, resumo: string}> */
    public function buscar(string $procura): array
    {
        $procura = self::simples(trim($procura));
        if ($procura === '') {
            return [];
        }
        $achadas = [];
        foreach ($this->chaves() as $chave) {
            $f = $this->ler($chave);
            $peso = match (true) {
                str_contains(self::simples($f['titulo']), $procura) => 0,
                str_contains(self::simples($f['resumo']), $procura) => 1,
                str_contains(self::simples($f['texto'] . ' ' . $f['exemplo']), $procura) => 2,
                default => null,
            };
            if ($peso !== null) {
                $achadas[] = [$peso, ['chave' => $chave, 'titulo' => $f['titulo'], 'resumo' => $f['resumo']]];
            }
        }
        usort($achadas, static fn (array $a, array $b) => $a[0] <=> $b[0]);
        return array_slice(array_column($achadas, 1), 0, self::LIMITE_DA_BUSCA);
    }

    /** Tudo é escapado antes de virar HTML: a ficha não injeta marcação. */
    public static function paraHtml(string $texto): string
    {
        $html = '';
        foreach (preg_split('/\n\s*\n/', trim($texto)) ?: [] as $trecho) {
            $linhas = explode("\n", htmlspecialchars(trim($trecho), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            $lista = array_filter($linhas, static fn (string $l) => str_starts_with($l, '- ')) === $linhas;
            $html .= $lista
                ? '<ul>' . implode('', array_map(static fn (string $l) => '<li>' . substr($l, 2) . '</li>', $linhas)) . '</ul>'
                : '<p>' . implode(' ', $linhas) . '</p>';
        }
        return (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $html);
    }

    /** @return array{titulo: string, resumo: string, exemplo: string, relacionadas: string, texto: string} */
    private function ler(string $chave): array
    {
        $arquivo = $this->arquivo($chave) ?? throw new ErroDominio('nao_encontrado', 404);
        $bruto = str_replace("\r\n", "\n", (string) file_get_contents($arquivo));
        [, $cabecalho, $texto] = explode("---\n", $bruto, 3) + ['', '', ''];
        $ficha = ['titulo' => $chave, 'resumo' => '', 'exemplo' => '', 'relacionadas' => ''];
        foreach (explode("\n", trim($cabecalho)) as $linha) {
            [$nome, $valor] = array_map('trim', explode(':', $linha, 2) + ['', '']);
            if (isset($ficha[$nome])) {
                $ficha[$nome] = $valor;
            }
        }
        return array_map($this->nomes(...), $ficha + ['texto' => trim($texto)]);
    }

    private function nomes(string $texto): string
    {
        $texto = str_replace('{marca}', $this->tradutor->t('marca.nome'), $texto);
        return (string) preg_replace_callback('/\{nome:([a-z]+)\}/', fn (array $m) => $this->titulos->texto($m[1], 'both'), $texto);
    }

    private function arquivo(string $chave): ?string
    {
        if (!preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)*$/', $chave)) {
            return null;
        }
        foreach ([$this->tradutor->idiomaAtual(), $this->tradutor->padrao()] as $idioma) {
            $arquivo = $this->pasta($idioma) . '/' . $chave . '.md';
            if (is_file($arquivo)) {
                return $arquivo;
            }
        }
        return null;
    }

    private function pasta(string $idioma): string
    {
        return $this->diretorio . '/' . $idioma . '/ajuda';
    }

    private static function simples(string $texto): string
    {
        return (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $texto);
    }
}
