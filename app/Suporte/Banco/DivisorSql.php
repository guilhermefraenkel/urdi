<?php

declare(strict_types=1);

namespace App\Suporte\Banco;

/**
 * Divide um script SQL em comandos, respeitando textos entre aspas e comentários.
 * Cada comando é executado sozinho, para que um erro no meio do arquivo seja visto.
 */
final class DivisorSql
{
    /** @return list<string> */
    public static function dividir(string $sql): array
    {
        $comandos = [];
        $atual = '';
        $tamanho = strlen($sql);
        $aspas = null;

        for ($i = 0; $i < $tamanho; $i++) {
            $c = $sql[$i];
            $proximo = $sql[$i + 1] ?? '';

            if ($aspas !== null) {
                $atual .= $c;
                if ($c === '\\' && $aspas !== '`') {
                    $atual .= $proximo;
                    $i++;
                } elseif ($c === $aspas) {
                    if ($proximo === $aspas) { // aspas dobradas dentro do texto
                        $atual .= $proximo;
                        $i++;
                    } else {
                        $aspas = null;
                    }
                }
                continue;
            }

            if ($c === "'" || $c === '"' || $c === '`') {
                $aspas = $c;
                $atual .= $c;
                continue;
            }
            if (($c === '-' && $proximo === '-' && in_array($sql[$i + 2] ?? ' ', [' ', "\t", "\n", "\r"], true)) || $c === '#') {
                $fim = strpos($sql, "\n", $i);
                $i = $fim === false ? $tamanho : $fim;
                $atual .= "\n";
                continue;
            }
            if ($c === '/' && $proximo === '*') {
                $fim = strpos($sql, '*/', $i + 2);
                $i = $fim === false ? $tamanho : $fim + 1;
                $atual .= ' ';
                continue;
            }
            if ($c === ';') {
                if (trim($atual) !== '') {
                    $comandos[] = trim($atual);
                }
                $atual = '';
                continue;
            }
            $atual .= $c;
        }
        if (trim($atual) !== '') {
            $comandos[] = trim($atual);
        }
        return $comandos;
    }
}
