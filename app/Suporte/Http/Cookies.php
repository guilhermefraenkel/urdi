<?php

declare(strict_types=1);

namespace App\Suporte\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Cookies da Urdi: só os essenciais (sessão e identificador do navegador),
 * sempre HttpOnly, SameSite=Lax e Secure quando há HTTPS (ou em produção).
 */
final class Cookies
{
    /**
     * @param array{dominio: string, seguro: string} $config
     */
    public function __construct(
        private readonly array $config,
        private readonly bool $producao,
    ) {
    }

    public static function requisicaoSegura(ServerRequestInterface $requisicao): bool
    {
        return $requisicao->getUri()->getScheme() === 'https'
            || strtolower($requisicao->getHeaderLine('X-Forwarded-Proto')) === 'https';
    }

    public function seguro(ServerRequestInterface $requisicao): bool
    {
        return match (strtolower($this->config['seguro'])) {
            'true', '1', 'sim' => true,
            'false', '0', 'nao' => false,
            default => $this->producao || self::requisicaoSegura($requisicao),
        };
    }

    public function ler(ServerRequestInterface $requisicao, string $nome): ?string
    {
        $valor = $requisicao->getCookieParams()[$nome] ?? null;
        return is_string($valor) && $valor !== '' ? $valor : null;
    }

    /**
     * @param int|null $maxIdade segundos; null = cookie de sessão do navegador (some ao fechar)
     */
    public function definir(
        ResponseInterface $resposta,
        ServerRequestInterface $requisicao,
        string $nome,
        string $valor,
        ?int $maxIdade = null,
    ): ResponseInterface {
        $partes = [rawurlencode($nome) . '=' . rawurlencode($valor), 'Path=/'];
        if ($maxIdade !== null) {
            $partes[] = 'Max-Age=' . max(0, $maxIdade);
            $partes[] = 'Expires=' . gmdate('D, d M Y H:i:s \G\M\T', time() + max(0, $maxIdade));
        }
        if ($this->config['dominio'] !== '') {
            $partes[] = 'Domain=' . $this->config['dominio'];
        }
        if ($this->seguro($requisicao)) {
            $partes[] = 'Secure';
        }
        $partes[] = 'HttpOnly';
        $partes[] = 'SameSite=Lax';
        return $resposta->withAddedHeader('Set-Cookie', implode('; ', $partes));
    }

    public function apagar(ResponseInterface $resposta, ServerRequestInterface $requisicao, string $nome): ResponseInterface
    {
        return $this->definir($resposta, $requisicao, $nome, '', 0);
    }
}
