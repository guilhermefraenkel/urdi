<?php

declare(strict_types=1);

namespace App\Suporte\Visao;

use App\Suporte\Contexto;
use App\Suporte\Http\Csrf;
use App\Suporte\Idioma\Formatador;
use App\Suporte\Idioma\Titulos;
use App\Suporte\Idioma\Tradutor;
use DateTimeInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * Monta as páginas (PHP puro, como no Midgard) dentro de um layout.
 * Dentro dos modelos, $v dá os ajudantes: t() já escapado, e(), titulo(), csrfCampo()...
 * Nenhum texto de interface fica no modelo: tudo passa por t().
 */
final class Visao
{
    private ?ServerRequestInterface $requisicao = null;
    private ?string $tokenCsrf = null;
    private ?string $tituloPagina = null;

    public function __construct(
        private readonly string $diretorio,
        private readonly string $raizPublica,
        private readonly Tradutor $tradutor,
        private readonly Titulos $titulos,
        private readonly Formatador $formatador,
        private readonly Contexto $contexto,
        private readonly Csrf $csrf,
        private readonly bool $producao,
    ) {
    }

    /** @param array<string, mixed> $dados */
    public function renderizar(
        ResponseInterface $resposta,
        ServerRequestInterface $requisicao,
        string $modelo,
        array $dados = [],
        string $layout = 'base',
    ): ResponseInterface {
        $this->requisicao = $requisicao;
        $this->tokenCsrf = null;
        $this->tituloPagina = null;

        $conteudo = $this->incluir($modelo, $dados);
        $html = $layout === '' ? $conteudo : $this->incluir('layouts/' . $layout, $dados + ['conteudo' => $conteudo]);

        $resposta->getBody()->write($html);
        return $resposta->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * Monta um modelo como texto, fora de uma resposta HTTP (ex.: os e-mails).
     * @param array<string, mixed> $dados
     */
    public function montar(string $modelo, array $dados = [], string $layout = ''): string
    {
        $conteudo = $this->incluir($modelo, $dados);
        return $layout === '' ? $conteudo : $this->incluir($layout, $dados + ['conteudo' => $conteudo]);
    }

    /** @param array<string, mixed> $dados */
    private function incluir(string $modelo, array $dados): string
    {
        $arquivo = $this->diretorio . '/' . $modelo . '.php';
        if (!preg_match('#^[a-z0-9_/-]+$#', $modelo) || !is_file($arquivo)) {
            throw new RuntimeException("Modelo de página não encontrado: {$modelo}");
        }
        $v = $this;
        extract($dados, EXTR_SKIP);
        ob_start();
        try {
            require $arquivo;
        } catch (\Throwable $erro) {
            ob_end_clean();
            throw $erro;
        }
        return (string) ob_get_clean();
    }

    // ---- ajudantes para os modelos ----

    /** O modelo define o título da aba; o layout o lê. */
    public function definirTitulo(string $titulo): void
    {
        $this->tituloPagina = $titulo;
    }

    public function tituloPagina(): ?string
    {
        return $this->tituloPagina;
    }

    /** Texto traduzido, já escapado para HTML. @param array<string, mixed> $p */
    public function t(string $chave, array $p = []): string
    {
        return $this->e($this->tradutor->t($chave, $p));
    }

    /** Texto traduzido sem escapar (só para atributos já tratados ou JSON). @param array<string, mixed> $p */
    public function tCru(string $chave, array $p = []): string
    {
        return $this->tradutor->t($chave, $p);
    }

    public function e(?string $texto): string
    {
        return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function titulo(string $chave, ?string $modo = null, bool $focavel = true): string
    {
        return $this->titulos->html($chave, $modo, $focavel);
    }

    public function tituloTexto(string $chave, ?string $modo = null): string
    {
        return $this->e($this->titulos->texto($chave, $modo));
    }

    /** Data e hora no fuso e na língua da pessoa, dentro de <time>. */
    public function dataHora(DateTimeInterface $momento, string $estiloData = 'media', string $estiloHora = 'curta'): string
    {
        return sprintf(
            '<time datetime="%s">%s</time>',
            $this->e($this->formatador->iso($momento)),
            $this->e($this->formatador->dataHora($momento, $estiloData, $estiloHora)),
        );
    }

    /** Número no formato da língua, dentro de <data>. */
    public function numero(int|float $valor, ?int $casas = null): string
    {
        return sprintf('<data value="%s">%s</data>', $this->e((string) $valor), $this->e($this->formatador->numero($valor, $casas)));
    }

    /** Uma parte do todo (0,5) em porcentagem, no formato da língua. */
    public function porcentagem(float $parte): string
    {
        return sprintf('<data value="%s">%s</data>', $this->e((string) $parte), $this->e($this->formatador->porcentagem($parte)));
    }

    /** O código de um item na notação escolhida pela pessoa; vazio quando ela prefere sem código. @param array<string, mixed> $item */
    public function codigo(array $item): string
    {
        return match ($this->contexto->preferencia['notacao_codigo'] ?? 'nenhum') {
            'fragmentado' => $this->e((string) $item['codigo_fragmentado']),
            'unico' => '#' . (int) $item['codigo'],
            default => '',
        };
    }

    /** O "i" de um conceito: abre a ficha conceito.<chave> no painel de ajuda. */
    public function conceito(string $chave): string
    {
        return sprintf(
            '<button type="button" class="urdi-conceito" data-ajuda="conceito.%s" aria-label="%s"><span aria-hidden="true" translate="no">i</span></button>',
            $this->e($chave),
            $this->t('ajuda.o_que_e', ['conceito' => $this->tradutor->t('pomodoro.conceito.' . $chave)]),
        );
    }

    /** Dia do calendário da pessoa (AAAA-MM-DD), por extenso na língua dela. */
    public function dia(string $data, string $estilo = 'completa'): string
    {
        $meioDia = new \DateTimeImmutable($data . ' 12:00', new \DateTimeZone($this->contexto->fuso));
        return sprintf('<time datetime="%s">%s</time>', $this->e($data), $this->e($this->formatador->data($meioDia, $estilo)));
    }

    public function csrfToken(): string
    {
        $vinculo = $this->requisicao?->getAttribute(Csrf::ATRIBUTO_VINCULO);
        if (!is_string($vinculo)) {
            return '';
        }
        return $this->tokenCsrf ??= $this->csrf->token($vinculo);
    }

    public function csrfCampo(): string
    {
        return sprintf('<input type="hidden" name="%s" value="%s">', Csrf::CAMPO, $this->e($this->csrfToken()));
    }

    /** Endereço de um arquivo da pasta pública, com versão para o cache. */
    public function asset(string $caminho): string
    {
        $caminho = '/' . ltrim($caminho, '/');
        $arquivo = $this->raizPublica . $caminho;
        $versao = is_file($arquivo) ? substr(md5((string) filemtime($arquivo)), 0, 8) : '0';
        return $this->e($caminho . '?v=' . $versao);
    }

    public function idioma(): string
    {
        return $this->contexto->idioma;
    }

    public function contexto(): Contexto
    {
        return $this->contexto;
    }

    public function producao(): bool
    {
        return $this->producao;
    }

    /** Configuração entregue ao JavaScript (lida de um bloco JSON, sem script embutido). */
    public function configJs(): string
    {
        $catalogo = $this->tradutor->catalogoCompleto($this->contexto->idioma);
        $dados = [
            'idioma' => $this->contexto->idioma,
            'locale' => str_replace('_', '-', $this->tradutor->locale()),
            'fuso' => $this->contexto->fuso,
            'modoNomes' => $this->contexto->modoNomes,
            'celebracao' => (bool) ($this->contexto->preferencia['celebracao'] ?? true),
            'i18nUrl' => '/i18n/' . rawurlencode($this->contexto->idioma) . '.json?v=' . substr(md5((string) json_encode($catalogo)), 0, 10),
        ];
        return (string) json_encode($dados, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }
}
