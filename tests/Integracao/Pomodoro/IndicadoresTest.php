<?php

declare(strict_types=1);

namespace Tests\Integracao\Pomodoro;

use App\Services\Pomodoro\Indicadores;
use App\Services\Pomodoro\Periodo;

/** Os indicadores batem com as fórmulas (critério de aceite 7). O dia de partida é segunda, 14/12/2026. */
final class IndicadoresTest extends CasoPomodoro
{
    private function ver(string $tipo, string $data = '2026-12-14'): array
    {
        return $this->c->get(Indicadores::class)->doPeriodo(Periodo::de($tipo, $data));
    }

    /** @return list<array<string, mixed>> */
    private function blocosDe(string $data = '2026-12-14'): array
    {
        return $this->c->get(Indicadores::class)->dosBlocos($data);
    }

    private function comecar(): void
    {
        $this->blocos->iniciar();
        $this->relogio->avancar('+1 minute');
    }

    /** Com o padrão, um bloco de 25 minutos. @param array<int, string> $marcas */
    private function terminar(array $marcas, string $resto = '+24 minutes'): void
    {
        $this->relogio->avancar($resto);
        $this->encerrarEFechar($marcas);
    }

    /** @param array<string, mixed> $de @return list<int> */
    private function nucleo(array $de): array
    {
        return [$de['programadas'], $de['concluidas'], $de['andaram'], $de['fugas']];
    }

    public function testSemNadaAsTaxasNaoExistemENadaQuebra(): void
    {
        foreach (Periodo::TIPOS as $tipo) {
            $i = $this->ver($tipo);
            $this->assertSame([0, 0, 0, 0], $this->nucleo($i['nucleo']));
            $this->assertNull($i['nucleo']['taxa_execucao']);
            $this->assertNull($i['nucleo']['taxa_fuga']);
            $this->assertNull($i['nucleo']['taxa_dispersao']);
            $this->assertNull($i['roe']['taxa_espurgo']);
            $this->assertNull($i['blocos']['duracoes']['execucao']['media_real_min']);
            $this->assertNull($i['blocos']['encerramentos']['antes']['taxa']);
        }
        $this->assertSame([], $this->blocosDe());
    }

    public function testFormulasDoNucleoEFugaTrazidaContaDuasVezes(): void
    {
        $this->blocos->programar();
        [$a, $b, $c] = [$this->acao('A'), $this->acao('B'), $this->acao('C')];
        $this->comecar();
        $this->acoes->capturar('Fica fuga');
        $trazida = $this->acoes->capturar('Trazida')['acao']['id'];
        $this->acoes->mover($trazida, 'bloco');
        $this->acoes->marcar($a, 'concluida');
        $this->assertSame([0, 0, 0, 0], $this->nucleo($this->ver('dia')['nucleo']), 'Só blocos fechados contam');
        $this->terminar([$b => 'andou', $c => 'nao_tocada', $trazida => 'concluida']);

        $n = $this->ver('dia')['nucleo'];
        $this->assertSame([4, 2, 1, 2], $this->nucleo($n));
        $this->assertSame(0.5, $n['taxa_execucao']);
        $this->assertSame(0.5, $n['taxa_fuga']);
        $this->assertSame(0.6667, $n['taxa_dispersao']);
        $this->assertSame($n, array_intersect_key($this->blocosDe()[0], $n));
    }

    public function testCadaPassagemContaEASemanaUsaOsTotais(): void
    {
        $this->blocos->programar();
        $longa = $this->acao('Longa');
        $this->comecar();
        $this->terminar([$longa => 'andou']);

        $this->relogio->avancar('+1 day');
        $this->blocos->programar();
        $this->acoes->triar($longa, 'bloco');
        $outras = [$this->acao('1'), $this->acao('2'), $this->acao('3')];
        $this->comecar();
        $this->terminar(array_fill_keys([$longa, ...$outras], 'concluida'));

        $this->assertSame(0.0, $this->ver('dia')['nucleo']['taxa_execucao']);
        $this->assertSame(1.0, $this->ver('dia', '2026-12-15')['nucleo']['taxa_execucao']);
        foreach (['semana', 'mes'] as $tipo) {
            $n = $this->ver($tipo)['nucleo'];
            $this->assertSame([5, 4, 1, 0], $this->nucleo($n));
            $this->assertSame(0.8, $n['taxa_execucao'], 'Pelos totais, não pela média (0,5)');
        }
        $this->assertSame([0, 0, 0, 0], $this->nucleo($this->ver('semana', '2026-12-21')['nucleo']));
    }

