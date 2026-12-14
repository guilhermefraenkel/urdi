<?php

declare(strict_types=1);

namespace Tests\Integracao\Esteira;

use App\Services\Esteira\RecalculoDiario;
use Tests\CasoDeTesteBanco;

/**
 * Critérios 10 e 15: nota só nos ativos; recálculo a cada mudança que a afeta; perfis,
 * personalizado, prévia sem gravar, mudança com histórico e recálculo; "por que está aqui?";
 * recálculo diário uma vez por dia, na madrugada do fuso, e no primeiro acesso do dia.
 */
final class PrioridadeTest extends CasoDeTesteBanco
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->token($this->criarConta());
        $this->chamar('POST', '/areas', ['nome' => 'Trabalho', 'peso' => 2], 201);
    }

    /** @param array<string, mixed> $corpo @return array<string, mixed> */
    private function chamar(string $metodo, string $caminho, array $corpo = [], int $status = 200): array
    {
        return $this->ok($this->apiJson($metodo, $caminho, $this->token, $metodo === 'GET' ? null : $corpo), $status);
    }

    private function nota(string $codigo): ?float
    {
        return $this->chamar('GET', '/itens/' . $codigo)['dados']['nota'];
    }

    /** Volta a referência e a movimentação no tempo, como se o item fosse antigo. */
    private function envelhecer(string $referencia, string $movimento): void
    {
        $this->pdo->exec("UPDATE item SET data_referencia = '{$referencia}', ultima_movimentacao = '{$movimento} 03:00:00'");
        $this->pdo->exec('UPDATE conta SET notas_recalculadas_dia = NULL');
    }

    public function testNotaNasceComOItemESoNosAtivos(): void
    {
        $this->assertSame(2 * 3 * 16 * 3.0, $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Leitura', 'peso_ac' => 3, 'prioridade' => 4, 'complexidade' => 3], 201)['dados']['nota']);
        $this->assertNull($this->chamar('POST', '/itens', ['tipo' => 'agrupador', 'area' => 'AR1', 'nome' => 'Obras'], 201)['dados']['nota']);
        $this->assertNull($this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Ideia', 'status' => 'ideia'], 201)['dados']['nota']);

        $pausado = $this->chamar('POST', '/itens/AR1-AC1/status', ['status' => 'pausado']);
        $this->assertNull($pausado['dados']['nota']);
        $this->assertSame(288.0, $this->chamar('POST', '/itens/AR1-AC1/status', ['status' => 'ativo'])['dados']['nota']);
        $this->assertNotNull($this->linha('SELECT nota_calculada_em FROM item WHERE numero = 1 AND tipo = \'ac\'')['nota_calculada_em']);
    }

    public function testRecalculaACadaMudancaQueAfetaANota(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Base', 'peso_ac' => 2, 'prioridade' => 1, 'complexidade' => 1], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Site', 'prioridade' => 2, 'complexidade' => 1, 'ac_vinculada' => 'AR1-AC1'], 201);
        $this->assertSame(2 * 2 * 4 * 1.0, $this->nota('AR1-PRJ1'));

        $this->chamar('PATCH', '/itens/AR1-PRJ1', ['prioridade' => 3]);
        $this->assertSame(2 * 2 * 9 * 1.0, $this->nota('AR1-PRJ1'), 'Prioridade');
        $this->chamar('PATCH', '/itens/AR1-AC1', ['peso_ac' => 3]);
        $this->assertSame(2 * 3 * 9 * 1.0, $this->nota('AR1-PRJ1'), 'Peso da AC vinculada');
        $this->chamar('PATCH', '/areas/AR1', ['peso' => 3]);
        $this->assertSame(3 * 3 * 9 * 1.0, $this->nota('AR1-PRJ1'), 'Peso da área');
        $this->chamar('PATCH', '/itens/AR1-PRJ1', ['ac_vinculada' => null]);
        $this->assertSame(3 * 1 * 9 * 1.0, $this->nota('AR1-PRJ1'), 'Vínculo');

        // Movimento: parado há 45 dias sobe; o "vi hoje" zera a parada.
        $this->envelhecer('2026-12-14', '2026-10-30');
        $this->chamar('PATCH', '/itens/AR1-PRJ1', ['complexidade' => 2]);
        $this->assertSame(3 * 1 * 9 * 2 * 1.5, $this->nota('AR1-PRJ1'));
        $this->chamar('POST', '/itens/AR1-PRJ1/vi-hoje', [], 201);
        $this->assertSame(3 * 1 * 9 * 2.0, $this->nota('AR1-PRJ1'));
    }

    public function testPreviaNaoGravaEMudancaGravaHistoricoERecalcula(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Difícil', 'prioridade' => 3, 'complexidade' => 5], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Leve', 'prioridade' => 3, 'complexidade' => 1], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Projeto', 'prioridade' => 2], 201);

        $previa = $this->chamar('GET', '/prioridade/previa?perfil=comecar_leve');
        $this->assertSame(['Difícil', 'Leve'], array_column($previa['dados']['atual']['acs'], 'nome'));
        $this->assertSame(['Leve', 'Difícil'], array_column($previa['dados']['proposta']['acs'], 'nome'));
        $this->assertSame([1, 2], array_column($previa['dados']['proposta']['acs'], 'posicao'));
        $this->assertSame(['Projeto'], array_column($previa['dados']['proposta']['prjs'], 'nome'));
        $this->assertSame('comecar_leve', $previa['dados']['config_proposta']['perfil']);
        $this->assertSame('equilibrio', $this->linha('SELECT perfil FROM config_prioridade')['perfil'] ?? 'equilibrio', 'A prévia não grava');
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM config_prioridade_historico')->fetchColumn());
        $this->assertSame(90.0, $this->nota('AR1-AC1'));

        $mudanca = $this->chamar('PATCH', '/prioridade', ['perfil' => 'comecar_leve']);
        $this->assertSame('fila_reorganizada', $mudanca['avisos'][0]['codigo']);
        $this->assertSame('Sua fila foi reorganizada com o novo jeito de priorizar.', $mudanca['avisos'][0]['mensagem']);
        $this->assertIsInt($mudanca['auditoria_id']);
        $this->assertSame(18.0, $this->nota('AR1-AC1'), 'Recalculada na hora');
        $this->assertSame(90.0, $this->nota('AR1-AC2'));
        $historico = $this->linha('SELECT * FROM config_prioridade_historico');
        $this->assertSame('equilibrio', json_decode((string) $historico['configuracao'], true)['perfil']);

        // Ajuste fino vira "personalizado"; voltar ao padrão é escolher o Equilíbrio.
        $fino = $this->chamar('PATCH', '/prioridade', ['divisor_parada' => null, 'expoente_prioridade' => 3]);
        $this->assertSame('personalizado', $fino['dados']['perfil']);
        $this->assertNull($fino['dados']['divisor_parada']);
        $this->assertSame('equilibrio', $this->chamar('PATCH', '/prioridade', ['perfil' => 'equilibrio'])['dados']['perfil']);
        $this->assertSame(90.0, $this->nota('AR1-AC1'));
        $this->assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM config_prioridade_historico')->fetchColumn());
        $this->assertSame('nada_mudou', $this->chamar('PATCH', '/prioridade', ['perfil' => 'equilibrio'])['avisos'][0]['codigo']);

        $ver = $this->chamar('GET', '/prioridade')['dados'];
        $this->assertSame('Equilíbrio', $ver['config']['nome']);
        $this->assertSame(['equilibrio', 'comecar_leve', 'nada_para_tras', 'so_o_que_importa'], array_column($ver['perfis'], 'perfil'));
        $this->assertSame('opcao_desconhecida', $this->erro($this->apiJson('PATCH', '/prioridade', $this->token, ['divisor_idade' => 100]), 422));
    }

    public function testPorQueEstaAqui(): void
    {
        $this->chamar('PATCH', '/areas/AR1', ['peso' => 3]);
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Leitura', 'peso_ac' => 2, 'prioridade' => 4, 'complexidade' => 3], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'agrupador', 'area' => 'AR1', 'nome' => 'Obras'], 201);
        $this->envelhecer('2026-10-02', '2026-11-04');

        $porQue = $this->chamar('GET', '/por-que/AR1-AC1')['dados'];
        $this->assertSame('área essencial, AC importante, prioridade alta, complexidade média, ativo há 73 dias, parado há 40 dias', $porQue['frase']);
        $this->assertSame(['peso_area', 'peso_ac', 'prioridade', 'complexidade', 'idade', 'parada'], array_column($porQue['fatores'], 'fator'));
        $this->assertSame(round(3 * 2 * 16 * 3 * (1 + 73 / 365) * (1 + 40 / 90), 4), $porQue['nota']);
        $this->assertSame($porQue['nota'], $this->nota('AR1-AC1'), 'O primeiro acesso do dia recalculou');
        $this->assertSame('sem_nota', $this->erro($this->apiJson('GET', '/por-que/AR1-PRJ1', $this->token), 422));
    }

    public function testRecalculoDiarioNaMadrugadaDoFusoUmaVezPorDia(): void
    {
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Leitura'], 201);
        $outra = $this->criarConta('bia@exemplo.test', 'Bia');
        $this->pdo->exec("UPDATE conta SET fuso_horario = 'Asia/Tokyo' WHERE id = {$outra}");
        $this->pdo->exec('UPDATE conta SET notas_recalculadas_dia = NULL');
        $base = 2.0; // 2 × 1 × 1 × 1
        $this->assertSame($base, $this->nota('AR1-AC1'));

        // 30 dias depois, às 02:00 em São Paulo (05:00 UTC): ainda não é madrugada passada.
        $this->relogio->definir('2027-01-13 05:00:00');
        $recalculo = fn () => $this->app()->getContainer()->get(RecalculoDiario::class)->executar();
        $this->assertSame(['verificadas' => 2, 'recalculadas' => 1], $recalculo(), 'Em Tóquio já são 14h: a Bia é recalculada');
        $this->assertSame($base, (float) $this->linha("SELECT nota FROM item WHERE nome = 'Leitura'")['nota']);

        // 03:00 em São Paulo: recalcula; de novo na mesma madrugada, não.
        $this->relogio->definir('2027-01-13 06:00:00');
        $this->assertSame(1, $recalculo()['recalculadas']);
        $this->assertSame(round($base * (1 + 30 / 365) * (1 + 30 / 90), 4), (float) $this->linha("SELECT nota FROM item WHERE nome = 'Leitura'")['nota']);
        $this->relogio->definir('2027-01-13 14:00:00'); // 11:00 em São Paulo, 23:00 em Tóquio
        $this->assertSame(0, $recalculo()['recalculadas']);
        $this->assertSame('2027-01-13', $this->linha("SELECT notas_recalculadas_dia AS d FROM conta WHERE email = 'ana@exemplo.test'")['d']);

        // Sem o cron, o primeiro acesso do dia à fila garante o recálculo.
        $this->relogio->definir('2027-02-12 12:00:00');
        $fila = $this->chamar('GET', '/fila/acs');
        $this->assertSame(round($base * (1 + 60 / 365) * (1 + 60 / 90), 4), $fila['dados'][0]['nota']);
    }
}
