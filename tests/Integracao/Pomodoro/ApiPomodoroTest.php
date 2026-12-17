<?php

declare(strict_types=1);

namespace Tests\Integracao\Pomodoro;

use Tests\CasoDeTesteBanco;

/** O Pomodoro pelas duas portas: um dia inteiro pela API, paginação, avisos, repetição segura e separação entre contas. */
final class ApiPomodoroTest extends CasoDeTesteBanco
{
    private int $conta;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conta = $this->criarConta();
        $this->token = $this->token($this->conta);
    }

    /** @param array<string, mixed> $corpo @return array<string, mixed> */
    private function gravar(string $caminho, array $corpo = [], int $status = 200, string $metodo = 'POST'): array
    {
        $resposta = $this->ok($this->apiJson($metodo, '/pomodoro' . $caminho, $this->token, $corpo), $status);
        $this->assertArrayHasKey('avisos', $resposta, $caminho);
        return $resposta;
    }

    /** @return array<string, mixed> */
    private function ler(string $caminho): array
    {
        return $this->ok($this->apiJson('GET', '/pomodoro' . $caminho, $this->token));
    }

    /** @param array<string, mixed> $corpo */
    private function recusa(string $codigo, int $status, string $caminho, array $corpo = [], string $metodo = 'POST'): void
    {
        $this->assertSame($codigo, $this->erro($this->apiJson($metodo, '/pomodoro' . $caminho, $this->token, $corpo), $status), $caminho);
    }

    private function nova(string $texto, string $lugar, array $mais = []): int
    {
        return $this->gravar('/acoes', ['texto' => $texto, 'lugar' => $lugar] + $mais, 201)['dados']['id'];
    }

    public function testUmDiaInteiroPelaApi(): void
    {
        $this->ok($this->apiJson('POST', '/areas', $this->token, ['nome' => 'Trabalho']), 201);
        $this->ok($this->apiJson('POST', '/itens', $this->token, ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Livro']), 201);
        $this->ok($this->apiJson('POST', '/tarefas', $this->token, ['item' => 'AR1-PRJ1', 'texto' => 'Revisar']), 201);

        $this->assertIsInt($this->gravar('/parametros', ['x_execucao_min' => 30], 200, 'PATCH')['auditoria_id']);
        $this->assertSame(30, $this->ler('/parametros')['dados']['x_execucao_min']);
        $this->gravar('/semana', ['texto' => 'Terminar o livro'], 201);
        $uc = $this->gravar('/dia', ['uc' => 'Capítulo 1', 'atividades' => ['Almoçar com calma']])['dados'][0]['id'];
        $this->assertCount(2, $this->ler('/dia')['dados']['vetores']);
        $this->gravar("/vetores/{$uc}/avaliar", ['avaliacao' => 'parcial']);

        $this->assertIsInt($this->gravar('/bloco/programar')['auditoria_id']);
        $this->assertNull($this->gravar('/bloco/programar')['auditoria_id'], 'Retomar não grava nada');
        $doItem = $this->nova('Escrever', 'bloco', ['item' => 2, 'vetores' => [['tipo' => 'uc', 'id' => $uc]]]);
        $daTarefa = $this->nova('Revisar a página 1', 'bloco', ['item' => 'AR1-PRJ1-T1']);
        $solta = $this->nova('Regar', 'bloco');
        $this->gravar('/bloco/iniciar');
        $this->gravar('/bloco/estender', ['minutos' => 5]);
        $fuga = $this->gravar('/capturar', ['texto' => 'Comprar pão'], 201)['dados'];
        $this->assertSame('fuga', $fuga['origem_inicial']);
        $this->gravar("/acoes/{$doItem}/marcar", ['marca' => 'concluida']);
        $agora = $this->ler('')['dados'];
        $this->assertSame(['2026-12-14', 'em_execucao', null, 'Terminar o livro'], [$agora['hoje'], $agora['bloco']['estado'], $agora['pausa'], $agora['semana']['texto']]);
        $this->gravar('/bloco/encerrar');
        $this->recusa('marcas_pendentes', 409, '/bloco/fechar');
        $bloco = $this->gravar('/bloco/fechar', ['marcas' => [$daTarefa => 'andou', $solta => 'nao_tocada']])['dados'];
        $this->assertSame('fechado', $this->ler("/blocos/{$bloco['id']}")['dados']['estado']);
        $this->assertSame([$bloco['id']], array_column($this->ler('/blocos?data=2026-12-14')['dados'], 'id'));

        $this->gravar('/pausa/iniciar', [], 201);
        $this->gravar('/pausa/estender', ['minutos' => 2]);
        $this->assertSame('curta', $this->ler('')['dados']['pausa']['tipo']);
        $this->gravar('/pausa/encerrar');

        // Skald: só o que andou; o projeto aparece uma vez, embora uma das ações seja da tarefa dele.
        $resumo = $this->ler('/dia/resumo')['dados'];
        $this->assertSame([[$doItem], [$daTarefa], [2]], [
            array_column($resumo['concluidas'], 'id'), array_column($resumo['andaram'], 'id'), array_column($resumo['itens_tocados'], 'codigo'),
        ]);
        $this->assertSame([], $this->ler('/dia/resumo?data=2026-12-13')['dados']['concluidas']);

        $this->gravar('/bloco/programar');
        $this->gravar("/acoes/{$daTarefa}/triar", ['destino' => 'bloco']);
        $this->recusa('triagem_pendente', 409, '/bloco/iniciar');
        $this->assertSame(['api'], array_values(array_unique(array_column(
            $this->pdo->query('SELECT origem_registro FROM acao_movimento')->fetchAll(), 'origem_registro'))));
    }

    public function testRoeBacklogPaginasEnergiaEspurgoEPromocao(): void
    {
        $ids = [];
        foreach (['baixa', 'alta', null, 'baixa'] as $n => $energia) {
            $ids[] = $this->nova("Ideia {$n}", 'roe', ['energia' => $energia]);
        }
        $pagina = $this->ler('/roe?por_pagina=2&pagina=2');
        $this->assertSame([[$ids[2], $ids[3]], 4], [array_column($pagina['dados'], 'id'), $pagina['paginacao']['total']]);
        $baixa = $this->ler('/roe?energia=baixa');
        $this->assertSame([[$ids[0], $ids[2], $ids[3]], 3], [array_column($baixa['dados'], 'id'), $baixa['paginacao']['total']]);

        $this->gravar("/acoes/{$ids[0]}/mover", ['destino' => 'backlog_dia', 'observacao' => 'Dá para hoje']);
        $this->assertSame([$ids[0]], array_column($this->ler('/backlog')['dados'], 'id'));
        $this->assertSame('Dá para hoje', $this->ler("/acoes/{$ids[0]}/historico")['dados'][0]['observacao']);
        $this->assertSame('nada_mudou', $this->gravar("/acoes/{$ids[0]}/mover", ['destino' => 'backlog_dia'])['avisos'][0]['codigo']);
        $this->gravar("/acoes/{$ids[0]}/desfazer");
        $this->gravar("/acoes/{$ids[0]}/energia", ['energia' => null]);
        $this->assertSame('Outro texto', $this->gravar("/acoes/{$ids[0]}", ['texto' => 'Outro texto'], 200, 'PATCH')['dados']['texto']);

        $espurgo = $this->ok($this->apiJson('POST', '/pomodoro/roe/espurgar', $this->token, ['acoes' => [$ids[1], $ids[2]]]));
        $this->assertCount(2, $espurgo['auditoria_ids']);
        $this->ok($this->apiJson('POST', '/areas', $this->token, ['nome' => 'Trabalho']), 201);
        $promovida = $this->gravar("/acoes/{$ids[3]}/promover", ['tipo' => 'projeto', 'area' => 'AR1'], 201);
        $this->assertSame(['promovida', 'AR1-PRJ1'], [$promovida['dados']['lugar'], $promovida['criado']['codigo_fragmentado']]);
        $this->assertSame('padrao_aplicado', $promovida['avisos'][0]['codigo']);
        $this->recusa('promocao_nao_se_desfaz', 422, "/acoes/{$ids[3]}/desfazer");
    }

    public function testDesdobrarDevolveAArvoreEASugestaoVemComoAviso(): void
    {
        $mae = $this->nova('Arrumar a casa', 'roe');
        $filhas = array_column($this->gravar("/acoes/{$mae}/desdobrar", ['filhas' => ['Sala', 'Quarto']], 201)['dados']['arvore'], 'id');
        $this->assertSame([], $this->gravar("/acoes/{$filhas[0]}/mover", ['destino' => 'descartada'])['avisos']);
        $aviso = $this->gravar("/acoes/{$filhas[1]}/mover", ['destino' => 'descartada'])['avisos'][0];
        $this->assertSame(['concluir_mae', $mae], [$aviso['codigo'], $aviso['acao_id']]);
        $this->assertStringContainsString('Arrumar a casa', $aviso['mensagem']);
        $this->assertSame('concluida', $this->gravar("/acoes/{$mae}/concluir-mae")['dados']['lugar']);
        $this->assertCount(2, $this->ler("/acoes/{$mae}")['dados']['arvore']);
    }

    public function testRecorrentesEDesfechoDaSemana(): void
    {
        $a = $this->gravar('/recorrentes', ['texto' => 'E-mails'], 201)['dados']['id'];
        $b = $this->gravar('/recorrentes', ['texto' => 'Agenda'], 201)['dados']['id'];
        $ordem = $this->gravar('/recorrentes/ordem', ['acoes' => [$b, $a]], 200, 'PUT');
        $this->assertSame([$b, $a], array_column($ordem['dados'], 'id'));
        $this->assertIsInt($ordem['auditoria_id']);
        $this->gravar("/recorrentes/{$a}", ['ativa' => false], 200, 'PATCH');
        $this->assertSame([true, false], array_column($this->ler('/recorrentes')['dados'], 'ativa'));

        $this->gravar('/semana', ['texto' => 'Meta'], 201);
        $this->recusa('semana_em_curso', 409, '/semana/avaliar', ['desfecho' => 'concluida']);
        $this->relogio->avancar('+7 days');
        $this->assertSame('Meta', $this->ler('/semana')['dados']['a_avaliar']['texto']);
        $this->assertSame('concluida', $this->gravar('/semana/avaliar', ['desfecho' => 'concluida'])['dados']['desfecho']);
    }

    public function testPedidosQueNaoDaParaEntenderNuncaViramErroInterno(): void
    {
        $id = $this->nova('Uma', 'roe');
        $this->recusa('campo_desconhecido', 422, '/capturar', ['texto' => 'x', 'origem_registro' => 'tela']);
        $this->recusa('campo_desconhecido', 422, '/bloco/programar', ['data' => '2026-12-01']);
        $this->recusa('requisicao_invalida', 422, "/acoes/{$id}/energia");
        $this->recusa('requisicao_invalida', 422, '/acoes', ['texto' => 'x', 'lugar' => 'roe', 'item' => ['a']]);
        $this->recusa('data_nao_reconhecida', 422, '/dia?data=ontem', [], 'GET');
        foreach ([
            '/acoes' => ['texto' => ['x'], 'lugar' => 'roe'],
            "/acoes/{$id}/mover" => ['destino' => ['roe']],
            "/acoes/{$id}/desdobrar" => ['filhas' => 'uma'],
            "/acoes/{$id}/promover" => ['tipo' => 'projeto', 'area' => ['AR1']],
            '/roe/espurgar' => ['acoes' => 'todas'],
            '/recorrentes' => ['texto' => null],
            '/semana' => ['texto' => ['x']],
            '/dia' => ['uc' => 'x', 'atividades' => 'y'],
        ] as $caminho => $corpo) {
            $resposta = $this->apiJson('POST', '/pomodoro' . $caminho, $this->token, $corpo);
            $this->assertContains($resposta->getStatusCode(), [409, 422], $caminho . ': ' . $resposta->getBody());
        }
        $this->gravar('/bloco/programar');
        $this->gravar('/bloco/iniciar');
        foreach (['/bloco/estender' => ['minutos' => 'dez'], '/bloco/encerrar' => ['fim' => ['x']], '/bloco/fechar' => ['marcas' => 'todas']] as $caminho => $corpo) {
            $this->assertContains($this->apiJson('POST', '/pomodoro' . $caminho, $this->token, $corpo)->getStatusCode(), [409, 422], $caminho);
        }
    }

    public function testAsDuasPortasCsrfSoVerRepeticaoESeparacao(): void
    {
        $sessao = $this->abrirSessao($this->conta);
        $id = $this->ok($this->appJson('POST', '/pomodoro/capturar', $sessao, ['texto' => 'Pela tela']), 201)['dados']['id'];
        $this->assertSame('tela', $this->ler("/acoes/{$id}/historico")['dados'][0]['origem_registro']);
        $this->assertSame('csrf_invalido', $this->erro($this->appJson('POST', '/pomodoro/capturar', $sessao, ['texto' => 'x'], [], false), 403));

        $leitor = $this->token($this->conta, 'so_ver');
        $this->ok($this->apiJson('GET', '/pomodoro', $leitor));
        $this->assertSame('token_so_ver', $this->erro($this->apiJson('POST', '/pomodoro/capturar', $leitor, ['texto' => 'x']), 403));

        // A captura repetida por falha de rede não cria duas ações.
        $chave = ['Idempotency-Key' => 'huginn-1'];
        $um = $this->ok($this->apiJson('POST', '/pomodoro/capturar', $this->token, ['texto' => 'Uma vez'], $chave), 201);
        $dois = $this->ok($this->apiJson('POST', '/pomodoro/capturar', $this->token, ['texto' => 'Uma vez'], $chave), 201);
        $this->assertSame($um['dados']['id'], $dois['dados']['id']);
        $this->assertSame(2, $this->ler('/roe')['paginacao']['total']);

        // O desfazer geral (auditoria) também serve às ações.
        $movida = $this->gravar("/acoes/{$id}/mover", ['destino' => 'backlog_dia'])['auditoria_id'];
        $this->ok($this->apiJson('POST', '/desfazer', $this->token, ['auditoria_id' => $movida]));
        $this->assertSame('roe', $this->ler("/acoes/{$id}")['dados']['lugar']);

        $bloco = $this->gravar('/bloco/programar')['dados']['id'];
        $outra = $this->token($this->criarConta('bia@exemplo.test', 'Bia'));
        foreach (["/acoes/{$id}", "/acoes/{$id}/historico", "/blocos/{$bloco}"] as $caminho) {
            $this->assertSame('nao_encontrado', $this->erro($this->apiJson('GET', '/pomodoro' . $caminho, $outra), 404));
        }
        $this->assertSame('nao_encontrado', $this->erro($this->apiJson('PATCH', "/pomodoro/acoes/{$id}", $outra, ['texto' => 'x']), 404));
        $this->assertNull($this->ok($this->apiJson('GET', '/pomodoro', $outra))['dados']['bloco']);
    }
}
