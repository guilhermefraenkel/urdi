<?php

declare(strict_types=1);

namespace App\Suporte\Erros;

use App\Suporte\Idioma\Tradutor;
use App\Suporte\Log;
use App\Suporte\Visao\Visao;
use Closure;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpBadRequestException;
use Slim\Exception\HttpException;
use Slim\Exception\HttpForbiddenException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Exception\HttpUnauthorizedException;
use Throwable;

/**
 * Transforma qualquer erro numa resposta com código neutro e mensagem traduzida:
 * JSON na API ({"erro": {"codigo", "mensagem", "detalhes"}}) e página gentil nas telas.
 * Erros inesperados vão para storage/logs/erros-AAAA-MM.log e, só com o tipo e o lugar, para as métricas.
 */
final class ManipuladorErros
{
    public function __construct(
        private readonly ResponseFactoryInterface $respostas,
        private readonly Tradutor $tradutor,
        private readonly Visao $visao,
        private readonly Log $log,
        private readonly bool $debug,
        private readonly ?Closure $metricas = null,
    ) {
    }

    public function __invoke(
        ServerRequestInterface $requisicao,
        Throwable $erro,
        bool $mostrarDetalhes,
        bool $registrar,
        bool $registrarDetalhes,
    ): ResponseInterface {
        [$codigo, $status, $parametros, $detalhes] = $this->classificar($erro);

        if ($status >= 500) {
            $this->log->registrar('erros', sprintf(
                "%s %s → %s: %s em %s:%d\n%s",
                $requisicao->getMethod(),
                $requisicao->getUri()->getPath(),
                $erro::class,
                $erro->getMessage(),
                $erro->getFile(),
                $erro->getLine(),
                $erro->getTraceAsString(),
            ));
            try {
                ($this->metricas ?? static fn () => null)($erro);
            } catch (Throwable) {
                // O registro do erro já está no log; a métrica não pode virar outro erro.
            }
        }

        try {
            $mensagem = $this->tradutor->t("erro.{$codigo}", $parametros);
        } catch (Throwable) {
            $mensagem = $codigo;
        }

        $resposta = $this->querJson($requisicao)
            ? $this->json($codigo, $mensagem, $detalhes, $status, $erro)
            : $this->html($requisicao, $codigo, $mensagem, $status, $erro);

        $resposta = $resposta->withHeader('Content-Language', $this->tradutor->idiomaAtual());
        if ($erro instanceof ErroDominio) {
            foreach ($erro->cabecalhos as $nome => $valor) {
                $resposta = $resposta->withHeader($nome, $valor);
            }
        }
        if ($erro instanceof HttpMethodNotAllowedException) {
            $resposta = $resposta->withHeader('Allow', implode(', ', $erro->getAllowedMethods()));
        }
        return $resposta;
    }

    /** @return array{0: string, 1: int, 2: array<string, mixed>, 3: array<string, mixed>} */
    private function classificar(Throwable $erro): array
    {
        return match (true) {
            $erro instanceof ErroDominio => [$erro->codigo, $erro->status, $erro->parametros, $erro->detalhes],
            $erro instanceof HttpNotFoundException => ['nao_encontrado', 404, [], []],
            $erro instanceof HttpMethodNotAllowedException => ['metodo_nao_permitido', 405, [], []],
            $erro instanceof HttpBadRequestException => ['requisicao_invalida', 400, [], []],
            $erro instanceof HttpUnauthorizedException => ['nao_autenticado', 401, [], []],
            $erro instanceof HttpForbiddenException => ['sem_permissao', 403, [], []],
            $erro instanceof HttpException => ['erro_interno', $erro->getCode() ?: 500, [], []],
            default => ['erro_interno', 500, [], []],
        };
    }

    public static function querJson(ServerRequestInterface $requisicao): bool
    {
        $caminho = $requisicao->getUri()->getPath();
        if (str_starts_with($caminho, '/api/') || str_starts_with($caminho, '/app/') || $caminho === '/mcp') {
            return true;
        }
        $aceita = $requisicao->getHeaderLine('Accept');
        return str_contains($aceita, 'application/json') && !str_contains($aceita, 'text/html');
    }

    /** @param array<string, mixed> $detalhes */
    private function json(string $codigo, string $mensagem, array $detalhes, int $status, Throwable $erro): ResponseInterface
    {
        $corpo = ['erro' => ['codigo' => $codigo, 'mensagem' => $mensagem]];
        if ($detalhes !== []) {
            $corpo['erro']['detalhes'] = $detalhes;
        }
        if ($this->debug && $status >= 500) {
            $corpo['erro']['depuracao'] = [
                'tipo' => $erro::class,
                'mensagem' => $erro->getMessage(),
                'local' => $erro->getFile() . ':' . $erro->getLine(),
            ];
        }
        $resposta = $this->respostas->createResponse($status);
        $resposta->getBody()->write((string) json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $resposta
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Content-Language', $this->tradutor->idiomaAtual());
    }

    private function html(ServerRequestInterface $requisicao, string $codigo, string $mensagem, int $status, Throwable $erro): ResponseInterface
    {
        try {
            return $this->visao->renderizar(
                $this->respostas->createResponse($status),
                $requisicao,
                'erros/erro',
                [
                    'codigo' => $codigo,
                    'mensagem' => $mensagem,
                    'status' => $status,
                    'depuracao' => ($this->debug && $status >= 500) ? $erro : null,
                ],
            );
        } catch (Throwable $falha) {
            // A própria página de erro falhou: resposta mínima, sem texto fixo além do código.
            $this->log->registrar('erros', 'Falha ao montar a página de erro: ' . $falha->getMessage());
            $resposta = $this->respostas->createResponse($status);
            $resposta->getBody()->write(
                '<!doctype html><meta charset="utf-8"><p>' . htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') . '</p>'
            );
            return $resposta->withHeader('Content-Type', 'text/html; charset=utf-8');
        }
    }
}
