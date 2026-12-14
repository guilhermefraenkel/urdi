<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Suporte\Idioma\Tradutor;

/**
 * Nome automático da sessão a partir do navegador e do sistema (ex.: "Chrome no Windows").
 * Os nomes de produto não se traduzem; o "no" e o "desconhecido" vêm das traduções.
 * Nada de localização.
 */
final class NomeDoAparelho
{
    private const NAVEGADORES = [
        '/Edg(e|A|iOS)?\//' => 'Edge',
        '/OPR\/|Opera/' => 'Opera',
        '/SamsungBrowser/' => 'Samsung Internet',
        '/Firefox\/|FxiOS/' => 'Firefox',
        '/Chrome\/|CriOS/' => 'Chrome',
        '/Safari\//' => 'Safari',
    ];

    private const SISTEMAS = [
        '/iPhone/' => 'iPhone',
        '/iPad/' => 'iPad',
        '/Android/' => 'Android',
        '/CrOS/' => 'ChromeOS',
        '/Windows/' => 'Windows',
        '/Mac OS X|Macintosh/' => 'macOS',
        '/Linux/' => 'Linux',
    ];

    public function __construct(private readonly Tradutor $tradutor)
    {
    }

    public function nome(?string $agenteUsuario, ?string $idioma = null): string
    {
        $agente = (string) $agenteUsuario;
        $navegador = $this->primeiro(self::NAVEGADORES, $agente) ?? $this->tradutor->t('acesso.aparelho.navegador_desconhecido', [], $idioma);
        $sistema = $this->primeiro(self::SISTEMAS, $agente);
        $nome = $sistema === null
            ? $navegador
            : $this->tradutor->t('acesso.aparelho.nome', ['navegador' => $navegador, 'sistema' => $sistema], $idioma);
        return mb_substr($nome, 0, 80);
    }

    /** @param array<string, string> $mapa */
    private function primeiro(array $mapa, string $agente): ?string
    {
        foreach ($mapa as $padrao => $nome) {
            if (preg_match($padrao, $agente)) {
                return $nome;
            }
        }
        return null;
    }
}
