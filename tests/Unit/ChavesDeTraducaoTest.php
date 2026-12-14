<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Aplicacao;
use App\Suporte\Contexto;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Idioma\VerificadorChaves;
use PHPUnit\Framework\TestCase;

/**
 * Critério de aceite 2: nenhuma chave usada no código pode faltar no pt-BR.
 */
final class ChavesDeTraducaoTest extends TestCase
{
    private Tradutor $tradutor;

    protected function setUp(): void
    {
        $this->tradutor = new Tradutor(Aplicacao::raiz() . '/lang', 'pt-BR', true, new Contexto('pt-BR', 'UTC'));
    }

    public function testToChaveUsadaNoCodigoExisteNoPtBr(): void
    {
        $raiz = Aplicacao::raiz();
        $verificador = new VerificadorChaves($this->tradutor, [$raiz . '/app', $raiz . '/config', $raiz . '/public/assets/js']);
        $this->assertGreaterThan(50, count($verificador->chavesUsadas()));
        $this->assertSame([], $verificador->faltando(), 'Chaves usadas no código sem tradução em pt-BR');
        $this->assertSame([], $verificador->orfas(), 'Chaves de outras línguas que não existem no pt-BR');
    }

    public function testCodigosDeErroDoManipuladorTemMensagem(): void
    {
        foreach (['nao_encontrado', 'metodo_nao_permitido', 'requisicao_invalida', 'nao_autenticado',
                  'sem_permissao', 'csrf_invalido', 'erro_interno', 'idioma_indisponivel'] as $codigo) {
            $this->assertTrue($this->tradutor->existe("erro.{$codigo}"), "erro.{$codigo}");
        }
    }

    public function testMensagensNaoUsamPalavrasPunitivas(): void
    {
        // Linguagem gentil: nada de "atrasado", "falhou" ou "erro!" nos textos para pessoas.
        foreach ($this->tradutor->catalogo('pt-BR') as $chave => $texto) {
            if (str_starts_with($chave, 'cli.')) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/\b(atrasad[oa]s?|falhou|fracass\w*|inválid[oa])\b/iu', $texto, $chave);
        }
    }
}
