<?php

declare(strict_types=1);

namespace App\Suporte\Idioma;

use App\Suporte\Contexto;

/**
 * Componente único de títulos da identidade (Nornas e demais nomes).
 *
 * Cada nome tem três camadas, todas em lang/{idioma}/nomes.json:
 *   título (termo nórdico; não se traduz, exceto Orvalho), alternativo e descrição.
 * O modo (preferência modo_nomes) decide o que aparece; a outra metade vai para a dica
 * (mouse, foco ou toque longo) e o rótulo acessível traz sempre as três camadas.
 * O equivalente em JavaScript é public/assets/js/titulos.js: os dois seguem as mesmas regras.
 */
final class Titulos
{
    public const MODOS = ['both', 'titles', 'alternatives'];
    public const MODO_PADRAO = 'both';

    public const CHAVES = [
        'skuld', 'verdandi', 'urd', 'yggdrasil', 'mundos', 'mundo', 'orvalho',
        'huginn', 'muninn', 'runas', 'skald', 'bragi', 'ting', 'ratatosk',
    ];

    public function __construct(
        private readonly Tradutor $tradutor,
        private readonly Contexto $contexto,
    ) {
    }

    public static function modoValido(?string $modo): bool
    {
        return in_array($modo, self::MODOS, true);
    }

    /**
     * As partes do nome no modo pedido.
     *
     * @return array{chave: string, modo: string, titulo: string, alternativo: string, descricao: string,
     *               principal: string, secundario: ?string, separador: ?string, dica: string, rotulo: string}
     */
    public function partes(string $chave, ?string $modo = null): array
    {
        $modo = self::modoValido($modo) ? $modo : $this->contexto->modoNomes;
        if (!self::modoValido($modo)) {
            $modo = self::MODO_PADRAO;
        }
        $titulo = $this->tradutor->t("nomes.{$chave}.titulo");
        $alternativo = $this->tradutor->t("nomes.{$chave}.alternativo");
        $descricao = $this->tradutor->t("nomes.{$chave}.descricao");
        $p = ['titulo' => $titulo, 'alternativo' => $alternativo, 'descricao' => $descricao];

        [$principal, $secundario, $separador, $dica] = match ($modo) {
            'titles' => [$titulo, $descricao, $this->tradutor->t('titulos.separador_descricao'), $alternativo],
            'alternatives' => [$alternativo, null, null, $this->tradutor->t('titulos.dica_titulo', $p)],
            default => [$titulo, $alternativo, $this->tradutor->t('titulos.separador_alternativo'), $descricao],
        };

        return [
            'chave' => $chave,
            'modo' => $modo,
            'titulo' => $titulo,
            'alternativo' => $alternativo,
            'descricao' => $descricao,
            'principal' => $principal,
            'secundario' => $secundario,
            'separador' => $separador,
            'dica' => $dica,
            'rotulo' => $this->tradutor->t('titulos.rotulo', $p),
        ];
    }

    /** Texto simples (para o título da página, e-mails, etc.). */
    public function texto(string $chave, ?string $modo = null): string
    {
        $p = $this->partes($chave, $modo);
        return $p['principal'] . ($p['secundario'] !== null ? $p['separador'] . $p['secundario'] : '');
    }

    /**
     * Marcação HTML do nome. $focavel = true deixa o nome alcançável pelo teclado
     * (para mostrar a dica); use false quando ele estiver dentro de um link ou botão.
     */
    public function html(string $chave, ?string $modo = null, bool $focavel = true): string
    {
        $p = $this->partes($chave, $modo);
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = sprintf(
            '<span class="urdi-titulo urdi-titulo--%s" data-urdi-chave="%s" data-bs-toggle="tooltip" data-bs-title="%s"%s>',
            $e($p['modo']),
            $e($p['chave']),
            $e($p['dica']),
            $focavel ? ' tabindex="0"' : '',
        );
        $html .= '<span class="visually-hidden">' . $e($p['rotulo']) . '</span>';
        $html .= '<span class="urdi-titulo__principal" aria-hidden="true">' . $e($p['principal']) . '</span>';
        if ($p['secundario'] !== null) {
            $html .= '<span class="urdi-titulo__sep" aria-hidden="true">' . $e((string) $p['separador']) . '</span>';
            $html .= '<span class="urdi-titulo__sec" aria-hidden="true">' . $e($p['secundario']) . '</span>';
        }
        return $html . '</span>';
    }
}
