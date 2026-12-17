<?php

declare(strict_types=1);

/**
 * Configuração da Urdi, lida do .env (já carregado em $_ENV).
 * Nenhum endereço, nome de marca ou segredo fixo no código.
 */

$env = static function (string $chave, mixed $padrao = null): mixed {
    $valor = $_ENV[$chave] ?? $_SERVER[$chave] ?? null;
    return ($valor === null || $valor === '') ? $padrao : $valor;
};
$bool = static fn (string $chave, bool $padrao): bool
    => filter_var($env($chave, $padrao ? 'true' : 'false'), FILTER_VALIDATE_BOOLEAN);

$raiz = dirname(__DIR__);
$ambiente = (string) $env('APP_ENV', 'production');

return [
    'app' => [
        'ambiente' => $ambiente,
        'debug' => $bool('APP_DEBUG', false),
        'url' => rtrim((string) $env('APP_URL', ''), '/'),
        'segredo' => (string) $env('APP_SECRET', ''),
        'forcar_https' => $bool('APP_FORCAR_HTTPS', $ambiente === 'production'),
        'fuso_padrao' => (string) $env('APP_FUSO_PADRAO', 'America/Sao_Paulo'),
        'idioma_padrao' => (string) $env('APP_IDIOMA_PADRAO', 'pt-BR'),
        'cadastro_aberto' => $bool('CADASTRO_ABERTO', false),
    ],
    'db' => [
        'host' => (string) $env('DB_HOST', '127.0.0.1'),
        'porta' => (int) $env('DB_PORT', 3306),
        'banco' => (string) $env('DB_DATABASE', 'urdi'),
        'usuario' => (string) $env('DB_USERNAME', 'root'),
        'senha' => (string) $env('DB_PASSWORD', ''),
        'banco_teste' => (string) $env('DB_TESTE_DATABASE', 'urdi_teste'),
    ],
    // Métricas de produto: outro banco. Sem usuário próprio, valem os dados de conexão do DB_*.
    'metricas' => [
        'ativas' => $bool('METRICAS_ATIVAS', true),
        'host' => (string) $env('METRICAS_HOST', $env('DB_HOST', '127.0.0.1')),
        'porta' => (int) $env('METRICAS_PORT', $env('DB_PORT', 3306)),
        'banco' => (string) $env('METRICAS_DATABASE', 'urdi_metricas'),
        'usuario' => (string) $env('METRICAS_USERNAME', $env('DB_USERNAME', 'root')),
        'senha' => (string) ($env('METRICAS_USERNAME') === null ? $env('DB_PASSWORD', '') : $env('METRICAS_PASSWORD', '')),
        'banco_teste' => (string) $env('METRICAS_TESTE_DATABASE', 'urdi_metricas_teste'),
    ],
    'email' => [
        'driver' => (string) $env('MAIL_DRIVER', 'log'),
        'host' => (string) $env('MAIL_HOST', ''),
        'porta' => (int) $env('MAIL_PORT', 587),
        'usuario' => (string) $env('MAIL_USERNAME', ''),
        'senha' => (string) $env('MAIL_PASSWORD', ''),
        'criptografia' => (string) $env('MAIL_ENCRYPTION', 'tls'),
        'remetente' => (string) $env('MAIL_FROM_ADDRESS', ''),
    ],
    'cookies' => [
        'sessao' => (string) $env('COOKIE_SESSAO', 'urdi_sessao'),
        'navegador' => (string) $env('COOKIE_NAVEGADOR', 'urdi_nav'),
        'dominio' => (string) $env('COOKIE_DOMINIO', ''),
        'seguro' => (string) $env('COOKIE_SEGURO', 'auto'),
    ],
    'sessao' => [
        'lembrar_dias' => (int) $env('SESSAO_LEMBRAR_DIAS', 7),
        'teto_dias' => (int) $env('SESSAO_TETO_DIAS', 30),
        'sem_lembrar_horas' => (int) $env('SESSAO_SEM_LEMBRAR_HORAS', 12),
    ],
    'api' => [
        // Pedidos por minuto, por token da API de integração (0 desliga)
        'limite_por_minuto' => (int) $env('API_LIMITE_POR_MINUTO', 120),
    ],
    'caminhos' => [
        'raiz' => $raiz,
        'idiomas' => $raiz . '/lang',
        'visoes' => $raiz . '/app/Views',
        'migracoes' => $raiz . '/database/migrations',
        'migracoes_metricas' => $raiz . '/database/migrations_metricas',
        'logs' => $raiz . '/storage/logs',
    ],
];
