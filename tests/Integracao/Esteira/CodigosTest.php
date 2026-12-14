<?php

declare(strict_types=1);

namespace Tests\Integracao\Esteira;

use App\Services\Esteira\Codigos;
use Tests\CasoDeTesteBanco;

/**
 * Critério 7: sequência única por conta sem buracos; números nunca reaproveitados; mover um
 * item ou uma tarefa gera o código novo e o histórico (inclusive dos filhos); a leitura tolerante
 * aceita com e sem zeros e com #, acha pelo histórico com aviso, e AR6-PRJ1 nunca acha AR6-PRJ10.
 */
final class CodigosTest extends CasoDeTesteBanco
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->token($this->criarConta());
    }

    /** @param array<string, mixed> $corpo @return array<string, mixed> */
    private function criar(string $caminho, array $corpo): array
    {
        return $this->ok($this->apiJson('POST', $caminho, $this->token, $corpo), 201)['dados'];
    }

    public function testCodigoUnicoSemBuracosCompartilhadoEntreTipos(): void
    {
        $area = $this->criar('/areas', ['nome' => 'Trabalho']);
        $ac = $this->criar('/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Rotina do escritório']);
        $prj = $this->criar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Site novo']);
        $tarefa = $this->criar('/tarefas', ['item' => $prj['codigo'], 'texto' => 'Esboçar o mapa']);
        $this->assertSame([1, 2, 3, 4], [$area['codigo'], $ac['codigo'], $prj['codigo'], $tarefa['codigo']]);
        $this->assertSame(['AR1', 'AR1-AC1', 'AR1-PRJ1', 'AR1-PRJ1-T1'], [$area['codigo_fragmentado'], $ac['codigo_fragmentado'], $prj['codigo_fragmentado'], $tarefa['codigo_fragmentado']]);

        // Um pedido recusado não gasta código.
        $this->erro($this->apiJson('POST', '/itens', $this->token, ['tipo' => 'ac', 'area' => 'AR1', 'nome' => '']), 422);
        $this->assertSame(5, $this->criar('/itens', ['tipo' => 'agrupador', 'area' => 'AR1', 'nome' => 'Grandes obras'])['codigo']);
    }

    public function testNumeracaoSeparadaDeAcsEPrjsEAgrupadorUsaADosPrjs(): void
    {
        $this->criar('/areas', ['nome' => 'Casa']);
        $this->assertSame('AR1-AC1', $this->criar('/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Faxina'])['codigo_fragmentado']);
        $this->assertSame('AR1-PRJ1', $this->criar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Reforma'])['codigo_fragmentado']);
        $this->assertSame('AR1-PRJ2', $this->criar('/itens', ['tipo' => 'agrupador', 'area' => 'AR1', 'nome' => 'Obras'])['codigo_fragmentado']);
        $this->assertSame('AR1-AC2', $this->criar('/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Contas'])['codigo_fragmentado']);
    }

    public function testMoverItemGeraCodigoNovoEHistoricoInclusiveDasTarefas(): void
    {
        $this->criar('/areas', ['nome' => 'Trabalho']);
        $this->criar('/areas', ['nome' => 'Estudo']);
        $this->criar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Primeiro']);
        $prj = $this->criar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Segundo']);
        $this->criar('/tarefas', ['item' => 'AR1-PRJ2', 'texto' => 'Ler']);
        $this->criar('/tarefas', ['item' => 'AR1-PRJ2', 'texto' => 'Resumir']);

        $movido = $this->ok($this->apiJson('POST', '/itens/AR1-PRJ2/mover', $this->token, ['area' => 'AR2']));
        $this->assertSame('AR2-PRJ1', $movido['dados']['codigo_fragmentado']);
        $this->assertSame($prj['codigo'], $movido['dados']['codigo'], 'O código único nunca muda');
        $this->assertSame('AR1-PRJ2', $movido['codigo_anterior']);
        $this->assertSame('codigo_mudou', $movido['avisos'][0]['codigo']);
        $this->assertNotNull($movido['auditoria_id']);

        $historico = array_column($this->pdo->query('SELECT codigo_fragmentado FROM codigo_historico ORDER BY id')->fetchAll(), 'codigo_fragmentado');
        $this->assertSame(['AR1-PRJ2', 'AR1-PRJ2-T1', 'AR1-PRJ2-T2'], $historico);

        // O número 2 da área AR1 não volta a ser usado.
        $this->assertSame('AR1-PRJ3', $this->criar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Terceiro'])['codigo_fragmentado']);

        // O código antigo ainda acha o item, avisando que mudou de lugar; o da tarefa também.
        $velho = $this->ok($this->apiJson('GET', '/itens/AR001-PRJ002', $this->token));
        $this->assertSame('AR2-PRJ1', $velho['dados']['codigo_fragmentado']);
        $this->assertSame('codigo_mudou', $velho['avisos'][0]['codigo']);
        $this->assertSame('Este item mudou de lugar: o código AR1-PRJ2 agora é AR2-PRJ1.', $velho['avisos'][0]['mensagem']);
        $this->assertSame('AR2-PRJ1-T2', $this->ok($this->apiJson('GET', '/tarefas/ar1-prj2-t2', $this->token))['dados']['codigo_fragmentado']);
    }

    public function testMoverTarefaGanhaNumeroNovoNoDestino(): void
    {
        $this->criar('/areas', ['nome' => 'Trabalho']);
        $this->criar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'A']);
        $this->criar('/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'B']);
        $this->criar('/tarefas', ['item' => 'AR1-AC1', 'texto' => 'Já existe']);
        $tarefa = $this->criar('/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Vai mudar']);
        $movida = $this->ok($this->apiJson('POST', '/tarefas/AR1-PRJ1-T1/mover', $this->token, ['item' => 'AR1-AC1']));
        $this->assertSame('AR1-AC1-T2', $movida['dados']['codigo_fragmentado']);
        $this->assertSame($tarefa['codigo'], $movida['dados']['codigo']);
        $this->assertSame('AR1-PRJ1-T1', $movida['codigo_anterior']);
        $this->assertSame('AR1-PRJ1-T2', $this->criar('/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Nova'])['codigo_fragmentado'], 'T1 não é reaproveitado');
    }

    public function testLeituraTolerante(): void
    {
        $this->criar('/areas', ['nome' => 'Trabalho']);
        for ($i = 1; $i <= 10; $i++) {
            $this->criar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => "Projeto {$i}"]);
        }
        foreach (['AR1-PRJ1', 'ar1-prj1', 'AR001-PRJ001', ' ar 1 - prj 01 ', '2', '#2', '%232', '0002'] as $codigo) {
            $this->assertSame('Projeto 1', $this->ok($this->apiJson('GET', '/itens/' . rawurlencode($codigo), $this->token))['dados']['nome'], $codigo);
        }
        $this->assertSame('Projeto 10', $this->ok($this->apiJson('GET', '/itens/AR1-PRJ10', $this->token))['dados']['nome']);
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('GET', '/itens/AR1-PRJ11', $this->token), 404));
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('GET', '/itens/AR1-AC1', $this->token), 404));
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('GET', '/itens/1', $this->token), 404), 'O código 1 é da área, não de um item');
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('GET', '/itens/qualquer-coisa', $this->token), 404));

        // A comparação é do código inteiro.
        $this->assertNull(Codigos::normalizar('AR1-PRJ'));
        $this->assertSame('AR6-PRJ9', Codigos::normalizar('ar006-PRJ009')['fragmentado']);
        $this->assertSame(['unico' => 1234], Codigos::normalizar('#01234'));
        $this->assertNull(Codigos::normalizar('AR1-T1'), 'Tarefa precisa de item');
        $this->assertNull(Codigos::normalizar('AR0'));
    }

    public function testCodigoDeOutraContaNaoExiste(): void
    {
        $this->criar('/areas', ['nome' => 'Trabalho']);
        $this->criar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Segredo da Ana']);
        $daBia = $this->token($this->criarConta('bia@exemplo.test', 'Bia'));
        foreach (['/itens/AR1-PRJ1', '/itens/2', '/areas/AR1', '/historico/2'] as $caminho) {
            $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('GET', $caminho, $daBia), 404), $caminho);
        }
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('PATCH', '/itens/2', $daBia, ['nome' => 'invadido']), 404));
        $this->assertSame('codigo_nao_encontrado', $this->erro($this->apiJson('POST', '/tarefas', $daBia, ['item' => '2', 'texto' => 'x']), 404));
        // A sequência da Bia começa do 1: cada conta tem a sua.
        $this->assertSame(1, $this->ok($this->apiJson('POST', '/areas', $daBia, ['nome' => 'Dela']), 201)['dados']['codigo']);
        $this->assertSame('Segredo da Ana', $this->ok($this->apiJson('GET', '/itens/2', $this->token))['dados']['nome']);
    }
}
