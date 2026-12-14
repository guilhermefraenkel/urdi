<?php

declare(strict_types=1);

namespace Tests\Integracao\Acesso;

use Tests\CasoDeTesteBanco;

/**
 * Critério 4a: "lembrar" dura 7 dias renovados a cada uso, com teto de 30; sem lembrar, termina
 * ao fechar o navegador; ver, renomear e desconectar sessões; aviso de aparelho novo; sem localização.
 */
final class SessaoTest extends CasoDeTesteBanco
{
    public function testSemLembrarOCookieSomeAoFecharONavegador(): void
    {
        $this->criarConta();
        $this->tela('POST', '/entrar/codigo/pedir', ['email' => 'ana@exemplo.test']);
        $resposta = $this->tela('POST', '/entrar/codigo', ['email' => 'ana@exemplo.test', 'codigo' => $this->ultimoCodigo()]);
        $linha = $this->linhaCookie($resposta, 'urdi_sessao');
        $this->assertStringNotContainsString('Max-Age', $linha);
        $this->assertStringContainsString('HttpOnly', $linha);
        $this->assertStringContainsString('SameSite=Lax', $linha);
    }

    public function testLembrarDura7DiasRenovadosComTetoDe30(): void
    {
        $this->criarConta();
        $this->tela('POST', '/entrar/codigo/pedir', ['email' => 'ana@exemplo.test', 'lembrar' => '1']);
        $resposta = $this->tela('POST', '/entrar/codigo', ['email' => 'ana@exemplo.test', 'codigo' => $this->ultimoCodigo(), 'lembrar' => '1']);
        $this->assertStringContainsString('Max-Age=604800', $this->linhaCookie($resposta, 'urdi_sessao'));
        $sessao = ['token' => (string) $this->cookie($resposta, 'urdi_sessao'), 'id' => (int) $this->linha('SELECT id FROM sessao')['id']];

        // Usando a cada 6 dias, a sessão segue viva...
        for ($dia = 6; $dia <= 24; $dia += 6) {
            $this->relogio->avancar('+6 days');
            $this->assertSame(200, $this->tela('GET', '/', [], $sessao)->getStatusCode(), "dia {$dia}");
        }
        // ...mas o teto de 30 dias desde a entrada vale de qualquer jeito.
        $this->relogio->avancar('+6 days +1 minute');
        $this->assertSame(303, $this->tela('GET', '/', [], $sessao)->getStatusCode());
        $this->assertSame('expiracao', $this->linha('SELECT encerrada_por FROM sessao WHERE id = ?', [$sessao['id']])['encerrada_por']);
    }

    public function testLembrarSemUsoAcabaEm7Dias(): void
    {
        $sessao = $this->abrirSessao($this->criarConta(), true);
        $this->relogio->avancar('+7 days +1 second');
        $resposta = $this->tela('GET', '/', [], $sessao);
        $this->assertSame(303, $resposta->getStatusCode());
        $this->assertStringContainsString('Max-Age=0', $this->linhaCookie($resposta, 'urdi_sessao'), 'O cookie velho é apagado');
    }

    public function testVeRenomeiaEDesconectaSessoes(): void
    {
        $id = $this->criarConta();
        $atual = $this->abrirSessao($id);
        $outra = $this->abrirSessao($id, false, self::NAVEGADOR_B);

        $html = (string) $this->tela('GET', '/', [], $atual)->getBody();
        $this->assertStringContainsString('Chrome no Windows', $html);
        $this->assertStringContainsString('este aparelho', $html);

        $this->assertSame(303, $this->tela('POST', '/sessoes/' . $outra['id'] . '/nome', ['nome' => 'Notebook do trabalho'], $atual)->getStatusCode());
        $this->assertSame('Notebook do trabalho', $this->linha('SELECT nome FROM sessao WHERE id = ?', [$outra['id']])['nome']);

        $this->assertSame(303, $this->tela('POST', '/sessoes/' . $outra['id'] . '/encerrar', [], $atual)->getStatusCode());
        // A desconectada deixa de valer na hora.
        $this->assertSame(303, $this->tela('GET', '/', [], $outra, self::NAVEGADOR_B)->getStatusCode());
        $this->assertSame(200, $this->tela('GET', '/', [], $atual)->getStatusCode());
    }

