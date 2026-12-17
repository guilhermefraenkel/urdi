<?php

declare(strict_types=1);

namespace Tests\Integracao\Pomodoro;

use App\Services\Esteira\Areas;
use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Itens;
use App\Services\Esteira\Rotinas;
use App\Services\Pomodoro\Movimentos;

/** Desdobramento, energia, marcas, movimento na esteira, ROE, histórico e desfazer (regras 8a, 8b, 11, 14, 17 a 23). */
final class AcoesTest extends CasoPomodoro
{
    // ---------------------------------------------------------------- desdobramento

    public function testDesdobrarEmArvoreESugerirConcluirAMae(): void
    {
        $this->montarEsteira();
        $uc = $this->vetores()->definirDia(['uc' => 'Entregar o capítulo'])['vetores'][0]['id'];
        $mae = $this->acao('Capítulo', 'backlog_dia', ['item' => 'AR1-PRJ1', 'energia' => 'alta', 'vetores' => [['tipo' => 'uc', 'id' => $uc]]]);
        $this->assertErro('desdobrar_sem_filhas', fn () => $this->acoes->desdobrar($mae, []));
        $resultado = $this->acoes->desdobrar($mae, ['Ler', ['texto' => 'Reescrever', 'energia' => 'media']]);
        $this->assertSame(['desdobrada', ['total' => 2, 'concluidas' => 0]], [$resultado['acao']['lugar'], $resultado['acao']['filhas']]);

        [$ler, $reescrever] = $this->acoes->arvore($mae)['arvore'];
        $this->assertSame(['backlog_dia', 'alta', 2, [['tipo' => 'uc', 'id' => $uc]], $mae],
            [$ler['lugar'], $ler['energia'], $ler['item']['codigo'], $ler['vetores'], $ler['mae']['id']], 'A filha herda tudo');
        $this->assertSame('media', $reescrever['energia']);
        $this->assertErro('acao_nao_aberta', fn () => $this->acoes->desdobrar($mae, ['De novo']));

        $this->acoes->desdobrar($reescrever['id'], ['Início', 'Fim']);
        [$inicio, $fim] = array_column($this->acoes->arvore($mae)['arvore'][1]['arvore'], 'id');
        $this->assertNull($this->acoes->mover($ler['id'], 'descartada')['sugestao'], 'Ainda há netas em aberto');
        $this->assertErro('filhas_em_aberto', fn () => $this->acoes->concluirMae($mae));

        $this->blocos->programar();
        $this->acoes->mover($inicio, 'bloco');
        $this->acoes->mover($fim, 'bloco');
        $this->blocos->iniciar();
        $this->assertNull($this->acoes->marcar($inicio, 'concluida')['sugestao']);
        $sugestao = $this->acoes->marcar($fim, 'concluida')['sugestao'];
        $this->assertSame(['concluir_mae', $reescrever['id']], [$sugestao['tipo'], $sugestao['acao']['id']]);
        $this->assertSame('desdobrada', $this->lugar($reescrever['id']), 'Só conclui com a confirmação');
        $this->assertSame($mae, $this->acoes->concluirMae($reescrever['id'])['sugestao']['acao']['id'], 'E a sugestão sobe a árvore');
        $this->acoes->concluirMae($mae);
        $this->assertSame('concluida', $this->lugar($mae));
        $this->assertErro('mae_ja_concluida', fn () => $this->acoes->desfazer($reescrever['id']));
    }

