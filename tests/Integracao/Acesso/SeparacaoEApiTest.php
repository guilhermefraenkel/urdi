<?php

declare(strict_types=1);

namespace Tests\Integracao\Acesso;

use App\Services\Acesso\TokensApi;
use App\Suporte\Banco\DaConta;
use App\Suporte\Contexto;
use LogicException;
use Tests\CasoDeTesteBanco;

/**
 * Critérios 5 e 6: nenhuma conta lê ou altera dados de outra (por tela ou por token);
 * a API autentica só por token Bearer e recusa o cookie de sessão.
 */
final class SeparacaoEApiTest extends CasoDeTesteBanco
{
    public function testUmaContaNaoMexeNasSessoesDeOutra(): void
    {
        $ana = $this->abrirSessao($this->criarConta('ana@exemplo.test'));
        $bia = $this->abrirSessao($this->criarConta('bia@exemplo.test', 'Bia'), false, self::NAVEGADOR_B);

        $renomear = $this->tela('POST', '/sessoes/' . $bia['id'] . '/nome', ['nome' => 'invadido'], $ana);
        $encerrar = $this->tela('POST', '/sessoes/' . $bia['id'] . '/encerrar', [], $ana);
        $this->assertSame(404, $renomear->getStatusCode(), 'Responde como "não encontrado", sem revelar que existe');
        $this->assertSame(404, $encerrar->getStatusCode());
        $linha = $this->linha('SELECT nome, encerrada_em FROM sessao WHERE id = ?', [$bia['id']]);
        $this->assertNotSame('invadido', $linha['nome']);
        $this->assertNull($linha['encerrada_em']);

        $html = (string) $this->tela('GET', '/', [], $ana)->getBody();
        $this->assertStringNotContainsString('Bia', $html);
    }

    public function testAdministradorNaoVeOsAcessosDeOutraConta(): void
    {
        $admin = $this->abrirSessao($this->criarConta('gui@exemplo.test', 'Gui', 'administrador'));
        $bia = $this->abrirSessao($this->criarConta('bia@exemplo.test', 'Bia'), false, self::NAVEGADOR_B);
        $this->assertSame(404, $this->tela('POST', '/sessoes/' . $bia['id'] . '/encerrar', [], $admin)->getStatusCode());
    }

    public function testCamadaComumRecusaConsultaSemFiltroDeConta(): void
    {
        $contexto = new Contexto('pt-BR', 'UTC');
        $contexto->contaId = $this->criarConta();
        $da = new DaConta($this->pdo, $contexto);
        $this->expectException(LogicException::class);
        $da->consultar('SELECT * FROM sessao');
    }

    public function testCamadaComumSempreFiltraPelaConta(): void
    {
        $ana = $this->criarConta('ana@exemplo.test');
        $bia = $this->criarConta('bia@exemplo.test', 'Bia');
        $this->abrirSessao($bia, false, self::NAVEGADOR_B);
        $contexto = new Contexto('pt-BR', 'UTC');
        $contexto->contaId = $ana;
        $da = new DaConta($this->pdo, $contexto);
        $this->assertSame([], $da->buscar('sessao'));
        $this->assertSame(0, $da->atualizar('sessao', [], ['nome' => 'x']));
        $this->assertSame(0, $da->contar('sessao', ['conta_id' => $bia]), 'Nem passando o conta_id de outra conta');
    }

    public function testTokenBearerDaAcessoAPropriaConta(): void
    {
        $id = $this->criarConta();
        /** @var TokensApi $tokens */
        $tokens = $this->servico(TokensApi::class);
        $token = $tokens->criar($id, 'Atalhos do celular');
        $this->assertStringStartsWith('urdi_', $token['token']);
        $this->assertStringNotContainsString($token['token'], json_encode($this->linha('SELECT * FROM token_api')));

        $resposta = $this->api('GET', '/api/v1/eu', $token['token']);
        $this->assertSame(200, $resposta->getStatusCode());
        $dados = $this->json($resposta);
        $this->assertSame('ana@exemplo.test', $dados['conta']['email']);
        $this->assertSame('so_ver', $dados['token']['permissao']);
        $this->assertFalse($resposta->hasHeader('Set-Cookie'));
    }

    public function testApiRecusaCookieDeSessaoETokenRuim(): void
    {
        $id = $this->criarConta();
        $sessao = $this->abrirSessao($id);

        $soCookie = $this->api('GET', '/api/v1/eu', null, $sessao['token']);
        $this->assertSame(401, $soCookie->getStatusCode());
        $this->assertSame('nao_autenticado', $this->json($soCookie)['erro']['codigo']);
        $this->assertSame(401, $this->api('GET', '/api/v1/eu', 'urdi_naoexiste')->getStatusCode());
        $this->assertSame(401, $this->api('GET', '/api/v1/eu', 'qualquer')->getStatusCode());
    }

    public function testTokenRevogadoOuVencidoDeixaDeValerNaHora(): void
    {
        $id = $this->criarConta();
        /** @var TokensApi $tokens */
        $tokens = $this->servico(TokensApi::class);
        $revogado = $tokens->criar($id, 'Velho');
        $tokens->revogar($id, $revogado['id']);
        $this->assertSame(401, $this->api('GET', '/api/v1/eu', $revogado['token'])->getStatusCode());

        $curto = $tokens->criar($id, 'Curto', 'so_ver', 1);
        $this->assertSame(200, $this->api('GET', '/api/v1/eu', $curto['token'])->getStatusCode());
        $this->relogio->avancar('+1 day +1 second');
        $this->assertSame(401, $this->api('GET', '/api/v1/eu', $curto['token'])->getStatusCode());
    }

    public function testTokenSoVerNaoAltera(): void
    {
        $id = $this->criarConta();
        /** @var TokensApi $tokens */
        $tokens = $this->servico(TokensApi::class);
        $soVer = $tokens->criar($id, 'Leitura');
        $mudar = $tokens->criar($id, 'Escrita', 'ver_e_mudar');

        $app = $this->app();
        $app->post('/api/v1/teste', function ($req, $res) {
            $res->getBody()->write('{"ok":true}');
            return $res;
        })->add(\App\Middlewares\ExigeContaMiddleware::class);

        $pedido = fn (string $t) => $this->pedido('POST', '/api/v1/teste', ['Authorization' => 'Bearer ' . $t, 'Accept' => 'application/json'], [], false);
        $recusa = $app->handle($pedido($soVer['token']));
        $this->assertSame(403, $recusa->getStatusCode());
        $this->assertSame('token_so_ver', $this->json($recusa)['erro']['codigo']);
        $this->assertSame(200, $app->handle($pedido($mudar['token']))->getStatusCode());
    }

    public function testTokenDeOutraContaNaoRevogaONosso(): void
    {
        $ana = $this->criarConta('ana@exemplo.test');
        $bia = $this->criarConta('bia@exemplo.test', 'Bia');
        /** @var TokensApi $tokens */
        $tokens = $this->servico(TokensApi::class);
        $daAna = $tokens->criar($ana, 'Da Ana');
        $this->expectException(\App\Suporte\Erros\ErroDominio::class);
        try {
            $tokens->revogar($bia, $daAna['id']);
        } finally {
            $this->assertSame(200, $this->api('GET', '/api/v1/eu', $daAna['token'])->getStatusCode());
        }
    }
}
