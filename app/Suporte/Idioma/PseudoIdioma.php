<?php

declare(strict_types=1);

namespace App\Suporte\Idioma;

/**
 * Gera a pseudo-língua de teste "qps" a partir do pt-BR: cada texto vira ⟦texto⟧.
 * Assim dá para ver na tela se algum texto ficou fixo no código (ele aparece sem ⟦ ⟧).
 * O formato da língua de teste é o inglês dos EUA, para mostrar datas e números trocando.
 */
final class PseudoIdioma
{
    public const CODIGO = 'qps';

    /** @return int quantidade de textos gerados */
    public static function gerar(string $diretorioIdiomas, string $origem = 'pt-BR'): int
    {
        $destino = $diretorioIdiomas . '/' . self::CODIGO;
        if (!is_dir($destino)) {
            mkdir($destino, 0775, true);
        }
        foreach (glob($destino . '/*.json') ?: [] as $antigo) {
            unlink($antigo);
        }

        $total = 0;
        foreach (glob($diretorioIdiomas . '/' . $origem . '/*.json') ?: [] as $arquivo) {
            $nome = basename($arquivo);
            if (str_starts_with($nome, '_')) {
                continue;
            }
            $dados = json_decode((string) file_get_contents($arquivo), true, 64, JSON_THROW_ON_ERROR);
            array_walk_recursive($dados, static function (&$texto) use (&$total): void {
                $texto = '⟦' . $texto . '⟧';
                $total++;
            });
            file_put_contents($destino . '/' . $nome, json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        }
        $total += self::gerarFichas($diretorioIdiomas . '/' . $origem . '/ajuda', $destino . '/ajuda');
        file_put_contents($destino . '/_idioma.json', json_encode(
            ['locale' => 'en_US', 'nome' => 'Pseudo-língua de teste', 'teste' => true],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE,
        ) . "\n");
        return $total;
    }

    /** As fichas de ajuda: título, resumo, exemplo e cada parágrafo do texto. */
    private static function gerarFichas(string $origem, string $destino): int
    {
        if (!is_dir($destino)) {
            mkdir($destino, 0775, true);
        }
        foreach (glob($destino . '/*.md') ?: [] as $antiga) {
            unlink($antiga);
        }
        $total = 0;
        foreach (glob($origem . '/*.md') ?: [] as $arquivo) {
            [, $cabecalho, $texto] = explode("---\n", str_replace("\r\n", "\n", (string) file_get_contents($arquivo)), 3);
            $cabecalho = preg_replace('/^(titulo|resumo|exemplo): (.+)$/mu', '$1: ⟦$2⟧', $cabecalho, -1, $n);
            $texto = preg_replace('/^(- )?(.+)$/mu', '$1⟦$2⟧', $texto, -1, $m);
            $total += $n + $m;
            file_put_contents($destino . '/' . basename($arquivo), "---\n{$cabecalho}---\n{$texto}");
        }
        return $total;
    }
}