    public function testDesdobrarNoBlocoNaTriagemENoFechamento(): void
    {
        $this->blocos->programar();
        $a = $this->acao('Grande');
        $this->blocos->iniciar();
        $fuga = $this->acoes->capturar('Ideia grande')['acao']['id'];
        $this->acoes->desdobrar($fuga, ['Parte da ideia']);
        $this->blocos->encerrar();
        $this->acoes->desdobrar($a, ['Parte 1', 'Parte 2']);
        $acoes = array_column($this->blocos->aberto()['bloco']['acoes'], null, 'texto');
        $this->assertSame(['fuga', 'programada'], [$acoes['Parte da ideia']['origem'], $acoes['Parte 1']['origem']]);
        $this->blocos->fechar([$acoes['Parte 1']['id'] => 'andou', $acoes['Parte 2']['id'] => 'nao_tocada']);

        $this->blocos->programar();
        $this->assertSame([$acoes['Parte da ideia']['id'], $acoes['Parte 1']['id'], $acoes['Parte 2']['id']], $this->naTriagem(), 'As mães saíram de circulação');
        $this->acoes->desdobrar($acoes['Parte 1']['id'], ['Menor']);
        $this->assertErro('triagem_pendente', fn () => $this->blocos->iniciar());
        $this->assertCount(3, $this->naTriagem(), 'A filha desdobrada na triagem também precisa de destino');
    }

    // ---------------------------------------------------------------- energia

    public function testEnergiaNasceVaziaHerdaDaTarefaEFiltraComAsSemEnergia(): void
    {
        $this->montarEsteira();
        $sem = $this->acao('Sem energia', 'roe');
        $alta = $this->acao('Alta', 'roe', ['energia' => 'alta']);
        $daTarefa = $this->acao('Micro-ação', 'roe', ['item' => 'AR001-PRJ001-T001']);
        $doProjeto = $this->acao('Do projeto', 'roe', ['item' => '#2']);
        $escolhida = $this->acao('Outra', 'roe', ['item' => '#3', 'energia' => null]);
        $energias = array_column($this->acoes->listar('roe'), 'energia', 'id');
        $this->assertSame([$sem => null, $alta => 'alta', $daTarefa => 'baixa', $doProjeto => null, $escolhida => null], $energias);
        $this->assertSame([$sem, $daTarefa, $doProjeto, $escolhida], array_column($this->acoes->listar('roe', 'baixa'), 'id'));
        $this->assertSame('media', $this->acoes->definirEnergia($sem, 'media')['acao']['energia']);
        $this->assertNull($this->acoes->definirEnergia($sem, null)['acao']['energia']);
        $this->assertErro('opcao_desconhecida', fn () => $this->acoes->listar('roe', 'enorme'));
    }

    // ---------------------------------------------------------------- movimento na esteira

    public function testSoConcluidaEAndouMovimentamOItem(): void
    {
        $this->montarEsteira();
        $this->c->get(Itens::class)->criar(['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Casa']);
        $rotina = $this->c->get(Rotinas::class)->criar(['ac' => 'AR1-AC1', 'nome' => 'Regar', 'frequencia_tipo' => 'diaria'])['rotina'];
        $this->blocos->programar();
        $this->relogio->avancar('+1 hour');
        $daTarefa = $this->acao('Da tarefa', 'bloco', ['item' => '#3']);
        $parada = $this->acao('Só programada', 'bloco', ['item' => '#2']);
        $daRotina = $this->acao('Da rotina', 'bloco', ['item' => '#' . $rotina['codigo']]);
        $this->blocos->iniciar();
        $this->assertSame('2026-12-14 12:00:00', $this->movimentacao('AR1-PRJ1'));
        $this->acoes->marcar($daTarefa, 'concluida');
        $this->assertSame('2026-12-14 13:00:00', $this->movimentacao('AR1-PRJ1'), 'A tarefa movimenta o item dono');
        $this->assertSame('a_fazer', $this->linha('SELECT status FROM tarefa')['status'], 'E o status dela não muda');
        $this->blocos->encerrar();
        $this->acoes->marcar($parada, 'nao_tocada');
        $this->acoes->marcar($daRotina, 'andou');
        $this->assertSame('2026-12-14 13:00:00', $this->movimentacao('AR1-AC1'));
        $this->assertSame(0, (int) $this->linha('SELECT COUNT(*) AS n FROM rotina_fechamento')['n'], 'A rotina não é fechada');
        $this->assertSame(2, $this->registros());
        $this->assertSame($daTarefa, (int) $this->linha('SELECT acao_pomodoro_id FROM registro_andamento ORDER BY id')['acao_pomodoro_id']);
    }

