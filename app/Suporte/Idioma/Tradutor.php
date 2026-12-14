<?php

declare(strict_types=1);

namespace App\Suporte\Idioma;

use App\Suporte\Contexto;
use App\Suporte\Log;
use MessageFormatter;

/**
 * Traduções da Urdi.
 *
 * Arquivos JSON em lang/{idioma}/{assunto}.json. O nome do arquivo é o primeiro
 * pedaço da chave: "acesso.entrar.titulo" vem de lang/pt-BR/acesso.json, em
 * {"entrar": {"titulo": "..."}}. Arquivos que começam com "_" guardam dados da
 * língua (_idioma.json: locale, nome, se é língua de teste).
 *
 * pt-BR é a língua padrão e a de reserva: chave sem tradução na língua pedida
 * cai no pt-BR. Chave que não existe nem no pt-BR é erro de desenvolvimento.
 * Mensagens com parâmetros e plurais usam o formato ICU ({nome}, {n, plural, ...}).
 */
final class Tradutor
{
    /** Assuntos que só o servidor usa e não vão para o navegador. */
    public const ASSUNTOS_SO_SERVIDOR = ['cli', 'email'];

    /** @var array<string, array<string, string>> */
    private array $catalogos = [];

    /** @var array<string, array<string, mixed>> */
    private array $metas = [];

    public function __construct(
        private readonly string $diretorio,
        private readonly string $padrao,
        private readonly bool $estrito,
        private readonly Contexto $contexto,
        private readonly ?Log $log = null,
    ) {
    }

    public function padrao(): string
    {
        return $this->padrao;
    }

    public function idiomaAtual(): string
    {
        return $this->contexto->idioma;
    }

    /**
     * Traduz uma chave na língua pedida (ou na língua da requisição).
     *
     * @param array<string, mixed> $parametros
     */
    public function t(string $chave, array $parametros = [], ?string $idioma = null): string
    {
        $idioma ??= $this->contexto->idioma;
        $mensagem = $this->catalogo($idioma)[$chave] ?? $this->catalogo($this->padrao)[$chave] ?? null;

        if ($mensagem === null) {
            if ($this->estrito) {
                throw new ChaveDeTraducaoInexistente($chave);
            }
            $this->log?->registrar('idioma', "Chave sem tradução: {$chave}");
            return $chave;
        }

        return $this->formatar($mensagem, $parametros, $idioma);
    }

    public function existe(string $chave, ?string $idioma = null): bool
    {
        return isset($this->catalogo($idioma ?? $this->padrao)[$chave]);
    }

    /**
     * @param array<string, mixed> $parametros
     */
    public function formatar(string $mensagem, array $parametros, ?string $idioma = null): string
    {
        if ($parametros === [] && !str_contains($mensagem, '{')) {
            return $mensagem;
        }
        $locale = $this->locale($idioma);
        if (class_exists(MessageFormatter::class)) {
            $resultado = MessageFormatter::formatMessage($locale, $mensagem, $parametros);
            if ($resultado !== false) {
                return $resultado;
            }
        }
        // Reserva sem intl: só troca {nome} pelo valor.
        $trocas = [];
        foreach ($parametros as $nome => $valor) {
            $trocas['{' . $nome . '}'] = (string) $valor;
        }
        return strtr($mensagem, $trocas);
    }

    /** Locale ICU da língua (ex.: pt-BR → pt_BR). */
    public function locale(?string $idioma = null): string
    {
        $idioma ??= $this->contexto->idioma;
        return (string) ($this->meta($idioma)['locale'] ?? str_replace('-', '_', $idioma));
    }

    /**
     * Línguas que têm pasta em lang/. As de teste (pseudo-língua) só entram se pedidas.
     *
     * @return list<string>
     */
    public function idiomasDisponiveis(bool $incluirTeste = false): array
    {
        $idiomas = [];
        foreach (glob($this->diretorio . '/*', GLOB_ONLYDIR) ?: [] as $pasta) {
            $idioma = basename($pasta);
            if (!$incluirTeste && !empty($this->meta($idioma)['teste'])) {
                continue;
            }
            $idiomas[] = $idioma;
        }
        sort($idiomas);
        return $idiomas;
    }

    public function disponivel(string $idioma, bool $incluirTeste = false): bool
    {
        return in_array($idioma, $this->idiomasDisponiveis($incluirTeste), true);
    }

    /** @return array<string, mixed> */
    public function meta(string $idioma): array
    {
        if (!isset($this->metas[$idioma])) {
            $arquivo = $this->pasta($idioma) . '/_idioma.json';
            $this->metas[$idioma] = is_file($arquivo) ? self::lerJson($arquivo) : [];
        }
        return $this->metas[$idioma];
    }

    /**
     * Chaves e mensagens próprias de uma língua (sem a reserva).
     *
     * @return array<string, string>
     */
    public function catalogo(string $idioma): array
    {
        if (isset($this->catalogos[$idioma])) {
            return $this->catalogos[$idioma];
        }
        $pasta = $this->pasta($idioma);
        $mensagens = [];
        if ($pasta !== null) {
            foreach (glob($pasta . '/*.json') ?: [] as $arquivo) {
                $assunto = basename($arquivo, '.json');
                if (str_starts_with($assunto, '_')) {
                    continue;
                }
                self::achatar(self::lerJson($arquivo), $assunto, $mensagens);
            }
        }
        ksort($mensagens);
        return $this->catalogos[$idioma] = $mensagens;
    }

    /**
     * Catálogo da língua já completado com o pt-BR, para o JavaScript
     * (sem os assuntos que só o servidor usa).
     *
     * @return array<string, string>
     */
    public function catalogoCompleto(string $idioma): array
    {
        $completo = array_replace($this->catalogo($this->padrao), $this->catalogo($idioma));
        return array_filter(
            $completo,
            static fn (string $chave) => !in_array(explode('.', $chave, 2)[0], self::ASSUNTOS_SO_SERVIDOR, true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function pasta(string $idioma): ?string
    {
        if (!preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $idioma)) {
            return null;
        }
        $pasta = $this->diretorio . '/' . $idioma;
        return is_dir($pasta) ? $pasta : null;
    }

    /**
     * @param array<string, mixed> $dados
     * @param array<string, string> $saida
     */
    private static function achatar(array $dados, string $prefixo, array &$saida): void
    {
        foreach ($dados as $chave => $valor) {
            $completa = $prefixo . '.' . $chave;
            if (is_array($valor)) {
                self::achatar($valor, $completa, $saida);
            } else {
                $saida[$completa] = (string) $valor;
            }
        }
    }

    /** @return array<string, mixed> */
    private static function lerJson(string $arquivo): array
    {
        $dados = json_decode((string) file_get_contents($arquivo), true, 64, JSON_THROW_ON_ERROR);
        return is_array($dados) ? $dados : [];
    }
}
