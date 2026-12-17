<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Aplicacao;
use PHPUnit\Framework\TestCase;

/**
 * Critério 1a, parte que não depende do Apache: public/ só tem o que pode ser servido,
 * cada pasta sensível tem a proteção de reserva e o .env fica fora do repositório.
 */
final class PastaPublicaArquivosTest extends TestCase
{
    public function testPublicSoTemOIndexEArquivosEstaticos(): void
    {
        $publica = Aplicacao::raiz() . '/public';
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($publica, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $arquivo) {
            $relativo = str_replace('\\', '/', substr($arquivo->getPathname(), strlen($publica) + 1));
            if ($relativo === 'index.php' || $relativo === '.htaccess') {
                continue;
            }
            $this->assertStringStartsWith('assets/', $relativo, "Arquivo inesperado na pasta pública: {$relativo}");
            $this->assertMatchesRegularExpression('/\.(css|js|png|svg|ico|webp|woff2?|mp3|ogg|wav|txt)$/', $relativo, $relativo);
        }
    }

    public function testPastasSensiveisNeganOAcessoComoReserva(): void
    {
        foreach (['app', 'bin', 'config', 'database', 'docs', 'lang', 'storage', 'tests', 'vendor'] as $pasta) {
            $arquivo = Aplicacao::raiz() . "/{$pasta}/.htaccess";
            $this->assertFileExists($arquivo);
            $this->assertStringContainsString('Require all denied', (string) file_get_contents($arquivo), $pasta);
        }
        $raiz = (string) file_get_contents(Aplicacao::raiz() . '/.htaccess');
        $this->assertStringContainsString('RewriteRule ^(.*)$ public/$1', $raiz);
        $this->assertStringContainsString('Require all denied', $raiz);
    }

    public function testEnvFicaForaDoRepositorio(): void
    {
        $ignorar = (string) file_get_contents(Aplicacao::raiz() . '/.gitignore');
        $this->assertMatchesRegularExpression('/^\.env$/m', $ignorar);
        $this->assertFileExists(Aplicacao::raiz() . '/.env.example');
        $this->assertDoesNotMatchRegularExpression('/^APP_SECRET=\S+/m', (string) file_get_contents(Aplicacao::raiz() . '/.env.example'));
    }
}
