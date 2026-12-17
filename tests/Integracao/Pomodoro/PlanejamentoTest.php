<?php

declare(strict_types=1);

namespace Tests\Integracao\Pomodoro;

use App\Services\Esteira\Areas;
use App\Services\Esteira\Itens;
use App\Services\Esteira\Rotinas;

/** {MS}, UC e 3ATV, rotinas que o planejamento fecha, parâmetros e Ações Recorrentes (regras 1 a 4). */
final class PlanejamentoTest extends CasoPomodoro
{
    public function testMetaDaSemanaEODesfechoNaSemanaAQuePertence(): void
    {
        $this->relogio->definir('2026-12-16 12:00:00');
        $semana = $this->vetores()->definirMs(['texto' => 'Cuidar da casa'])['semana'];
        $this->assertSame(['2026-12-14', 'em_aberto'], [$semana['inicio'], $semana['desfecho']]);
        $this->assertErro('ms_ja_definida', fn () => $this->vetores()->definirMs(['texto' => 'Outra']));
        $this->assertErro('semana_em_curso', fn () => $this->vetores()->avaliarMs('concluida'));

        // Domingo à noite em São Paulo ainda é a mesma semana, embora já seja segunda em UTC.
        $this->relogio->definir('2026-12-21 02:00:00');
        $this->assertErro('semana_em_curso', fn () => $this->vetores()->avaliarMs('concluida'));

        $this->relogio->definir('2026-12-21 12:00:00');
        $this->assertSame('Cuidar da casa', $this->vetores()->semanaAtual()['a_avaliar']['texto']);
        $this->assertErro('semana_anterior_sem_desfecho', fn () => $this->vetores()->definirMs(['texto' => 'Nova']));
        $this->assertSame('2026-12-14', $this->vetores()->avaliarMs('concluida')['semana']['inicio']);
        $this->assertErro('sem_ms_para_manter', fn () => $this->vetores()->definirMs(['manter' => true]));
        $this->vetores()->avaliarMs('mantida');
        $this->assertErro('ms_mantida', fn () => $this->vetores()->definirMs(['texto' => 'Nova']));
        $seguinte = $this->vetores()->definirMs(['manter' => true])['semana'];
        $this->assertSame(['2026-12-21', $semana['meta_id']], [$seguinte['inicio'], $seguinte['meta_id']]);
        $this->assertErro('semana_ja_seguiu', fn () => $this->vetores()->avaliarMs('abandonada'));
    }

    public function testUcE3AtvComAvaliacaoPorElemento(): void
    {
        $this->assertErro('uc_obrigatoria', fn () => $this->vetores()->definirDia(['atividades' => ['Pagar contas']]));
        $this->assertErro('atividades_demais', fn () => $this->vetores()->definirDia(['uc' => 'x', 'atividades' => ['1', '2', '3', '4']]));
        $vetores = $this->vetores()->definirDia(['uc' => 'Fazer o jantar', 'atividades' => [['texto' => 'Comprar a carne', 'ligada_a_uc' => true], 'Pagar contas']])['vetores'];
        $this->assertSame([['uc', 1, null], ['atv', 1, $vetores[0]['id']], ['atv', 2, null]], array_map(static fn ($v) => [$v['tipo'], $v['ordem'], $v['uc_id']], $vetores));
        $this->assertSame('Jantar de aniversário', $this->vetores()->definirDia(['uc' => 'Jantar de aniversário'])['vetores'][0]['texto']);
        $this->assertCount(3, $this->vetores()->doDia('2026-12-14'));

        $this->relogio->definir('2026-12-15 12:00:00');
        $erro = $this->assertErro('vetores_sem_avaliacao', fn () => $this->vetores()->definirDia(['uc' => 'Nova']));
        $this->assertSame(array_column($vetores, 'id'), $erro->detalhes['vetores']);
        foreach (['atendi', 'parcial', 'nao_atendi'] as $i => $avaliacao) {
            $this->assertSame($avaliacao, $this->vetores()->avaliar($vetores[$i]['id'], $avaliacao)['vetor']['avaliacao']);
        }
        $this->vetores()->definirDia(['uc' => 'Nova']);
    }

    public function testNoFimDeSemanaAUcEOpcional(): void
    {
        $this->relogio->definir('2026-12-19 15:00:00');
        $this->assertSame('atv', $this->vetores()->definirDia(['atividades' => ['Passear']])['vetores'][0]['tipo']);
        $this->relogio->definir('2026-12-21 15:00:00');
        $this->assertSame(['Passear'], array_column($this->vetores()->aAvaliar(), 'texto'), 'Só o que foi definido pede avaliação');
    }

