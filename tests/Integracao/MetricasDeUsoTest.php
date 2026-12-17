<?php

declare(strict_types=1);

namespace Tests\Integracao;

use App\Aplicacao;
use App\Services\Metricas\BancoDeMetricas;
use App\Services\Pomodoro\Vetores;
use App\Suporte\Eventos\Eventos;
use PDO;
use RuntimeException;
use Tests\CasoDeTesteBanco;

/** O registro de uso: só o combinado, com pseudônimo, sem texto da pessoa, e só de quem deixa. */
final class MetricasDeUsoTest extends CasoDeTesteBanco
{
    private const DA_PESSOA = ['Segredo', 'AR1', 'PRJ1', 'ana@exemplo.test', 'Ana'];

    private int $conta;
    /** @var array{token: string, id: int} */
    private array $sessao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conta = $this->criarConta();
        $this->sessao = $this->abrirSessao($this->conta);
    }

    /** @param array<string, mixed> $corpo @return array<string, mixed> */
    private function gravar(string $caminho, array $corpo = [], int $status = 200, string $metodo = 'POST'): array
    {
        return $this->ok($this->appJson($metodo, $caminho, $this->sessao, $corpo), $status);
    }

    /** @return list<array{0: string, 1: array<string, mixed>}> com as propriedades em ordem alfabética */
    private function eventos(): array
    {
        return array_map(static function (array $l): array {
            $propriedades = $l['propriedades'] === null ? [] : json_decode($l['propriedades'], true);
            ksort($propriedades);
            return [$l['evento'], $propriedades];
        }, $this->metricas->query('SELECT evento, propriedades FROM evento_recente ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
    }

    private function umPoucoDeTudo(): void
    {
        $this->gravar('/areas', ['nome' => 'Segredo área'], 201);
        $this->gravar('/itens', ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Segredo projeto'], 201);
        $this->gravar('/pomodoro/parametros', ['x_execucao_min' => 30], 200, 'PATCH');
        $this->gravar('/pomodoro/semana', ['texto' => 'Segredo meta'], 201);
        $this->gravar('/pomodoro/dia', ['uc' => 'Segredo uc', 'atividades' => ['Segredo atv']]);
        $this->gravar('/pomodoro/capturar', ['texto' => 'Segredo ideia'], 201);
        $this->gravar('/pomodoro/bloco/programar');
        $mae = $this->gravar('/pomodoro/acoes', ['texto' => 'Segredo ação', 'item' => 'AR1-PRJ1'], 201)['dados']['id'];
        $this->gravar("/pomodoro/acoes/{$mae}/desdobrar", ['filhas' => ['Segredo parte']], 201);
        $this->gravar('/pomodoro/bloco/iniciar');
        $this->gravar('/pomodoro/capturar', ['texto' => 'Segredo fuga'], 201);
        $engano = $this->gravar('/pomodoro/capturar', ['texto' => 'Segredo engano'], 201);
        $this->gravar('/desfazer', ['auditoria_id' => $engano['auditoria_id']]);
        $this->relogio->avancar('+10 minutes');
        $this->gravar('/pomodoro/bloco/encerrar');
        $parte = $this->ok($this->appJson('GET', "/pomodoro/acoes/{$mae}", $this->sessao))['dados']['arvore'][0]['id'];
        $this->gravar('/pomodoro/bloco/fechar', ['marcas' => [$parte => 'nao_tocada']]);
        $this->gravar('/pomodoro/pausa/iniciar', [], 201);
        $this->gravar('/pomodoro/pausa/encerrar');
        $this->gravar('/pomodoro/bloco/programar');
        foreach ($this->ok($this->appJson('GET', '/pomodoro', $this->sessao))['dados']['triagem'] as $acao) {
            $this->gravar("/pomodoro/acoes/{$acao['id']}/triar", ['destino' => 'roe']);
        }
        $this->gravar("/pomodoro/acoes/{$parte}/desfazer");
        $this->assertSame(200, $this->tela('GET', '/pomodoro/roe?energia=alta', [], $this->sessao)->getStatusCode());
        $this->assertSame(200, $this->tela('GET', '/pomodoro/resumo', [], $this->sessao)->getStatusCode());
    }

    public function testRegistraOsEventosComPseudonimoESemNadaDaPessoa(): void
    {
        $this->umPoucoDeTudo();
        $this->assertSame([
            ['pomodoro.parametros_alterados', ['n_blocos_ate_descanso' => 4, 'x_execucao_min' => 30, 'y_pausa_min' => 5, 'z_descanso_min' => 15]],
            ['pomodoro.ms_definida', ['mantida' => false]],
            ['pomodoro.uc_definida', []],
            ['pomodoro.captura', ['dentro_do_bloco' => false]],
            ['pomodoro.acao_desdobrada', []],
            ['pomodoro.bloco_iniciado', []],
            ['pomodoro.captura', ['dentro_do_bloco' => true]],
            ['pomodoro.captura', ['dentro_do_bloco' => true]],
            ['pomodoro.desfazer', []],
            ['pomodoro.bloco_encerrado', ['encerramento' => 'antes']],
            ['pomodoro.pausa_encerrada', ['encerramento' => 'antes', 'tipo' => 'curta']],
            ['pomodoro.triagem_concluida', []],
            ['pomodoro.desfazer', []],
            ['pomodoro.filtro_energia', ['energia' => 'alta']],
            ['pomodoro.fechamento_dia_aberto', []],
        ], $this->eventos());

        $tudo = json_encode($this->metricas->query('SELECT * FROM evento_recente')->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
        foreach (self::DA_PESSOA as $texto) {
            $this->assertStringNotContainsString($texto, $tudo);
        }
        $pseudonimos = $this->metricas->query('SELECT DISTINCT pseudonimo FROM evento_recente')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(1, $pseudonimos);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $pseudonimos[0]);
        $this->assertSame($pseudonimos[0], $this->metricas->query("SELECT pseudonimo FROM pseudonimo WHERE conta_id = {$this->conta}")->fetchColumn());
    }

    public function testDesligadaNadaEGravadoEAEscolhaESoPelasTelas(): void
    {
        $desligar = ['ajudar_melhorar' => false];
        $this->assertSame($desligar, $this->gravar('/preferencias/privacidade', $desligar, 200, 'PATCH')['dados']);
        $this->assertSame('nada_mudou', $this->gravar('/preferencias/privacidade', $desligar, 200, 'PATCH')['avisos'][0]['codigo']);
        $this->umPoucoDeTudo();
        $this->assertSame([], $this->eventos());
        $this->assertSame(0, (int) $this->metricas->query('SELECT COUNT(*) FROM pseudonimo')->fetchColumn());

        $this->gravar('/preferencias/privacidade', ['ajudar_melhorar' => true], 200, 'PATCH');
        $this->gravar('/pomodoro/capturar', ['texto' => 'Segredo'], 201);
        $this->assertCount(1, $this->eventos());

        $token = $this->token($this->conta);
        $this->assertSame(404, $this->apiJson('PATCH', '/preferencias/privacidade', $token, $desligar)->getStatusCode());
        $this->assertSame(403, $this->appJson('PATCH', '/preferencias/privacidade', $this->sessao, $desligar, [], false)->getStatusCode());
        $this->assertArrayNotHasKey('ajudar_melhorar', $this->ok($this->apiJson('GET', '/preferencias', $token))['dados']);
    }

    public function testSoPassaOQueOCatalogoCombina(): void
    {
        $eventos = $this->servico(Eventos::class);
        $eventos->emitir('item.criado', ['conta_id' => $this->conta, 'nome' => 'Segredo']);
        $eventos->emitir('pomodoro.bloco_iniciado', ['nome' => 'sem conta']);
        $eventos->emitir('pomodoro.bloco_encerrado', ['conta_id' => $this->conta, 'encerramento' => 'Segredo', 'texto' => 'Segredo']);
        $eventos->emitir('pomodoro.parametros_alterados', ['conta_id' => $this->conta, 'x_execucao_min' => 9999, 'y_pausa_min' => '5']);
        $this->assertSame([['pomodoro.bloco_encerrado', []], ['pomodoro.parametros_alterados', []]], $this->eventos());
    }

    public function testOCatalogoSoTemCodigosNeutros(): void
    {
        foreach (require Aplicacao::raiz() . '/config/metricas.php' as $evento => $propriedades) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $evento);
            foreach ($propriedades as $nome => $regra) {
                $this->assertTrue($regra === 'sim_nao' || (is_array($regra) && $regra !== []), "{$evento}: {$nome}");
            }
        }
    }

    public function testSemOBancoDeMetricasAVidaSegue(): void
    {
        $fora = new BancoDeMetricas(['ativas' => true, 'host' => '127.0.0.1', 'porta' => 1, 'banco' => 'nao_existe', 'usuario' => 'x', 'senha' => '']);
        $resposta = $this->app(['caminhos' => ['logs' => sys_get_temp_dir()]], [BancoDeMetricas::class => $fora])
            ->handle($this->comToken('POST', '/pomodoro/capturar', ['texto' => 'Segue']));
        $this->ok($resposta, 201);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM acao')->fetchColumn());
    }

    public function testErroTecnicoFicaSemMensagemESemPseudonimoDeQuemNaoDeixa(): void
    {
        $quebrar = fn (): int => $this->app(
            ['caminhos' => ['logs' => sys_get_temp_dir()]],
            [Vetores::class => static fn () => throw new RuntimeException('Segredo da pessoa')],
        )->handle($this->comToken('GET', '/pomodoro/dia', null))->getStatusCode();
        $this->assertSame(500, $quebrar());
        $this->pdo->exec('UPDATE preferencia SET ajudar_melhorar = 0');
        $this->assertSame(500, $quebrar());
        $erros = $this->metricas->query('SELECT * FROM erro_tecnico ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $this->assertCount(2, $erros);
        $this->assertNotNull($erros[0]['pseudonimo']);
        $this->assertNull($erros[1]['pseudonimo']);
        $this->assertSame(RuntimeException::class, $erros[0]['tipo']);
        $this->assertStringNotContainsString('Segredo', json_encode($erros));
        $this->assertMatchesRegularExpression('/^[\w.-]+:\d+$/', $erros[0]['detalhe']);
    }

    /** @param array<string, mixed>|null $corpo */
    private function comToken(string $metodo, string $caminho, ?array $corpo): \Psr\Http\Message\ServerRequestInterface
    {
        return $this->pedido($metodo, '/api/v1' . $caminho, ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $this->token($this->conta)], $corpo, false);
    }
}
