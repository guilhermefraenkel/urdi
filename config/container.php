<?php

declare(strict_types=1);

use App\Controllers\Tela\AcessoController;
use App\Controllers\Tela\AdminController;
use App\Controllers\Tela\InicioController;
use App\Middlewares\AutenticacaoMiddleware;
use App\Middlewares\ExigePapelMiddleware;
use App\Middlewares\HttpsMiddleware;
use App\Middlewares\LimiteUsoMiddleware;
use App\Middlewares\IdiomaMiddleware;
use App\Middlewares\NavegadorMiddleware;
use App\Services\Acesso\Convites;
use App\Services\Ajuda\Fichas;
use App\Services\Acesso\Sessoes;
use App\Controllers\Api\GeralController;
use App\Services\Emails;
use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Busca;
use App\Services\Esteira\Movimentacao;
use App\Services\Esteira\Registro;
use App\Services\Metricas\BancoDeMetricas;
use App\Services\Metricas\RegistroDeUso;
use App\Services\Pomodoro\Movimentos;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Banco\Conexao;
use App\Suporte\Correio\Correio;
use App\Suporte\Correio\CorreioRecusado;
use App\Suporte\Correio\CorreioRegistro;
use App\Suporte\Correio\CorreioSmtp;
use App\Suporte\Seguranca\Segredos;
use App\Suporte\Contexto;
use App\Suporte\Erros\ManipuladorErros;
use App\Suporte\Eventos\Eventos;
use App\Suporte\Http\Cookies;
use App\Suporte\Http\Csrf;
use App\Suporte\Idioma\Formatador;
use App\Suporte\Idioma\Titulos;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Log;
use App\Suporte\Relogio;
use App\Suporte\RelogioSistema;
use App\Suporte\Visao\Visao;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Slim\Psr7\Factory\ResponseFactory;

