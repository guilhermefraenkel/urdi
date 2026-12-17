<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Erros\ErroDominio;
use DateTimeImmutable;

/** Validações comuns da esteira, sempre com código neutro e o campo nos detalhes. */
final class Validar
{
    public static function texto(mixed $valor, string $campo, int $maximo, string $codigoVazio = 'nome_obrigatorio'): string
    {
        if (!is_string($valor) || trim($valor) === '') {
            throw new ErroDominio($codigoVazio, 422, [], ['campo' => $campo]);
        }
        $texto = trim((string) preg_replace('/\s+/u', ' ', $valor));
        if (mb_strlen($texto) > $maximo) {
            throw new ErroDominio('texto_longo', 422, ['maximo' => $maximo], ['campo' => $campo, 'maximo' => $maximo]);
        }
        return $texto;
    }

    /** Um código de item como veio no pedido (texto ou número); vazio ou null vira null. */
    public static function codigo(mixed $valor, string $campo): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (!is_string($valor) && !is_int($valor)) {
            throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => $campo]);
        }
        return (string) $valor;
    }

    /** Texto de várias linhas (registro de andamento): mantém as quebras. */
    public static function textoLivre(mixed $valor, string $campo, int $maximo): string
    {
        if (!is_string($valor) || trim($valor) === '') {
            throw new ErroDominio('texto_obrigatorio', 422, [], ['campo' => $campo]);
        }
        $texto = trim(str_replace("\r\n", "\n", $valor));
        if (mb_strlen($texto) > $maximo) {
            throw new ErroDominio('texto_longo', 422, ['maximo' => $maximo], ['campo' => $campo, 'maximo' => $maximo]);
        }
        return $texto;
    }

    public static function faixa(mixed $valor, string $campo, int $min, int $max): int
    {
        $numero = filter_var($valor, FILTER_VALIDATE_INT);
        if ($numero === false || is_bool($valor) || $numero < $min || $numero > $max) {
            throw new ErroDominio('valor_fora_da_faixa', 422, ['minimo' => $min, 'maximo' => $max], ['campo' => $campo, 'minimo' => $min, 'maximo' => $max]);
        }
        return $numero;
    }

    /** @param list<string> $opcoes */
    public static function opcao(mixed $valor, string $campo, array $opcoes): string
    {
        if (!is_string($valor) || !in_array($valor, $opcoes, true)) {
            throw new ErroDominio('opcao_desconhecida', 422, [], ['campo' => $campo, 'opcoes' => $opcoes]);
        }
        return $valor;
    }

    public static function data(mixed $valor, string $campo): string
    {
        $data = is_string($valor) ? DateTimeImmutable::createFromFormat('!Y-m-d', $valor) : false;
        if ($data === false || $data->format('Y-m-d') !== $valor) {
            throw new ErroDominio('data_nao_reconhecida', 422, [], ['campo' => $campo, 'formato' => 'AAAA-MM-DD']);
        }
        return $valor;
    }

    public static function booleano(mixed $valor, string $campo): bool
    {
        $bool = filter_var($valor, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($bool === null) {
            throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => $campo]);
        }
        return $bool;
    }

    /**
     * Recusa campos que a operação não conhece (evita achar que gravou algo que foi ignorado).
     * @param array<string, mixed> $dados
     * @param list<string> $permitidos
     */
    public static function soCampos(array $dados, array $permitidos): void
    {
        $sobra = array_values(array_diff(array_keys($dados), $permitidos));
        if ($sobra !== []) {
            throw new ErroDominio('campo_desconhecido', 422, ['campo' => $sobra[0]], ['campos' => $sobra, 'permitidos' => $permitidos]);
        }
    }
}
