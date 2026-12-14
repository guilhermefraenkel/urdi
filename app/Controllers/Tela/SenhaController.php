<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Services\Acesso\SenhasDaConta;
use App\Services\Acesso\Sessoes;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Seguranca\Senhas;
use App\Suporte\Visao\Visao;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Recuperar a senha (link por e-mail) e criar ou trocar a senha de quem já entrou. */
final class SenhaController extends ControladorDeTela
{
    public function __construct(
        private readonly Visao $visao,
        private readonly Contexto $contexto,
        private readonly SenhasDaConta $senhas,
        private readonly Sessoes $sessoes,
        private readonly InicioController $inicio,
    ) {
    }

    public function esqueci(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        return $this->visao->renderizar($resposta, $requisicao, 'acesso/esqueci', ['enviado' => false, 'erro' => null, 'email' => '']);
    }

    public function pedirRecuperacao(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $email = $this->campo($requisicao, 'email', 190);
        try {
            $this->senhas->pedirRecuperacao($email, $this->origem($requisicao));
        } catch (ErroDominio $erro) {
            return $this->visao->renderizar($resposta->withStatus($erro->status), $requisicao, 'acesso/esqueci', [
                'enviado' => false, 'erro' => $erro->codigo, 'erroParametros' => $erro->parametros, 'email' => $email,
            ]);
        }
        // Sempre a mesma resposta, exista o e-mail ou não.
        return $this->visao->renderizar($resposta, $requisicao, 'acesso/esqueci', ['enviado' => true, 'erro' => null, 'email' => '']);
    }

    /** @param array{token: string} $args */
    public function nova(ServerRequestInterface $requisicao, ResponseInterface $resposta, array $args): ResponseInterface
    {
        $valido = $this->senhas->recuperacaoValida($args['token']);
        return $this->visao->renderizar($valido ? $resposta : $resposta->withStatus(410), $requisicao, 'acesso/nova_senha', [
            'valido' => $valido, 'erro' => null, 'erroParametros' => [], 'token' => $args['token'], 'minimo' => Senhas::TAMANHO_MINIMO,
        ]);
    }

    /** @param array{token: string} $args */
    public function redefinir(ServerRequestInterface $requisicao, ResponseInterface $resposta, array $args): ResponseInterface
    {
        try {
            $this->conferirConfirmacao($requisicao);
            $contaId = $this->senhas->redefinir($args['token'], $this->campo($requisicao, 'senha', 300));
        } catch (ErroDominio $erro) {
            return $this->visao->renderizar($resposta->withStatus($erro->status), $requisicao, 'acesso/nova_senha', [
                'valido' => $erro->codigo !== 'recuperacao_invalida', 'erro' => $erro->codigo, 'erroParametros' => $erro->parametros,
                'token' => $args['token'], 'minimo' => Senhas::TAMANHO_MINIMO,
            ]);
        }
        if ($this->marcado($requisicao, 'desconectar_outras')) {
            $this->sessoes->encerrarTodas($contaId, 'troca_senha');
        }
        return $this->ir($resposta, '/entrar?ok=senha_redefinida');
    }

    /** Criar (conta sem senha) ou trocar a senha, já com a conta aberta. */
    public function definir(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        try {
            $this->conferirConfirmacao($requisicao);
            $this->senhas->definir((int) $this->contexto->contaId, $this->campo($requisicao, 'senha_atual', 300), $this->campo($requisicao, 'senha', 300));
        } catch (ErroDominio $erro) {
            return $this->inicio->pagina($requisicao, $resposta->withStatus($erro->status), ['erro' => $erro, 'erroEm' => 'senha']);
        }
        if ($this->marcado($requisicao, 'desconectar_outras') && $this->contexto->sessaoId !== null) {
            $this->sessoes->encerrarOutras($this->contexto->sessaoId, 'troca_senha');
        }
        return $this->ir($resposta, '/?ok=senha_definida#senha');
    }

    private function conferirConfirmacao(ServerRequestInterface $requisicao): void
    {
        if ($this->campo($requisicao, 'senha', 300) !== $this->campo($requisicao, 'confirmacao', 300)) {
            throw new ErroDominio('senha_confirmacao_diferente', 422);
        }
    }
}
