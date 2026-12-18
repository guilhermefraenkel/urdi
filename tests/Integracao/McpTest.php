<?php

declare(strict_types=1);

namespace Tests\Integracao;

use App\Services\Mcp\ServidorMcp;
use Psr\Http\Message\ResponseInterface;
use Tests\CasoDeTesteBanco;

/**
 * Urdi Bifrost, etapa 1 (API e MCP -v4, seção 8): o servidor MCP em /mcp, por token,
 * com as 25 ferramentas repassadas à API e a origem "mcp" no que grava.
 */
final class McpTest extends CasoDeTesteBanco
{
    private int $sequencia = 0;

    /**
     * @param array<string, mixed> $params
     */
    private function mcp(?string $token, string $metodo, array $params = [], bool $notificacao = false): ResponseInterface
    {
        $mensagem = ['jsonrpc' => '2.0', 'method' => $metodo, 'params' => $params === [] ? new \stdClass() : $params];
        if (!$notificacao) {
            $mensagem['id'] = ++$this->sequencia;
        }
        $cabecalhos = ['Accept' => 'application/json, text/event-stream', 'Content-Type' => 'application/json'];
        if ($token !== null) {
            $cabecalhos['Authorization'] = 'Bearer ' . $token;
        }
        $corpo = json_decode((string) json_encode($mensagem), true);
        return $this->enviar($this->pedido('POST', '/mcp', $cabecalhos, $corpo, false));
    }

    /** @return array<string, mixed> o "result" da resposta */
    private function resultado(ResponseInterface $resposta): array
    {
        $corpo = $this->ok($resposta);
        $this->assertArrayHasKey('result', $corpo, json_encode($corpo, JSON_UNESCAPED_UNICODE));
        return $corpo['result'];
    }

    /**
     * Chama uma ferramenta e devolve [isError, corpo da API decodificado].
     *
     * @param array<string, mixed> $argumentos
     * @return array{0: bool, 1: mixed}
     */
    private function ferramenta(string $token, string $nome, array $argumentos): array
    {
        $resultado = $this->resultado($this->mcp($token, 'tools/call', ['name' => $nome, 'arguments' => $argumentos]));
        $texto = $resultado['content'][0]['text'];
        return [$resultado['isError'], json_decode($texto, true) ?? $texto];
    }

