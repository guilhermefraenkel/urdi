<?php

declare(strict_types=1);

namespace Tests\Integracao;

use App\Suporte\Http\VerificadorPastaPublica;
use PHPUnit\Framework\TestCase;

/**
 * Critério 1a com pedidos HTTP de verdade ao Apache.
 * Rode com a variável URDI_URL_VERIFICACAO (ex.: http://urdi); sem ela o teste fica de lado.
 * O mesmo confere à mão: php bin/urdi verificar-publica http://urdi
 */
final class PastaPublicaHttpTest extends TestCase
{
    public function testSoAPastaPublicaEServida(): void
    {
        $url = getenv('URDI_URL_VERIFICACAO') ?: '';
        if ($url === '') {
            $this->markTestSkipped('Defina URDI_URL_VERIFICACAO para conferir o servidor web.');
        }
        $problemas = array_filter((new VerificadorPastaPublica())->verificar($url), static fn ($r) => !$r['ok']);
        $this->assertSame([], array_values($problemas));
    }
}
