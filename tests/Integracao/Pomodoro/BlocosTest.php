<?php

declare(strict_types=1);

namespace Tests\Integracao\Pomodoro;

/** Relógio, programação, triagem, execução, fechamento e pausas (regras 5 a 10, 12 a 16). */
final class BlocosTest extends CasoPomodoro
{
    public function testUmDiaCompletoEASobraDeOntemVoltaNaTriagem(): void
    {
        $email = $this->recorrentes()->criar(['texto' => 'Limpar e-mails'])['recorrente']['id'];
        $aberto = $this->blocos->programar();
        $this->assertSame(['programando', 1, '2026-12-14'], [$aberto['bloco']['estado'], $aberto['bloco']['sequencia_no_dia'], $aberto['bloco']['data']]);
        $this->assertSame(['Limpar e-mails'], array_column($aberto['bloco']['acoes'], 'texto'));
        $this->assertSame('recorrente', $aberto['bloco']['acoes'][0]['origem_inicial']);
        $recorrente = $aberto['bloco']['acoes'][0]['id'];

        $a = $this->acao('Escrever');
        $b = $this->acao('Ligar');
        $c = $this->acao('Arrumar');
        $this->blocos->iniciar();
        $fuga = $this->acoes->capturar('Comprar café')['acao'];
        $this->assertSame(['fuga', 'bloco'], [$fuga['origem_inicial'], $fuga['lugar']]);
        $this->acoes->marcar($a, 'concluida');
        $this->acoes->mover($recorrente, 'descartada');

        $this->relogio->avancar('+25 minutes');
        $this->blocos->encerrar();
        $faltando = $this->assertErro('marcas_pendentes', fn () => $this->blocos->fechar());
        $this->assertSame([$b, $c], $faltando->detalhes['acoes']);
        $bloco = $this->blocos->fechar([$b => 'andou', $c => 'nao_tocada'])['bloco'];
        $this->assertSame(['fechado', false, 'no_tempo'], [$bloco['estado'], $bloco['sem_movimento'], $bloco['encerramento']]);
        $this->assertSame('curta', $this->pausas()->iniciar()['pausa']['tipo']);
        $this->relogio->avancar('+5 minutes');
        $this->pausas()->encerrar();

        // 2º bloco: triagem obrigatória das não concluídas e da Fuga; sem recorrentes.
        $segundo = $this->blocos->programar();
        $this->assertSame([2, []], [$segundo['bloco']['sequencia_no_dia'], $segundo['bloco']['acoes']]);
        $this->assertSame([$b, $c, $fuga['id']], array_column($segundo['triagem'], 'id'));
        $this->assertErro('triagem_pendente', fn () => $this->blocos->iniciar());
        $this->assertErro('triagem_pendente', fn () => $this->acao('Outra'));
        $this->acoes->triar($b, 'bloco');
        $this->acoes->triar($c, 'backlog_dia');
        $this->assertErro('triagem_pendente', fn () => $this->blocos->iniciar());
        $this->acoes->triar($fuga['id'], 'bloco');
        $this->assertErro('acao_nao_esta_na_triagem', fn () => $this->acoes->triar($b, 'roe'));
        $bloco = $this->blocos->iniciar()['bloco'];
        $this->assertSame([['programada', false], ['programada', false]], array_map(static fn ($x) => [$x['origem'], $x['nasceu_fuga']], $bloco['acoes']),
            'A fuga trazida para o bloco seguinte entra como Programada');
        $this->encerrarEFechar([$b => 'nao_tocada', $fuga['id'] => 'nao_tocada']);

        // No dia seguinte: sobras do último bloco e do Backlog de ontem, e as recorrentes de novo.
        $this->relogio->definir('2026-12-15 11:00:00');
        $amanha = $this->blocos->programar();
        $this->assertSame([$b, $c, $fuga['id']], array_column($amanha['triagem'], 'id'));
        $this->assertSame(['Limpar e-mails'], array_column($amanha['bloco']['acoes'], 'texto'));
        $this->assertSame(1, $amanha['bloco']['sequencia_no_dia']);
        $this->recorrentes()->editar($email, ['ativa' => false]);
    }