    public function testSemTokenNaoEntraEOCookieNaoVale(): void
    {
        $id = $this->criarConta();
        $sessao = $this->abrirSessao($id);
        $this->assertSame('nao_autenticado', $this->erro($this->mcp(null, 'initialize'), 401));

        $soCookie = $this->pedido('POST', '/mcp', ['Accept' => 'application/json'], ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], false)
            ->withCookieParams(['urdi_sessao' => $sessao['token'], 'urdi_nav' => self::NAVEGADOR]);
        $this->assertSame('nao_autenticado', $this->erro($this->enviar($soCookie), 401));
    }

    public function testIniciaListaENotificacao(): void
    {
        $token = $this->token($this->criarConta());
        $inicio = $this->resultado($this->mcp($token, 'initialize', ['protocolVersion' => '2025-03-26', 'capabilities' => [], 'clientInfo' => ['name' => 'teste', 'version' => '1']]));
        $this->assertSame('2025-03-26', $inicio['protocolVersion']);
        $this->assertSame('urdi', $inicio['serverInfo']['name']);
        $this->assertArrayHasKey('tools', $inicio['capabilities']);
        $this->assertNotSame('', $inicio['instructions']);

        $desconhecida = $this->resultado($this->mcp($token, 'initialize', ['protocolVersion' => '1999-01-01']));
        $this->assertSame(ServidorMcp::VERSOES[0], $desconhecida['protocolVersion']);

        $this->assertSame(202, $this->mcp($token, 'notifications/initialized', [], true)->getStatusCode());
        $this->assertSame(-32601, $this->ok($this->mcp($token, 'nao/existe'))['error']['code']);

        $ferramentas = $this->resultado($this->mcp($token, 'tools/list'))['tools'];
        $this->assertCount(25, $ferramentas);
        $porNome = array_column($ferramentas, null, 'name');
        $this->assertTrue($porNome['ver_fila']['annotations']['readOnlyHint']);
        $this->assertFalse($porNome['item']['annotations']['readOnlyHint']);
        $this->assertContains('criar', $porNome['tarefa']['inputSchema']['properties']['acao']['enum']);
        foreach ($ferramentas as $ferramenta) {
            $this->assertNotSame('', $ferramenta['description'], $ferramenta['name']);
            $this->assertSame('object', $ferramenta['inputSchema']['type']);
        }
    }

    public function testFerramentasGravamComOrigemMcpPelasMesmasRegras(): void
    {
        $id = $this->criarConta();
        $token = $this->token($id);

        [$falhou, $area] = $this->ferramenta($token, 'areas', ['acao' => 'criar', 'dados' => ['nome' => 'Trabalho', 'peso' => 2]]);
        $this->assertFalse($falhou, json_encode($area, JSON_UNESCAPED_UNICODE));
        [, $item] = $this->ferramenta($token, 'item', ['acao' => 'criar', 'dados' => ['tipo' => 'projeto', 'area' => $area['dados']['codigo_fragmentado'], 'nome' => 'Site novo', 'prioridade' => 3]]);
        $projeto = $item['dados']['codigo_fragmentado'];
        [$falhou, $tarefa] = $this->ferramenta($token, 'tarefa', ['acao' => 'criar', 'dados' => ['item' => $projeto, 'texto' => 'Escrever a página inicial']]);
        $this->assertFalse($falhou, json_encode($tarefa, JSON_UNESCAPED_UNICODE));
        $this->assertIsInt($tarefa['auditoria_id']);

        $this->assertSame(['mcp'], array_unique(array_column($this->pdo->query('SELECT origem_registro FROM auditoria')->fetchAll(), 'origem_registro')));
        $this->assertSame('mcp', $this->linha('SELECT origem_registro FROM tarefa')['origem_registro']);

        // Passo pelo código fragmentado; ver a tarefa mostra o passo.
        $codigoTarefa = $tarefa['dados']['codigo_fragmentado'];
        $this->assertFalse($this->ferramenta($token, 'passo_de_tarefa', ['acao' => 'criar', 'codigo' => $codigoTarefa, 'dados' => ['texto' => 'Rascunho']])[0]);
        [, $vista] = $this->ferramenta($token, 'ver', ['acao' => 'tarefa', 'codigo' => $codigoTarefa]);
        $this->assertSame('Rascunho', $vista['dados']['lista_de_passos'][0]['texto']);

        // A fila mostra a tarefa; buscar acha pelo texto.
        [, $fila] = $this->ferramenta($token, 'ver_fila', ['acao' => 'tarefas']);
        $this->assertSame($codigoTarefa, $fila['dados'][0]['codigo_fragmentado'] ?? null, json_encode($fila, JSON_UNESCAPED_UNICODE));
        [, $achados] = $this->ferramenta($token, 'buscar', ['q' => 'página inicial']);
        $this->assertNotEmpty($achados['dados']);

        // As regras da API valem: campo desconhecido e tarefa sem item são recusados, com código neutro.
        [$falhou, $erro] = $this->ferramenta($token, 'tarefa', ['acao' => 'criar', 'dados' => ['texto' => 'Solta']]);
        $this->assertTrue($falhou);
        $this->assertArrayHasKey('codigo', $erro['erro']);

        // Desfazer pelo número da auditoria.
        [, $viHoje] = $this->ferramenta($token, 'item', ['acao' => 'vi_hoje', 'codigo' => $projeto]);
        [$falhou] = $this->ferramenta($token, 'desfazer', ['auditoria_id' => $viHoje['auditoria_id']]);
        $this->assertFalse($falhou);
    }

    public function testTokenSoVerLeMasNaoGrava(): void
    {
        $id = $this->criarConta();
        $this->ok($this->apiJson('POST', '/areas', $this->token($id), ['nome' => 'Casa']), 201);
        $leitor = $this->token($id, 'so_ver');

        [$falhou, $areas] = $this->ferramenta($leitor, 'areas', ['acao' => 'listar']);
        $this->assertFalse($falhou);
        $this->assertSame('Casa', $areas['dados'][0]['nome']);

        [$falhou, $erro] = $this->ferramenta($leitor, 'areas', ['acao' => 'criar', 'dados' => ['nome' => 'Outra']]);
        $this->assertTrue($falhou);
        $this->assertSame('token_so_ver', $erro['erro']['codigo']);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM area')->fetchColumn());
    }

    public function testErrosDeUsoDasFerramentas(): void
    {
        $token = $this->token($this->criarConta());
        $this->assertSame(-32602, $this->ok($this->mcp($token, 'tools/call', ['name' => 'nao_existe']))['error']['code']);

        $semAcao = $this->resultado($this->mcp($token, 'tools/call', ['name' => 'tarefa', 'arguments' => ['acao' => 'voar']]));
        $this->assertTrue($semAcao['isError']);
        $this->assertStringContainsString('criar', $semAcao['content'][0]['text']);

        $semCodigo = $this->resultado($this->mcp($token, 'tools/call', ['name' => 'tarefa', 'arguments' => ['acao' => 'editar']]));
        $this->assertTrue($semCodigo['isError']);
        $this->assertStringContainsString('codigo', $semCodigo['content'][0]['text']);
    }

    public function testRepeticaoSeguraPelaChave(): void
    {
        $token = $this->token($this->criarConta());
        $argumentos = ['acao' => 'criar', 'dados' => ['nome' => 'Saúde'], 'chave_repeticao' => 'mcp-area-1'];
        $this->ferramenta($token, 'areas', $argumentos);
        $this->ferramenta($token, 'areas', $argumentos);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM area')->fetchColumn());
    }

    public function testRecursos(): void
    {
        $token = $this->token($this->criarConta());
        $lista = $this->resultado($this->mcp($token, 'resources/list'))['resources'];
        $this->assertSame(['urdi://fila-do-dia', 'urdi://resumo-do-dia', 'urdi://regras'], array_column($lista, 'uri'));

        $regras = $this->resultado($this->mcp($token, 'resources/read', ['uri' => 'urdi://regras']))['contents'][0];
        $this->assertSame('text/markdown', $regras['mimeType']);
        $this->assertStringContainsString('ROE', $regras['text']);
        $this->assertStringNotContainsString('{marca}', $regras['text']);

        $fila = $this->resultado($this->mcp($token, 'resources/read', ['uri' => 'urdi://fila-do-dia']))['contents'][0];
        $this->assertArrayHasKey('dados', json_decode($fila['text'], true));

        $this->assertSame(-32002, $this->ok($this->mcp($token, 'resources/read', ['uri' => 'urdi://nada']))['error']['code']);
    }
}
