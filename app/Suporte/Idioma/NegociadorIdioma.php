<?php

declare(strict_types=1);

namespace App\Suporte\Idioma;

/**
 * Escolhe a língua a partir do cabeçalho Accept-Language do navegador.
 * Aceita a língua exata (pt-BR) ou a mesma língua de outra região (pt-PT → pt-BR; en-GB → en).
 */
final class NegociadorIdioma
{
    /**
     * @param list<string> $disponiveis
     */
    public static function escolher(?string $cabecalho, array $disponiveis, string $padrao): string
    {
        if ($cabecalho === null || trim($cabecalho) === '' || $disponiveis === []) {
            return $padrao;
        }

        $pedidos = [];
        foreach (explode(',', $cabecalho) as $ordem => $parte) {
            $pedacos = explode(';', trim($parte));
            $tag = strtolower(trim($pedacos[0]));
            if ($tag === '' || $tag === '*') {
                continue;
            }
            $q = 1.0;
            foreach (array_slice($pedacos, 1) as $param) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $param, $m)) {
                    $q = (float) $m[1];
                }
            }
            if ($q > 0) {
                $pedidos[] = ['tag' => str_replace('_', '-', $tag), 'q' => $q, 'ordem' => $ordem];
            }
        }
        usort($pedidos, static fn ($a, $b) => [$b['q'], $a['ordem']] <=> [$a['q'], $b['ordem']]);

        $porTag = [];
        foreach ($disponiveis as $idioma) {
            $porTag[strtolower($idioma)] = $idioma;
        }

        foreach ($pedidos as $pedido) {
            if (isset($porTag[$pedido['tag']])) {
                return $porTag[$pedido['tag']];
            }
            $lingua = explode('-', $pedido['tag'])[0];
            foreach ($porTag as $tag => $idioma) {
                if (explode('-', $tag)[0] === $lingua) {
                    return $idioma;
                }
            }
        }

        return $padrao;
    }
}
