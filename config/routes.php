<?php

declare(strict_types=1);

use App\Controllers\Api\AcoesController;
use App\Controllers\Api\AjudaController;
use App\Controllers\Api\EsteiraController;
use App\Controllers\Api\EuController;
use App\Controllers\Api\FilasController;
use App\Controllers\Api\GeralController;
use App\Controllers\Api\PomodoroController;
use App\Controllers\Api\RotinasController;
use App\Controllers\Api\TarefasController;
use App\Controllers\Api\McpController;
use App\Controllers\Tela\AcessoController;
use App\Controllers\Tela\AdminController;
use App\Controllers\Tela\ConviteController;
use App\Controllers\Tela\DesenvolvimentoController;
use App\Controllers\Tela\IdiomaController;
use App\Controllers\Tela\InicioController;
use App\Controllers\Tela\PomodoroController as TelasDoPomodoro;
use App\Controllers\Tela\SenhaController;
use App\Middlewares\ExigeContaMiddleware;
use App\Middlewares\IdempotenciaMiddleware;
use App\Middlewares\LimiteUsoMiddleware;
use Slim\App;
use Slim\Routing\RouteCollectorProxy;

/**
 * Rotas da Urdi. GET nunca altera estado; toda rota que altera dados passa pelo CSRF.
 *
 * @param array<string, mixed> $config
 */
