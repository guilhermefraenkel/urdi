<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Aplicacao;
use App\Middlewares\AutenticacaoMiddleware;
use App\Services\Ajuda\Fichas;
use App\Suporte\Idioma\Tradutor;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Urdi Bifrost · o servidor MCP (API e MCP -v4, seção 8).
 *
 * Recebe uma mensagem JSON-RPC por pedido HTTP e devolve a resposta na hora, sem conexão aberta
 * nem sessão. Cada ferramenta vira um pedido interno a /api/v1, pela mesma pilha de middlewares:
 * o mesmo token, a mesma permissão, o mesmo limite de uso, a mesma repetição segura e o mesmo
 * histórico, com a origem "mcp".
 */
final class ServidorMcp
{
    /** As versões do protocolo que este servidor fala, da mais nova para a mais antiga. */
    public const VERSOES = ['2025-06-18', '2025-03-26', '2024-11-05'];
    public const VERSAO_SERVIDOR = '1.1';

    private const RECURSOS = [
        'urdi://fila-do-dia' => ['fila_do_dia', 'application/json'],
        'urdi://resumo-do-dia' => ['resumo_do_dia', 'application/json'],
        'urdi://regras' => ['regras', 'text/markdown'],
    ];

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Catalogo $catalogo,
        private readonly Fichas $fichas,
        private readonly Tradutor $tradutor,
    ) {
    }

    /**
     * Responde a uma mensagem. Notificações (sem id) não têm resposta: devolve null.
     *
     * @return array<string, mixed>|null
     */
    public function responder(mixed $mensagem, ServerRequestInterface $pedido): ?array
    {
        if (!is_array($mensagem) || array_is_list($mensagem) || ($mensagem['jsonrpc'] ?? null) !== '2.0' || !is_string($mensagem['method'] ?? null)) {
            return self::erro(null, -32600, 'Invalid Request');
        }
        if (!array_key_exists('id', $mensagem)) {
            return null; // notificação (ex.: notifications/initialized)
        }
        $id = $mensagem['id'];
        $parametros = is_array($mensagem['params'] ?? null) ? $mensagem['params'] : [];

        return match ($mensagem['method']) {
            'initialize' => self::resultado($id, $this->iniciar($parametros)),
            'ping' => self::resultado($id, new \stdClass()),
            'tools/list' => self::resultado($id, ['tools' => $this->catalogo->paraListar()]),
            'tools/call' => $this->chamarFerramenta($id, $parametros, $pedido),
            'resources/list' => self::resultado($id, ['resources' => $this->listarRecursos()]),
            'resources/read' => $this->lerRecurso($id, $parametros, $pedido),
            default => self::erro($id, -32601, 'Method not found'),
        };
    }

    /** @return array<string, mixed> */
    public static function erro(mixed $id, int $codigo, string $mensagem): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $mensagem]];
    }

    /** @return array<string, mixed> */
    private static function resultado(mixed $id, mixed $resultado): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado];
    }

    /**
     * @param array<string, mixed> $parametros
     * @return array<string, mixed>
     */
    private function iniciar(array $parametros): array
    {
        $pedida = is_string($parametros['protocolVersion'] ?? null) ? $parametros['protocolVersion'] : '';
        $marca = $this->tradutor->t('marca.nome');
        return [
            'protocolVersion' => in_array($pedida, self::VERSOES, true) ? $pedida : self::VERSOES[0],
            'capabilities' => ['tools' => ['listChanged' => false], 'resources' => ['listChanged' => false, 'subscribe' => false]],
            'serverInfo' => ['name' => 'urdi', 'title' => $marca, 'version' => self::VERSAO_SERVIDOR],
            'instructions' => $this->tradutor->t('mcp.instrucoes', ['marca' => $marca]),
        ];
    }

    /**
     * @param array<string, mixed> $parametros
     * @return array<string, mixed>
     */
    private function chamarFerramenta(mixed $id, array $parametros, ServerRequestInterface $pedido): array
    {
        $nome = $parametros['name'] ?? null;
        if (!is_string($nome) || !$this->catalogo->existe($nome)) {
            return self::erro($id, -32602, 'Unknown tool');
        }
        $argumentos = is_array($parametros['arguments'] ?? null) ? $parametros['arguments'] : [];

        $acoes = $this->catalogo->acoes($nome);
        $acao = count($acoes) === 1 ? array_key_first($acoes) : ($argumentos['acao'] ?? null);
        if (!is_string($acao) || !isset($acoes[$acao])) {
            return self::resultado($id, $this->falha($this->tradutor->t('mcp.erro.acao', ['acoes' => implode(', ', array_keys($acoes))])));
        }
        [$metodo, $caminho] = $acoes[$acao];

        $dados = is_array($argumentos['dados'] ?? null) ? $argumentos['dados'] : [];
        foreach ($this->catalogo->campos($nome) as $campo) {
            if (array_key_exists($campo, $argumentos)) {
                $dados[$campo] = $argumentos[$campo];
            }
        }
        if ($this->catalogo->codigoNoCorpo($nome) && isset($argumentos['codigo'])) {
            $dados['codigo'] = $argumentos['codigo'];
        }

        foreach (['codigo', 'id', 'passo'] as $marcador) {
            if (!str_contains($caminho, '{' . $marcador . '}')) {
                continue;
            }
            $valor = $argumentos[$marcador] ?? null;
            if (!is_scalar($valor) || trim((string) $valor) === '') {
                return self::resultado($id, $this->falha($this->tradutor->t('mcp.erro.falta', ['parametro' => $marcador])));
            }
            $caminho = str_replace('{' . $marcador . '}', rawurlencode(trim((string) $valor)), $caminho);
        }

        $chave = is_string($argumentos['chave_repeticao'] ?? null) ? $argumentos['chave_repeticao'] : null;
        [$status, $corpo] = $this->chamarApi($metodo, $caminho, $dados, $pedido, $chave);
        return self::resultado($id, [
            'content' => [['type' => 'text', 'text' => self::texto($corpo)]],
            'isError' => $status >= 400,
        ]);
    }

    /** @return list<array<string, string>> */
    private function listarRecursos(): array
    {
        $lista = [];
        foreach (self::RECURSOS as $uri => [$chave, $tipo]) {
            $lista[] = [
                'uri' => $uri,
                'name' => $chave,
                'title' => match ($chave) {
                    'fila_do_dia' => $this->tradutor->t('mcp.recurso.fila_do_dia'),
                    'resumo_do_dia' => $this->tradutor->t('mcp.recurso.resumo_do_dia'),
                    'regras' => $this->tradutor->t('mcp.recurso.regras', ['marca' => $this->tradutor->t('marca.nome')]),
                },
                'mimeType' => $tipo,
            ];
        }
        return $lista;
    }

    /**
     * @param array<string, mixed> $parametros
     * @return array<string, mixed>
     */
    private function lerRecurso(mixed $id, array $parametros, ServerRequestInterface $pedido): array
    {
        $uri = $parametros['uri'] ?? null;
        if (!is_string($uri) || !isset(self::RECURSOS[$uri])) {
            return self::erro($id, -32002, 'Resource not found');
        }
        [$chave, $tipo] = self::RECURSOS[$uri];
        if ($chave === 'regras') {
            $texto = '# ' . $this->tradutor->t('mcp.recurso.regras', ['marca' => $this->tradutor->t('marca.nome')]) . "\n\n"
                . $this->tradutor->t('mcp.regras.esteira', ['marca' => $this->tradutor->t('marca.nome')]) . "\n\n"
                . $this->fichas->emTexto('conceito.');
        } else {
            [, $corpo] = $this->chamarApi('GET', $chave === 'fila_do_dia' ? '/fila/tarefas' : '/pomodoro/dia/resumo', [], $pedido, null);
            $texto = self::texto($corpo);
        }
        return self::resultado($id, ['contents' => [['uri' => $uri, 'mimeType' => $tipo, 'text' => $texto]]]);
    }

    /**
     * O pedido interno: o mesmo endereço, o mesmo token e a marca de origem "mcp".
     *
     * @param array<string, mixed> $dados
     * @return array{0: int, 1: mixed}
     */
    private function chamarApi(string $metodo, string $caminho, array $dados, ServerRequestInterface $externo, ?string $chave): array
    {
        $leitura = $metodo === 'GET';
        $consulta = $leitura ? array_filter($dados, static fn ($v) => is_scalar($v)) : [];
        $uri = $externo->getUri()->withPath('/api/v1' . $caminho)->withQuery(http_build_query($consulta));
        $pedido = (new ServerRequestFactory())->createServerRequest($metodo, $uri, $externo->getServerParams())
            ->withQueryParams($consulta)
            ->withAttribute(AutenticacaoMiddleware::ATRIBUTO_ORIGEM_MCP, true)
            ->withHeader('Accept', 'application/json');
        foreach (['Authorization', 'Accept-Language', 'X-Forwarded-Proto', 'User-Agent'] as $cabecalho) {
            if ($externo->hasHeader($cabecalho)) {
                $pedido = $pedido->withHeader($cabecalho, $externo->getHeaderLine($cabecalho));
            }
        }
        if (!$leitura) {
            $json = (string) json_encode($dados === [] ? new \stdClass() : $dados, JSON_UNESCAPED_UNICODE);
            $pedido = $pedido->withHeader('Content-Type', 'application/json')
                ->withBody((new StreamFactory())->createStream($json))
                ->withParsedBody($dados);
            if ($chave !== null && $chave !== '') {
                $pedido = $pedido->withHeader('Idempotency-Key', $chave);
            }
        }

        /** @var RequestHandlerInterface $app */
        $app = $this->container->get(Aplicacao::MANIPULADOR);
        $resposta = $app->handle($pedido);
        $corpo = json_decode((string) $resposta->getBody(), true);
        return [$resposta->getStatusCode(), $corpo];
    }

    /** @return array<string, mixed> */
    private function falha(string $mensagem): array
    {
        return ['content' => [['type' => 'text', 'text' => $mensagem]], 'isError' => true];
    }

    private static function texto(mixed $corpo): string
    {
        return (string) json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
