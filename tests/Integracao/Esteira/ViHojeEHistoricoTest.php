<?php

declare(strict_types=1);

namespace Tests\Integracao\Esteira;

use Tests\CasoDeTesteBanco;

/**
 * Critério 9: "vi hoje" um por item por dia; na tarefa, grava no item dono; não existe em
 * rotinas; pode ser desfeito, e o desfazer não apaga nada. E o Muninn (histórico do item).
 */
final class ViHojeEHistoricoTest extends CasoDeTesteBanco
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->token($this->criarConta());
        $this->ok($this->apiJson('POST', '/areas', $this->token, ['nome' => 'Trabalho']), 201);
        $this->ok($this->apiJson('POST', '/itens', $this->token, ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Leitura']), 201);
        $this->pdo->exec("UPDATE item SET data_referencia = '2026-11-01', ultima_movimentacao = '2026-11-01 03:00:00'");
    }

    public function testUmPorItemPorDia(): void
    {
        $primeiro = $this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token), 201);
        $this->assertFalse($primeiro['ja_registrado']);
        $this->assertSame('Vi hoje', $primeiro['dados']['texto']);
        $this->assertSame('2026-12-14', $primeiro['dados']['data']);
        $this->assertSame('2026-12-14T09:00:00-03:00', $primeiro['item']['ultima_movimentacao'], 'Movimenta o item');
        $this->assertIsInt($primeiro['auditoria_id']);

        $this->relogio->avancar('+5 hours');
        $segundo = $this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token));
        $this->assertTrue($segundo['ja_registrado'], 'O segundo toque não é erro');
        $this->assertNull($segundo['auditoria_id']);
        $this->assertSame('Você já registrou hoje. Está anotado.', $segundo['avisos'][0]['mensagem']);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM registro_andamento')->fetchColumn());

        // No dia seguinte (no fuso da pessoa), vale de novo.
        $this->relogio->avancar('+8 hours'); // 2026-12-15 01:00 UTC = 14/12 22:00 em São Paulo
        $this->assertTrue($this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token))['ja_registrado']);
        $this->relogio->avancar('+3 hours');
        $this->assertFalse($this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token), 201)['ja_registrado']);
    }

    public function testNaTarefaGravaNoItemDonoENaoExisteEmRotina(): void
    {
        $this->ok($this->apiJson('POST', '/tarefas', $this->token, ['item' => 'AR1-AC1', 'texto' => 'Capítulo 3']), 201);
        $resposta = $this->ok($this->apiJson('POST', '/tarefas/AR1-AC1-T1/vi-hoje', $this->token), 201);
        $this->assertSame('AR1-AC1', $resposta['item']['codigo_fragmentado']);
        $this->assertSame(1, (int) $this->linha("SELECT COUNT(*) AS n FROM registro_andamento r JOIN item i ON i.id = r.item_id WHERE i.numero = 1")['n']);
        $this->assertTrue($this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token))['ja_registrado'], 'Tarefa e item contam juntos');

        // Rotina (as rotinas chegam na Fase 4; aqui uma linha basta para provar a regra).
        $this->pdo->exec("INSERT INTO rotina (conta_id, codigo_unico, item_id, numero, nome, frequencia_tipo, prioridade, complexidade,
            cadastro_em, origem_registro, criado_em, atualizado_em, criado_por, alterado_por)
            SELECT conta_id, 99, id, 1, 'Ler o jornal', 'diaria', 1, 1, NOW(), 'tela', NOW(), NOW(), conta_id, conta_id FROM item");
        $this->pdo->exec("INSERT INTO codigo_unico (conta_id, codigo, entidade_tipo, entidade_id) SELECT conta_id, 99, 'rotina', id FROM rotina");
        $this->assertSame('vi_hoje_nao_existe_em_rotina', $this->erro($this->apiJson('POST', '/itens/AR1-AC1-R1/vi-hoje', $this->token), 422));
        $this->assertSame('vi_hoje_nao_existe_em_rotina', $this->erro($this->apiJson('POST', '/tarefas/99/vi-hoje', $this->token), 422));
    }

    public function testDesfazerNaoApagaNada(): void
    {
        $vi = $this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token), 201);
        $desfeito = $this->ok($this->apiJson('POST', '/desfazer', $this->token, ['auditoria_id' => $vi['auditoria_id']]));
        $this->assertSame(['auditoria_id' => $vi['auditoria_id'], 'acao' => 'vi_hoje'], $desfeito['dados']);
        $this->assertIsInt($desfeito['auditoria_id']);

        $linha = $this->linha('SELECT * FROM registro_andamento');
        $this->assertNotNull($linha, 'A linha continua lá');
        $this->assertNotNull($linha['desfeito_em']);
        $original = $this->linha('SELECT * FROM auditoria WHERE id = ?', [$vi['auditoria_id']]);
        $this->assertNotNull($original['desfeita_em']);
        $this->assertSame($vi['auditoria_id'], (int) $this->linha('SELECT desfaz_auditoria_id FROM auditoria WHERE id = ?', [$desfeito['auditoria_id']])['desfaz_auditoria_id']);
        $this->assertSame('2026-11-01T00:00:00-03:00', $this->ok($this->apiJson('GET', '/itens/AR1-AC1', $this->token))['dados']['ultima_movimentacao'], 'A movimentação volta');
        $this->assertSame([], $this->ok($this->apiJson('GET', '/itens/AR1-AC1', $this->token))['dados']['registro']);

        $this->assertSame('ja_desfeita', $this->erro($this->apiJson('POST', '/desfazer', $this->token, ['auditoria_id' => $vi['auditoria_id']]), 409));
        $this->assertSame('desfazer_nao_permitido', $this->erro($this->apiJson('POST', '/desfazer', $this->token, ['auditoria_id' => $desfeito['auditoria_id']]), 422));
        // Depois de desfeito, pode marcar de novo no mesmo dia.
        $this->assertFalse($this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token), 201)['ja_registrado']);
    }

    public function testSoOViHojePodeSerDesfeitoEDeOutraContaNaoExiste(): void
    {
        $edicao = $this->ok($this->apiJson('PATCH', '/itens/AR1-AC1', $this->token, ['nome' => 'Leitura diária']));
        $this->assertSame('desfazer_nao_permitido', $this->erro($this->apiJson('POST', '/desfazer', $this->token, ['auditoria_id' => $edicao['auditoria_id']]), 422));
        $vi = $this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token), 201);
        $daBia = $this->token($this->criarConta('bia@exemplo.test', 'Bia'));
        $this->assertSame('nao_encontrado', $this->erro($this->apiJson('POST', '/desfazer', $daBia, ['auditoria_id' => $vi['auditoria_id']]), 404));
        $this->assertNull($this->linha('SELECT desfeito_em FROM registro_andamento')['desfeito_em']);
    }

    public function testHistoricoDoItemComMudancasECodigosAnteriores(): void
    {
        $this->ok($this->apiJson('POST', '/areas', $this->token, ['nome' => 'Casa']), 201);
        $this->ok($this->apiJson('PATCH', '/itens/AR1-AC1', $this->token, ['prioridade' => 4]));
        $vi = $this->ok($this->apiJson('POST', '/itens/AR1-AC1/vi-hoje', $this->token), 201);
        $this->ok($this->apiJson('POST', '/itens/AR1-AC1/mover', $this->token, ['area' => 'AR2']));

        $historico = $this->ok($this->apiJson('GET', '/historico/AR1-AC1', $this->token));
        $this->assertSame('AR2-AC1', $historico['dados']['entidade']['codigo_fragmentado']);
        $this->assertSame(['mover', 'vi_hoje', 'editar', 'criar'], array_column($historico['dados']['mudancas'], 'acao'));
        $this->assertSame(['AR1-AC1'], array_column($historico['dados']['codigos_anteriores'], 'codigo_fragmentado'));
        $mudanca = $historico['dados']['mudancas'][1];
        $this->assertSame($vi['auditoria_id'], $mudanca['auditoria_id']);
        $this->assertTrue($mudanca['pode_desfazer']);
        $this->assertSame('api', $mudanca['origem_registro']);
        $this->assertSame('Ana', $mudanca['autor']);
        $this->assertSame(['prioridade' => 1], array_intersect_key($historico['dados']['mudancas'][2]['antes'], ['prioridade' => 0]));
        $this->assertSame(4, $historico['paginacao']['total']);
        $this->assertCount(2, $this->ok($this->apiJson('GET', '/itens/2/historico?por_pagina=2', $this->token))['dados']['mudancas']);
    }
}
