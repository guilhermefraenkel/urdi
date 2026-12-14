<?php

declare(strict_types=1);

use App\Controllers\Tela\DesenvolvimentoController;
use App\Controllers\Tela\IdiomaController;
use App\Controllers\Tela\InicioController;
use Slim\App;

/**
 * Rotas da Urdi. GET nunca altera estado; toda rota que altera dados passa pelo CSRF.
 *
 * @param array<string, mixed> $config
 */
return static function (App $app, array $config): void {
    // Página inicial (Fase 1: demonstração do esqueleto; vira a página provisória na Fase 2)
    $app->get('/', [InicioController::class, 'inicio']);

    // Traduções para o JavaScript (a pasta lang/ continua fora da web)
    $app->get('/i18n/{idioma:[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*}.json', [IdiomaController::class, 'catalogo']);

    // Só fora de produção: eco para conferir a proteção CSRF pela tela ou por curl
    if ($config['app']['ambiente'] !== 'production') {
        $app->post('/dev/eco', [DesenvolvimentoController::class, 'eco']);
    }
};