    public function testDesconectarTodasAsOutras(): void
    {
        $id = $this->criarConta();
        $atual = $this->abrirSessao($id);
        $outras = [$this->abrirSessao($id, false, self::NAVEGADOR_B), $this->abrirSessao($id, true, str_repeat('c', 64))];
        $this->assertSame(303, $this->tela('POST', '/sessoes/encerrar-outras', [], $atual)->getStatusCode());
        foreach ($outras as $outra) {
            $this->assertSame('outra_sessao', $this->linha('SELECT encerrada_por FROM sessao WHERE id = ?', [$outra['id']])['encerrada_por']);
        }
        $this->assertSame(200, $this->tela('GET', '/', [], $atual)->getStatusCode());
    }

    public function testSairEncerraASessao(): void
    {
        $sessao = $this->abrirSessao($this->criarConta());
        $resposta = $this->tela('POST', '/sair', [], $sessao);
        $this->assertSame('/entrar?ok=saiu', $resposta->getHeaderLine('Location'));
        $this->assertSame('usuario', $this->linha('SELECT encerrada_por FROM sessao WHERE id = ?', [$sessao['id']])['encerrada_por']);
        $this->assertSame(303, $this->tela('GET', '/', [], $sessao)->getStatusCode());
    }

    public function testAvisoPorEmailSoQuandoEntraUmAparelhoNovo(): void
    {
        $id = $this->criarConta();
        $this->abrirSessao($id);
        $this->assertSame([], $this->correio->doTipo('novo_acesso'), 'O primeiro acesso não é "novo aparelho"');
        $this->abrirSessao($id);
        $this->assertSame([], $this->correio->doTipo('novo_acesso'), 'Mesmo navegador de novo: sem aviso');
        $this->abrirSessao($id, false, self::NAVEGADOR_B);
        $aviso = $this->correio->ultima('novo_acesso');
        $this->assertNotNull($aviso);
        $this->assertStringContainsString('Chrome no Windows', $aviso->texto);
        $this->assertStringContainsString('/#acessos', $aviso->texto);
    }

    public function testNenhumaLocalizacaoEGuardada(): void
    {
        $colunas = $this->pdo->query('SHOW COLUMNS FROM sessao')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($colunas as $coluna) {
            $this->assertDoesNotMatchRegularExpression('/ip|local|cidade|pais|geo/i', $coluna);
        }
        $this->abrirSessao($this->criarConta());
        $this->assertStringNotContainsString('203.0.113', json_encode($this->linha('SELECT * FROM sessao')));
    }

    public function testTokenCsrfMudaAoEntrar(): void
    {
        $sessao = $this->abrirSessao($this->criarConta());
        // O token do navegador (de antes da entrada) não serve mais depois de entrar.
        $pedido = $this->pedido('POST', '/preferencias', ['X-CSRF-Token' => $this->tokenCsrfNavegador()], ['modo_nomes' => 'titles', 'idioma' => 'pt-BR', 'fuso' => 'UTC'])
            ->withCookieParams(['urdi_nav' => self::NAVEGADOR, 'urdi_sessao' => $sessao['token']]);
        $this->assertSame(403, $this->enviar($pedido)->getStatusCode());
    }

    public function testPreferenciasGravamModoLinguaEFuso(): void
    {
        $id = $this->criarConta();
        $sessao = $this->abrirSessao($id);
        $resposta = $this->tela('POST', '/preferencias', ['modo_nomes' => 'alternatives', 'idioma' => 'pt-BR', 'fuso' => 'Europe/Lisbon'], $sessao);
        $this->assertSame(303, $resposta->getStatusCode());
        $this->assertSame('alternatives', $this->linha('SELECT modo_nomes FROM preferencia WHERE conta_id = ?', [$id])['modo_nomes']);
        $this->assertSame('Europe/Lisbon', $this->linha('SELECT fuso_horario FROM conta WHERE id = ?', [$id])['fuso_horario']);
        $this->assertSame(422, $this->tela('POST', '/preferencias', ['modo_nomes' => 'both', 'idioma' => 'pt-BR', 'fuso' => 'Lua/Base'], $sessao)->getStatusCode());
    }
}
