<?php

declare(strict_types=1);

namespace Tests\Integracao\Esteira;

use Tests\CasoDeTesteBanco;

/**
 * Critério 12, pela API e com datas fixas (hoje: segunda, 14/12/2026, 09:00 em São Paulo).
 */
final class RotinasTest extends CasoDeTesteBanco
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->token($this->criarConta());
        $this->chamar('POST', '/areas', ['nome' => 'Casa', 'peso' => 3], 201);
        $this->chamar('POST', '/itens', ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Cuidar da casa', 'peso_ac' => 2], 201);
    }

    /** @param array<string, mixed> $corpo @return array<string, mixed> */
    private function chamar(string $metodo, string $caminho, array $corpo = [], int $status = 200): array
    {
        return $this->ok($this->apiJson($metodo, $caminho, $this->token, $metodo === 'GET' ? null : $corpo), $status);
    }

    /** @return array<string, mixed> */
    private function rotina(string $codigo = 'AR1-AC1-R1'): array
    {
        return $this->chamar('GET', '/rotinas/' . $codigo)['dados'];
    }

    public function testCriarComCodigosChecklistEPrimeiroAgendamento(): void
    {
        $criada = $this->chamar('POST', '/rotinas', [
            'ac' => 'AR1-AC1', 'nome' => 'Regar as plantas', 'frequencia_tipo' => 'diaria_na_hora', 'frequencia_parametro' => '10:00',
            'prioridade' => 3, 'passos' => ['Varanda', 'Sala'],
        ], 201);
        $rotina = $criada['dados'];
        $this->assertSame([3, 'AR1-AC1-R1'], [$rotina['codigo'], $rotina['codigo_fragmentado']]);
        $this->assertSame(['complexidade'], $criada['avisos'][0]['campos']);
        $this->assertSame('2026-12-14T10:00:00-03:00', $rotina['proxima_realizacao'], 'Hoje às 10:00, que ainda não passou');
        $this->assertSame('2026-12-14T00:00:00-03:00', $rotina['entra_na_fila_em']);
        $this->assertTrue($rotina['na_fila']);
        $this->assertSame('diariamente às 10:00', $rotina['frequencia']['descricao']);
        $this->assertSame(['AR1-AC1-R1-P1', 'AR1-AC1-R1-P2'], array_column($rotina['passos'], 'codigo_fragmentado'));
        $this->assertSame(3 * 2 * 9 * 5.0, $rotina['nota'], '3 × 2 × 3² × (6 − 1)');
        $this->assertIsInt($criada['auditoria_id']);

        $escorregadia = $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Lavar roupa', 'frequencia_tipo' => 'semanal'], 201)['dados'];
        $this->assertSame('AR1-AC1-R2', $escorregadia['codigo_fragmentado']);
        $this->assertSame('2026-12-21T00:00:00-03:00', $escorregadia['proxima_realizacao']);
        $this->assertFalse($escorregadia['na_fila']);
        $informada = $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Feira', 'frequencia_tipo' => 'semanal', 'proxima_realizacao' => '2026-12-14'], 201)['dados'];
        $this->assertTrue($informada['na_fila'], 'O primeiro agendamento pode ser informado');

        $this->chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Reforma'], 201);
        $this->assertSame('rotina_sem_ac', $this->erro($this->apiJson('POST', '/rotinas', $this->token, ['ac' => 'AR1-PRJ1', 'nome' => 'X', 'frequencia_tipo' => 'diaria']), 422));
        $this->assertSame('frequencia_parametro', $this->erro($this->apiJson('POST', '/rotinas', $this->token, ['ac' => 'AR1-AC1', 'nome' => 'X', 'frequencia_tipo' => 'semanal_no_dia', 'frequencia_parametro' => 'segunda']), 422));
        $this->assertSame('opcao_desconhecida', $this->erro($this->apiJson('POST', '/rotinas', $this->token, ['ac' => 'AR1-AC1', 'nome' => 'X', 'frequencia_tipo' => 'de_vez_em_quando']), 422));
        $this->assertSame(['Regar as plantas', 'Lavar roupa', 'Feira'], array_column($this->chamar('GET', '/rotinas')['dados'], 'nome'));
        $this->assertSame(['Regar as plantas', 'Feira'], array_column($this->chamar('GET', '/rotinas?na_fila=1')['dados'], 'nome'));
    }

    public function testFecharGravaHistoricoEDesmarcaOsPassos(): void
    {
        $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Regar', 'frequencia_tipo' => 'diaria', 'proxima_realizacao' => '2026-12-14', 'passos' => ['Varanda', 'Sala', 'Quarto']], 201);
        $passos = array_column($this->rotina()['passos'], 'id');
        $this->chamar('POST', "/rotinas/AR1-AC1-R1/passos/{$passos[0]}/marcar", ['feito' => true]);
        $this->chamar('POST', "/rotinas/AR1-AC1-R1/passos/{$passos[2]}/marcar", ['feito' => true]);
        $this->assertSame(['feitos' => 2, 'total' => 3], $this->rotina()['andamento_passos']);

        $this->relogio->avancar('+2 hours');
        $fechada = $this->chamar('POST', '/rotinas/AR1-AC1-R1/fechar', ['status' => 'feito_parcialmente', 'observacao' => 'Faltou a sala.']);
        $this->assertSame('2026-12-15T00:00:00-03:00', $fechada['proxima_realizacao'], 'Diária: amanhã à 00:00');
        $this->assertSame('2026-12-14T11:00:00-03:00', $fechada['dados']['ultima_realizacao']);
        $this->assertSame('nao_feito', $fechada['dados']['status_agendamento']);
        $this->assertFalse($fechada['dados']['na_fila']);
        $this->assertSame(['feitos' => 0, 'total' => 3], $fechada['dados']['andamento_passos'], 'Passos desmarcados');
        $this->assertEquals([['numero' => 1, 'texto' => 'Varanda'], ['numero' => 3, 'texto' => 'Quarto']], $fechada['fechamento']['passos_feitos']);
        $this->assertSame('2026-12-14T00:00:00-03:00', $fechada['fechamento']['agendamento']);
        $this->assertSame('Faltou a sala.', $fechada['fechamento']['observacao']);
        $this->assertIsInt($fechada['auditoria_id']);

        // Abandonar não muda a última realização; a próxima conta de agora.
        $this->relogio->definir('2026-12-17 15:00:00');
        $abandonada = $this->chamar('POST', '/rotinas/AR1-AC1-R1/fechar', ['status' => 'abandonado', 'passos' => [$passos[1]]]);
        $this->assertSame('2026-12-14T11:00:00-03:00', $abandonada['dados']['ultima_realizacao']);
        $this->assertSame('2026-12-18T00:00:00-03:00', $abandonada['proxima_realizacao']);
        $this->assertEquals([['numero' => 2, 'texto' => 'Sala']], $abandonada['fechamento']['passos_feitos']);
        $fechamentos = $this->chamar('GET', '/rotinas/AR1-AC1-R1/fechamentos');
        $this->assertSame(['abandonado', 'feito_parcialmente'], array_column($fechamentos['dados'], 'status'));
        $this->assertSame(2, $fechamentos['paginacao']['total']);
        $this->assertSame('opcao_desconhecida', $this->erro($this->apiJson('POST', '/rotinas/AR1-AC1-R1/fechar', $this->token, ['status' => 'talvez']), 422));
    }

    public function testMensalCaiNoUltimoDiaDoMes(): void
    {
        $this->relogio->definir('2027-01-31 13:00:00');
        $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Contas', 'frequencia_tipo' => 'mensal', 'proxima_realizacao' => '2027-01-31'], 201);
        $this->assertSame('2027-02-28T00:00:00-03:00', $this->chamar('POST', '/rotinas/AR1-AC1-R1/fechar', ['status' => 'feito'])['proxima_realizacao']);
    }

    public function testMensaisFixasEAntecedencia(): void
    {
        $contas = $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Pagar contas', 'frequencia_tipo' => 'mensal_no_dia', 'frequencia_parametro' => 6], 201)['dados'];
        $this->assertSame('2027-01-06T00:00:00-03:00', $contas['proxima_realizacao']);
        $this->assertSame($contas['proxima_realizacao'], $contas['entra_na_fila_em']);
        $this->assertSame(['mensalmente, no dia 6', '6', null], [$contas['frequencia']['descricao'], $contas['frequencia']['parametro'], $contas['frequencia']['antecedencia_dias']]);

        $criada = $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Enviar notas', 'frequencia_tipo' => 'mensal_antes_do_dia', 'frequencia_parametro' => '10'], 201)['dados'];
        $this->assertSame(7, $criada['frequencia']['antecedencia_dias'], 'Padrão');
        $this->assertSame(['2027-01-10T00:00:00-03:00', '2027-01-03T00:00:00-03:00'], [$criada['proxima_realizacao'], $criada['entra_na_fila_em']]);

        // Só a antecedência: o agendamento aberto e o dia ficam.
        $editada = $this->chamar('PATCH', '/rotinas/AR1-AC1-R2', ['frequencia_antecedencia_dias' => 1])['dados'];
        $this->assertSame(['10', 1, 'mensalmente, antes do dia 10 (na fila 1 dia antes)'], [$editada['frequencia']['parametro'], $editada['frequencia']['antecedencia_dias'], $editada['frequencia']['descricao']]);
        $this->assertSame(['2027-01-10T00:00:00-03:00', '2027-01-09T00:00:00-03:00'], [$editada['proxima_realizacao'], $editada['entra_na_fila_em']]);
        $this->chamar('PATCH', '/rotinas/AR1-AC1-R2', ['frequencia_antecedencia_dias' => 14]);

        // Entra na fila 14 dias antes; a oferta vem quando o agendamento seguinte entraria na fila.
        $this->relogio->definir('2026-12-27 02:59:00');
        $this->assertFalse($this->rotina('AR1-AC1-R2')['na_fila']);
        $this->relogio->definir('2026-12-27 03:00:00');
        $this->assertTrue($this->rotina('AR1-AC1-R2')['na_fila']);
        $this->relogio->definir('2027-01-27 02:59:00');
        $this->assertNull($this->rotina('AR1-AC1-R2')['oferta']);
        $this->relogio->definir('2027-01-27 03:00:00');
        $this->assertSame('oferta_abandono', $this->rotina('AR1-AC1-R2')['oferta']['codigo']);
        $fechada = $this->chamar('POST', '/rotinas/AR1-AC1-R2/aceitar-oferta')['dados'];
        $this->assertSame(['2027-02-10T00:00:00-03:00', '2027-01-27T00:00:00-03:00'], [$fechada['proxima_realizacao'], $fechada['entra_na_fila_em']], 'O fechamento respeita a antecedência');

        // Retomar recalculando também a respeita.
        $this->chamar('POST', '/rotinas/AR1-AC1-R2/status', ['status' => 'pausada']);
        $this->relogio->definir('2027-03-15 12:00:00');
        $retomada = $this->chamar('POST', '/rotinas/AR1-AC1-R2/status', ['status' => 'ativa', 'decisao_recalcular' => 'recalcular'])['dados'];
        $this->assertSame(['2027-04-10T00:00:00-03:00', '2027-03-27T00:00:00-03:00'], [$retomada['proxima_realizacao'], $retomada['entra_na_fila_em']]);

        // Mudar o tipo: 14 não cabe na semanal (vale o padrão) e some nos tipos sem antecedência.
        $semanal = $this->chamar('PATCH', '/rotinas/AR1-AC1-R2', ['frequencia_tipo' => 'semanal_antes_do_dia', 'frequencia_parametro' => 'sex'])['dados'];
        $this->assertSame(7, $semanal['frequencia']['antecedencia_dias']);
        $this->assertNull($this->chamar('PATCH', '/rotinas/AR1-AC1-R2', ['frequencia_tipo' => 'diaria'])['dados']['frequencia']['antecedencia_dias']);

        $base = ['ac' => 'AR1-AC1', 'nome' => 'X', 'frequencia_tipo' => 'semanal_antes_do_dia', 'frequencia_parametro' => 'sex'];
        $this->assertSame('frequencia_antecedencia', $this->erro($this->apiJson('POST', '/rotinas', $this->token, ['frequencia_antecedencia_dias' => 8] + $base), 422));
        $this->assertSame('antecedencia_sem_uso', $this->erro($this->apiJson('POST', '/rotinas', $this->token, ['frequencia_tipo' => 'semanal_no_dia', 'frequencia_antecedencia_dias' => 3] + $base), 422));
        $this->assertSame('frequencia_parametro', $this->erro($this->apiJson('POST', '/rotinas', $this->token, ['frequencia_tipo' => 'mensal_no_dia', 'frequencia_parametro' => '32'] + $base), 422));
    }

    public function testEscorregadiaPendenteComEsperaESinalGentil(): void
    {
        $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Faxina', 'frequencia_tipo' => 'semanal', 'prioridade' => 2, 'complexidade' => 2, 'proxima_realizacao' => '2026-12-14'], 201);
        $hoje = $this->rotina();
        $this->assertNull($hoje['sinal'], 'No dia em que entrou na fila, sem sinal');
        $this->assertSame(3 * 2 * 4 * 4.0, $hoje['nota']);

        // 45 dias depois: continua na fila, sem nova execução, sem oferta, e sobe com a espera.
        $this->relogio->definir('2027-01-28 12:00:00');
        $this->chamar('GET', '/fila/tarefas');
        $depois = $this->rotina();
        $this->assertTrue($depois['na_fila']);
        $this->assertSame('2026-12-14T00:00:00-03:00', $depois['proxima_realizacao'], 'Sem próxima execução até fechar');
        $this->assertNull($depois['oferta']);
        $this->assertSame(['codigo' => 'na_fila_desde', 'mensagem' => 'Na fila desde 14/12/2026. Quer fazer agora?', 'desde' => '2026-12-14'], $depois['sinal']);
        $this->assertSame(round(96 * (1 + 45 / 90), 4), $depois['nota']);
        $this->assertSame('sem_oferta_de_abandono', $this->erro($this->apiJson('POST', '/rotinas/AR1-AC1-R1/aceitar-oferta', $this->token), 409));

        $fechada = $this->chamar('POST', '/rotinas/AR1-AC1-R1/fechar', ['status' => 'feito']);
        $this->assertSame('2027-02-04T00:00:00-03:00', $fechada['proxima_realizacao'], 'Semanal: a partir do fechamento');
        $this->assertSame(96.0, $fechada['dados']['nota'], 'Fora da fila, a espera vale 1');
    }

    public function testFixaTrazAOfertaNaHoraCertaENuncaFechaSozinha(): void
    {
        $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Remédio', 'frequencia_tipo' => 'diaria_na_hora', 'frequencia_parametro' => '07:00', 'proxima_realizacao' => '2026-12-14T07:00'], 201);
        $this->assertNull($this->rotina()['oferta']);
        $this->assertSame('sem_oferta_de_abandono', $this->erro($this->apiJson('POST', '/rotinas/AR1-AC1-R1/aceitar-oferta', $this->token), 409));

        // 00:00 do dia seguinte (03:00 UTC): o agendamento seguinte entraria na fila.
        $this->relogio->definir('2026-12-15 02:59:00');
        $this->assertNull($this->rotina()['oferta']);
        $this->relogio->definir('2026-12-15 03:00:00');
        $oferta = $this->rotina()['oferta'];
        $this->assertSame('oferta_abandono', $oferta['codigo']);
        $this->assertSame('O agendamento de 14/12/2026 ficou para trás. Quer fechá-lo como abandonado e seguir?', $oferta['mensagem']);
        $this->assertNull($this->rotina()['sinal'], 'Fixas não usam o sinal das escorregadias');

        // Dias depois, nada foi fechado sozinho.
        $this->relogio->definir('2026-12-18 12:00:00');
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM rotina_fechamento')->fetchColumn());
        $aceita = $this->chamar('POST', '/rotinas/AR1-AC1-R1/aceitar-oferta');
        $this->assertSame('abandonado', $aceita['fechamento']['status']);
        $this->assertTrue($aceita['fechamento']['oferta_aceita']);
        $this->assertSame('2026-12-14T07:00:00-03:00', $aceita['fechamento']['agendamento'], 'Com a data do agendamento original');
        $this->assertSame('2026-12-19T07:00:00-03:00', $aceita['proxima_realizacao']);
        $this->assertNull($aceita['dados']['ultima_realizacao']);
        $this->assertNull($aceita['dados']['oferta']);
    }

    public function testPausarERetomarComDataPassadaPedeADecisao(): void
    {
        $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Feira', 'frequencia_tipo' => 'semanal_no_dia', 'frequencia_parametro' => 'sab'], 201);
        $this->assertSame('2026-12-19T00:00:00-03:00', $this->rotina()['proxima_realizacao']);
        $pausada = $this->chamar('POST', '/rotinas/AR1-AC1-R1/status', ['status' => 'pausada']);
        $this->assertNull($pausada['dados']['nota']);
        $this->assertFalse($pausada['dados']['na_fila']);
        $this->assertSame('rotina_nao_ativa', $this->erro($this->apiJson('POST', '/rotinas/AR1-AC1-R1/fechar', $this->token, ['status' => 'feito']), 422));

        $this->relogio->definir('2027-01-06 12:00:00'); // quarta
        $resposta = $this->apiJson('POST', '/rotinas/AR1-AC1-R1/status', $this->token, ['status' => 'ativa']);
        $this->assertSame('decisao_recalcular', $this->erro($resposta, 409));
        $this->assertSame('A próxima realização era 19/12/2026, que já passou. Quer recalcular a partir de agora ou manter a data?', $this->json($resposta)['erro']['mensagem']);
        $this->assertSame('pausada', $this->rotina()['status'], 'Sem a decisão, nada muda');

        $retomada = $this->chamar('POST', '/rotinas/AR1-AC1-R1/status', ['status' => 'ativa', 'decisao_recalcular' => 'recalcular']);
        $this->assertSame('2027-01-09T00:00:00-03:00', $retomada['dados']['proxima_realizacao'], 'O próximo sábado');
        $this->assertNotNull($retomada['dados']['nota']);

        $this->chamar('POST', '/rotinas/AR1-AC1-R1/status', ['status' => 'pausada']);
        $this->relogio->definir('2027-01-20 12:00:00');
        $mantida = $this->chamar('POST', '/rotinas/AR1-AC1-R1/status', ['status' => 'ativa', 'decisao_recalcular' => 'manter']);
        $this->assertSame('2027-01-09T00:00:00-03:00', $mantida['dados']['proxima_realizacao']);
        $this->assertTrue($mantida['dados']['na_fila']);
        $this->assertSame('encerrada', $this->chamar('POST', '/rotinas/AR1-AC1-R1/status', ['status' => 'encerrada'])['dados']['status']);
    }

    public function testChecklistEditarEHistorico(): void
    {
        $this->chamar('POST', '/rotinas', ['ac' => 'AR1-AC1', 'nome' => 'Arrumar', 'frequencia_tipo' => 'diaria'], 201);
        $a = $this->chamar('POST', '/rotinas/AR1-AC1-R1/passos', ['texto' => 'Cama'], 201)['dados']['id'];
        $b = $this->chamar('POST', '/rotinas/AR1-AC1-R1/passos', ['texto' => 'Mesa'], 201)['dados']['id'];
        $c = $this->chamar('POST', '/rotinas/AR1-AC1-R1/passos', ['texto' => 'Chão'], 201)['dados']['id'];
        $this->chamar('PUT', '/rotinas/AR1-AC1-R1/passos/ordem', ['passos' => [$c, $a, $b]]);
        $this->chamar('PATCH', "/rotinas/AR1-AC1-R1/passos/{$b}", ['texto' => 'Escrivaninha']);
        $this->chamar('POST', "/rotinas/AR1-AC1-R1/passos/{$a}/arquivar");
        $passos = $this->rotina()['passos'];
        $this->assertSame(['Chão', 'Escrivaninha'], array_column($passos, 'texto'));
        $this->assertSame(['AR1-AC1-R1-P3', 'AR1-AC1-R1-P2'], array_column($passos, 'codigo_fragmentado'), 'O número do passo não muda com a ordem');
        $this->assertSame('AR1-AC1-R1-P4', $this->chamar('POST', '/rotinas/AR1-AC1-R1/passos', ['texto' => 'Janela'], 201)['dados']['codigo_fragmentado']);

        $editada = $this->chamar('PATCH', '/rotinas/AR1-AC1-R1', ['nome' => 'Arrumar o quarto', 'frequencia_tipo' => 'semanal_antes_do_dia', 'frequencia_parametro' => 'sex', 'proxima_realizacao' => '2026-12-18']);
        $this->assertSame('2026-12-11T00:00:00-03:00', $editada['dados']['entra_na_fila_em'], 'Antes do dia: entra 7 dias antes');
        $this->assertSame('semanalmente, antes de sexta (na fila 7 dias antes)', $editada['dados']['frequencia']['descricao']);

        $historico = $this->chamar('GET', '/rotinas/AR1-AC1-R1/historico');
        $this->assertContains('reordenar_passos', array_column($historico['dados']['mudancas'], 'acao'));
        $this->assertSame('editar', $historico['dados']['mudancas'][0]['acao']);
        // Mover a AC muda o código da rotina e guarda o antigo.
        $this->chamar('POST', '/areas', ['nome' => 'Saúde'], 201);
        $this->chamar('POST', '/itens/AR1-AC1/mover', ['area' => 'AR2']);
        $this->assertSame('AR2-AC1-R1', $this->rotina('AR1-AC1-R1')['codigo_fragmentado']);
    }
}
