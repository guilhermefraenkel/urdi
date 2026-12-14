<?php

declare(strict_types=1);

namespace Tests\Integracao\Esteira;

use App\Services\Esteira\Auditoria;
use App\Services\Esteira\FonteDeBusca;
use App\Services\Esteira\FonteDeMovimentacao;
use App\Services\Esteira\Itens;
use App\Services\Esteira\Filas;
use App\Services\Esteira\Registro;
use App\Services\Esteira\Rotinas;
use App\Suporte\Contexto;
use App\Suporte\Eventos\Eventos;
use DateTimeImmutable;
use DateTimeZone;
use Tests\CasoDeTesteBanco;

/**
 * Critério 16: os pontos de encaixe para Pomodoro, anotações, Drive, métricas e migração existem.
 */
final class GanchosTest extends CasoDeTesteBanco
{
    private int $conta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conta = $this->criarConta();
        $this->ok($this->apiJson('POST', '/areas', $this->token($this->conta), ['nome' => 'Trabalho']), 201);
    }

    public function testEventosDeDominioParaODriveEUmPontoUnicoParaAsMetricas(): void
    {
        $app = $this->app();
        $eventos = $app->getContainer()->get(Eventos::class);
        $doDrive = [];
        $todos = [];
        foreach (['item.criado', 'item.renomeado', 'item.movido', 'item.encerrado', 'tarefa.criada'] as $nome) {
            $eventos->ouvir($nome, function (string $evento, array $dados) use (&$doDrive): void {
                $doDrive[] = $evento . ' ' . $dados['codigo_fragmentado'];
            });
        }
        $eventos->ouvirTudo(function (string $evento) use (&$todos): void {
            $todos[] = $evento;
        });

        $token = $this->token($this->conta);
        $chamar = fn (string $metodo, string $caminho, array $corpo = []) => $app->handle(
            $this->pedido($metodo, '/api/v1' . $caminho, ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token], $corpo, false)
        );
        $this->ok($chamar('POST', '/areas', ['nome' => 'Casa']), 201);
        $this->ok($chamar('POST', '/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Mudança']), 201);
        $this->ok($chamar('PATCH', '/itens/AR1-PRJ1', ['nome' => 'Mudança de casa']));
        $this->ok($chamar('POST', '/tarefas', ['item' => 'AR1-PRJ1', 'texto' => 'Caixas']), 201);
        $this->ok($chamar('POST', '/itens/AR1-PRJ1/mover', ['area' => 'AR2']));
        $this->ok($chamar('POST', '/itens/AR2-PRJ1/status', ['status' => 'encerrado', 'decisao_tarefas' => 'manter']));

        $this->assertSame([
            'item.criado AR1-PRJ1',
            'item.renomeado AR1-PRJ1',
            'tarefa.criada AR1-PRJ1-T1',
            'item.movido AR2-PRJ1',
            'item.encerrado AR2-PRJ1',
        ], $doDrive);
        $this->assertContains('area.criada', $todos);
        $this->assertContains('item.movimentado', $todos, 'O recálculo da nota (Fase 4) se pendura aqui');
    }

    public function testNovaFonteDeMovimentacaoSemMudarONucleo(): void
    {
        $fonte = new class implements FonteDeMovimentacao {
            public function maisRecente(int $contaId, int $itemId): ?DateTimeImmutable
            {
                return new DateTimeImmutable('2027-01-05 15:00:00', new DateTimeZone('UTC'));
            }
        };
        $app = $this->app([], ['esteira.fontes_movimentacao' => [$fonte]]);
        $resposta = $app->handle($this->pedido('POST', '/api/v1/itens', ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $this->token($this->conta)],
            ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Diário'], false));
        $this->assertSame('2027-01-05T12:00:00-03:00', $this->ok($resposta, 201)['dados']['ultima_movimentacao']);
    }

    public function testNovaFonteDeBusca(): void
    {
        $this->ok($this->apiJson('POST', '/itens', $this->token($this->conta), ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Diário']), 201);
        $fonte = new class implements FonteDeBusca {
            public function buscar(int $contaId, string $texto, int $limite): array
            {
                return $texto === 'anotação secreta' ? [['tipo' => 'item', 'id' => 1, 'trecho' => '...uma anotação secreta...']] : [];
            }
        };
        $app = $this->app([], ['esteira.fontes_busca' => [$fonte]]);
        $resposta = $app->handle($this->pedido('GET', '/api/v1/buscar?q=' . rawurlencode('anotação secreta'), ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $this->token($this->conta)], null, false));
        $achado = $this->ok($resposta)['dados'][0];
        $this->assertSame(['item', 'AR1-AC1', '...uma anotação secreta...'], [$achado['tipo'], $achado['codigo_fragmentado'], $achado['trecho']]);
    }

    public function testPomodoroGravaMovimentoPeloServicoInternoEModulosRegistramDesfazer(): void
    {
        $this->ok($this->apiJson('POST', '/itens', $this->token($this->conta), ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Livro']), 201);
        $container = $this->app()->getContainer();
        $contexto = $container->get(Contexto::class);
        $contexto->contaId = $this->conta;
        $contexto->origemRegistro = 'tela';

        $this->relogio->avancar('+2 days');
        $resultado = $container->get(Registro::class)->registrarPomodoro('#2', 77);
        $this->assertSame('pomodoro', $resultado['registro']['tipo']);
        $linha = $this->linha('SELECT * FROM registro_andamento');
        $this->assertSame(77, (int) $linha['acao_pomodoro_id']);
        $item = $container->get(Itens::class)->porCodigo('AR1-PRJ1')['linha'];
        $this->assertSame('2026-12-16 12:00:00', $item['ultima_movimentacao']);

        // Um módulo ensina a desfazer a sua ação; as demais continuam recusadas.
        $auditoria = $container->get(Auditoria::class);
        $desfeitos = [];
        $auditoria->registrarDesfazivel('pomodoro', function (array $linha) use (&$desfeitos): void {
            $desfeitos[] = $linha['depois']['acao_pomodoro_id'];
        });
        $auditoria->desfazer($resultado['auditoria_id']);
        $this->assertSame([77], $desfeitos);
    }

    public function testPomodoroFechaRotinaPeloCodigoUnicoEConsultaAFila(): void
    {
        $token = $this->token($this->conta);
        $this->ok($this->apiJson('POST', '/itens', $token, ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'Planejamento']), 201);
        $rotina = $this->ok($this->apiJson('POST', '/rotinas', $token, ['ac' => 'AR1-AC1', 'nome' => 'Planejar a semana',
            'frequencia_tipo' => 'semanal_no_dia', 'frequencia_parametro' => 'seg', 'proxima_realizacao' => '2026-12-14']), 201)['dados'];
        $container = $this->app()->getContainer();
        $contexto = $container->get(Contexto::class);
        $contexto->contaId = $this->conta;
        $contexto->origemRegistro = 'tela';

        $fila = $container->get(Filas::class)->tarefas([], false);
        $this->assertSame('Planejar a semana', $fila['dados'][0]['nome']);
        $fechada = $container->get(Rotinas::class)->fechar('#' . $rotina['codigo'], ['status' => 'feito']);
        $this->assertSame('2026-12-21T00:00:00-03:00', $fechada['proxima_realizacao']);
        $this->assertSame('tela', $this->linha('SELECT origem_registro FROM rotina_fechamento')['origem_registro']);
    }

    public function testImportacaoPodeDarOsNumerosEOutrasPortasNao(): void
    {
        $container = $this->app()->getContainer();
        $contexto = $container->get(Contexto::class);
        $contexto->contaId = $this->conta;
        $contexto->origemRegistro = 'importacao';
        $itens = $container->get(Itens::class);
        $this->assertSame('AR1-PRJ9', $itens->criar(['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Da planilha', 'numero' => 9])['item']['codigo_fragmentado']);
        $this->assertSame('importacao', $this->linha('SELECT origem_registro FROM item')['origem_registro']);
        $this->assertSame('AR1-PRJ10', $itens->criar(['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Seguinte'])['item']['codigo_fragmentado']);

        $this->assertSame('campo_desconhecido', $this->erro($this->apiJson('POST', '/itens', $this->token($this->conta), ['tipo' => 'ac', 'area' => 'AR1', 'nome' => 'X', 'numero' => 5]), 422));
    }
}
