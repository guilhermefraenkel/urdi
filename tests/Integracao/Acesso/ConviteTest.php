<?php

declare(strict_types=1);

namespace Tests\Integracao\Acesso;

use App\Services\Acesso\Convites;
use Tests\CasoDeTesteBanco;

/** Critério 4: só entra quem tem convite; o convite é de uso único e a conta nasce sem senha. */
final class ConviteTest extends CasoDeTesteBanco
{
    private function convites(): Convites
    {
        return $this->servico(Convites::class);
    }

    public function testConviteCriaContaSemSenhaEJaMandaOCodigo(): void
    {
        $convite = $this->convites()->gerar(null, null);
        $this->assertSame(200, $this->tela('GET', '/convite/' . $convite['token'])->getStatusCode());

        $resposta = $this->tela('POST', '/convite/' . $convite['token'], ['nome' => 'Bia', 'email' => 'Bia@Exemplo.test']);
        $this->assertSame(200, $resposta->getStatusCode());
        $this->assertStringContainsString('Sua conta foi criada', (string) $resposta->getBody());

        $conta = $this->linha('SELECT * FROM conta WHERE email = ?', ['bia@exemplo.test']);
        $this->assertNotNull($conta);
        $this->assertNull($conta['senha_hash'], 'A conta nasce sem senha');
        $this->assertSame('usuario', $conta['papel']);
        $this->assertSame('convidado', $conta['situacao_assinatura']);
        $this->assertNotNull($this->linha('SELECT * FROM preferencia WHERE conta_id = ?', [$conta['id']]));
        $this->assertCount(1, $this->correio->doTipo('codigo_acesso'));
    }

    public function testConviteEUsoUnico(): void
    {
        $convite = $this->convites()->gerar(null, null);
        $this->tela('POST', '/convite/' . $convite['token'], ['nome' => 'Bia', 'email' => 'bia@exemplo.test']);
        $segunda = $this->tela('POST', '/convite/' . $convite['token'], ['nome' => 'Caio', 'email' => 'caio@exemplo.test']);
        $this->assertSame(410, $segunda->getStatusCode());
        $this->assertNull($this->linha('SELECT id FROM conta WHERE email = ?', ['caio@exemplo.test']));
        $this->assertSame(410, $this->tela('GET', '/convite/' . $convite['token'])->getStatusCode());
    }

    public function testConviteVencidoOuInexistenteNaoCriaConta(): void
    {
        $convite = $this->convites()->gerar(null, null, 2);
        $this->relogio->avancar('+3 days');
        $this->assertSame(410, $this->tela('POST', '/convite/' . $convite['token'], ['nome' => 'Bia', 'email' => 'bia@exemplo.test'])->getStatusCode());
        $this->assertSame(410, $this->tela('GET', '/convite/' . str_repeat('x', 43))->getStatusCode());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM conta')->fetchColumn());
    }

    public function testConviteComEmailValeSoParaAqueleEmail(): void
    {
        $convite = $this->convites()->gerar(null, 'dora@exemplo.test');
        $this->tela('POST', '/convite/' . $convite['token'], ['nome' => 'Dora', 'email' => 'outra@exemplo.test']);
        $this->assertNotNull($this->linha('SELECT id FROM conta WHERE email = ?', ['dora@exemplo.test']));
        $this->assertNull($this->linha('SELECT id FROM conta WHERE email = ?', ['outra@exemplo.test']));
    }

    public function testSemConviteNaoHaComoCriarConta(): void
    {
        // Não existe rota de cadastro aberto; pedir código para e-mail sem conta não cria nada.
        $this->tela('POST', '/entrar/codigo/pedir', ['email' => 'nova@exemplo.test']);
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM conta')->fetchColumn());
        $this->assertSame([], $this->correio->enviadas);
    }

    public function testSoAdministradorGeraConviteENaoVeOLinkDepois(): void
    {
        $usuario = $this->abrirSessao($this->criarConta('ana@exemplo.test'));
        $this->assertSame(403, $this->tela('POST', '/admin/convites', ['email' => ''], $usuario)->getStatusCode());

        $admin = $this->abrirSessao($this->criarConta('gui@exemplo.test', 'Gui', 'administrador'), false, self::NAVEGADOR_B);
        $resposta = $this->tela('POST', '/admin/convites', ['email' => 'eva@exemplo.test', 'dias' => '5'], $admin, self::NAVEGADOR_B);
        $this->assertSame(201, $resposta->getStatusCode());
        $this->assertStringContainsString('/convite/', (string) $resposta->getBody());
        $this->assertCount(1, $this->correio->doTipo('convite'));

        $depois = (string) $this->tela('GET', '/', [], $admin, self::NAVEGADOR_B)->getBody();
        $this->assertStringContainsString('eva@exemplo.test', $depois);
        $this->assertStringNotContainsString('/convite/', $depois, 'O link aparece uma vez só');
    }
}
