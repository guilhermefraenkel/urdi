<?php

declare(strict_types=1);

namespace App\Suporte\Http;

use InvalidArgumentException;

/**
 * Proteção CSRF da Urdi (decidida em 13/12/2026 no lugar do slim/csrf, que depende de $_SESSION).
 *
 * O token é um HMAC do "vínculo" da requisição:
 *  - antes do login: o identificador aleatório do navegador (cookie essencial);
 *  - depois do login (Fase 2): o hash do token da sessão, então o token muda a cada login.
 * O servidor não guarda nada: recalcula e compara em tempo constante.
 * Cada página recebe o token mascarado com um valor aleatório novo (contra ataques
 * que exploram a compressão), mas todos os mascaramentos do mesmo vínculo valem.
 */
final class Csrf
{
    public const CABECALHO = 'X-CSRF-Token';
    public const CAMPO = '_csrf';
    public const ATRIBUTO_VINCULO = 'csrf_vinculo';

    private const TAMANHO = 32;

    public function __construct(private readonly string $segredo)
    {
        if (strlen($segredo) < 32) {
            throw new InvalidArgumentException('APP_SECRET ausente ou curto demais (gere com: php bin/urdi chave:gerar).');
        }
    }

    /** Token mascarado para pôr na página ou no formulário. */
    public function token(string $vinculo): string
    {
        $bruto = $this->bruto($vinculo);
        $mascara = random_bytes(self::TAMANHO);
        return self::b64($mascara . ($mascara ^ $bruto));
    }

    public function valido(?string $vinculo, ?string $token): bool
    {
        if ($vinculo === null || $vinculo === '' || $token === null || $token === '') {
            return false;
        }
        $decodificado = self::deB64($token);
        if ($decodificado === null || strlen($decodificado) !== 2 * self::TAMANHO) {
            return false;
        }
        $mascara = substr($decodificado, 0, self::TAMANHO);
        $mascarado = substr($decodificado, self::TAMANHO);
        return hash_equals($this->bruto($vinculo), $mascara ^ $mascarado);
    }

    private function bruto(string $vinculo): string
    {
        return hash_hmac('sha256', 'csrf|' . $vinculo, $this->segredo, true);
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function deB64(string $texto): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $texto)) {
            return null;
        }
        $bytes = base64_decode(strtr($texto, '-_', '+/'), true);
        return $bytes === false ? null : $bytes;
    }
}
