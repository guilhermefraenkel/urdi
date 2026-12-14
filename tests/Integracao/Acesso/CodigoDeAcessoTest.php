<?php

declare(strict_types=1);

namespace Tests\Integracao\Acesso;

use Tests\CasoDeTesteBanco;

/**
 * Critério 4: código de 6 dígitos, 10 minutos, uso único, só no navegador que pediu,
 * anulado por um pedido novo ou por 5 tentativas erradas; resposta igual exista ou não o e-mail.
 */
final class CodigoDeAcessoTest extends CasoDeTesteBanco
{
    private function pedirCodigo(string $email = 'ana@exemplo.test', string $navegador = self::NAVEGADOR): string
    {
        $resposta = $this->tela('POST', '/entrar/codigo/pedir', ['email' => $email], null, $navegador);
        $this->assertSame(200, $resposta->getStatusCode());
        return (string) $resposta->getBody();
    }

    private function confirmar(string $codigo, string $email = 'ana@exemplo.test', string $navegador = self::NAVEGADOR, bool $lembrar = false): \Psr\Http\Message\ResponseInterface
    {
        return $this->tela('POST', '/entrar/codigo', ['email' => $email, 'codigo' => $codigo] + ($lembrar ? ['lembrar' => '1'] : []), null, $navegador);
    }

    public function testEntraComOCodigoEConfirmaOEmail(): void
    {
        $id = $this->criarConta();
        $this->pedirCodigo();
        $codigo = $this->ultimoCodigo();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $codigo);

        $resposta = $this->confirmar($codigo);
        $this->assertSame(303, $resposta->getStatusCode());
        $this->assertSame('/', $resposta->getHeaderLine('Location'));
        $this->assertNotNull($this->cookie($resposta, 'urdi_sessao'));
        $this->assertNotNull($this->linha('SELECT email_confirmado_em FROM conta WHERE id = ?', [$id])['email_confirmado_em']);

        $mensagem = $this->correio->ultima('codigo_acesso');
        $this->assertStringContainsString('10 minutos', $mensagem->texto);
        $this->assertStringContainsString('Se não foi você', $mensagem->texto);
    }

    public function testCodigoGuardadoSoComoHash(): void
    {
        $this->criarConta();
        $this->pedirCodigo();
        $codigo = $this->ultimoCodigo();
        $linha = $this->linha('SELECT * FROM codigo_acesso');
        $this->assertStringNotContainsString($codigo, json_encode($linha));
    }

    public function testRespostaIgualExistaOEmailOuNao(): void
    {
        $this->criarConta();
        $comConta = $this->pedirCodigo('ana@exemplo.test');
        $semConta = $this->pedirCodigo('ninguem@exemplo.test');
        $limpar = static fn (string $html) => (string) preg_replace(['/[a-z]+@exemplo\.test/', '/name="_csrf" value="[^"]+"/', '/content="[A-Za-z0-9_-]{40,}"/'], '', $html);
        $this->assertSame($limpar($comConta), $limpar($semConta));
        $this->assertCount(1, $this->correio->enviadas, 'E-mail sem conta não recebe código');
    }

    public function testCodigoVale10Minutos(): void
    {
        $this->criarConta();
        $this->pedirCodigo();
        $codigo = $this->ultimoCodigo();
        $this->relogio->avancar('+10 minutes +1 second');
        $resposta = $this->confirmar($codigo);
        $this->assertSame(422, $resposta->getStatusCode());
        $this->assertNull($this->cookie($resposta, 'urdi_sessao'));
    }

    public function testCodigoEUsoUnico(): void
    {
        $this->criarConta();
        $this->pedirCodigo();
        $codigo = $this->ultimoCodigo();
        $this->assertSame(303, $this->confirmar($codigo)->getStatusCode());
        $this->assertSame(422, $this->confirmar($codigo)->getStatusCode());
    }

    public function testCodigoSoValeNoNavegadorQuePediu(): void
    {
        $this->criarConta();
        $this->pedirCodigo('ana@exemplo.test', self::NAVEGADOR);
        $codigo = $this->ultimoCodigo();
        $this->assertSame(422, $this->confirmar($codigo, 'ana@exemplo.test', self::NAVEGADOR_B)->getStatusCode());
        $this->assertSame(303, $this->confirmar($codigo, 'ana@exemplo.test', self::NAVEGADOR)->getStatusCode());
    }

    public function testPedidoNovoAnulaOAnterior(): void
    {
        $this->criarConta();
        $this->pedirCodigo();
        $primeiro = $this->ultimoCodigo();
        $this->relogio->avancar('+1 minute');
        $this->pedirCodigo();
        $segundo = $this->ultimoCodigo();
        if ($primeiro !== $segundo) {
            $this->assertSame(422, $this->confirmar($primeiro)->getStatusCode());
        }
        $this->assertSame(303, $this->confirmar($segundo)->getStatusCode());
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM codigo_acesso WHERE anulado_em IS NOT NULL')->fetchColumn());
    }

    public function testCincoTentativasErradasAnulamOCodigo(): void
    {
        $this->criarConta();
        $this->pedirCodigo();
        $codigo = $this->ultimoCodigo();
        $errado = $codigo === '000000' ? '111111' : '000000';
        for ($i = 1; $i <= 4; $i++) {
            $this->assertStringContainsString('não confere', (string) $this->confirmar($errado)->getBody());
        }
        $this->assertStringContainsString('deixou de valer', (string) $this->confirmar($errado)->getBody());
        $this->assertSame(422, $this->confirmar($codigo)->getStatusCode(), 'Nem o código certo vale depois de anulado');
    }

    public function testLimiteDePedidosPorEmail(): void
    {
        $this->criarConta();
        for ($i = 0; $i < 5; $i++) {
            $this->pedirCodigo();
        }
        $resposta = $this->tela('POST', '/entrar/codigo/pedir', ['email' => 'ana@exemplo.test']);
        $this->assertSame(429, $resposta->getStatusCode());
        $this->assertStringContainsString('muitas tentativas', (string) $resposta->getBody());

        // O limite vale igual para e-mail sem conta (não revela nada).
        for ($i = 0; $i < 5; $i++) {
            $this->pedirCodigo('ninguem@exemplo.test');
        }
        $this->assertSame(429, $this->tela('POST', '/entrar/codigo/pedir', ['email' => 'ninguem@exemplo.test'])->getStatusCode());

        $this->relogio->avancar('+61 minutes');
        $this->pedirCodigo();
    }

    public function testEmailSemContaNuncaEntra(): void
    {
        $this->pedirCodigo('ninguem@exemplo.test');
        foreach (['000000', '123456', '999999'] as $tentativa) {
            $this->assertSame(422, $this->confirmar($tentativa, 'ninguem@exemplo.test')->getStatusCode());
        }
    }
}
