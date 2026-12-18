<?php

declare(strict_types=1);

namespace App;

use App\Middlewares\AutenticacaoMiddleware;
use App\Middlewares\CabecalhosSegurancaMiddleware;
use App\Middlewares\CsrfMiddleware;
use App\Middlewares\HttpsMiddleware;
use App\Middlewares\IdiomaMiddleware;
use App\Middlewares\NavegadorMiddleware;
use App\Suporte\Erros\ManipuladorErros;
use DI\ContainerBuilder;
use Dotenv\Dotenv;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory;

/**
 * Monta a aplicação: ambiente, configuração, contêiner, middlewares e rotas.
 * Usada pelo public/index.php, pelo bin/urdi e pelos testes.
 */
final class Aplicacao
{
    /** Chave do contêiner com a própria aplicação, para pedidos internos (servidor MCP). */
    public const MANIPULADOR = 'app.manipulador';

    public static function raiz(): string
    {
        return dirname(__DIR__);
    }

    /** Carrega o .env (se existir) e fixa o PHP em UTC: tudo é guardado em UTC. */
    public static function carregarAmbiente(?string $raiz = null): void
    {
        $raiz ??= self::raiz();
        if (is_file($raiz . '/.env')) {
            Dotenv::createImmutable($raiz)->safeLoad();
        }
        date_default_timezone_set('UTC');
        mb_internal_encoding('UTF-8');
    }

    /**
     * Configuração lida do .env, com trechos sobrepostos (usado pelos testes).
     *
     * @param array<string, mixed> $sobrepor
     * @return array<string, mixed>
     */
    public static function configuracao(array $sobrepor = []): array
    {
        $config = require self::raiz() . '/config/settings.php';
        return array_replace_recursive($config, $sobrepor);
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $definicoesExtras substituições no contêiner (testes)
     */
    public static function container(array $config, array $definicoesExtras = []): ContainerInterface
    {
        $construtor = new ContainerBuilder();
        $construtor->useAutowiring(true);
        $construtor->addDefinitions((require self::raiz() . '/config/container.php')($config));
        if ($definicoesExtras !== []) {
            $construtor->addDefinitions($definicoesExtras);
        }
        return $construtor->build();
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $definicoesExtras
     */
    public static function criar(array $config, array $definicoesExtras = []): App
    {
        $container = self::container($config, $definicoesExtras);
        $app = AppFactory::createFromContainer($container);

        // Ordem: o último adicionado roda primeiro.
        $app->add(CsrfMiddleware::class);              // 8. confere o token (com o corpo já lido)
        $app->addBodyParsingMiddleware();              // 7. lê JSON e formulários
        $app->addRoutingMiddleware();                  // 6. acha a rota
        $app->add(IdiomaMiddleware::class);            // 5. língua da requisição (a da conta, se houver)
        $app->add(AutenticacaoMiddleware::class);      // 4. quem é: sessão (telas) ou token Bearer (API)
        $app->add(NavegadorMiddleware::class);         // 3. identificador do navegador e vínculo do CSRF
        $erros = $app->addErrorMiddleware((bool) $config['app']['debug'], false, false);
        $erros->setDefaultErrorHandler($container->get(ManipuladorErros::class)); // 2. erros com código neutro
        $app->add(CabecalhosSegurancaMiddleware::class); // 1. cabeçalhos em toda resposta
        $app->add(HttpsMiddleware::class);               // 0. HTTPS

        (require self::raiz() . '/config/routes.php')($app, $config);

        // O servidor MCP repassa cada ferramenta à API por dentro, pela mesma pilha de middlewares.
        if ($container instanceof \DI\Container) {
            $container->set(self::MANIPULADOR, $app);
        }

        return $app;
    }
}