return static function (App $app, array $config): void {
    $token = '{token:[A-Za-z0-9_-]{20,100}}';

    // Traduções para o JavaScript (a pasta lang/ continua fora da web)
    $app->get('/i18n/{idioma:[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*}.json', [IdiomaController::class, 'catalogo']);

    // Entrar (e-mail primeiro; depois código, senha ou recuperação)
    $app->get('/entrar', [AcessoController::class, 'entrar']);
    $app->post('/entrar', [AcessoController::class, 'opcoes']);
    $app->post('/entrar/codigo/pedir', [AcessoController::class, 'pedirCodigo']);
    $app->post('/entrar/codigo', [AcessoController::class, 'confirmarCodigo']);
    $app->post('/entrar/senha', [AcessoController::class, 'entrarComSenha']);
    $app->post('/sair', [AcessoController::class, 'sair']);

    $app->get('/senha/esqueci', [SenhaController::class, 'esqueci']);
    $app->post('/senha/esqueci', [SenhaController::class, 'pedirRecuperacao']);
    $app->get('/senha/nova/' . $token, [SenhaController::class, 'nova']);
    $app->post('/senha/nova/' . $token, [SenhaController::class, 'redefinir']);

    $app->get('/convite/' . $token, [ConviteController::class, 'ver']);
    $app->post('/convite/' . $token, [ConviteController::class, 'aceitar']);

    // Com a conta aberta
    $app->group('', function (RouteCollectorProxy $conta) {
        $conta->get('/', [InicioController::class, 'inicio']);
        $conta->post('/preferencias', [InicioController::class, 'gravarPreferencias']);
        $conta->post('/senha', [SenhaController::class, 'definir']);
        $conta->post('/sessoes/encerrar-outras', [InicioController::class, 'encerrarOutras']);
        $conta->post('/sessoes/{id:[0-9]+}/nome', [InicioController::class, 'renomearSessao']);
        $conta->post('/sessoes/{id:[0-9]+}/encerrar', [InicioController::class, 'encerrarSessao']);

        // Pomodoro: as telas só leem; o que grava vai por /app/v1/pomodoro
        foreach (['' => 'inicio', '/semana' => 'semana', '/dia' => 'dia', '/programar' => 'programar', '/backlog' => 'backlog',
            '/roe' => 'roe', '/recorrentes' => 'recorrentes', '/agora' => 'agoraMesmo', '/resumo' => 'resumoDoDia', '/relatorios' => 'relatorios',
            '/parametros' => 'parametros'] as $caminho => $metodo) {
            $conta->get('/pomodoro' . $caminho, [TelasDoPomodoro::class, $metodo]);
        }
        $conta->get('/pomodoro/acoes/{id:[0-9]+}', [TelasDoPomodoro::class, 'acao']);

        $conta->post('/admin/convites', [AdminController::class, 'gerarConvite'])
            ->add('papel.administrador');
    })->add(ExigeContaMiddleware::class);

    /*
     * Um cardápio só, duas portas (API e MCP -v3, seção 1):
     * - /api/v1: API de integração, só por token Bearer (origem "api"); recusa o cookie de sessão;
     * - /app/v1: API das telas, pela sessão e com CSRF (origem "tela").
     * As mesmas operações, os mesmos serviços, as mesmas regras.
     */
    $codigo = '{codigo:[^/]+}';
    $operacoes = static function (RouteCollectorProxy $g) use ($codigo): void {
        // Áreas, ACs, projetos e agrupadores
        $g->get('/areas', [EsteiraController::class, 'listarAreas']);
        $g->post('/areas', [EsteiraController::class, 'criarArea']);
        $g->get('/areas/sugeridas', [EsteiraController::class, 'areasSugeridas']);
        $g->get('/areas/' . $codigo, [EsteiraController::class, 'verArea']);
        $g->patch('/areas/' . $codigo, [EsteiraController::class, 'editarArea']);
        $g->get('/itens', [EsteiraController::class, 'listarItens']);
        $g->post('/itens', [EsteiraController::class, 'criarItem']);
        $g->get('/itens/' . $codigo, [EsteiraController::class, 'verItem']);
        $g->patch('/itens/' . $codigo, [EsteiraController::class, 'editarItem']);
        $g->post('/itens/' . $codigo . '/status', [EsteiraController::class, 'mudarStatusItem']);
        $g->post('/itens/' . $codigo . '/mover', [EsteiraController::class, 'moverItem']);
        $g->post('/itens/' . $codigo . '/andamento', [EsteiraController::class, 'registrarAndamento']);
        $g->post('/itens/' . $codigo . '/vi-hoje', [EsteiraController::class, 'viHoje']);
        $g->put('/itens/' . $codigo . '/tags', [EsteiraController::class, 'marcarTags']);
        $g->get('/itens/' . $codigo . '/historico', [GeralController::class, 'historico']);

        // Tags (Runas)
        $g->get('/tags', [EsteiraController::class, 'listarTags']);
        $g->post('/tags', [EsteiraController::class, 'criarTag']);
        $g->patch('/tags/{id:[0-9]+}', [EsteiraController::class, 'editarTag']);
        $g->post('/tags/{id:[0-9]+}/arquivar', [EsteiraController::class, 'arquivarTag']);

        // Tarefas e passos
        $g->post('/tarefas', [TarefasController::class, 'criar']);
        $g->get('/tarefas/' . $codigo, [TarefasController::class, 'ver']);
        $g->patch('/tarefas/' . $codigo, [TarefasController::class, 'editar']);
        $g->post('/tarefas/' . $codigo . '/status', [TarefasController::class, 'mudarStatus']);
        $g->post('/tarefas/' . $codigo . '/mover', [TarefasController::class, 'mover']);
        $g->post('/tarefas/' . $codigo . '/vi-hoje', [EsteiraController::class, 'viHoje']);
        $g->get('/tarefas/' . $codigo . '/historico', [GeralController::class, 'historico']);
        $g->post('/tarefas/' . $codigo . '/passos', [TarefasController::class, 'criarPasso']);
        $g->put('/tarefas/' . $codigo . '/passos/ordem', [TarefasController::class, 'reordenarPassos']);
        $g->patch('/tarefas/' . $codigo . '/passos/{passo:[0-9]+}', [TarefasController::class, 'editarPasso']);
        $g->post('/tarefas/' . $codigo . '/passos/{passo:[0-9]+}/marcar', [TarefasController::class, 'marcarPasso']);
        $g->post('/tarefas/' . $codigo . '/passos/{passo:[0-9]+}/arquivar', [TarefasController::class, 'arquivarPasso']);

        // Orvalho: rotinas e checklist
        $g->get('/rotinas', [RotinasController::class, 'listar']);
        $g->post('/rotinas', [RotinasController::class, 'criar']);
        $g->get('/rotinas/' . $codigo, [RotinasController::class, 'ver']);
        $g->patch('/rotinas/' . $codigo, [RotinasController::class, 'editar']);
        $g->post('/rotinas/' . $codigo . '/fechar', [RotinasController::class, 'fechar']);
        $g->post('/rotinas/' . $codigo . '/aceitar-oferta', [RotinasController::class, 'aceitarOferta']);
        $g->post('/rotinas/' . $codigo . '/status', [RotinasController::class, 'mudarStatus']);
        $g->get('/rotinas/' . $codigo . '/fechamentos', [RotinasController::class, 'fechamentos']);
        $g->get('/rotinas/' . $codigo . '/historico', [GeralController::class, 'historico']);
        $g->post('/rotinas/' . $codigo . '/passos', [RotinasController::class, 'criarPasso']);
        $g->put('/rotinas/' . $codigo . '/passos/ordem', [RotinasController::class, 'reordenarPassos']);
        $g->patch('/rotinas/' . $codigo . '/passos/{passo:[0-9]+}', [RotinasController::class, 'editarPasso']);
        $g->post('/rotinas/' . $codigo . '/passos/{passo:[0-9]+}/marcar', [RotinasController::class, 'marcarPasso']);
        $g->post('/rotinas/' . $codigo . '/passos/{passo:[0-9]+}/arquivar', [RotinasController::class, 'arquivarPasso']);

        // Verdandi: filas, modo foco, adiar e a nota
        $g->get('/fila/acs', [FilasController::class, 'acs']);
        $g->get('/fila/prjs', [FilasController::class, 'prjs']);
        $g->get('/fila/tarefas', [FilasController::class, 'tarefas']);
        $g->get('/fila/proximo', [FilasController::class, 'proximo']);
        $g->post('/fila/adiar', [FilasController::class, 'adiar']);
        $g->get('/por-que/' . $codigo, [FilasController::class, 'porQue']);
        $g->get('/prioridade', [FilasController::class, 'verConfig']);
        $g->get('/prioridade/previa', [FilasController::class, 'previaConfig']);
        $g->patch('/prioridade', [FilasController::class, 'editarConfig']);

        // Pomodoro: o método e o relógio
        $g->get('/pomodoro', [PomodoroController::class, 'agora']);
        $g->get('/pomodoro/parametros', [PomodoroController::class, 'verParametros']);
        $g->patch('/pomodoro/parametros', [PomodoroController::class, 'editarParametros']);
        $g->get('/pomodoro/semana', [PomodoroController::class, 'verSemana']);
        $g->post('/pomodoro/semana', [PomodoroController::class, 'definirMs']);
        $g->post('/pomodoro/semana/avaliar', [PomodoroController::class, 'avaliarMs']);
        $g->get('/pomodoro/dia', [PomodoroController::class, 'verDia']);
        $g->post('/pomodoro/dia', [PomodoroController::class, 'definirDia']);
        $g->get('/pomodoro/dia/resumo', [PomodoroController::class, 'resumoDoDia']);
        $g->get('/pomodoro/indicadores', [PomodoroController::class, 'indicadores']);
        $g->get('/pomodoro/indicadores/itens-parados', [PomodoroController::class, 'itensParados']);
        $g->post('/pomodoro/vetores/{id:[0-9]+}/avaliar', [PomodoroController::class, 'avaliarVetor']);
        $g->get('/pomodoro/blocos', [PomodoroController::class, 'listarBlocos']);
        $g->get('/pomodoro/blocos/{id:[0-9]+}', [PomodoroController::class, 'verBloco']);
        foreach (['programar', 'iniciar', 'estender', 'encerrar', 'fechar'] as $operacao) {
            $g->post('/pomodoro/bloco/' . $operacao, [PomodoroController::class, $operacao . 'Bloco']);
        }
        foreach (['iniciar', 'estender', 'encerrar'] as $operacao) {
            $g->post('/pomodoro/pausa/' . $operacao, [PomodoroController::class, $operacao . 'Pausa']);
        }

        // Pomodoro: ações, Huginn, Backlog do dia, ROE e Ações Recorrentes
        $acao = '/pomodoro/acoes/{id:[0-9]+}';
        $g->post('/pomodoro/capturar', [AcoesController::class, 'capturar']);
        $g->post('/pomodoro/acoes', [AcoesController::class, 'criar']);
        $g->get($acao, [AcoesController::class, 'ver']);
        $g->patch($acao, [AcoesController::class, 'editar']);
        $g->post($acao . '/energia', [AcoesController::class, 'definirEnergia']);
        $g->post($acao . '/mover', [AcoesController::class, 'mover']);
        $g->post($acao . '/triar', [AcoesController::class, 'triar']);
        $g->post($acao . '/desdobrar', [AcoesController::class, 'desdobrar']);
        $g->post($acao . '/marcar', [AcoesController::class, 'marcar']);
        $g->post($acao . '/concluir-mae', [AcoesController::class, 'concluirMae']);
        $g->post($acao . '/promover', [AcoesController::class, 'promover']);
        $g->post($acao . '/desfazer', [AcoesController::class, 'desfazer']);
        $g->get($acao . '/historico', [AcoesController::class, 'historico']);
        $g->get('/pomodoro/backlog', [AcoesController::class, 'backlog']);
        $g->get('/pomodoro/roe', [AcoesController::class, 'roe']);
        $g->post('/pomodoro/roe/espurgar', [AcoesController::class, 'espurgar']);
        $g->get('/pomodoro/recorrentes', [AcoesController::class, 'listarRecorrentes']);
        $g->post('/pomodoro/recorrentes', [AcoesController::class, 'criarRecorrente']);
        $g->put('/pomodoro/recorrentes/ordem', [AcoesController::class, 'reordenarRecorrentes']);
        $g->patch('/pomodoro/recorrentes/{id:[0-9]+}', [AcoesController::class, 'editarRecorrente']);

        // Geral
        $g->get('/buscar', [GeralController::class, 'buscar']);
        $g->get('/historico/' . $codigo, [GeralController::class, 'historico']);
        $g->post('/desfazer', [GeralController::class, 'desfazer']);
        $g->get('/preferencias', [GeralController::class, 'verPreferencias']);
        $g->patch('/preferencias', [GeralController::class, 'editarPreferencias']);
    };

    // API de integração: só por token Bearer, com limite de uso por minuto
    $app->group('/api/v1', function (RouteCollectorProxy $api) use ($operacoes) {
        $api->get('/eu', [EuController::class, 'eu']);
        $operacoes($api);
    })->add(IdempotenciaMiddleware::class)->add(LimiteUsoMiddleware::class)->add(ExigeContaMiddleware::class);

    // Urdi Bifrost: servidor MCP (API e MCP -v4, seção 8), só por token Bearer; cada ferramenta vira um pedido interno a /api/v1
    $app->post('/mcp', [McpController::class, 'receber'])->add(ExigeContaMiddleware::class);

    // API das telas: sessão + CSRF. Convites só existem por esta porta (nunca por token).
    $app->group('/app/v1', function (RouteCollectorProxy $tela) use ($operacoes) {
        $operacoes($tela);
        // Bragi: as fichas de ajuda e as dicas já vistas
        $tela->get('/ajuda', [AjudaController::class, 'buscar']);
        $tela->get('/ajuda/{chave}', [AjudaController::class, 'ver']);
        $tela->post('/ajuda/{chave}/vista', [AjudaController::class, 'marcarVista']);
        $tela->patch('/preferencias/privacidade', [GeralController::class, 'editarPrivacidade']);
        $tela->get('/admin/convites', [GeralController::class, 'listarConvites'])->add('papel.administrador');
        $tela->post('/admin/convites', [GeralController::class, 'criarConvite'])->add('papel.administrador');
    })->add(IdempotenciaMiddleware::class)->add(ExigeContaMiddleware::class);

    // Só fora de produção
    if ($config['app']['ambiente'] !== 'production') {
        $app->post('/dev/eco', [DesenvolvimentoController::class, 'eco']);
        $app->get('/dev/esqueleto', [DesenvolvimentoController::class, 'esqueleto']);
    }
};