    public function testBlocoSemMovimentoESemLimiteMinimoDeAcoes(): void
    {
        $this->blocos->programar();
        $a = $this->acao('Escrever');
        $this->blocos->iniciar();
        $this->acoes->capturar('Uma ideia');
        $this->assertTrue($this->encerrarEFechar([$a => 'nao_tocada'])['sem_movimento']);
    }

    public function testEncerrarAntesNoTempoEEstendido(): void
    {
        foreach ([['+10 minutes', 'antes'], ['+25 minutes', 'no_tempo'], ['+1545 seconds', 'no_tempo'], ['+40 minutes', 'estendido']] as [$passa, $esperado]) {
            $this->blocos->programar();
            $this->blocos->iniciar();
            $this->relogio->avancar($passa);
            $this->assertSame($esperado, $this->encerrarEFechar()['encerramento'], $passa);
        }
    }

    public function testEstenderMudaOFimPrevistoENuncaEncerraSozinho(): void
    {
        $this->parametros()->editar(['x_execucao_min' => 50]);
        $this->blocos->programar();
        $bloco = $this->blocos->iniciar()['bloco'];
        $this->assertSame([50, '2026-12-14T09:50:00-03:00'], [$bloco['minutos_previstos'], $bloco['fim_previsto']]);
        $this->assertSame('2026-12-14T10:00:00-03:00', $this->blocos->estender(10)['bloco']['fim_previsto']);
        $this->relogio->avancar('+2 hours');
        $this->assertSame('2026-12-14T11:05:00-03:00', $this->blocos->estender(5)['bloco']['fim_previsto'], 'Depois do tempo, conta de agora');
        $this->assertSame('em_execucao', $this->blocos->aberto()['bloco']['estado']);
        $this->assertErro('valor_fora_da_faixa', fn () => $this->blocos->estender(0));
    }

    public function testBlocoEsquecidoAbertoPertenceAoDiaEmQueComecouEAceitaAHoraEmQueParou(): void
    {
        $this->blocos->programar();
        $a = $this->acao('Escrever');
        $this->blocos->iniciar();
        $this->relogio->definir('2026-12-15 12:00:00');
        $this->assertErro('bloco_em_curso', fn () => $this->blocos->programar());
        $this->assertErro('hora_fora_do_periodo', fn () => $this->blocos->encerrar('2026-12-14T08:00'));
        $this->assertErro('hora_fora_do_periodo', fn () => $this->blocos->encerrar('2026-12-15T09:01'));
        $this->assertErro('hora_nao_reconhecida', fn () => $this->blocos->encerrar('ontem'));
        $bloco = $this->blocos->encerrar('2026-12-14T09:20')['bloco'];
        $this->assertSame(['2026-12-14', '2026-12-14T09:20:00-03:00', 'antes'], [$bloco['data'], $bloco['fim_real'], $bloco['encerramento']]);
        $this->blocos->fechar([$a => 'andou']);
        $this->assertSame(1, $this->blocos->programar()['bloco']['sequencia_no_dia']);
    }

    public function testProgramacaoAbertaNaViradaDoDiaPassaParaHojeSemRepetirRecorrentes(): void
    {
        $this->recorrentes()->criar(['texto' => 'Limpar e-mails']);
        $id = $this->blocos->programar()['bloco']['id'];
        $this->acao('Escrever');
        $guardada = $this->acao('Para mais tarde', 'backlog_dia');
        $this->relogio->definir('2026-12-15 11:00:00');
        $this->assertErro('triagem_pendente', fn () => $this->blocos->iniciar());
        $aberto = $this->blocos->programar();
        $this->assertSame([$id, '2026-12-15'], [$aberto['bloco']['id'], $aberto['bloco']['data']]);
        $this->assertSame(['Limpar e-mails', 'Escrever'], array_column($aberto['bloco']['acoes'], 'texto'));
        $this->assertSame([$guardada], array_column($aberto['triagem'], 'id'));
    }

