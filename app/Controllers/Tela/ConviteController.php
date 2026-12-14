<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Models\Contas;
use App\Services\Acesso\CodigosDeAcesso;
use App\Services\Acesso\Convites;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Visao\Visao;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Aceitar convite: nome e e-mail, sem senha. Em seguida a Urdi manda o código de acesso
 * e a pessoa já cai na etapa de digitar o código.
 */
final class ConviteController extends ControladorDeTela
{
    public function __construct(
        private readonly Visao $visao,
        private readonly Contexto $contexto,
        private readonly Convites $convites,
        private readonly CodigosDeAcesso $codigos,
    ) {
    }

    /** @param array{token: string} $args */
    public function ver(ServerRequestInterface $requisicao, ResponseInterface $resposta, array $args): ResponseInterface
    {
        $convite = $this->convites->valido($args['token']);
        return $this->formulario($requisicao, $convite === null ? $resposta->withStatus(410) : $resposta, $args['token'], $convite);
    }

    /** @param array{token: string} $args */
    public function aceitar(ServerRequestInterface $requisicao, ResponseInterface $resposta, array $args): ResponseInterface
    {
        $convite = $this->convites->valido($args['token']);
        $nome = $this->campo($requisicao, 'nome', 120);
        $email = Contas::normalizarEmail((string) ($convite['email'] ?? $this->campo($requisicao, 'email', 190)));
        try {
            $this->convites->aceitar($args['token'], $nome, $email, $this->contexto->idioma);
        } catch (ErroDominio $erro) {
            return $this->formulario($requisicao, $resposta->withStatus($erro->status), $args['token'], $erro->codigo === 'convite_invalido' ? null : $convite, $erro, $nome, $email);
        }

        // Conta criada: já manda o código e mostra o campo para digitá-lo.
        $this->codigos->pedir($email, $this->navegador($requisicao), $this->origem($requisicao));
        return $this->visao->renderizar($resposta, $requisicao, 'acesso/entrar', [
            'etapa' => 'codigo', 'email' => $email, 'aviso' => 'conta_criada', 'erro' => null, 'erroParametros' => [],
            'lembrar' => false, 'digitos' => CodigosDeAcesso::DIGITOS, 'scripts' => ['assets/js/paginas/entrar.js'],
        ]);
    }

    /** @param array<string, mixed>|null $convite */
    private function formulario(
        ServerRequestInterface $requisicao,
        ResponseInterface $resposta,
        string $token,
        ?array $convite,
        ?ErroDominio $erro = null,
        string $nome = '',
        string $email = '',
    ): ResponseInterface {
        return $this->visao->renderizar($resposta, $requisicao, 'acesso/convite', [
            'convite' => $convite,
            'token' => $token,
            'erro' => $erro?->codigo,
            'nome' => $nome,
            'email' => (string) ($convite['email'] ?? $email),
            'emailFixo' => ($convite['email'] ?? null) !== null,
        ]);
    }
}
