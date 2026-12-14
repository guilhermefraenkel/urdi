<?php

declare(strict_types=1);

namespace Tests\Integracao\Esteira;

use Tests\CasoDeTesteBanco;

/**
 * Critério 11: ACs e PRJs separadas; rotinas na fila antes de todas as tarefas; tarefas pela
 * nota do item e, dentro do item, prazo e depois criação; itens não ativos fora; filtros de
 * energia (nível + sem energia), área e tag; fila curta; modo foco com adiar até o fim do dia.
 */
final class FilasTest extends CasoDeTesteBanco
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->token($this->criarConta());
        $this->chamar('POST', '/areas', ['nome' => 'Trabalho', 'peso' => 2], 201);
        $this->chamar('POST', '/areas', ['nome' => 'Casa'], 201);
    }

    /** @param array<string, mixed> $corpo @return array<string, mixed> */
    private function chamar(string $metodo, string $caminho, array $corpo = [], int $status = 200): array
    {
        return $this->ok($this->apiJson($metodo, $caminho, $this->token, $metodo === 'GET' ? null : $corpo), $status);
    }

    /** @return list<string> os códigos fragmentados da fila */
    private function codigos(string $caminho): array
    {
        return array_column($this->chamar('GET', $caminho)['dados'], 'codigo_fragmentado');
    }

    public function testFilasDeAcsEDePrjsSeparadasPelaNota(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR2', 'nome' => 'Casa', 'prioridade' => 5], 201);       // 1 × 1 × 25
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Trabalho', 'prioridade' => 3], 201);   // 2 × 1 × 9
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Pausada', 'status' => 'pausado'], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'agrupador', 'area' => 'AR1', 'nome' => 'Grupo'], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Site', 'agrupador' => 'AR1-PRJ1', 'prioridade' => 2], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR2', 'nome' => 'Reforma', 'prioridade' => 4], 201);

        $acs = $this->chamar('GET', '/fila/acs');
        $this->assertSame(['AR2-AC1', 'AR1-AC1'], array_column($acs['dados'], 'codigo_fragmentado'));
        $this->assertSame([1, 2], array_column($acs['dados'], 'posicao'));
        $this->assertSame([25.0, 18.0], array_column($acs['dados'], 'nota'));
        $prjs = $this->chamar('GET', '/fila/prjs');
        $this->assertSame(['AR2-PRJ1', 'AR1-PRJ2'], array_column($prjs['dados'], 'codigo_fragmentado'), 'Agrupadores nunca entram');
        $this->assertSame('AR1-PRJ1', $prjs['dados'][1]['agrupador']['codigo_fragmentado'], 'Com o projeto-mãe');
        $this->assertSame(['AR1-AC1'], $this->codigos('/fila/acs?area=AR1'));
    }

    public function testRotinasPrimeiroDepoisTarefasPelaNotaPrazoECriacao(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR2', 'nome' => 'Casa', 'prioridade' => 1], 201);        // nota 1
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Site', 'prioridade' => 5], 201);   // nota 50
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Parado', 'prioridade' => 5], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR2-AC1', 'texto' => 'Lâmpada'], 201);
        $this->relogio->avancar('+1 minute');
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Sem prazo, antiga'], 201);
        $this->relogio->avancar('+1 minute');
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Prazo distante', 'prazo' => '2027-03-01'], 201);
        $this->relogio->avancar('+1 minute');
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Sem prazo, nova'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Prazo próximo', 'prazo' => '2026-12-20', 'status' => 'em_andamento'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Já feita', 'status' => 'feita'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-PRJ2', 'texto' => 'Do pausado'], 201);
        $this->chamar('POST', '/itens/AR1-PRJ2/status', ['status' => 'pausado']);
        $this->chamar('POST', '/rotinas', ['ac' => 'AR2-AC1', 'nome' => 'Regar', 'frequencia_tipo' => 'diaria', 'proxima_realizacao' => '2026-12-14', 'passos' => ['Varanda']], 201);
        $this->chamar('POST', '/rotinas', ['ac' => 'AR2-AC1', 'nome' => 'Amanhã', 'frequencia_tipo' => 'diaria'], 201);

        $fila = $this->chamar('GET', '/fila/tarefas?tudo=1');
        $this->assertSame(['rotina', 'tarefa', 'tarefa', 'tarefa', 'tarefa', 'tarefa'], array_column($fila['dados'], 'tipo'));
        $this->assertSame(['Regar', 'Prazo próximo', 'Prazo distante', 'Sem prazo, antiga', 'Sem prazo, nova', 'Lâmpada'],
            array_map(static fn (array $e) => $e['nome'] ?? $e['texto'], $fila['dados']));
        $this->assertSame(['total' => 6, 'mostrando' => 6, 'alem' => 0], $fila['fila']);

        $tarefa = $fila['dados'][1];
        $this->assertSame(['AR1-PRJ1-T4', 'em_andamento', '2026-12-20'], [$tarefa['codigo_fragmentado'], $tarefa['status'], $tarefa['prazo']]);
        $this->assertSame(['AR1-PRJ1', 'Site', 5, 1, 50.0], [$tarefa['item']['codigo_fragmentado'], $tarefa['item']['nome'], $tarefa['item']['prioridade'], $tarefa['item']['complexidade'], $tarefa['item']['nota']]);
        $this->assertSame(['feitos' => 0, 'total' => 0], $tarefa['passos']);
        $this->assertSame([['codigo_fragmentado' => 'AR2-AC1-R1-P1']], array_map(static fn ($p) => ['codigo_fragmentado' => $p['codigo_fragmentado']], $fila['dados'][0]['passos']));

        // O item volta a ser ativo: as tarefas voltam sozinhas.
        $this->chamar('POST', '/itens/AR1-PRJ2/status', ['status' => 'ativo']);
        $this->assertContains('AR1-PRJ2-T1', $this->codigos('/fila/tarefas?tudo=1'));
    }

    public function testFiltrosEFilaCurta(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Trabalho', 'prioridade' => 2], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR2', 'nome' => 'Casa'], 201);
        $this->chamar('POST', '/tags', ['nome' => 'rápido'], 201);
        $this->chamar('PUT', '/itens/AR2-AC1/tags', ['tags' => ['rápido']]);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-AC1', 'texto' => 'Alta', 'energia' => 'alta'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-AC1', 'texto' => 'Baixa', 'energia' => 'baixa'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-AC1', 'texto' => 'Sem energia'], 201);
        for ($i = 1; $i <= 5; $i++) {
            $this->chamar('POST', '/tarefas', ['item' => 'AR2-AC1', 'texto' => "Casa {$i}", 'energia' => 'media'], 201);
        }

        $textos = fn (string $q) => array_column($this->chamar('GET', '/fila/tarefas?tudo=1&' . $q)['dados'], 'texto');
        $this->assertSame(['Baixa', 'Sem energia'], $textos('energia=baixa'), 'O nível e as sem energia');
        $this->assertSame(['Alta', 'Baixa', 'Sem energia'], $textos('area=AR1'));
        $this->assertSame(['Casa 1', 'Casa 2', 'Casa 3', 'Casa 4', 'Casa 5'], $textos('tag=r%C3%A1pido'));
        $this->assertSame(['rápido'], array_column($this->chamar('GET', '/fila/tarefas?tag=r%C3%A1pido')['dados'][0]['item']['tags'], 'nome'));
        $this->assertSame('opcao_desconhecida', $this->erro($this->apiJson('GET', '/fila/tarefas?energia=muita', $this->token), 422));

        $curta = $this->chamar('GET', '/fila/tarefas');
        $this->assertSame(['total' => 8, 'mostrando' => 5, 'alem' => 3], $curta['fila'], 'Padrão: 5');
        $this->chamar('PATCH', '/preferencias', ['fila_curta_qtd' => 3]);
        $this->assertSame(['total' => 8, 'mostrando' => 3, 'alem' => 5], $this->chamar('GET', '/fila/tarefas')['fila']);
    }

    public function testModoFocoEAdiarAteOFimDoDia(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Trabalho', 'prioridade' => 3], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-AC1', 'texto' => 'Primeira'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-AC1', 'texto' => 'Segunda', 'energia' => 'alta'], 201);
        $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Caixa de entrada', 'frequencia_tipo' => 'diaria', 'proxima_realizacao' => '2026-12-14'], 201);
        $movimento = $this->chamar('GET', '/itens/AR1-AC1')['dados']['ultima_movimentacao'];

        $this->assertSame('Caixa de entrada', $this->chamar('GET', '/fila/proximo')['dados']['nome'], 'Rotinas primeiro');
        $adiada = $this->chamar('POST', '/fila/adiar', ['codigo' => 'AR1-AC1-R1']);
        $this->assertSame('2026-12-15T00:00:00-03:00', $adiada['dados']['adiado_ate']);
        $this->assertSame('Primeira', $adiada['proximo']['texto']);
        $this->assertIsInt($adiada['auditoria_id']);
        $this->chamar('POST', '/fila/adiar', ['codigo' => 'AR1-AC1-T1']);
        $this->assertSame('Segunda', $this->chamar('GET', '/fila/proximo')['dados']['texto']);
        $this->assertNull($this->chamar('GET', '/fila/proximo?energia=baixa')['dados'], 'Respeita os filtros');

        // Adiar não muda a nota nem movimenta; a fila completa continua com todos.
        $this->assertSame(18.0, $this->chamar('GET', '/itens/AR1-AC1')['dados']['nota']);
        $this->assertSame($movimento, $this->chamar('GET', '/itens/AR1-AC1')['dados']['ultima_movimentacao']);
        $this->assertCount(3, $this->chamar('GET', '/fila/tarefas')['dados']);

        // No dia seguinte (no fuso da pessoa), voltam.
        $this->relogio->definir('2026-12-15 02:59:00');
        $this->assertSame('Segunda', $this->chamar('GET', '/fila/proximo')['dados']['texto']);
        $this->relogio->definir('2026-12-15 03:00:00');
        $this->assertSame('Caixa de entrada', $this->chamar('GET', '/fila/proximo')['dados']['nome']);
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('POST', '/fila/adiar', $this->token, ['codigo' => 'AR1-AC1']), 404), 'Só tarefas e rotinas');
    }

    public function testFilasSaoDeCadaConta(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Da Ana'], 201);
        $this->chamar('POST', '/tarefas', ['item' => 'AR1-AC1', 'texto' => 'Segredo'], 201);
        $daBia = $this->token($this->criarConta('bia@exemplo.test', 'Bia'));
        foreach (['/fila/acs', '/fila/prjs', '/fila/tarefas'] as $caminho) {
            $this->assertSame([], $this->ok($this->apiJson('GET', $caminho, $daBia))['dados'], $caminho);
        }
        $this->assertNull($this->ok($this->apiJson('GET', '/fila/proximo', $daBia))['dados']);
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('POST', '/fila/adiar', $daBia, ['codigo' => 'AR1-AC1-T1']), 404));
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('GET', '/por-que/AR1-AC1', $daBia), 404));
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('GET', '/rotinas/1', $daBia), 404));
    }
}