    public function testTrocarAMarcaETrocarDeIdeia(): void
    {
        $this->montarEsteira();
        $this->blocos->programar();
        $a = $this->acao('Escrever', 'bloco', ['item' => '#2']);
        $this->blocos->iniciar();
        $this->acoes->marcar($a, 'concluida');
        $this->assertNull($this->acoes->marcar($a, 'concluida')['auditoria_id'], 'Tocar duas vezes não repete');
        $this->blocos->encerrar();
        $this->acoes->marcar($a, 'andou');
        $this->assertSame(['bloco', 1], [$this->lugar($a), $this->registros()]);
        $this->acoes->marcar($a, 'nao_tocada');
        $this->assertSame(0, $this->registros());
        $this->assertTrue($this->blocos->fechar()['bloco']['sem_movimento']);
    }

    public function testSoItensQueRecebemMovimentoSeLigamAAcoesEOCodigoGravadoEOUnico(): void
    {
        $this->montarEsteira();
        $this->c->get(Areas::class)->criar(['nome' => 'Casa']);
        $this->c->get(Itens::class)->criar(['tipo' => 'agrupador', 'area' => 'AR1', 'nome' => 'Grupo']);
        $this->assertErro('codigo_nao_encontrado', fn () => $this->acao('x', 'roe', ['item' => 'AR1']));
        $this->assertErro('agrupador_sem_registro', fn () => $this->acao('x', 'roe', ['item' => 'AR1-PRJ2']));
        $this->assertErro('codigo_nao_encontrado', fn () => $this->acao('x', 'roe', ['item' => 'AR1-PRJ10']));
        $a = $this->acao('Escrever', 'roe', ['item' => 'AR001-PRJ001']);
        $this->assertSame(2, (int) $this->linha('SELECT item_esteira_id FROM acao')['item_esteira_id']);
        $this->c->get(Itens::class)->mover('AR1-PRJ1', ['area' => 'AR2']);
        $this->assertSame([2, 'AR2-PRJ1'], [$this->acoes->ver($a)['item']['codigo'], $this->acoes->ver($a)['item']['codigo_fragmentado']], 'Mover o item não quebra a ligação');
    }

    // ---------------------------------------------------------------- ROE

    public function testEspurgoEmLoteMantemOHistorico(): void
    {
        $a = $this->acao('Uma', 'roe');
        $b = $this->acao('Duas', 'roe');
        $c = $this->acao('No backlog', 'backlog_dia');
        $this->assertErro('nenhuma_acao_escolhida', fn () => $this->roe()->espurgar([]));
        $this->assertErro('so_no_roe', fn () => $this->roe()->espurgar([$a, $c]));
        $this->assertSame('roe', $this->lugar($a), 'Ou todas, ou nenhuma');
        $this->roe()->espurgar([$a, $b]);
        $this->assertSame([], $this->acoes->listar('roe'));
        $this->assertTrue($this->acoes->ver($a)['espurgada']);
        $this->acoes->mover($c, 'descartada');
        $this->assertFalse($this->acoes->ver($c)['espurgada'], 'Só o ROE tem espurgo');
        $this->acoes->desfazer($b);
        $this->assertSame(['roe', false], [$this->lugar($b), $this->acoes->ver($b)['espurgada']]);
    }

