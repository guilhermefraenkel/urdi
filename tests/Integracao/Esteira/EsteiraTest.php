<?php

declare(strict_types=1);

namespace Tests\Integracao\Esteira;

use Tests\CasoDeTesteBanco;

/**
 * Critério 8: agrupador sem tarefas, nota e prioridade; padrão 1 aplicado e informado; ativar
 * grava a referência; encerrar ou descartar com tarefas abertas exige a decisão; toda mudança
 * na tarefa (inclusive passos) grava atualizada_em e movimenta o item; tags não movimentam.
 */
final class EsteiraTest extends CasoDeTesteBanco
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->token($this->criarConta());
        $this->ok($this->apiJson('POST', '/areas', $this->token, ['nome' => 'Trabalho']), 201);
    }

    /** @return array<string, mixed> */
    private function chamar(string $metodo, string $caminho, array $corpo = [], int $status = 200): array
    {
        return $this->ok($this->apiJson($metodo, $caminho, $this->token, $metodo === 'GET' ? null : $corpo), $status);
    }

    private function movimento(string $codigo): string
    {
        return (string) $this->chamar('GET', '/itens/' . $codigo)['dados']['ultima_movimentacao'];
    }

    public function testAreaNasceComPeso1EAvisa(): void
    {
        $resposta = $this->chamar('POST', '/areas', ['nome' => 'Estudo'], 201);
        $this->assertSame(1, $resposta['dados']['peso']);
        $this->assertSame('padrao_aplicado', $resposta['avisos'][0]['codigo']);
        $this->assertSame('Ficaram com o padrão 1: peso. Você pode ajustar quando quiser.', $resposta['avisos'][0]['mensagem']);
        $this->assertSame(3, $this->chamar('POST', '/areas', ['nome' => 'Saúde', 'peso' => 3], 201)['dados']['peso']);
        $this->assertSame('valor_fora_da_faixa', $this->erro($this->apiJson('POST', '/areas', $this->token, ['nome' => 'X', 'peso' => 4]), 422));
        $nomes = array_column($this->chamar('GET', '/areas/sugeridas')['dados'], 'nome');
        $this->assertSame(['Trabalho', 'Estudo', 'Casa e finanças', 'Saúde e bem-estar', 'Relações', 'Criatividade e lazer'], $nomes);
    }

    public function testPadrao1AplicadoEInformado(): void
    {
        $ac = $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Leitura', 'prioridade' => 4], 201);
        $this->assertSame([4, 1, 1], [$ac['dados']['prioridade'], $ac['dados']['complexidade'], $ac['dados']['peso_ac']]);
        $this->assertSame(['complexidade', 'peso_ac'], $ac['avisos'][0]['campos']);
        $this->assertSame('Ficaram com o padrão 1: complexidade, peso da AC. Você pode ajustar quando quiser.', $ac['avisos'][0]['mensagem']);
        $this->assertSame('2026-12-14', $ac['dados']['data_criacao']);
        $this->assertSame('2026-12-14', $ac['dados']['data_referencia']);

        $prj = $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Site', 'prioridade' => 5, 'complexidade' => 2], 201);
        $this->assertSame([], $prj['avisos']);
        $this->assertNull($prj['dados']['peso_ac']);
        $this->assertSame('peso_ac_so_em_ac', $this->erro($this->apiJson('POST', '/itens', $this->token, ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'X', 'peso_ac' => 2]), 422));
    }

    public function testAgrupadorSoReuneProjetos(): void
    {
        $grupo = $this->chamar('POST', '/itens', ['tipo' => 'agrupador', 'area' => 'AR1', 'nome' => 'Mudança'], 201);
        $this->assertSame([null, null, null, null], [$grupo['dados']['prioridade'], $grupo['dados']['complexidade'], $grupo['dados']['peso_ac'], $grupo['dados']['nota']]);
        $this->assertSame([], $grupo['avisos']);
        $this->assertSame('agrupador_sem_prioridade', $this->erro($this->apiJson('POST', '/itens', $this->token, ['tipo' => 'agrupador', 'area' => 'AR1', 'nome' => 'X', 'prioridade' => 3]), 422));
        $this->assertSame('agrupador_nao_tem_tarefas', $this->erro($this->apiJson('POST', '/tarefas', $this->token, ['item' => 'AR1-PRJ1', 'texto' => 'Caixas']), 422));
        $this->assertSame('agrupador_sem_registro', $this->erro($this->apiJson('POST', '/itens/AR1-PRJ1/vi-hoje', $this->token), 422));
        $this->assertSame('tarefa_sem_item_dono', $this->erro($this->apiJson('POST', '/tarefas', $this->token, ['texto' => 'Sem dono']), 422));
    }

    public function testAgrupadorEAcVinculadaDeQualquerAreaETipoNaoMuda(): void
    {
        $this->chamar('POST', '/areas', ['nome' => 'Casa'], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'agrupador', 'area' => 'AR2', 'nome' => 'Grande plano'], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR2', 'nome' => 'Cuidar da casa', 'peso_ac' => 3], 201);
        $prj = $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Escritório em casa', 'agrupador' => 'AR2-PRJ1', 'ac_vinculada' => 'AR2-AC1'], 201);
        $this->assertSame('AR2-PRJ1', $prj['dados']['agrupador']['codigo_fragmentado']);
        $this->assertSame('AR2-AC1', $prj['dados']['ac_vinculada']['codigo_fragmentado']);

        $this->assertSame('ac_vinculada_tipo_errado', $this->erro($this->apiJson('PATCH', '/itens/AR1-PRJ1', $this->token, ['ac_vinculada' => 'AR2-PRJ1']), 422));
        $this->assertSame('agrupador_tipo_errado', $this->erro($this->apiJson('PATCH', '/itens/AR1-PRJ1', $this->token, ['agrupador' => 'AR2-AC1']), 422));
        $this->assertSame('agrupador_so_em_projeto', $this->erro($this->apiJson('PATCH', '/itens/AR2-AC1', $this->token, ['agrupador' => 'AR2-PRJ1']), 422));
        $this->assertSame('tipo_nao_muda', $this->erro($this->apiJson('PATCH', '/itens/AR1-PRJ1', $this->token, ['tipo' => 'ac']), 422));

        $sem = $this->chamar('PATCH', '/itens/AR1-PRJ1', ['ac_vinculada' => null]);
        $this->assertNull($sem['dados']['ac_vinculada']);
        $fora = $this->chamar('POST', '/itens/AR1-PRJ1/mover', ['agrupador' => null]);
        $this->assertNull($fora['dados']['agrupador']);
        $this->assertSame('AR1-PRJ1', $fora['dados']['codigo_fragmentado'], 'Trocar de agrupador não muda o código');

        // O agrupador mostra os seus projetos.
        $this->chamar('POST', '/itens/AR1-PRJ1/mover', ['agrupador' => 'AR2-PRJ1']);
        $this->assertSame(['AR1-PRJ1'], array_column($this->chamar('GET', '/itens/AR2-PRJ1')['dados']['projetos'], 'codigo_fragmentado'));
    }

    public function testAtivarGravaAReferenciaECompletaOPadrao(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Ideia antiga', 'status' => 'ideia'], 201);
        $this->pdo->exec("UPDATE item SET data_referencia = '2026-01-10', prioridade = NULL");
        $this->relogio->avancar('+3 days');
        $ativo = $this->chamar('POST', '/itens/AR1-PRJ1/status', ['status' => 'ativo']);
        $this->assertSame('ativo', $ativo['dados']['status']);
        $this->assertSame('2026-12-17', $ativo['dados']['data_referencia']);
        $this->assertSame(1, $ativo['dados']['prioridade']);
        $this->assertSame(['prioridade'], $ativo['avisos'][0]['campos']);

        $pausado = $this->chamar('POST', '/itens/AR1-PRJ1/status', ['status' => 'pausado']);
        $this->assertSame('2026-12-17', $pausado['dados']['data_referencia'], 'Pausar muda só o status');
        $this->assertSame('nada_mudou', $this->chamar('POST', '/itens/AR1-PRJ1/status', ['status' => 'pausado'])['avisos'][0]['codigo']);
    }

    public function testEncerrarComTarefasAbertasExigeADecisao(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Mudança'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Caixas'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Transportadora', 'status' => 'em_andamento'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Já feita', 'status' => 'feita'], 201);
        $auditorias = (int) $this->pdo->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();

        $resposta = $this->apiJson('POST', '/itens/AR1-PRJ1/status', $this->token, ['status' => 'encerrado']);
        $this->assertSame('decisao_tarefas_abertas', $this->erro($resposta, 409));
        $erro = $this->json($resposta)['erro'];
        $this->assertSame('Este item tem 2 tarefas abertas. Diga o que fazer com elas: cancelar ou manter.', $erro['mensagem']);
        $this->assertSame(['AR1-PRJ1-T1', 'AR1-PRJ1-T2'], array_column($erro['detalhes']['tarefas'], 'codigo_fragmentado'));
        $this->assertSame('ativo', $this->linha('SELECT status FROM item')['status'], 'Sem a decisão, nada é gravado');
        $this->assertSame($auditorias, (int) $this->pdo->query('SELECT COUNT(*) FROM auditoria')->fetchColumn());

        $cancelado = $this->chamar('POST', '/itens/AR1-PRJ1/status', ['status' => 'descartado', 'decisao_tarefas' => 'cancelar']);
        $this->assertSame(2, $cancelado['tarefas_canceladas']);
        $this->assertSame(['cancelada', 'cancelada', 'feita'], array_column($this->pdo->query('SELECT status FROM tarefa ORDER BY numero')->fetchAll(), 'status'));
    }

    public function testEncerrarMantendoAsTarefas(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Leitura'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-AC1', 'texto' => 'Livro'], 201);
        $resposta = $this->chamar('POST', '/itens/AR1-AC1/status', ['status' => 'encerrado', 'decisao_tarefas' => 'manter']);
        $this->assertSame(0, $resposta['tarefas_canceladas']);
        $this->assertSame('a_fazer', $this->linha('SELECT status FROM tarefa')['status']);
        $this->assertSame('opcao_desconhecida', $this->erro($this->apiJson('POST', '/itens/AR1-AC1/status', $this->token, ['status' => 'descartado', 'decisao_tarefas' => 'talvez']), 422));
    }

    public function testMudancasNaTarefaENosPassosMovimentamOItem(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Site'], 201);
        $criacao = $this->movimento('AR1-PRJ1');

        $this->relogio->avancar('+1 hour');
        $tarefa = $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Mapa do site'], 201)['dados'];
        $this->assertNull($tarefa['energia'], 'A tarefa nasce sem energia');
        $this->assertSame('2026-12-14T10:00:00-03:00', $this->movimento('AR1-PRJ1'));
        $this->assertNotSame($criacao, $this->movimento('AR1-PRJ1'));

        $passos = [];
        foreach (['Rascunho', 'Revisão', 'Publicar'] as $texto) {
            $this->relogio->avancar('+1 minute');
            $passos[] = $this->chamar('POST', '/tarefas/AR1-PRJ1-T1/passos', ['texto' => $texto], 201)['dados']['id'];
        }
        $this->relogio->avancar('+1 hour');
        $marcado = $this->chamar('POST', "/tarefas/AR1-PRJ1-T1/passos/{$passos[0]}/marcar", ['feito' => true]);
        $this->assertSame(['feitos' => 1, 'total' => 3], $marcado['tarefa']['passos']);
        $this->assertSame('2026-12-14T11:03:00-03:00', $marcado['tarefa']['atualizada_em']);
        $this->assertSame('2026-12-14T11:03:00-03:00', $this->movimento('AR1-PRJ1'));

        $this->relogio->avancar('+1 hour');
        $ordem = $this->chamar('PUT', '/tarefas/AR1-PRJ1-T1/passos/ordem', ['passos' => [$passos[2], $passos[0], $passos[1]]]);
        $this->assertSame(['Publicar', 'Rascunho', 'Revisão'], array_column($ordem['dados'], 'texto'));
        $this->assertSame('2026-12-14T12:03:00-03:00', $this->movimento('AR1-PRJ1'));
        $this->assertSame('ordem_dos_passos_incompleta', $this->erro($this->apiJson('PUT', '/tarefas/AR1-PRJ1-T1/passos/ordem', $this->token, ['passos' => [$passos[0]]]), 422));

        $this->relogio->avancar('+1 hour');
        $arquivado = $this->chamar('POST', "/tarefas/AR1-PRJ1-T1/passos/{$passos[1]}/arquivar");
        $this->assertSame(['feitos' => 1, 'total' => 2], $arquivado['tarefa']['passos'], 'Arquivados não contam');
        $this->assertSame('2026-12-14T13:03:00-03:00', $this->movimento('AR1-PRJ1'));

        $this->relogio->avancar('+1 hour');
        $feita = $this->chamar('POST', '/tarefas/AR1-PRJ1-T1/status', ['status' => 'feita']);
        $this->assertSame('2026-12-14T14:03:00-03:00', $feita['dados']['concluida_em']);
        $this->relogio->avancar('+1 hour');
        $this->chamar('PATCH', '/tarefas/AR1-PRJ1-T1', ['energia' => 'baixa', 'prazo' => '2026-12-20']);
        $this->assertSame('2026-12-14T15:03:00-03:00', $this->movimento('AR1-PRJ1'));
        $this->assertSame('data_nao_reconhecida', $this->erro($this->apiJson('PATCH', '/tarefas/AR1-PRJ1-T1', $this->token, ['prazo' => '20/12/2026']), 422));
    }

    public function testTagsEEdicaoDoItemNaoMovimentam(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Leitura'], 201);
        $antes = $this->movimento('AR1-AC1');
        $this->chamar('POST', '/tags', ['nome' => 'leve', 'cor' => '#88AA00'], 201);
        $this->chamar('POST', '/tags', ['nome' => 'casa'], 201);
        $this->relogio->avancar('+2 days');

        $marcado = $this->chamar('PUT', '/itens/AR1-AC1/tags', ['tags' => ['leve', 'casa']]);
        $this->assertSame(['casa', 'leve'], array_column($marcado['dados']['tags'], 'nome'));
        $this->assertSame('#88aa00', $marcado['dados']['tags'][1]['cor']);
        $this->chamar('PUT', '/itens/AR1-AC1/tags', ['tags' => ['casa']]);
        $this->chamar('PATCH', '/itens/AR1-AC1', ['nome' => 'Leitura diária', 'prioridade' => 3]);
        $this->assertSame($antes, $this->movimento('AR1-AC1'));

        $this->assertSame('nome_de_tag_com_virgula', $this->erro($this->apiJson('POST', '/tags', $this->token, ['nome' => 'a, b']), 422));
        $this->assertSame('tag_ja_existe', $this->erro($this->apiJson('POST', '/tags', $this->token, ['nome' => 'CASA']), 409));
        $this->assertSame('tag_nao_encontrada', $this->erro($this->apiJson('PUT', '/itens/AR1-AC1/tags', $this->token, ['tags' => ['nenhuma']]), 404));

        $id = $this->chamar('GET', '/tags')['dados'][0]['id'];
        $this->chamar('POST', "/tags/{$id}/arquivar");
        $this->assertSame(['leve'], array_column($this->chamar('GET', '/tags')['dados'], 'nome'));
        $this->assertSame('tag_arquivada', $this->erro($this->apiJson('PUT', '/itens/AR1-AC1/tags', $this->token, ['tags' => ['casa']]), 422));
        $this->assertSame(['Leitura diária'], array_column($this->chamar('GET', '/itens?tag=casa')['dados'], 'nome'));
    }

    public function testRegistroDeAndamentoMovimentaEApareceNoItem(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Livro'], 201);
        $this->relogio->avancar('+1 day');
        $registro = $this->chamar('POST', '/itens/AR1-PRJ1/andamento', ['texto' => "Capítulo 1 pronto.\nFalta revisar."], 201);
        $this->assertSame('2026-12-15', $registro['dados']['data']);
        $this->assertSame('2026-12-15T09:00:00-03:00', $registro['item']['ultima_movimentacao']);
        $item = $this->chamar('GET', '/itens/AR1-PRJ1')['dados'];
        $this->assertSame("Capítulo 1 pronto.\nFalta revisar.", $item['registro'][0]['texto']);
        $this->assertSame('texto_obrigatorio', $this->erro($this->apiJson('POST', '/itens/AR1-PRJ1/andamento', $this->token, ['texto' => '  ']), 422));
    }

    public function testListarComFiltrosOrdemEPaginacao(): void
    {
        $this->chamar('POST', '/areas', ['nome' => 'Casa'], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Beta'], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Alfa'], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR2', 'nome' => 'Gama', 'status' => 'pausado'], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'agrupador', 'area' => 'AR2', 'nome' => 'Delta'], 201);

        $pagina = $this->chamar('GET', '/itens?por_pagina=2&pagina=2');
        $this->assertSame(['pagina' => 2, 'por_pagina' => 2, 'total' => 4], $pagina['paginacao']);
        $this->assertSame(['AR2-PRJ1', 'AR2-PRJ2'], array_column($pagina['dados'], 'codigo_fragmentado'));
        $this->assertSame(['Alfa', 'Beta', 'Delta', 'Gama'], array_column($this->chamar('GET', '/itens?ordem=nome')['dados'], 'nome'));
        $this->assertSame(['Gama'], array_column($this->chamar('GET', '/itens?status=pausado')['dados'], 'nome'));
        $this->assertSame(['Alfa'], array_column($this->chamar('GET', '/itens?tipo=projeto&area=AR1')['dados'], 'nome'));
        $this->assertSame(['Delta'], array_column($this->chamar('GET', '/itens?busca=elt')['dados'], 'nome'));
        // Para escolher o agrupador: os da mesma área primeiro, depois os outros mundos.
        $this->assertSame(['Delta', 'Alfa', 'Beta'], array_column($this->chamar('GET', '/itens?status=ativo&area_primeiro=AR2&ordem=criacao')['dados'], 'nome'));
        $this->assertSame('valor_fora_da_faixa', $this->erro($this->apiJson('GET', '/itens?por_pagina=500', $this->token), 422));
        $this->assertSame('opcao_desconhecida', $this->erro($this->apiJson('GET', '/itens?ordem=aleatoria', $this->token), 422));
    }
}