    public function testPlanejarFechaAsRotinasIndicadasUmaVezSo(): void
    {
        $this->c->get(Areas::class)->criar(['nome' => 'Pessoal']);
        $this->c->get(Itens::class)->criar(['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Planejamento']);
        $rotinas = $this->c->get(Rotinas::class);
        $semanal = $rotinas->criar(['ac' => 'AR1-AC1', 'nome' => 'Avaliar a {MS}', 'frequencia_tipo' => 'semanal_no_dia', 'frequencia_parametro' => 'seg', 'proxima_realizacao' => '2026-12-14'])['rotina'];
        $diaria = $rotinas->criar(['ac' => 'AR1-AC1', 'nome' => 'Definir UC', 'frequencia_tipo' => 'diaria', 'proxima_realizacao' => '2026-12-14'])['rotina'];
        $this->assertErro('codigo_nao_encontrado', fn () => $this->parametros()->editar(['rotina_planejamento_diario' => 'AR1-AC1']));
        $this->parametros()->editar(['rotina_planejamento_semanal' => 'AR001-AC001-R001', 'rotina_planejamento_diario' => '#' . $diaria['codigo']]);

        $this->assertSame($semanal['codigo'], $this->vetores()->definirMs(['texto' => 'Meta'])['rotina_fechada']);
        $this->assertSame($diaria['codigo'], $this->vetores()->definirDia(['uc' => 'UC'])['rotina_fechada']);
        $this->assertNull($this->vetores()->definirDia(['uc' => 'UC melhor'])['rotina_fechada'], 'Já saiu da fila');
        $this->assertSame(2, (int) $this->linha("SELECT COUNT(*) AS n FROM rotina_fechamento WHERE status = 'feito'")['n']);

        $this->parametros()->editar(['rotina_planejamento_diario' => null]);
        $this->assertNull($this->parametros()->obter()['rotina_planejamento_diario']);
    }

    public function testParametrosTemPadraoEFaixas(): void
    {
        $this->assertSame(['x_execucao_min' => 25, 'y_pausa_min' => 5, 'z_descanso_min' => 15, 'n_blocos_ate_descanso' => 4,
            'rotina_planejamento_semanal' => null, 'rotina_planejamento_diario' => null], $this->parametros()->obter());
        $this->assertSame(40, $this->parametros()->editar(['x_execucao_min' => 40])['parametros']['x_execucao_min']);
        $this->assertSame([40, 7], array_values(array_intersect_key($this->parametros()->editar(['y_pausa_min' => 7])['parametros'], ['x_execucao_min' => 1, 'y_pausa_min' => 1])));
        $this->assertErro('valor_fora_da_faixa', fn () => $this->parametros()->editar(['n_blocos_ate_descanso' => 0]));
        $this->assertErro('campo_desconhecido', fn () => $this->parametros()->editar(['tempo_por_acao' => 3]));
    }

    public function testRecorrentesNaOrdemSoAsAtivasEComHeranca(): void
    {
        $this->montarEsteira();
        $a = $this->recorrentes()->criar(['texto' => 'E-mails', 'energia' => 'baixa'])['recorrente']['id'];
        $b = $this->recorrentes()->criar(['texto' => 'Agenda', 'item' => 'AR1-PRJ1'])['recorrente']['id'];
        $c = $this->recorrentes()->criar(['texto' => 'Desligada'])['recorrente']['id'];
        $this->recorrentes()->editar($c, ['ativa' => false]);
        $this->assertErro('ordem_das_recorrentes_incompleta', fn () => $this->recorrentes()->reordenar([$b, $a]));
        $this->recorrentes()->reordenar([$b, $a, $c]);
        $acoes = $this->blocos->programar()['bloco']['acoes'];
        $this->assertSame([['Agenda', null, 2], ['E-mails', 'baixa', null]], array_map(static fn ($x) => [$x['texto'], $x['energia'], $x['item']['codigo'] ?? null], $acoes));

        // Descartada no dia: não volta hoje, e continua ativa para amanhã.
        $this->acoes->mover($acoes[1]['id'], 'descartada');
        $this->assertCount(1, $this->blocos->programar()['bloco']['acoes']);
        $this->assertTrue($this->recorrentes()->listar()[1]['ativa']);
    }
}