/**
 * Definições do contêiner (PHP-DI). O resto é resolvido por autowiring.
 *
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
return static function (array $config): array {
    $producao = $config['app']['ambiente'] === 'production';

    return [
        'config' => $config,

        ResponseFactoryInterface::class => static fn () => new ResponseFactory(),
        Relogio::class => static fn () => new RelogioSistema(),
        Log::class => static fn () => new Log($config['caminhos']['logs']),

        Contexto::class => static fn () => new Contexto($config['app']['idioma_padrao'], $config['app']['fuso_padrao']),

        Tradutor::class => static fn (ContainerInterface $c) => new Tradutor(
            $config['caminhos']['idiomas'],
            $config['app']['idioma_padrao'],
            !$producao,
            $c->get(Contexto::class),
            $c->get(Log::class),
        ),
        Formatador::class => DI\autowire(),
        Titulos::class => DI\autowire(),
        Fichas::class => static fn (ContainerInterface $c) => new Fichas(
            $config['caminhos']['idiomas'],
            $c->get(Tradutor::class),
            $c->get(Titulos::class),
        ),

        Csrf::class => static fn () => new Csrf($config['app']['segredo']),
        Cookies::class => static fn () => new Cookies($config['cookies'], $producao),

        Visao::class => static fn (ContainerInterface $c) => new Visao(
            $config['caminhos']['visoes'],
            $config['caminhos']['raiz'] . '/public',
            $c->get(Tradutor::class),
            $c->get(Titulos::class),
            $c->get(Formatador::class),
            $c->get(Contexto::class),
            $c->get(Csrf::class),
            $producao,
        ),

        ManipuladorErros::class => static fn (ContainerInterface $c) => new ManipuladorErros(
            $c->get(ResponseFactoryInterface::class),
            $c->get(Tradutor::class),
            $c->get(Visao::class),
            $c->get(Log::class),
            (bool) $config['app']['debug'],
            static fn (Throwable $erro) => $c->get(RegistroDeUso::class)->erro($erro, $c->get(Contexto::class)->contaId),
        ),

        HttpsMiddleware::class => static fn (ContainerInterface $c) => new HttpsMiddleware(
            $c->get(ResponseFactoryInterface::class),
            (bool) $config['app']['forcar_https'],
        ),
        NavegadorMiddleware::class => static fn (ContainerInterface $c) => new NavegadorMiddleware(
            $c->get(Cookies::class),
            $config['cookies']['navegador'],
        ),
        IdiomaMiddleware::class => static fn (ContainerInterface $c) => new IdiomaMiddleware(
            $c->get(Tradutor::class),
            $c->get(Contexto::class),
            $producao,
        ),

        PDO::class => static fn () => Conexao::criar($config['db']),

        // ---- métricas de produto: escutam todos os eventos e gravam só os de config/metricas.php ----
        BancoDeMetricas::class => static fn () => new BancoDeMetricas($config['metricas']),
        RegistroDeUso::class => DI\autowire()->constructorParameter('catalogo', require __DIR__ . '/metricas.php'),
        Eventos::class => static function (ContainerInterface $c): Eventos {
            $eventos = new Eventos();
            $eventos->ouvirTudo(static fn (string $evento, array $dados) => $c->get(RegistroDeUso::class)->ouvir($evento, $dados));
            return $eventos;
        },

        // ---- acesso (Fase 2) ----
        Segredos::class => static fn () => new Segredos($config['app']['segredo']),

        Correio::class => static function (ContainerInterface $c) use ($config, $producao): Correio {
            if ($config['email']['driver'] === 'smtp') {
                return new CorreioSmtp($config['email'], $c->get(Tradutor::class)->t('marca.nome'), $c->get(Log::class));
            }
            if ($producao) {
                // Em produção o registro guardaria códigos de acesso em arquivo: recusa ao enviar.
                return new CorreioRecusado();
            }
            return new CorreioRegistro($c->get(Log::class));
        },
        Emails::class => DI\autowire()->constructorParameter('urlBase', $config['app']['url']),
        Convites::class => DI\autowire()
            ->constructorParameter('idiomaPadrao', $config['app']['idioma_padrao'])
            ->constructorParameter('fusoPadrao', $config['app']['fuso_padrao']),
        Sessoes::class => DI\autowire()->constructorParameter('prazos', $config['sessao']),

        AutenticacaoMiddleware::class => DI\autowire()->constructorParameter('nomeCookie', $config['cookies']['sessao']),
        'papel.administrador' => static fn (ContainerInterface $c) => ExigePapelMiddleware::administrador($c->get(Contexto::class)),

        AcessoController::class => DI\autowire()->constructorParameter('nomeCookie', $config['cookies']['sessao']),
        InicioController::class => DI\autowire()->constructorParameter('nomeCookie', $config['cookies']['sessao']),
        AdminController::class => DI\autowire()->constructorParameter('urlBase', $config['app']['url']),

        // ---- esteira e API (Fase 3) ----
        // Ganchos: os módulos seguintes acrescentam fontes de movimentação e de busca aqui.
        'esteira.fontes_movimentacao' => [],
        'esteira.fontes_busca' => [],
        Movimentacao::class => DI\autowire()->constructorParameter('fontes', DI\get('esteira.fontes_movimentacao')),
        Busca::class => DI\autowire()->constructorParameter('fontes', DI\get('esteira.fontes_busca')),
        // No núcleo, só o "vi hoje" pode ser desfeito; no Pomodoro, os movimentos das ações; os outros módulos registram as suas do mesmo jeito.
        Auditoria::class => static function (ContainerInterface $c): Auditoria {
            $auditoria = new Auditoria($c->get(DaConta::class), $c->get(Contexto::class), $c->get(Relogio::class), $c->get(Transacao::class));
            $auditoria->registrarDesfazivel(Registro::ACAO_VI_HOJE, static fn (array $linha) => $c->get(Registro::class)->desfazerViHoje($linha));
            $auditoria->registrarDesfazivel(Movimentos::ACAO, static fn (array $linha) => $c->get(Movimentos::class)->desfazerPelaAuditoria($linha));
            return $auditoria;
        },
        LimiteUsoMiddleware::class => DI\autowire()->constructorParameter('porMinuto', $config['api']['limite_por_minuto']),
        GeralController::class => DI\autowire()->constructorParameter('urlBase', $config['app']['url']),
    ];
};
