<?php

declare(strict_types=1);

namespace Tests\Integracao\Esteira;

use Tests\CasoDeTesteBanco;

/**
 * Critérios 13 e 14: as duas portas com as mesmas operações; Idempotency-Key; limites de uso;
 * identificador da auditoria em toda gravação; erros com código neutro e mensagem traduzida;
 * a origem do registro definida pelo servidor (tela pela sessão, api pelo token).
 */
final class ApiTest extends CasoDeTesteBanco
{
    public function testAsDuasPortasGravamAOrigemCerta(): void
    {
        $id = $this->criarConta();
        $sessao = $this->abrirSessao($id);
        $pelaTela = $this->ok($this->appJson('POST', '/areas', $sessao, ['nome' => 'Pela tela']), 201);
        $pelaApi = $this->ok($this->apiJson('POST', '/areas', $this->token($id), ['nome' => 'Pela API']), 201);
        $this->assertSame(['tela', 'api'], array_column($this->pdo->query('SELECT origem_registro FROM area ORDER BY id')->fetchAll(), 'origem_registro'));
        $this->assertSame(['tela', 'api'], array_column($this->pdo->query("SELECT origem_registro FROM auditoria WHERE acao = 'criar' ORDER BY id")->fetchAll(), 'origem_registro'));
        $this->assertIsInt($pelaTela['auditoria_id']);
        $this->assertIsInt($pelaApi['auditoria_id']);

        // O cliente não escolhe a origem.
        $this->assertSame('campo_desconhecido', $this->erro($this->apiJson('POST', '/areas', $this->token($id), ['nome' => 'X', 'origem_registro' => 'tela']), 422));
        // As mesmas operações nas duas portas.
        $this->assertSame(['Pela tela', 'Pela API'], array_column($this->ok($this->appJson('GET', '/areas', $sessao))['dados'], 'nome'));
    }