    public function testPromocaoATarefaEAProjetoNaoSeDesfaz(): void
    {
        $this->montarEsteira();
        $a = $this->acao('Escrever o prefácio', 'roe', ['energia' => 'media']);
        $b = $this->acao('Fazer um curso', 'roe');
        $this->assertErro('tarefa_sem_item_dono', fn () => $this->roe()->promover($a, ['tipo' => 'tarefa']));
        $this->assertErro('area_obrigatoria', fn () => $this->roe()->promover($b, ['tipo' => 'projeto']));
        $tarefa = $this->roe()->promover($a, ['tipo' => 'tarefa', 'item' => 'AR1-PRJ1']);
        $this->assertSame(['Escrever o prefácio', 'media', 'AR1-PRJ1-T2'], [$tarefa['criado']['texto'], $tarefa['criado']['energia'], $tarefa['criado']['codigo_fragmentado']]);
        $this->assertSame(['promovida', $tarefa['criado']['codigo']], [$tarefa['acao']['lugar'], $tarefa['acao']['promovida_para']['codigo']]);
        $projeto = $this->roe()->promover($b, ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Curso de violão']);
        $this->assertSame('AR1-PRJ2', $projeto['acao']['promovida_para']['codigo_fragmentado']);
        $this->assertErro('promocao_nao_se_desfaz', fn () => $this->acoes->desfazer($a));
        $this->assertErro('so_no_roe', fn () => $this->roe()->promover($a, ['tipo' => 'tarefa', 'item' => 'AR1-PRJ1']));
    }

    // ---------------------------------------------------------------- histórico e desfazer

    public function testTodoMovimentoFicaNoHistoricoEDesfazerCriaUmNovo(): void
    {
        $a = $this->acoes->capturar('Uma ideia')['acao']['id'];
        $this->acoes->mover($a, 'backlog_dia');
        $this->assertNull($this->acoes->mover($a, 'backlog_dia')['auditoria_id'], 'Ficar no lugar não é movimento');
        $this->entrarComo($this->conta, 'api');
        $this->assertSame('roe', $this->acoes->desfazer($a)['acao']['lugar']);
        $historico = $this->c->get(Movimentos::class)->historico($a);
        $this->assertSame([
            ['desfazer', 'backlog_dia', 'roe', 'api'],
            ['mover', 'roe', 'backlog_dia', 'tela'],
            ['nascer', null, 'roe', 'tela'],
        ], array_map(static fn ($m) => [$m['tipo'], $m['de'], $m['para'], $m['origem_registro']], $historico));
        $this->assertSame($historico[1]['id'], $historico[0]['desfaz_movimento_id']);
        $this->assertNotNull($historico[1]['desfeito_em']);

        $this->assertSame('descartada', $this->acoes->desfazer($a)['acao']['lugar'], 'Desfazer a captura não apaga a ação');
        $this->assertErro('nada_a_desfazer', fn () => $this->acoes->desfazer($a));
        $this->assertSame(1, (int) $this->linha('SELECT COUNT(*) AS n FROM acao')['n']);
    }

    public function testDesfazerAMarcaDesfazOMovimentoDoItem(): void
    {
        $this->montarEsteira();
        $this->blocos->programar();
        $this->relogio->avancar('+1 hour');
        $a = $this->acao('Escrever', 'bloco', ['item' => '#2']);
        $this->blocos->iniciar();
        $this->acoes->marcar($a, 'concluida');
        $this->acoes->desfazer($a);
        $this->assertSame(['bloco', 0, '2026-12-14 12:00:00'], [$this->lugar($a), $this->registros(), $this->movimentacao('AR1-PRJ1')]);
        $this->assertNull($this->blocos->aberto()['bloco']['acoes'][0]['marca']);

        // Num bloco já fechado, a ação volta para a próxima triagem e o bloco é recalculado.
        $this->acoes->marcar($a, 'concluida');
        $bloco = $this->encerrarEFechar();
        $this->assertFalse($bloco['sem_movimento']);
        $this->acoes->desfazer($a);
        $depois = $this->blocos->ver($bloco['id']);
        $this->assertSame([true, 'nao_tocada'], [$depois['sem_movimento'], $depois['acoes'][0]['marca']]);
        $this->assertSame([[$a], 0], [$this->naTriagem(), $this->registros()]);
    }

    public function testDesfazerNaTriagemDevolveAAcaoParaATriagem(): void
    {
        $this->blocos->programar();
        $a = $this->acao('Escrever');
        $this->blocos->iniciar();
        $this->encerrarEFechar([$a => 'nao_tocada']);
        $this->assertErro('bloco_ja_fechado', fn () => $this->acoes->desfazer($a));
        $this->blocos->programar();
        foreach (['bloco', 'backlog_dia', 'roe', 'descartada'] as $destino) {
            $this->acoes->triar($a, $destino);
            $this->assertSame([], $this->naTriagem(), $destino);
            $this->acoes->desfazer($a);
            $this->assertSame([$a], $this->naTriagem(), $destino);
        }
        $this->acoes->triar($a, 'bloco');
        $this->assertCount(1, $this->blocos->iniciar()['bloco']['acoes']);
    }

    public function testDesfazerDesdobramentoSoComAsFilhasIntactas(): void
    {
        $a = $this->acao('Grande', 'roe');
        $this->acoes->desdobrar($a, ['Um', 'Dois']);
        $this->acoes->desfazer($a);
        $acao = $this->acoes->ver($a);
        $this->assertSame(['roe', null], [$acao['lugar'], $acao['filhas']]);
        $this->assertSame([$a], array_column($this->acoes->listar('roe'), 'id'));

        $this->acoes->desdobrar($a, ['Três', 'Quatro']);
        $tres = $this->acoes->arvore($a)['arvore'][0]['id'];
        $this->acoes->mover($tres, 'backlog_dia');
        $this->assertErro('filhas_ja_mexidas', fn () => $this->acoes->desfazer($a));
        $this->assertSame('desdobrada', $this->lugar($a));
    }

    public function testDesfazerPelaAuditoriaSoValeParaOUltimoMovimento(): void
    {
        $a = $this->acao('Uma', 'roe');
        $primeiro = $this->acoes->mover($a, 'backlog_dia')['auditoria_id'];
        $segundo = $this->acoes->mover($a, 'roe')['auditoria_id'];
        $auditoria = $this->c->get(Auditoria::class);
        $this->assertErro('movimento_nao_e_o_ultimo', fn () => $auditoria->desfazer($primeiro));
        $auditoria->desfazer($segundo);
        $auditoria->desfazer($primeiro);
        $this->assertSame('roe', $this->lugar($a));
    }

    public function testCadaContaSoVeOQueESeu(): void
    {
        $a = $this->acao('Minha', 'roe');
        $this->blocos->programar();
        $recorrente = $this->recorrentes()->criar(['texto' => 'Limpar e-mails'])['recorrente']['id'];
        $vetor = $this->vetores()->definirDia(['uc' => 'Minha UC'])['vetores'][0]['id'];
        $this->entrarComo($this->criarConta('bia@exemplo.test', 'Bia'));
        $this->assertSame([[], [], null], [$this->acoes->listar('roe'), $this->recorrentes()->listar(), $this->blocos->aberto()['bloco']]);
        foreach ([
            fn () => $this->acoes->ver($a),
            fn () => $this->acoes->mover($a, 'descartada'),
            fn () => $this->acoes->desfazer($a),
            fn () => $this->acoes->desdobrar($a, ['x']),
            fn () => $this->roe()->espurgar([$a]),
            fn () => $this->recorrentes()->editar($recorrente, ['ativa' => false]),
            fn () => $this->vetores()->avaliar($vetor, 'atendi'),
            fn () => $this->c->get(Movimentos::class)->historico($a),
        ] as $chamada) {
            $this->assertErro('nao_encontrado', $chamada);
        }
        $this->assertErro('vetor_nao_encontrado', fn () => $this->acao('x', 'roe', ['vetores' => [['tipo' => 'uc', 'id' => $vetor]]]));
        $this->assertSame(1, $this->blocos->programar()['bloco']['sequencia_no_dia']);
    }

    private function movimentacao(string $codigo): string
    {
        return (string) $this->c->get(Itens::class)->porCodigo($codigo)['linha']['ultima_movimentacao'];
    }

    /** Quantos movimentos do Pomodoro valem (os desfeitos não). */
    private function registros(): int
    {
        return (int) $this->linha("SELECT COUNT(*) AS n FROM registro_andamento WHERE tipo = 'pomodoro' AND desfeito_em IS NULL")['n'];
    }
}
