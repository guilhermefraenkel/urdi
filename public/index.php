<?php

declare(strict_types=1);

/**
 * Urdi · único ponto de entrada pela web.
 * Só a pasta public/ é acessível pelo navegador; todo o resto fica fora do alcance.
 */

use App\Aplicacao;

// Servidor embutido do PHP (php -S ... public/index.php): arquivos estáticos saem direto.
if (PHP_SAPI === 'cli-server') {
    $arquivo = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($arquivo) && realpath($arquivo) !== __FILE__ && !str_starts_with(basename($arquivo), '.')) {
        return false;
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

Aplicacao::carregarAmbiente();
$config = Aplicacao::configuracao();

if ($config['app']['ambiente'] === 'production' || !$config['app']['debug']) {
    ini_set('display_errors', '0');
}

Aplicacao::criar($config)->run();
