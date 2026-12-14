<?php

declare(strict_types=1);

namespace Tests\Integracao\Acesso;

use App\Services\Acesso\Convites;
use App\Suporte\Correio\Mensagem;
use Tests\CasoDeTesteBanco;
use Tests\VerificaPseudoIdioma;

/** Critério 2 nas telas com conta aberta, no convite e nos e-mails: nenhum texto fixo. */
final class TelasNaLinguaDeTesteTest extends CasoDeTesteBanco
{
    use VerificaPseudoIdioma;

    protected function tearDown(): void
    {
        $this->apagarPseudoIdioma();
    }

    /** @param array<string, mixed> $sobrepor */
    protected function app(array $sobrepor = [], array $definicoes = []): \Slim\App
    {
        return parent::app(array_replace_recursive(['caminhos' => ['idiomas' => $this->pastaComPseudoIdioma()]], $sobrepor), $definicoes);
    }

    public function testPaginaInicialDoAdministradorNaLinguaDeTeste(): void
    {
        $id = $this->criarConta('gui@exemplo.test', 'Gui', 'administrador');
        $this->pdo->prepare("UPDATE conta SET idioma = 'qps' WHERE id = ?")->execute([$id]);
        $sessao = $this->abrirSessao($id);
        $this->abrirSessao($id, true, self::NAVEGADOR_B);
        $this->servico(Convites::class)->gerar($id, 'eva@exemplo.test');

        $resposta = $this->tela('POST', '/admin/convites', ['email' => ''], $sessao);
        $this->assertSame('qps', $resposta->getHeaderLine('Content-Language'));
        $this->assertSame([], $this->textosFixos((string) $resposta->getBody()));

        $comErro = $this->tela('POST', '/senha', ['senha' => 'curta', 'confirmacao' => 'curta'], $sessao);
        $this->assertSame([], $this->textosFixos((string) $comErro->getBody()));
    }

    public function testConviteENovaSenhaNaLinguaDeTeste(): void
    {
        $convite = $this->servico(Convites::class)->gerar(null, 'eva@exemplo.test');
        $this->assertSame([], $this->textosFixos((string) $this->tela('GET', '/convite/' . $convite['token'] . '?idioma=qps')->getBody()));
        $this->assertSame([], $this->textosFixos((string) $this->tela('GET', '/convite/' . str_repeat('z', 40) . '?idioma=qps')->getBody()));
        $this->assertSame([], $this->textosFixos((string) $this->tela('GET', '/senha/nova/' . str_repeat('z', 40) . '?idioma=qps')->getBody()));
        $codigo = $this->tela('POST', '/convite/' . $convite['token'] . '?idioma=qps', ['nome' => 'Eva']);
        $this->assertSame([], $this->textosFixos((string) $codigo->getBody()));
    }

    public function testEmailsVaoNaLinguaDeQuemRecebe(): void
    {
        $id = $this->criarConta();
        $this->pdo->prepare("UPDATE conta SET idioma = 'qps' WHERE id = ?")->execute([$id]);
        $this->tela('POST', '/entrar/codigo/pedir', ['email' => 'ana@exemplo.test']);
        $this->abrirSessao($id);
        $this->abrirSessao($id, false, self::NAVEGADOR_B);
        $this->pdo->prepare("UPDATE conta SET senha_hash = 'x' WHERE id = ?")->execute([$id]);
        $this->tela('POST', '/senha/esqueci', ['email' => 'ana@exemplo.test']);

        $tipos = array_map(static fn (Mensagem $m) => $m->tipo, $this->correio->enviadas);
        $this->assertSame(['codigo_acesso', 'novo_acesso', 'recuperacao_senha'], $tipos);
        foreach ($this->correio->enviadas as $mensagem) {
            $this->assertStringContainsString('⟦', $mensagem->assunto, $mensagem->tipo);
            $this->assertSame([], $this->textosFixos($mensagem->html), "Textos fixos no e-mail {$mensagem->tipo}");
        }
    }
}