    public function testPortaDasTelasExigeCsrfEPortaDaApiRecusaCookie(): void
    {
        $id = $this->criarConta();
        $sessao = $this->abrirSessao($id);
        $this->assertSame('csrf_invalido', $this->erro($this->appJson('POST', '/areas', $sessao, ['nome' => 'X'], [], false), 403));
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM area')->fetchColumn());

        // Na porta das telas, um token Bearer não substitui a sessão.
        $semSessao = $this->pedido('GET', '/app/v1/areas', ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $this->token($id)], null, false);
        $this->assertSame('nao_autenticado', $this->erro($this->enviar($semSessao), 401));
        // Na porta da API, o cookie de sessão não vale.
        $soCookie = $this->pedido('GET', '/api/v1/areas', ['Accept' => 'application/json'], null, false)->withCookieParams(['urdi_sessao' => $sessao['token']]);
        $this->assertSame('nao_autenticado', $this->erro($this->enviar($soCookie), 401));
    }

    public function testTokenSoVerLeMasNaoGrava(): void
    {
        $id = $this->criarConta();
        $this->ok($this->apiJson('POST', '/areas', $this->token($id), ['nome' => 'Trabalho']), 201);
        $leitor = $this->token($id, 'so_ver');
        $this->assertCount(1, $this->ok($this->apiJson('GET', '/areas', $leitor))['dados']);
        foreach ([['POST', '/areas'], ['PATCH', '/areas/AR1'], ['POST', '/desfazer'], ['PATCH', '/preferencias']] as [$metodo, $caminho]) {
            $this->assertSame('token_so_ver', $this->erro($this->apiJson($metodo, $caminho, $leitor, ['nome' => 'X']), 403), "{$metodo} {$caminho}");
        }
    }

    public function testRepeticaoSeguraComIdempotencyKey(): void
    {
        $token = $this->token($this->criarConta());
        $chave = ['Idempotency-Key' => 'pedido-0001'];
        $primeira = $this->apiJson('POST', '/areas', $token, ['nome' => 'Trabalho'], $chave);
        $segunda = $this->apiJson('POST', '/areas', $token, ['nome' => 'Trabalho'], $chave);
        $this->assertSame(201, $segunda->getStatusCode());
        $this->assertSame((string) $primeira->getBody(), (string) $segunda->getBody());
        $this->assertSame('true', $segunda->getHeaderLine('Idempotency-Replayed'));
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM area')->fetchColumn(), 'Nada criado duas vezes');

        $this->assertSame('chave_de_repeticao_usada', $this->erro($this->apiJson('POST', '/areas', $token, ['nome' => 'Outra'], $chave), 422));
        $this->assertSame('chave_de_repeticao_usada', $this->erro($this->apiJson('POST', '/tags', $token, ['nome' => 'Trabalho'], $chave), 422));
        $this->assertSame('chave_de_repeticao_invalida', $this->erro($this->apiJson('POST', '/areas', $token, ['nome' => 'X'], ['Idempotency-Key' => str_repeat('a', 101)]), 422));

        // A chave é de cada conta; e vale por 24 horas.
        $daBia = $this->token($this->criarConta('bia@exemplo.test', 'Bia'));
        $this->ok($this->apiJson('POST', '/areas', $daBia, ['nome' => 'Trabalho'], $chave), 201);
        $this->relogio->avancar('+25 hours');
        $this->ok($this->apiJson('POST', '/areas', $token, ['nome' => 'Outra'], $chave), 201);
        $this->assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM area')->fetchColumn());
    }

    public function testRepeticaoSeguraTambemPelaTela(): void
    {
        $sessao = $this->abrirSessao($this->criarConta());
        $chave = ['Idempotency-Key' => 'tela-1'];
        $this->ok($this->appJson('POST', '/areas', $sessao, ['nome' => 'Trabalho'], $chave), 201);
        $this->ok($this->appJson('POST', '/areas', $sessao, ['nome' => 'Trabalho'], $chave), 201);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM area')->fetchColumn());
    }

    public function testLimiteDeUsoPorTokenEPorMinuto(): void
    {
        $id = $this->criarConta();
        $token = $this->token($id);
        $app = fn () => $this->app(['api' => ['limite_por_minuto' => 3]]);
        $pedido = fn (string $t) => $this->pedido('GET', '/api/v1/areas', ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $t], null, false);

        for ($i = 1; $i <= 3; $i++) {
            $resposta = $app()->handle($pedido($token));
            $this->assertSame(200, $resposta->getStatusCode());
            $this->assertSame((string) (3 - $i), $resposta->getHeaderLine('X-RateLimit-Remaining'));
        }
        $barrado = $app()->handle($pedido($token));
        $this->assertSame('limite_de_uso', $this->erro($barrado, 429));
        $this->assertSame('60', $barrado->getHeaderLine('Retry-After'));
        $this->assertSame('Muitos pedidos em pouco tempo. Espere 60 segundos e continue.', $this->json($barrado)['erro']['mensagem']);

        // Outro token da mesma conta tem a sua conta própria; e no minuto seguinte volta.
        $this->assertSame(200, $app()->handle($pedido($this->token($id)))->getStatusCode());
        $this->relogio->avancar('+1 minute');
        $this->assertSame(200, $app()->handle($pedido($token))->getStatusCode());
    }

    public function testTodaGravacaoDevolveAuditoriaEAsRespostasTrazemOsDoisCodigos(): void
    {
        $token = $this->token($this->criarConta());
        $gravacoes = [
            ['POST', '/areas', ['nome' => 'Trabalho'], 201],
            ['PATCH', '/areas/AR1', ['peso' => 2], 200],
            ['POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Site'], 201],
            ['PATCH', '/itens/AR1-PRJ1', ['complexidade' => 3], 200],
            ['POST', '/itens/AR1-PRJ1/andamento', ['texto' => 'Começou'], 201],
            ['POST', '/tags', ['nome' => 'web'], 201],
            ['PUT', '/itens/AR1-PRJ1/tags', ['tags' => ['web']], 200],
            ['POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Mapa'], 201],
            ['PATCH', '/tarefas/AR1-PRJ1-T1', ['energia' => 'alta'], 200],
            ['POST', '/tarefas/AR1-PRJ1-T1/status', ['status' => 'em_andamento'], 200],
            ['POST', '/tarefas/AR1-PRJ1-T1/passos', ['texto' => 'Rascunho'], 201],
            ['PATCH', '/preferencias', ['notacao_codigo' => 'fragmentado'], 200],
        ];
        $ids = [];
        foreach ($gravacoes as [$metodo, $caminho, $corpo, $status]) {
            $resposta = $this->ok($this->apiJson($metodo, $caminho, $token, $corpo), $status);
            $this->assertIsInt($resposta['auditoria_id'], "{$metodo} {$caminho}");
            $ids[] = $resposta['auditoria_id'];
        }
        $this->assertSame(count($ids), count(array_unique($ids)));

        $item = $this->ok($this->apiJson('GET', '/itens/AR1-PRJ1', $token))['dados'];
        $this->assertSame([2, 'AR1-PRJ1'], [$item['codigo'], $item['codigo_fragmentado']]);
        $this->assertSame([1, 'AR1'], [$item['area']['codigo'], $item['area']['codigo_fragmentado']]);
        $this->assertSame([3, 'AR1-PRJ1-T1'], [$item['tarefas'][0]['codigo'], $item['tarefas'][0]['codigo_fragmentado']]);
        $this->assertSame([2, 'AR1-PRJ1'], [$item['tarefas'][0]['item']['codigo'], $item['tarefas'][0]['item']['codigo_fragmentado']]);
        $this->assertSame('fragmentado', $this->ok($this->apiJson('GET', '/preferencias', $token))['dados']['notacao_codigo']);
    }

    public function testErrosComCodigoNeutroEMensagemNaLinguaDaPessoa(): void
    {
        $token = $this->token($this->criarConta());
        $resposta = $this->apiJson('POST', '/tarefas', $token, ['texto' => 'Sem dono']);
        $this->assertSame('tarefa_sem_item_dono', $this->erro($resposta, 422));
        $this->assertSame('Toda tarefa precisa de um item dono: uma AC ou um projeto.', $this->json($resposta)['erro']['mensagem']);
        $this->assertSame('pt-BR', $resposta->getHeaderLine('Content-Language'));
        $campo = $this->json($this->apiJson('POST', '/areas', $token, ['nome' => 'X', 'peso' => 9]))['erro'];
        $this->assertSame(['campo' => 'peso', 'minimo' => 1, 'maximo' => 3], $campo['detalhes']);
        $this->assertSame('Use um número de 1 a 3.', $campo['mensagem']);
        $this->assertSame('requisicao_invalida', $this->erro($this->apiJson('POST', '/areas', $token, ['uma', 'lista']), 400));
    }

    public function testBuscaPorNomeEPorCodigoInteiro(): void
    {
        $token = $this->token($this->criarConta());
        $this->ok($this->apiJson('POST', '/areas', $token, ['nome' => 'Trabalho']), 201);
        for ($i = 1; $i <= 10; $i++) {
            $this->ok($this->apiJson('POST', '/itens', $token, ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => "Relatório {$i}"]), 201);
        }
        $this->ok($this->apiJson('POST', '/tarefas', $token, ['item' => 'AR1-PRJ10', 'texto' => 'Revisar o relatório final']), 201);

        $porCodigo = $this->ok($this->apiJson('GET', '/buscar?q=AR1-PRJ1', $token));
        $this->assertSame('Relatório 1', $porCodigo['por_codigo']['nome']);
        $this->assertSame([], $porCodigo['dados']);
        $porNome = $this->ok($this->apiJson('GET', '/buscar?q=relat%C3%B3rio%20final', $token));
        $this->assertSame([['tarefa', 'AR1-PRJ10-T1']], array_map(static fn ($r) => [$r['tipo'], $r['codigo_fragmentado']], $porNome['dados']));
        $this->assertCount(5, $this->ok($this->apiJson('GET', '/buscar?q=Relat&limite=5', $token))['dados']);
        $this->assertSame('texto_obrigatorio', $this->erro($this->apiJson('GET', '/buscar?q=', $token), 422));
    }

    public function testConvitesSoPelaTelaESoParaAdministrador(): void
    {
        $admin = $this->abrirSessao($this->criarConta('gui@exemplo.test', 'Gui', 'administrador'));
        $comum = $this->abrirSessao($this->criarConta('bia@exemplo.test', 'Bia'), false, self::NAVEGADOR_B);
        $convite = $this->ok($this->appJson('POST', '/admin/convites', $admin, ['email' => 'eva@exemplo.test', 'dias' => 3]), 201);
        $this->assertStringContainsString('/convite/', $convite['dados']['link']);
        $this->assertIsInt($convite['auditoria_id']);
        $this->assertSame(['aberto'], array_column($this->ok($this->appJson('GET', '/admin/convites', $admin))['dados'], 'situacao'));

        $this->assertSame('sem_permissao', $this->erro($this->appJson('GET', '/admin/convites', $comum), 403));
        $tokenAdmin = $this->token((int) $this->linha("SELECT id FROM conta WHERE papel = 'administrador'")['id']);
        $this->assertSame('nao_encontrado', $this->erro($this->apiJson('POST', '/admin/convites', $tokenAdmin, []), 404), 'Convites nunca por token');
    }
}
