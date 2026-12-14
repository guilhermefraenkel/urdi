<?php

declare(strict_types=1);

namespace Tests\Integracao\Acesso;

use Tests\CasoDeTesteBanco;

/** Critério 4: senha opcional, só como hash, com recuperação de uso único e limite de tentativas. */
final class SenhaTest extends CasoDeTesteBanco
{
    private function criarSenha(array $sessao, string $senha = 'uma frase longa'): void
    {
        $resposta = $this->tela('POST', '/senha', ['senha' => $senha, 'confirmacao' => $senha], $sessao);
        $this->assertSame(303, $resposta->getStatusCode());
    }

    public function testCriaSenhaEEntraComEla(): void
    {
        $id = $this->criarConta();
        $this->criarSenha($this->abrirSessao($id));

        $hash = (string) $this->linha('SELECT senha_hash FROM conta WHERE id = ?', [$id])['senha_hash'];
        $this->assertStringNotContainsString('uma frase longa', $hash);
        $this->assertTrue(password_verify('uma frase longa', $hash));

        $resposta = $this->tela('POST', '/entrar/senha', ['email' => 'ana@exemplo.test', 'senha' => 'uma frase longa']);
        $this->assertSame(303, $resposta->getStatusCode());
        $this->assertNotNull($this->cookie($resposta, 'urdi_sessao'));
        $this->assertSame('senha', $this->linha('SELECT jeito_entrada FROM sessao ORDER BY id DESC LIMIT 1')['jeito_entrada']);
    }

    public function testContaSemSenhaNaoEntraComSenhaERespostaNaoRevelaNada(): void
    {
        $this->criarConta();
        $semSenha = $this->tela('POST', '/entrar/senha', ['email' => 'ana@exemplo.test', 'senha' => 'qualquer coisa']);
        $semConta = $this->tela('POST', '/entrar/senha', ['email' => 'ninguem@exemplo.test', 'senha' => 'qualquer coisa']);
        $this->assertSame(422, $semSenha->getStatusCode());
        $this->assertSame(422, $semConta->getStatusCode());
        $this->assertStringContainsString('entre com um código', (string) $semSenha->getBody());
    }

    public function testTrocarSenhaPedeAAtualEOfereceDesconectarAsOutras(): void
    {
        $id = $this->criarConta();
        $sessao = $this->abrirSessao($id);
        $outra = $this->abrirSessao($id, false, self::NAVEGADOR_B);
        $this->criarSenha($sessao, 'primeira senha');

        $errada = $this->tela('POST', '/senha', ['senha_atual' => 'outra', 'senha' => 'segunda senha', 'confirmacao' => 'segunda senha'], $sessao);
        $this->assertSame(422, $errada->getStatusCode());

        $certa = $this->tela('POST', '/senha', ['senha_atual' => 'primeira senha', 'senha' => 'segunda senha', 'confirmacao' => 'segunda senha', 'desconectar_outras' => '1'], $sessao);
        $this->assertSame(303, $certa->getStatusCode());
        $this->assertSame('troca_senha', $this->linha('SELECT encerrada_por FROM sessao WHERE id = ?', [$outra['id']])['encerrada_por']);
        $this->assertNull($this->linha('SELECT encerrada_em FROM sessao WHERE id = ?', [$sessao['id']])['encerrada_em']);
    }

    public function testSenhaCurtaOuConfirmacaoDiferenteNaoGrava(): void
    {
        $id = $this->criarConta();
        $sessao = $this->abrirSessao($id);
        $this->assertSame(422, $this->tela('POST', '/senha', ['senha' => 'curta', 'confirmacao' => 'curta'], $sessao)->getStatusCode());
        $this->assertSame(422, $this->tela('POST', '/senha', ['senha' => 'uma frase longa', 'confirmacao' => 'outra frase longa'], $sessao)->getStatusCode());
        $this->assertNull($this->linha('SELECT senha_hash FROM conta WHERE id = ?', [$id])['senha_hash']);
    }

    public function testLimiteDeTentativasDeSenha(): void
    {
        $this->criarSenha($this->abrirSessao($this->criarConta()), 'a senha certa');
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(422, $this->tela('POST', '/entrar/senha', ['email' => 'ana@exemplo.test', 'senha' => 'errada ' . $i])->getStatusCode());
        }
        $bloqueada = $this->tela('POST', '/entrar/senha', ['email' => 'ana@exemplo.test', 'senha' => 'a senha certa']);
        $this->assertSame(429, $bloqueada->getStatusCode(), 'Nem a senha certa passa durante o bloqueio');

        $this->relogio->avancar('+16 minutes');
        $this->assertSame(303, $this->tela('POST', '/entrar/senha', ['email' => 'ana@exemplo.test', 'senha' => 'a senha certa'])->getStatusCode());
    }

    public function testRecuperacaoPorLinkDeUsoUnico(): void
    {
        $id = $this->criarConta();
        $sessao = $this->abrirSessao($id);
        $this->criarSenha($sessao, 'senha esquecida');

        $pedido = $this->tela('POST', '/senha/esqueci', ['email' => 'ana@exemplo.test']);
        $semConta = $this->tela('POST', '/senha/esqueci', ['email' => 'ninguem@exemplo.test']);
        $this->assertSame(200, $pedido->getStatusCode());
        $this->assertSame(200, $semConta->getStatusCode());
        $this->assertCount(1, $this->correio->doTipo('recuperacao_senha'));

        preg_match('#/senha/nova/([A-Za-z0-9_-]+)#', $this->correio->ultima('recuperacao_senha')->texto, $m);
        $token = $m[1];
        $this->assertSame(200, $this->tela('GET', '/senha/nova/' . $token)->getStatusCode());

        $resposta = $this->tela('POST', '/senha/nova/' . $token, ['senha' => 'senha lembrada', 'confirmacao' => 'senha lembrada', 'desconectar_outras' => '1']);
        $this->assertSame(303, $resposta->getStatusCode());
        $this->assertSame('/entrar?ok=senha_redefinida', $resposta->getHeaderLine('Location'));
        $this->assertSame('troca_senha', $this->linha('SELECT encerrada_por FROM sessao WHERE id = ?', [$sessao['id']])['encerrada_por']);

        $this->assertSame(410, $this->tela('POST', '/senha/nova/' . $token, ['senha' => 'outra senha aqui', 'confirmacao' => 'outra senha aqui'])->getStatusCode(), 'Uso único');
        $this->assertSame(303, $this->tela('POST', '/entrar/senha', ['email' => 'ana@exemplo.test', 'senha' => 'senha lembrada'])->getStatusCode());
    }

    public function testLinkDeRecuperacaoTemValidadeCurta(): void
    {
        $this->criarSenha($this->abrirSessao($this->criarConta()), 'senha esquecida');
        $this->tela('POST', '/senha/esqueci', ['email' => 'ana@exemplo.test']);
        preg_match('#/senha/nova/([A-Za-z0-9_-]+)#', $this->correio->ultima('recuperacao_senha')->texto, $m);
        $this->relogio->avancar('+31 minutes');
        $this->assertSame(410, $this->tela('GET', '/senha/nova/' . $m[1])->getStatusCode());
    }

    public function testContaSemSenhaNaoRecebeLinkDeRecuperacao(): void
    {
        $this->criarConta();
        $this->tela('POST', '/senha/esqueci', ['email' => 'ana@exemplo.test']);
        $this->assertSame([], $this->correio->enviadas);
    }
}
