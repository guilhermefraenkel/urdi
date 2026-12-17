<?php

declare(strict_types=1);

namespace Tests\Integracao\Pomodoro;

use App\Services\Ajuda\Fichas;
use App\Suporte\Idioma\Tradutor;
use DOMDocument;
use DOMXPath;
use Slim\App;
use Tests\CasoDeTesteBanco;
use Tests\VerificaPseudoIdioma;

/** As telas do Pomodoro, a captura rápida e a ajuda: um dia inteiro pelas telas, nas línguas e nos modos de nome. */
final class TelasTest extends CasoDeTesteBanco
{
    use VerificaPseudoIdioma;

    private const FIXAS = ['', '/semana', '/dia', '/programar', '/backlog', '/roe', '/recorrentes', '/agora', '/resumo', '/relatorios', '/relatorios?periodo=bloco',
        '/relatorios?periodo=semana', '/relatorios?periodo=mes', '/parametros'];

    private int $conta;
    /** @var array{token: string, id: int} */
    private array $sessao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conta = $this->criarConta();
        $this->sessao = $this->abrirSessao($this->conta);
    }

    protected function tearDown(): void
    {
        $this->apagarPseudoIdioma();
    }

    /** @param array<string, mixed> $sobrepor */
    protected function app(array $sobrepor = [], array $definicoes = []): App
    {
        return parent::app(array_replace_recursive(['caminhos' => ['idiomas' => $this->pastaComPseudoIdioma()]], $sobrepor), $definicoes);
    }

    private function pagina(string $caminho, int $status = 200): string
    {
        $resposta = $this->tela('GET', '/pomodoro' . $caminho, [], $this->sessao);
        $html = (string) $resposta->getBody();
        $this->assertSame($status, $resposta->getStatusCode(), $caminho . "\n" . strip_tags($html));
        return $html;
    }

    /** @param array<string, mixed> $corpo @return array<string, mixed> */
    private function gravar(string $caminho, array $corpo = [], int $status = 200, string $metodo = 'POST'): array
    {
        return $this->ok($this->appJson($metodo, '/pomodoro' . $caminho, $this->sessao, $corpo), $status);
    }

    private function nova(string $texto, string $lugar, array $mais = []): int
    {
        return $this->gravar('/acoes', ['texto' => $texto, 'lugar' => $lugar] + $mais, 201)['dados']['id'];
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        return new DOMXPath($dom);
    }

    /**
     * Passa por todos os estados e chama $ver com cada tela.
     * @param callable(string, string): void $ver
     */
    private function umDia(callable $ver): void
    {
        $olhar = function (string ...$caminhos) use ($ver): void {
            foreach ($caminhos as $caminho) {
                $ver($caminho, $this->pagina($caminho));
            }
        };
        $olhar(...self::FIXAS); // tudo vazio
        $this->ok($this->appJson('POST', '/areas', $this->sessao, ['nome' => 'Trabalho']), 201);
        $this->ok($this->appJson('POST', '/itens', $this->sessao, ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Livro']), 201);
        $this->ok($this->appJson('POST', '/tarefas', $this->sessao, ['item' => 'AR1-PRJ1', 'texto' => 'Revisar', 'energia' => 'alta']), 201);
        $this->gravar('/semana', ['texto' => 'Calma'], 201);
        $olhar('', '/semana', '/dia');
        $this->gravar('/dia', ['uc' => 'Capítulo 1', 'atividades' => [['texto' => 'Almoçar', 'ligada_a_uc' => true]]]);
        $this->gravar('/recorrentes', ['texto' => 'Água'], 201);
        $this->gravar('/recorrentes', ['texto' => 'Mesa', 'energia' => 'baixa', 'item' => 'AR1-PRJ1'], 201);
        $ideia = $this->nova('Curso', 'roe', ['energia' => 'alta']);
        $mae = $this->nova('Imposto', 'backlog_dia');
        $partes = $this->gravar("/acoes/{$mae}/desdobrar", ['filhas' => ['Recibos', 'Programa']], 201)['dados'];
        $olhar('', '/dia', '/recorrentes', '/roe', '/roe?energia=baixa', '/backlog', "/acoes/{$mae}", "/acoes/{$ideia}");

        $this->gravar('/bloco/programar');
        $olhar('', '/programar', '/programar?passo=recorrentes', '/programar?passo=backlog', '/programar?passo=fila', '/programar?passo=fila&energia=baixa', '/programar?passo=roe&tudo=1');
        $escrever = $this->nova('Escrever', 'bloco', ['item' => 'AR1-PRJ1-T1']);
        $regar = $this->nova('Regar', 'bloco');
        $this->gravar('/bloco/iniciar');
        $this->gravar('/capturar', ['texto' => 'Pão'], 201);
        $this->gravar("/acoes/{$escrever}/marcar", ['marca' => 'concluida']);
        $olhar('', '/agora', '/backlog', '/roe', "/acoes/{$escrever}");
        $this->relogio->avancar('+2 hours'); // esquecido aberto
        $olhar('/agora');
        $this->gravar('/bloco/encerrar');
        $olhar('', '/agora', '/backlog');
        $this->gravar('/bloco/fechar', ['marcas' => array_fill_keys($this->semMarca(), 'andou')]);
        $olhar('', '/agora');
        $this->gravar('/pausa/iniciar', [], 201);
        $olhar('', '/agora', '/semana', '/roe');
        $this->gravar('/pausa/encerrar');
        $olhar('/agora', '/resumo', '/relatorios', '/relatorios?periodo=bloco', '/relatorios?periodo=semana', '/relatorios?periodo=mes');

        $this->gravar('/bloco/programar');
        $olhar('/programar', '/backlog');
        foreach ($this->ok($this->appJson('GET', '/pomodoro', $this->sessao))['dados']['triagem'] as $acao) {
            $this->gravar("/acoes/{$acao['id']}/triar", ['destino' => 'backlog_dia']);
        }
        foreach ($this->ok($this->appJson('GET', "/pomodoro/acoes/{$mae}", $this->sessao))['dados']['arvore'] as $parte) {
            $this->gravar("/acoes/{$parte['id']}/mover", ['destino' => 'descartada']);
        }
        $olhar("/acoes/{$mae}"); // oferece concluir a mãe
        $this->gravar("/acoes/{$ideia}/promover", ['tipo' => 'projeto', 'area' => 'AR1'], 201);
        $olhar("/acoes/{$ideia}", "/acoes/{$regar}");

        $this->relogio->avancar('+1 day');
        $this->sessao = $this->abrirSessao($this->conta);
        $olhar('', '/dia', '/programar', '/resumo', '/resumo?data=2026-12-14');
        $this->relogio->avancar('+7 days');
        $this->sessao = $this->abrirSessao($this->conta);
        $olhar('', '/semana', '/dia', '/resumo');
        $this->gravar('/semana/avaliar', ['desfecho' => 'mantida']);
        $olhar('/semana', '/relatorios?periodo=semana&data=2026-12-14', '/relatorios?periodo=mes&data=2026-12-14');
        $this->pdo->exec("UPDATE item SET ultima_movimentacao = '2026-10-01 12:00:00'");
        $olhar('/relatorios');
        $this->assertNotSame([], $partes);
    }

    /** @return list<int> */
    private function semMarca(): array
    {
        $bloco = $this->ok($this->appJson('GET', '/pomodoro', $this->sessao))['dados']['bloco'];
        return array_column(array_filter($bloco['acoes'], static fn (array $a) => $a['origem'] === 'programada' && $a['marca'] === null && $a['lugar'] === 'bloco'), 'id');
    }

    public function testTodaTelaTemAjudaCapturaESegueAPoliticaDaPagina(): void
    {
        $vistas = [];
        $this->umDia(function (string $caminho, string $html) use (&$vistas): void {
            $x = $this->xpath($html);
            $ajuda = $x->query('//*[@data-ajuda-da-tela]')->item(0)?->getAttribute('data-ajuda');
            $this->assertNotNull($ajuda, $caminho);
            $vistas[$ajuda] = true;
            $this->assertSame(1, $x->query('//button[@data-abrir-huginn]')->length, $caminho);
            $this->assertSame(1, $x->query('//h1')->length, $caminho);
            // A política da página só aceita arquivos próprios: nada de estilo ou script dentro do HTML.
            $this->assertSame(0, $x->query('//*[@style] | //style | //script[not(@src) and not(@type="application/json")]')->length, $caminho);
            $this->assertStringNotContainsString('btn-danger', $html);
            foreach ($x->query('//*[@data-ponto]') as $ponto) {
                $this->assertTrue($ponto->hasAttribute('hidden'), 'Ting e manual ainda não aparecem');
            }
            foreach ($x->query('//*[@data-ajuda]') as $liga) {
                $this->assertTrue($this->servico(Fichas::class)->existe($liga->getAttribute('data-ajuda')), $liga->getAttribute('data-ajuda'));
            }
            $ids = array_map(static fn ($e) => $e->getAttribute('id'), iterator_to_array($x->query('//*[@id]')));
            $this->assertSame([], array_values(array_diff_assoc($ids, array_unique($ids))), "ids repetidos em {$caminho}");
            foreach ($x->query('//input[not(@type="hidden")] | //select | //textarea') as $campo) {
                $id = $campo->getAttribute('id');
                $this->assertTrue($campo->hasAttribute('aria-label') || $x->query("//label[@for='{$id}']")->length > 0, "{$caminho}: campo sem nome {$id}");
            }
            // Todo formulário vai para uma porta que existe e que pede o token.
            foreach ($x->query('//form[@data-api]') as $form) {
                $porta = substr($form->getAttribute('data-api'), strlen('/app/v1'));
                $metodo = $form->getAttribute('data-metodo') ?: 'POST';
                $this->assertSame(403, $this->appJson($metodo, $porta, $this->sessao, [], [], false)->getStatusCode(), "{$metodo} {$porta}");
            }
        });
        $telas = array_filter($this->servico(Fichas::class)->chaves(), static fn (string $c) => str_starts_with($c, 'pomodoro.'));
        $this->assertSame([], array_diff($telas, array_keys($vistas)), 'Toda ficha de tela pertence a uma tela');
    }

    public function testNaLinguaDeTesteTudoMudaInclusiveAAjuda(): void
    {
        $this->pdo->prepare("UPDATE conta SET idioma = 'qps' WHERE id = ?")->execute([$this->conta]);
        $this->umDia(function (string $caminho, string $html): void {
            $this->assertSame([], $this->textosFixos($html), $caminho);
        });
        $ficha = $this->ok($this->appJson('GET', '/ajuda/conceito.fuga', $this->sessao))['dados'];
        foreach ([$ficha['titulo'], $ficha['resumo'], $ficha['exemplo'], $ficha['html'], $ficha['relacionadas'][0]['titulo']] as $texto) {
            $this->assertStringContainsString('⟦', $texto);
        }
    }

    public function testNomesNosTresModosPeloComponenteUnico(): void
    {
        foreach (['both' => ['Skuld', 'Planejar'], 'titles' => ['Skuld'], 'alternatives' => ['Planejar']] as $modo => $textos) {
            $this->pdo->prepare('UPDATE preferencia SET modo_nomes = ? WHERE conta_id = ?')->execute([$modo, $this->conta]);
            $html = $this->pagina('');
            $this->assertStringContainsString("urdi-titulo--{$modo}", $html);
            $titulo = $this->xpath($html)->query('//h2/*[contains(@class, "urdi-titulo")]')->item(0)->textContent;
            foreach ($textos as $texto) {
                $this->assertStringContainsString($texto, $titulo, $modo);
            }
            $resumo = $this->ok($this->appJson('GET', '/ajuda/pomodoro.inicio', $this->sessao))['dados'];
            $this->assertStringContainsString('Skuld · Planejar', strip_tags($resumo['html']), 'Na ajuda, sempre os dois');
        }
    }

    public function testADicaApareceUmaVezENuncaDuranteUmBloco(): void
    {
        $temDica = fn (string $caminho): bool => str_contains($this->pagina($caminho), 'data-dica=');
        $this->assertTrue($temDica('/roe'));
        $this->ok($this->appJson('POST', '/ajuda/pomodoro.roe/vista', $this->sessao));
        $this->ok($this->appJson('POST', '/ajuda/pomodoro.roe/vista', $this->sessao));
        $this->assertFalse($temDica('/roe'));
        $this->assertTrue($temDica('/backlog'));
        $outra = $this->sessao;
        $this->sessao = $this->abrirSessao($this->criarConta('bia@exemplo.test', 'Bia'));
        $this->assertTrue($temDica('/roe'), 'A dica vista é de cada conta');
        $this->sessao = $outra;

        $this->gravar('/bloco/programar');
        $this->gravar('/bloco/iniciar');
        foreach (self::FIXAS as $caminho) {
            if ($caminho !== '/programar') { // com um bloco em execução, leva de volta a ele
                $this->assertFalse($temDica($caminho), $caminho);
            }
        }
        $this->assertSame('/pomodoro/agora', $this->tela('GET', '/pomodoro/programar', [], $this->sessao)->getHeaderLine('Location'));
        $this->assertSame('nao_encontrado', $this->erro($this->appJson('POST', '/ajuda/nao.existe/vista', $this->sessao), 404));
    }

    public function testATriagemTravaOsOutrosPassos(): void
    {
        $this->gravar('/bloco/programar');
        $this->nova('Ficou', 'bloco');
        $this->gravar('/bloco/iniciar');
        $this->gravar('/bloco/encerrar');
        $this->gravar('/bloco/fechar', ['marcas' => array_fill_keys($this->semMarca(), 'nao_tocada')]);
        $this->gravar('/bloco/programar');
        $html = $this->pagina('/programar?passo=roe');
        $this->assertStringContainsString('/triar', $html);
        $this->assertStringNotContainsString('href="/pomodoro/programar?passo=', $html);
        $this->assertStringNotContainsString('/bloco/iniciar', $html);
        $this->assertStringNotContainsString('passo=recorrentes', $html, 'As recorrentes são só do 1º bloco do dia');
    }

    public function testCodigoSegueANotacaoEOsTextosSaemEscapados(): void
    {
        $this->ok($this->appJson('POST', '/areas', $this->sessao, ['nome' => 'Trabalho']), 201);
        $this->ok($this->appJson('POST', '/itens', $this->sessao, ['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Livro <b>']), 201);
        $this->nova('<script>alert(1)</script>', 'roe', ['item' => 'AR1-PRJ1']);
        foreach (['nenhum' => null, 'fragmentado' => 'AR1-PRJ1 · Livro', 'unico' => '#2 · Livro'] as $notacao => $esperado) {
            $this->pdo->prepare('UPDATE preferencia SET notacao_codigo = ? WHERE conta_id = ?')->execute([$notacao, $this->conta]);
            $html = $this->pagina('/roe');
            $this->assertStringNotContainsString('<script>alert', $html);
            $this->assertStringNotContainsString('Livro <b>', $html);
            $sinal = trim($this->xpath($html)->query('//*[contains(@class, "urdi-acao__sinais")]')->item(0)->textContent);
            $this->assertSame($esperado === null, !str_contains($sinal, 'AR1') && !str_contains($sinal, '#2'), $notacao);
            if ($esperado !== null) {
                $this->assertStringContainsString($esperado, $sinal);
            }
        }
    }

    public function testVisualSegueAsPreferenciasEAContaESeparada(): void
    {
        $this->pdo->prepare("UPDATE preferencia SET modo_escuro = 'escuro', reduzir_animacoes = 1 WHERE conta_id = ?")->execute([$this->conta]);
        $html = $this->pagina('');
        $this->assertStringContainsString('data-tema="escuro"', $html);
        $this->assertStringContainsString('data-reduzir-animacoes="1"', $html);

        $minha = $this->nova('Só minha', 'roe');
        $this->sessao = $this->abrirSessao($this->criarConta('bia@exemplo.test', 'Bia'));
        $this->pagina("/acoes/{$minha}", 404);
        $this->assertStringNotContainsString('Só minha', $this->pagina('/roe'));
        $this->assertStringContainsString('data-tema="sistema"', $this->pagina(''));
        $this->assertSame(303, $this->tela('GET', '/pomodoro')->getStatusCode(), 'Sem conta, vai para a entrada');
    }

    public function testVerUmaTelaNaoMudaNada(): void
    {
        $contar = fn (): array => array_map(fn (string $t) => (int) $this->pdo->query("SELECT COUNT(*) FROM {$t}")->fetchColumn(),
            ['acao', 'bloco', 'acao_movimento', 'auditoria', 'dica_vista', 'semana', 'vetor_dia']);
        $antes = $contar();
        foreach (self::FIXAS as $caminho) {
            $this->pagina($caminho);
        }
        $this->assertSame($antes, $contar());
    }

    public function testBuscaEFichasDaAjuda(): void
    {
        $achar = fn (string $q): array => array_column($this->ok($this->appJson('GET', '/ajuda?q=' . rawurlencode($q), $this->sessao))['dados'], 'chave');
        $this->assertContains('conceito.uc', $achar('unica coisa'), 'Sem ligar para acentos');
        $this->assertSame([], $achar('xyzxyz'));
        $this->assertSame([], $achar(''));
        $ficha = $this->ok($this->appJson('GET', '/ajuda/conceito.fuga', $this->sessao))['dados'];
        $this->assertSame('Fuga', $ficha['titulo']);
        $this->assertNotSame([], $ficha['relacionadas']);
        $this->assertSame('nao_encontrado', $this->erro($this->appJson('GET', '/ajuda/..%2Fsegredo', $this->sessao), 404));
        $this->assertSame('<p>a &lt;b&gt; <strong>c</strong></p><ul><li>d</li></ul>', Fichas::paraHtml("a <b> **c**\n\n- d"));

        $fichas = $this->servico(Fichas::class);
        foreach ($fichas->chaves() as $chave) {
            $f = $fichas->ver($chave);
            $this->assertNotSame($chave, $f['titulo']);
            $this->assertNotSame('', $f['resumo'], $chave);
            $this->assertStringNotContainsString('{nome', $f['html'] . $f['titulo']);
            $this->assertStringNotContainsString('{marca', $f['html'] . $f['titulo']);
            $this->assertDoesNotMatchRegularExpression('/atrasad|falhou|fracass|inválid/iu', $f['resumo'] . $f['html']);
        }
    }

    /** As chaves montadas com códigos não passam pelo verificador: aqui se confere cada uma. */
    public function testTodoCodigoTemTraducao(): void
    {
        $tradutor = $this->servico(Tradutor::class);
        $lugares = ['bloco', 'backlog_dia', 'roe', 'concluida', 'descartada', 'promovida', 'desdobrada'];
        $grupos = [
            'codigo.energia' => ['baixa', 'media', 'alta'], 'pomodoro.energia' => ['baixa', 'media', 'alta'],
            'codigo.lugar' => $lugares,
            'codigo.origem_inicial' => ['programada', 'fuga', 'recorrente', 'backlog', 'roe', 'captura'],
            'codigo.marca' => ['concluida', 'andou', 'nao_tocada'],
            'codigo.movimento' => ['nascer', 'mover', 'programar', 'marcar', 'desdobrar', 'concluir_mae', 'promover', 'desfazer'],
            'codigo.origem_registro' => ['tela', 'api', 'mcp', 'ia', 'importacao'],
            'pomodoro.historico' => [...$lugares, 'andou', 'nao_tocada', 'programada', 'fuga'],
            'codigo.desfecho' => ['concluida', 'mantida', 'abandonada'],
            'codigo.avaliacao' => ['atendi', 'parcial', 'nao_atendi'],
            'pomodoro.relatorios.periodo' => ['bloco', 'dia', 'semana', 'mes'],
            'pomodoro.relatorios.encerramento' => ['antes', 'no_tempo', 'estendido'],
            'pomodoro.relatorios.semana' => ['sem_meta', 'em_curso', 'espera_desfecho'],
            'pomodoro.relatorios.variacao' => ['menor', 'igual', 'maior'],
            'pomodoro.fechamento.encerrado' => ['antes', 'no_tempo', 'estendido'],
            'pomodoro.inicio' => ['em_execucao.titulo', 'fechando.titulo', 'pausa.titulo', 'semana.titulo', 'dia.titulo', 'programando.titulo', 'programar.titulo'],
            'pomodoro.conceito' => array_map(static fn (string $c) => substr($c, 9), array_filter($this->servico(Fichas::class)->chaves(), static fn (string $c) => str_starts_with($c, 'conceito.'))),
        ];
        foreach ($grupos as $grupo => $codigos) {
            foreach ($codigos as $codigo) {
                $this->assertTrue($tradutor->existe("{$grupo}.{$codigo}"), "{$grupo}.{$codigo}");
            }
        }
    }
}