    public function testDaAcaoDesdobradaContamAsFilhas(): void
    {
        $this->blocos->programar();
        $mae = $this->acao('Mãe');
        $this->comecar();
        $this->acoes->desdobrar($mae, ['Um', 'Dois', 'Três']);
        $filhas = array_column($this->acoes->arvore($mae)['arvore'], 'id');
        $fuga = $this->acoes->capturar('Fuga grande')['acao']['id'];
        $this->acoes->desdobrar($fuga, ['F1', 'F2']);
        $this->terminar([$filhas[0] => 'concluida', $filhas[1] => 'andou', $filhas[2] => 'nao_tocada']);
        $this->assertSame([3, 1, 1, 2], $this->nucleo($this->ver('dia')['nucleo']));

        // Desdobrada na triagem seguinte: o bloco que já fechou não muda.
        $this->blocos->programar();
        $this->acoes->desdobrar($filhas[2], ['Meio', 'Fim']);
        $this->assertSame([3, 1, 1, 2], $this->nucleo($this->ver('dia')['nucleo']));
    }

    public function testDesfeitoNaoContaESairAntesDeComecarTambemNao(): void
    {
        $this->blocos->programar();
        $fica = $this->acao('Fica');
        $this->acoes->desfazer($this->acao('Desfeita'));
        $mudouDeIdeia = $this->acao('Mudou de ideia');
        $this->acoes->mover($mudouDeIdeia, 'roe');
        $this->relogio->avancar('+1 minute');
        $this->comecar();
        $saiu = $this->acao('Saiu no meio');
        $this->acoes->mover($saiu, 'backlog_dia');
        $this->acoes->desfazer($this->acoes->capturar('Engano')['acao']['id']);
        $this->terminar([$fica => 'concluida']);
        $this->assertSame([2, 1, 0, 0], $this->nucleo($this->ver('dia')['nucleo']));

        // Desfazer a marca depois de fechado: deixa de contar como concluída.
        $this->acoes->desfazer($fica);
        $this->assertSame([2, 0, 0, 0], $this->nucleo($this->ver('dia')['nucleo']));
        $this->assertSame(1, $this->ver('dia')['blocos']['sem_movimento']);
        $this->assertTrue($this->blocosDe()[0]['sem_movimento']);
    }

    public function testBlocosTemposEPausas(): void
    {
        foreach (['+9 minutes', '+24 minutes', '+34 minutes'] as $resto) {
            $this->blocos->programar();
            $this->comecar();
            $this->terminar([], $resto);
            $this->pausas()->iniciar();
            $this->relogio->avancar('+7 minutes');
            $this->pausas()->encerrar();
        }
        $b = $this->ver('dia')['blocos'];
        $this->assertSame(3, $b['quantidade']);
        $this->assertSame(3, $b['sem_movimento']);
        $this->assertSame(['quantidade' => 1, 'taxa' => 0.3333], $b['encerramentos']['antes']);
        $this->assertSame(['quantidade' => 3, 'media_real_min' => 23.3, 'media_prevista_min' => 25.0], $b['duracoes']['execucao']);
        $this->assertSame(['quantidade' => 3, 'media_real_min' => 7.0, 'media_prevista_min' => 5.0], $b['duracoes']['pausa']);
        $this->assertSame(0, $b['duracoes']['descanso']['quantidade']);
        $this->assertSame([10.0, 25.0, 35.0], array_column($this->blocosDe(), 'duracao_real_min'));
        $this->assertSame(['antes', 'no_tempo', 'estendido'], array_column($this->blocosDe(), 'encerramento'));
    }