    public function testUmBlocoOuPausaPorVez(): void
    {
        $this->assertErro('sem_programacao', fn () => $this->blocos->iniciar());
        $this->assertErro('sem_bloco_para_pausa', fn () => $this->pausas()->iniciar());
        $this->assertErro('sem_bloco_aberto', fn () => $this->acao('Sem bloco'));
        $this->blocos->programar();
        $this->assertSame($this->blocos->programar()['bloco']['id'], $this->blocos->programar()['bloco']['id'], 'Retoma a mesma programação');
        $this->blocos->iniciar();
        $this->assertErro('bloco_em_curso', fn () => $this->blocos->iniciar());
        $this->assertErro('bloco_em_curso', fn () => $this->pausas()->iniciar());
        $this->blocos->encerrar();
        $this->assertErro('bloco_a_fechar', fn () => $this->blocos->programar());
        $this->blocos->fechar();
        $this->pausas()->iniciar();
        $this->assertErro('pausa_em_curso', fn () => $this->pausas()->iniciar());
        $this->blocos->programar();
        $this->assertErro('pausa_em_curso', fn () => $this->blocos->iniciar());
        $this->pausas()->encerrar();
        $this->assertErro('pausa_ja_feita', fn () => $this->pausas()->iniciar());
        $this->assertErro('sem_pausa_em_curso', fn () => $this->pausas()->encerrar());
        $this->blocos->iniciar();
    }

    public function testDescansoLongoACadaNBlocos(): void
    {
        $this->parametros()->editar(['n_blocos_ate_descanso' => 2, 'z_descanso_min' => 20]);
        $tipos = [];
        for ($i = 0; $i < 4; $i++) {
            $this->blocos->programar();
            $this->blocos->iniciar();
            $this->encerrarEFechar();
            $pausa = $this->pausas()->iniciar()['pausa'];
            $tipos[] = [$pausa['tipo'], $pausa['minutos_previstos']];
            $this->pausas()->estender(3);
            $this->relogio->avancar('+30 minutes');
            $this->assertSame('estendido', $this->pausas()->encerrar()['pausa']['encerramento']);
        }
        $this->assertSame([['curta', 5], ['longa', 20], ['curta', 5], ['longa', 20]], $tipos);
    }

    public function testAProgramacaoMudaDuranteAExecucaoEAFugaVemParaOMesmoBloco(): void
    {
        $this->blocos->programar();
        $a = $this->acao('Escrever');
        $this->blocos->iniciar();
        $b = $this->acao('Entrou no meio');
        $this->acoes->mover($a, 'backlog_dia');
        $fuga = $this->acoes->capturar('Pesquisar passagem')['acao']['id'];
        $this->assertErro('acao_nao_programada', fn () => $this->acoes->marcar($fuga, 'concluida'));
        $this->acoes->mover($fuga, 'bloco');
        $acoes = $this->blocos->aberto()['bloco']['acoes'];
        $this->assertSame([[$b, 'programada', false], [$fuga, 'programada', true]], array_map(static fn ($x) => [$x['id'], $x['origem'], $x['nasceu_fuga']], $acoes));
        $this->assertErro('marca_so_no_fechamento', fn () => $this->acoes->marcar($fuga, 'andou'));
        $this->acoes->marcar($fuga, 'concluida');
        $this->blocos->encerrar();
        $this->assertErro('bloco_a_fechar', fn () => $this->acoes->mover($b, 'roe'));
        $this->assertErro('acao_fora_do_bloco', fn () => $this->acoes->marcar($a, 'andou'));
        $this->acoes->marcar($b, 'andou');
        $this->blocos->fechar();
    }

    public function testCapturaForaDaExecucaoVaiParaORoe(): void
    {
        $captura = $this->acoes->capturar('Aprender violão')['acao'];
        $this->assertSame(['captura', 'roe', null], [$captura['origem_inicial'], $captura['lugar'], $captura['energia']]);
        $this->blocos->programar();
        $this->assertSame('roe', $this->acoes->capturar('Durante a programação')['acao']['lugar']);
        $this->blocos->iniciar();
        $this->blocos->encerrar();
        $this->assertSame('roe', $this->acoes->capturar('Durante o fechamento')['acao']['lugar']);
        $this->assertErro('texto_obrigatorio', fn () => $this->acoes->capturar('  '));
    }
}
