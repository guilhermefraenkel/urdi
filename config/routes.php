<?php

declare(strict_types=1);

use App\Controllers\Api\EuController;
use App\Controllers\Tela\AcessoController;
use App\Controllers\Tela\AdminController;
use App\Controllers\Tela\ConviteController;
use App\Controllers\Tela\DesenvolvimentoController;
use App\Controllers\Tela\IdiomaController;
use App\Controllers\Tela\InicioController;
use App\Controllers\Tela\SenhaController;
use App\Middlewares\ExigeContaMiddleware;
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

        $conta->post('/admin/convites', [AdminController::class, 'gerarConvite'])
            ->add('papel.administrador');
    })->add(ExigeContaMiddleware::class);

    // API de integração: só por token Bearer
    $app->group('/api/v1', function (RouteCollectorProxy $api) {
        $api->get('/eu', [EuController::class, 'eu']);
    })->add(ExigeContaMiddleware::class);

    // Só fora de produção
    if ($config['app']['ambiente'] !== 'production') {
        $app->post('/dev/eco', [DesenvolvimentoController::class, 'eco']);
        $app->get('/dev/esqueleto', [DesenvolvimentoController::class, 'esqueleto']);
    }
};