    public function testRoeTamanhoEntradasEspurgosEVariacao(): void
    {
        $a = $this->acoes->capturar('A')['acao']['id'];
        $b = $this->acao('B', 'roe');
        $this->acoes->desfazer($this->acao('Engano', 'roe'));
        $this->relogio->avancar('+1 day');
        $c = $this->acao('C', 'roe');
        $this->acoes->desdobrar($c, ['C1', 'C2']); // entram as filhas, não a mãe
        $this->acoes->mover($b, 'backlog_dia');
        $this->acoes->mover($b, 'roe');            // entrou de novo
        $this->roe()->espurgar([$a]);

        $this->assertSame(
            ['tamanho' => 2, 'entradas' => 2, 'espurgos' => 0, 'taxa_espurgo' => 0.0, 'tamanho_anterior' => 0, 'variacao' => 2],
            $this->ver('dia')['roe'],
        );
        $hoje = $this->ver('dia', '2026-12-15')['roe'];
        $this->assertSame(['tamanho' => 3, 'entradas' => 3, 'espurgos' => 1, 'taxa_espurgo' => 0.2, 'tamanho_anterior' => 2, 'variacao' => 1], $hoje);
        $this->assertSame(count($this->acoes->listar('roe')), $hoje['tamanho'], 'O mesmo que a lista mostra');
        $this->assertSame(
            ['tamanho' => 3, 'entradas' => 5, 'espurgos' => 1, 'taxa_espurgo' => 0.2, 'tamanho_anterior' => 0, 'variacao' => 3],
            $this->ver('semana')['roe'],
        );

        $this->acoes->desfazer($a); // desfez o espurgo
        $semana = $this->ver('semana')['roe'];
        $this->assertSame([4, 0], [$semana['tamanho'], $semana['espurgos']]);
    }

    public function testOPeriodoSegueOFusoDaPessoa(): void
    {
        $this->relogio->avancar('+13 hours +30 minutes'); // 15/12 01:30 em UTC, ainda 14/12 22:30 em São Paulo
        $this->acoes->capturar('De noite');
        $this->assertSame(1, $this->ver('dia', '2026-12-14')['roe']['entradas']);
        $this->assertSame(0, $this->ver('dia', '2026-12-15')['roe']['entradas']);
        $this->assertTrue($this->ver('dia', '2026-12-14')['em_curso']);
        $domingo = $this->ver('semana', '2026-12-20');
        $this->assertSame(['2026-12-14', '2026-12-20'], [$domingo['inicio'], $domingo['fim']]);
        $mes = $this->ver('mes');
        $this->assertSame(['2026-12-01', '2026-12-31'], [$mes['inicio'], $mes['fim']]);
    }

    public function testItensTocadosDistintosEParadosHaMaisDe30Dias(): void
    {
        $this->montarEsteira();
        $this->blocos->programar();
        $projeto = $this->acao('No projeto', 'bloco', ['item' => 'AR1-PRJ1']);
        $tarefa = $this->acao('Na tarefa', 'bloco', ['item' => 'AR1-PRJ1-T1']);
        $this->comecar();
        $this->terminar([$projeto => 'andou', $tarefa => 'concluida']);
        $this->assertSame(1, $this->ver('semana')['esteira']['itens_tocados'], 'A tarefa conta pelo projeto dono');

        $indicadores = $this->c->get(Indicadores::class);
        $this->assertSame([], $indicadores->itensParados());
        $this->relogio->avancar('+30 days');
        $this->assertSame([], $indicadores->itensParados(), '30 dias justos ainda não');
        $this->relogio->avancar('+1 day');
        $parados = $indicadores->itensParados();
        $this->assertSame([['Livro', 31]], array_map(static fn (array $p) => [$p['nome'], $p['dias_parado']], $parados));
        $this->assertSame(1, $this->ver('dia', '2027-01-14')['esteira']['itens_parados']);
        $this->assertNull($this->ver('dia')['esteira']['itens_parados'], 'No passado não há como saber');
        $this->pdo->exec("UPDATE item SET status = 'pausado'");
        $this->assertSame([], $indicadores->itensParados());
    }

