<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Models\Contas;
use App\Services\Acesso\CodigosDeAcesso;
use App\Services\Acesso\SenhasDaConta;
use App\Services\Acesso\Sessoes;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Http\Cookies;
use App\Suporte\Visao\Visao;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Tela de entrada: e-mail primeiro; depois receber código, entrar com senha ou esqueci a senha.
 * Nenhuma etapa revela se o e-mail tem conta ou se a conta tem senha.
 */
final class AcessoController extends ControladorDeTela
{
    private const AVISOS = ['saiu', 'senha_redefinida', 'sessao_encerrada'];

    public function __construct(
        private readonly Visao $visao,
        private readonly Contexto $contexto,
        private readonly CodigosDeAcesso $codigos,
        private readonly SenhasDaConta $senhas,
        private readonly Sessoes $sessoes,
        private readonly Cookies $cookies,
        private readonly string $nomeCookie,
    ) {
    }

    public function entrar(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        if ($this->contexto->contaId !== null) {
            return $this->ir($resposta, '/');
        }
        $aviso = $requisicao->getQueryParams()['ok'] ?? null;
        return $this->tela($requisicao, $resposta, 'email', '', in_array($aviso, self::AVISOS, true) ? $aviso : null);
    }

    /** Depois do e-mail: mostra as opções (ou o campo de senha). Não consulta o banco. */
    public function opcoes(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $email = Contas::normalizarEmail($this->campo($requisicao, 'email', 190));
        if (!Contas::emailValido($email)) {
            return $this->tela($requisicao, $resposta, 'email', $email, null, 'email_invalido');
        }
        $etapa = $this->campo($requisicao, 'etapa') === 'senha' ? 'senha' : 'opcoes';
        return $this->tela($requisicao, $resposta, $etapa, $email);
    }

    public function pedirCodigo(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $email = Contas::normalizarEmail($this->campo($requisicao, 'email', 190));
        $lembrar = $this->marcado($requisicao, 'lembrar');
        try {
            $this->codigos->pedir($email, $this->navegador($requisicao), $this->origem($requisicao));
        } catch (ErroDominio $erro) {
            $etapa = $erro->codigo === 'email_invalido' ? 'email' : 'opcoes';
            return $this->tela($requisicao, $resposta, $etapa, $email, null, $erro, $lembrar);
        }
        return $this->tela($requisicao, $resposta, 'codigo', $email, 'codigo_enviado', null, $lembrar);
    }

    public function confirmarCodigo(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $email = Contas::normalizarEmail($this->campo($requisicao, 'email', 190));
        $lembrar = $this->marcado($requisicao, 'lembrar');
        try {
            $contaId = $this->codigos->confirmar($email, $this->campo($requisicao, 'codigo', 20), $this->navegador($requisicao), $this->origem($requisicao));
        } catch (ErroDominio $erro) {
            return $this->tela($requisicao, $resposta, 'codigo', $email, null, $erro, $lembrar);
        }
        return $this->abrirSessao($this->sessoes, $this->cookies, $this->nomeCookie, $requisicao, $resposta, $contaId, 'codigo_email', $lembrar);
    }

    public function entrarComSenha(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        $email = Contas::normalizarEmail($this->campo($requisicao, 'email', 190));
        $lembrar = $this->marcado($requisicao, 'lembrar');
        try {
            $contaId = $this->senhas->entrar($email, $this->campo($requisicao, 'senha', 300), $this->origem($requisicao));
        } catch (ErroDominio $erro) {
            return $this->tela($requisicao, $resposta, 'senha', $email, null, $erro, $lembrar);
        }
        return $this->abrirSessao($this->sessoes, $this->cookies, $this->nomeCookie, $requisicao, $resposta, $contaId, 'senha', $lembrar);
    }

    public function sair(ServerRequestInterface $requisicao, ResponseInterface $resposta): ResponseInterface
    {
        if ($this->contexto->sessaoId !== null) {
            $this->sessoes->encerrar($this->contexto->sessaoId);
        }
        return $this->ir($this->cookies->apagar($resposta, $requisicao, $this->nomeCookie), '/entrar?ok=saiu');
    }

    private function tela(
        ServerRequestInterface $requisicao,
        ResponseInterface $resposta,
        string $etapa,
        string $email,
        ?string $aviso = null,
        ErroDominio|string|null $erro = null,
        bool $lembrar = false,
    ): ResponseInterface {
        if ($erro !== null) {
            $resposta = $resposta->withStatus($erro instanceof ErroDominio ? $erro->status : 422);
        }
        return $this->visao->renderizar($resposta, $requisicao, 'acesso/entrar', [
            'etapa' => $etapa,
            'email' => $email,
            'aviso' => $aviso,
            'erro' => $erro instanceof ErroDominio ? $erro->codigo : $erro,
            'erroParametros' => $erro instanceof ErroDominio ? $erro->parametros : [],
            'lembrar' => $lembrar,
            'digitos' => CodigosDeAcesso::DIGITOS,
            'scripts' => ['assets/js/paginas/entrar.js'],
        ]);
    }
}
