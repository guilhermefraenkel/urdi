<?php

declare(strict_types=1);

namespace App\Suporte\Idioma;

/**
 * Procura no código as chaves de tradução usadas e aponta as que não existem no pt-BR.
 * Reconhece: t('chave'), tCru('chave'), Urdi.t('chave'), data-i18n="chave",
 * a criação de ErroDominio com um código (→ erro.<código>) e os nomes da identidade (Titulos::CHAVES).
 */
final class VerificadorChaves
{
    private const PADROES_CHAVE = [
        '/\b(?:t|tCru)\(\s*[\'"]([a-z0-9_]+(?:\.[a-z0-9_]+)+)[\'"]/',
        '/data-i18n="([a-z0-9_]+(?:\.[a-z0-9_]+)+)"/',
    ];
    private const PADRAO_ERRO = '/new\s+ErroDominio\(\s*[\'"]([a-z0-9_]+)[\'"]/';

    /** @param list<string> $pastas */
    public function __construct(
        private readonly Tradutor $tradutor,
        private readonly array $pastas,
    ) {
    }

    /** @return array<string, list<string>> chave => arquivos onde aparece */
    public function chavesUsadas(): array
    {
        $usadas = [];
        foreach ($this->arquivos() as $arquivo) {
            $codigo = (string) file_get_contents($arquivo);
            foreach (self::PADROES_CHAVE as $padrao) {
                preg_match_all($padrao, $codigo, $m);
                foreach ($m[1] as $chave) {
                    $usadas[$chave][] = $arquivo;
                }
            }
            preg_match_all(self::PADRAO_ERRO, $codigo, $m);
            foreach ($m[1] as $codigoErro) {
                $usadas['erro.' . $codigoErro][] = $arquivo;
            }
        }
        foreach (Titulos::CHAVES as $nome) {
            foreach (['titulo', 'alternativo', 'descricao'] as $camada) {
                $usadas["nomes.{$nome}.{$camada}"][] = 'Titulos::CHAVES';
            }
        }
        foreach (Titulos::MODOS as $modo) {
            $usadas["codigo.modo_nomes.{$modo}"][] = 'Titulos::MODOS';
        }
        ksort($usadas);
        return array_map(static fn ($l) => array_values(array_unique($l)), $usadas);
    }

    /** @return array<string, list<string>> chaves usadas que faltam no pt-BR */
    public function faltando(): array
    {
        $catalogo = $this->tradutor->catalogo($this->tradutor->padrao());
        return array_filter(
            $this->chavesUsadas(),
            static fn (string $chave) => !isset($catalogo[$chave]),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Chaves das outras línguas que não existem no pt-BR (tradução órfã).
     *
     * @return array<string, list<string>> idioma => chaves
     */
    public function orfas(): array
    {
        $base = $this->tradutor->catalogo($this->tradutor->padrao());
        $orfas = [];
        foreach ($this->tradutor->idiomasDisponiveis(true) as $idioma) {
            $sobra = array_keys(array_diff_key($this->tradutor->catalogo($idioma), $base));
            if ($sobra !== []) {
                $orfas[$idioma] = $sobra;
            }
        }
        return $orfas;
    }

    /** @return list<string> */
    private function arquivos(): array
    {
        $arquivos = [];
        foreach ($this->pastas as $pasta) {
            if (!is_dir($pasta)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($pasta, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $arquivo) {
                if (in_array($arquivo->getExtension(), ['php', 'js'], true)
                    && !str_contains($arquivo->getPathname(), DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
                    $arquivos[] = $arquivo->getPathname();
                }
            }
        }
        sort($arquivos);
        return $arquivos;
    }
}