    public function testVetoresEMetaDaSemana(): void
    {
        $this->assertSame('sem_meta', $this->ver('semana')['meta']['situacao']);
        $this->vetores()->definirMs(['texto' => 'Calma']);
        $this->vetores()->definirDia(['uc' => 'Capítulo', 'atividades' => ['Um', 'Dois']]);
        $this->assertSame('em_curso', $this->ver('semana')['meta']['situacao']);
        $this->relogio->avancar('+1 day');
        [$uc, $um] = $this->vetores()->aAvaliar();
        $this->vetores()->avaliar($uc['id'], 'parcial');
        $this->vetores()->avaliar($um['id'], 'nao_atendi');
        $v = $this->ver('semana')['vetores'];
        $this->assertSame(['atendi' => 0, 'parcial' => 1, 'nao_atendi' => 0, 'sem_avaliacao' => 0], $v['uc']);
        $this->assertSame(['atendi' => 0, 'parcial' => 0, 'nao_atendi' => 1, 'sem_avaliacao' => 1], $v['atv']);
        $this->assertSame(['Capítulo', 'Um', 'Dois'], array_column($v['detalhe'], 'texto'));
        $this->assertArrayNotHasKey('detalhe', $this->ver('mes')['vetores']);

        $this->relogio->avancar('+6 days');
        $this->assertSame('espera_desfecho', $this->ver('semana')['meta']['situacao']);
        $this->vetores()->avaliarMs('mantida');
        $this->assertSame(['situacao' => 'fechada', 'texto' => 'Calma', 'desfecho' => 'mantida'], $this->ver('semana')['meta']);
        $this->vetores()->definirMs(['manter' => true]);
        $this->relogio->avancar('+7 days');
        $this->vetores()->avaliarMs('concluida');
        $this->assertSame(
            ['concluida' => 1, 'mantida' => 1, 'abandonada' => 0, 'semanas_ate_concluir' => 2.0, 'semanas_ate_abandonar' => null],
            $this->ver('mes')['meta'],
        );
    }

    public function testCadaContaVeSoOsSeusPelasDuasPortas(): void
    {
        $this->blocos->programar();
        $a = $this->acao('A');
        $this->comecar();
        $this->terminar([$a => 'concluida']);
        $this->acoes->capturar('Ideia');
        $meu = $this->token($this->conta, 'so_ver');
        $outro = $this->token($this->criarConta('bia@exemplo.test', 'Bia'));
        $ver = fn (string $token, string $q): array => $this->ok($this->apiJson('GET', '/pomodoro/indicadores' . $q, $token))['dados'];
        $this->assertSame(1, $ver($meu, '?periodo=semana')['nucleo']['concluidas']);
        $this->assertSame('dia', $ver($meu, '')['periodo']);
        $this->assertCount(1, $ver($meu, '?periodo=bloco')['blocos']);
        $this->assertSame([], $ver($outro, '?periodo=bloco')['blocos']);
        $this->assertSame([0, 0], [$ver($outro, '?periodo=mes')['nucleo']['concluidas'], $ver($outro, '')['roe']['tamanho']]);
        $this->assertSame([], $this->ok($this->apiJson('GET', '/pomodoro/indicadores/itens-parados', $outro))['dados']);
        $sessao = $this->abrirSessao($this->conta);
        $this->assertSame(1, $this->ok($this->appJson('GET', '/pomodoro/indicadores', $sessao))['dados']['blocos']['quantidade']);
        $this->assertSame('opcao_desconhecida', $this->erro($this->apiJson('GET', '/pomodoro/indicadores?periodo=ano', $meu), 422));
    }
}
