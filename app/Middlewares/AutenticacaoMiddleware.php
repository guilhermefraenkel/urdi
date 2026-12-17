<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Services\Acesso\Sessoes;
use App\Services\Acesso\TokensApi;
use App\Suporte\Banco\DaConta;
use Psr\Container\ContainerInterface;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Http\Cookies;
use App\Suporte\Http\Csrf;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Descobre quem faz o pedido:
 * - API (/api/...): só por token Bearer; o cookie de sessão é ignorado (a API recusa cookie).
 *   Token "só ver" não altera nada. A origem do registro passa a ser "api".
 * - Telas: pelo cookie de sessão; sessão encerrada ou vencida deixa de valer na hora.
 *   Com sessão, o token CSRF passa a ser ligado a ela (renovado a cada entrada).
 * Não barra ninguém: quem exige conta são as rotas (ExigeContaMiddleware).
 */
final class AutenticacaoMiddleware implements MiddlewareInterface
{
    public const ATRIBUTO_CONTA = 'conta';
    public const ATRIBUTO_SESSAO = 'sessao';
    public const ATRIBUTO_TOKEN = 'token_api';

    /** Os serviços vêm do contêiner só quando há cookie ou token: visitante não abre conexão com o banco. */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Contexto $contexto,
        private readonly Cookies $cookies,
        private readonly string $nomeCookie,
    ) {
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        $this->contexto->reiniciar();
        if (str_starts_with($requisicao->getUri()->getPath(), '/api/')) {
            return $proximo->handle($this->porToken($requisicao));
        }

        $token = $this->cookies->ler($requisicao, $this->nomeCookie);
        if ($token === null) {
            return $proximo->handle($requisicao);
        }

        $resultado = $this->container->get(Sessoes::class)->validar($token);
        if ($resultado === null) {
            // Cookie velho: some, e a pessoa segue como visitante.
            return $this->cookies->apagar($proximo->handle($requisicao), $requisicao, $this->nomeCookie);
        }

        $this->preencher($resultado['conta']);
        $this->contexto->sessaoId = (int) $resultado['sessao']['id'];
        $requisicao = $requisicao
            ->withAttribute(self::ATRIBUTO_CONTA, $resultado['conta'])
            ->withAttribute(self::ATRIBUTO_SESSAO, $resultado['sessao'])
            ->withAttribute(Csrf::ATRIBUTO_VINCULO, 'ses:' . $resultado['sessao']['id']);

        $resposta = $proximo->handle($requisicao);
        if ($resultado['renovar_cookie'] !== null && !$resposta->hasHeader('Set-Cookie')) {
            $resposta = $this->cookies->definir($resposta, $requisicao, $this->nomeCookie, $token, $resultado['renovar_cookie']);
        }
        return $resposta;
    }

    private function porToken(ServerRequestInterface $requisicao): ServerRequestInterface
    {
        $this->contexto->origemRegistro = 'api';
        if (!preg_match('/^Bearer\s+(\S+)$/i', $requisicao->getHeaderLine('Authorization'), $m)) {
            return $requisicao; // sem token: as rotas da API respondem nao_autenticado
        }
        $resultado = $this->container->get(TokensApi::class)->validar($m[1]) ?? throw new ErroDominio('nao_autenticado', 401);
        $metodo = strtoupper($requisicao->getMethod());
        if ($resultado['token']['permissao'] === 'so_ver' && !in_array($metodo, ['GET', 'HEAD', 'OPTIONS'], true)) {
            throw new ErroDominio('token_so_ver', 403);
        }
        $this->preencher($resultado['conta']);
        return $requisicao
            ->withAttribute(self::ATRIBUTO_CONTA, $resultado['conta'])
            ->withAttribute(self::ATRIBUTO_TOKEN, $resultado['token']);
    }

    /** @param array<string, mixed> $conta */
    private function preencher(array $conta): void
    {
        $this->contexto->contaId = (int) $conta['id'];
        $this->contexto->conta = $conta;
        $this->contexto->idiomaConta = (string) $conta['idioma'];
        $this->contexto->fuso = (string) $conta['fuso_horario'];
        $preferencia = $this->container->get(DaConta::class)->buscarUm('preferencia', []);
        if ($preferencia !== null) {
            $this->contexto->preferencia = $preferencia;
            $this->contexto->modoNomes = (string) $preferencia['modo_nomes'];
        }
    }
}
