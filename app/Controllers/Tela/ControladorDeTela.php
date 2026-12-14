<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Middlewares\NavegadorMiddleware;
use App\Services\Acesso\Sessoes;
use App\Suporte\Http\Cookies;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Ajudantes comuns às telas: ler campos, redirecionar e abrir a sessão. */
abstract class ControladorDeTela
{
    protected function campo(ServerRequestInterface $requisicao, string $nome, int $maximo = 500): string
    {
        $corpo = $requisicao->getParsedBody();
        $valor = is_array($corpo) ? ($corpo[$nome] ?? '') : '';
        return is_string($valor) ? mb_substr($valor, 0, $maximo) : '';
    }

    protected function marcado(ServerRequestInterface $requisicao, string $nome): bool
    {
        $corpo = $requisicao->getParsedBody();
        return is_array($corpo) && in_array($corpo[$nome] ?? null, ['1', 'on', 'sim', 'true'], true);
    }

    protected function ir(ResponseInterface $resposta, string $destino): ResponseInterface
    {
        return $resposta->withStatus(303)->withHeader('Location', $destino);
    }

    protected function origem(ServerRequestInterface $requisicao): ?string
    {
        $endereco = $requisicao->getServerParams()['REMOTE_ADDR'] ?? null;
        return is_string($endereco) ? $endereco : null;
    }

    protected function navegador(ServerRequestInterface $requisicao): string
    {
        return (string) $requisicao->getAttribute(NavegadorMiddleware::ATRIBUTO, '');
    }

    /** Abre a sessão (token novo a cada entrada), grava o cookie e leva à página inicial. */
    protected function abrirSessao(
        Sessoes $sessoes,
        Cookies $cookies,
        string $nomeCookie,
        ServerRequestInterface $requisicao,
        ResponseInterface $resposta,
        int $contaId,
        string $jeito,
        bool $lembrar,
    ): ResponseInterface {
        $sessao = $sessoes->criar($contaId, $jeito, $lembrar, $requisicao->getHeaderLine('User-Agent') ?: null, $this->navegador($requisicao) ?: null);
        $resposta = $cookies->definir($resposta, $requisicao, $nomeCookie, $sessao['token'], $sessao['max_idade']);
        return $this->ir($resposta, '/');
    }
}
