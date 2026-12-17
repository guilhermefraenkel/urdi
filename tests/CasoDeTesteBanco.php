<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Contas;
use App\Services\Acesso\Sessoes;
use App\Services\Metricas\BancoDeMetricas;
use App\Suporte\Banco\Conexao;
use App\Suporte\Banco\Migrador;
use App\Suporte\Correio\Correio;
use App\Suporte\Correio\CorreioMemoria;
use App\Suporte\Http\Csrf;
use App\Suporte\Relogio;
use App\Suporte\RelogioFixo;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Throwable;

/**
 * Base dos testes que usam o banco (DB_TESTE_DATABASE, apagado e recriado uma vez por execução).
 * Cada teste começa com as tabelas vazias, o relógio parado num momento fixo e os e-mails em memória.
 * Sem MySQL no ar, estes testes ficam de lado.
 */
abstract class CasoDeTesteBanco extends CasoDeTeste
{
    protected const AGORA = '2026-12-14 12:00:00';
    protected const NAVEGADOR_B = 'b0b1b2b3b4b5b6b7b8b9babbbcbdbebfb0b1b2b3b4b5b6b7b8b9babbbcbdbebf';

    private static ?PDO $conexao = null;
    private static ?PDO $conexaoDeMetricas = null;
    private static ?string $indisponivel = null;

    protected PDO $pdo;
    protected PDO $metricas;
    protected RelogioFixo $relogio;
    protected CorreioMemoria $correio;

    protected function setUp(): void
    {
        $this->pdo = self::conexao() ?? $this->markTestSkipped('MySQL indisponível: ' . self::$indisponivel);
        $this->metricas = self::$conexaoDeMetricas;
        foreach ([$this->pdo, $this->metricas] as $pdo) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach ($pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) as $tabela) {
                if ($tabela !== 'migracao_aplicada') {
                    $pdo->exec("TRUNCATE TABLE `{$tabela}`");
                }
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        $this->relogio = new RelogioFixo(self::AGORA);
        $this->correio = new CorreioMemoria();
    }

    private static function conexao(): ?PDO
    {
        if (self::$conexao !== null || self::$indisponivel !== null) {
            return self::$conexao;
        }
        $config = \App\Aplicacao::configuracao();
        try {
            self::$conexaoDeMetricas = self::recriar($config['metricas'], $config['caminhos']['migracoes_metricas']);
            return self::$conexao = self::recriar($config['db'], $config['caminhos']['migracoes']);
        } catch (Throwable $erro) {
            self::$indisponivel = $erro->getMessage();
            return null;
        }
    }

    /** @param array<string, mixed> $db */
    private static function recriar(array $db, string $migracoes): PDO
    {
        Conexao::criar($db, '')->exec("DROP DATABASE IF EXISTS `{$db['banco_teste']}`");
        Conexao::criarBanco($db, $db['banco_teste']);
        $pdo = Conexao::criar($db, $db['banco_teste']);
        (new Migrador($pdo, $migracoes))->aplicarPendentes();
        return $pdo;
    }

    /** @param array<string, mixed> $sobrepor */
    protected function app(array $sobrepor = [], array $definicoes = []): App
    {
        return parent::app($sobrepor, $definicoes + [
            PDO::class => $this->pdo,
            BancoDeMetricas::class => new BancoDeMetricas(['ativas' => true], $this->metricas),
            Relogio::class => $this->relogio,
            Correio::class => $this->correio,
        ]);
    }

    /** Serviço montado com o mesmo banco, relógio e correio dos pedidos. */
    protected function servico(string $classe): object
    {
        return $this->app()->getContainer()->get($classe);
    }

    protected function criarConta(string $email = 'ana@exemplo.test', string $nome = 'Ana', string $papel = 'usuario'): int
    {
        /** @var Contas $contas */
        $contas = $this->servico(Contas::class);
        return $contas->criar($nome, $email, $papel, 'pt-BR', 'America/Sao_Paulo');
    }

    /** Abre uma sessão direto pelo serviço. @return array{token: string, id: int, max_idade: int|null} */
    protected function abrirSessao(int $contaId, bool $lembrar = false, string $navegador = self::NAVEGADOR): array
    {
        /** @var Sessoes $sessoes */
        $sessoes = $this->servico(Sessoes::class);
        return $sessoes->criar($contaId, 'codigo_email', $lembrar, 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36', $navegador);
    }

    /**
     * Pedido de tela com navegador, sessão (opcional) e token CSRF válido para POST.
     * @param array<string, string> $corpo
     * @param array{token: string, id: int}|null $sessao
     */
    protected function tela(
        string $metodo,
        string $caminho,
        array $corpo = [],
        ?array $sessao = null,
        string $navegador = self::NAVEGADOR,
        bool $comCsrf = true,
    ): ResponseInterface {
        $pedido = $this->pedido($metodo, $caminho, ['Accept' => 'text/html', 'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Firefox/121.0'], $metodo === 'GET' ? null : $corpo, false);
        $cookies = ['urdi_nav' => $navegador];
        if ($sessao !== null) {
            $cookies['urdi_sessao'] = $sessao['token'];
        }
        $pedido = $pedido->withCookieParams($cookies);
        if ($metodo !== 'GET' && $comCsrf) {
            $vinculo = $sessao !== null ? 'ses:' . $sessao['id'] : 'nav:' . $navegador;
            $pedido = $pedido->withHeader('X-CSRF-Token', (new Csrf(self::SEGREDO))->token($vinculo));
        }
        return $this->app()->handle($pedido);
    }

    /** Pedido à API com token Bearer (e, se quiser, um cookie de sessão para provar que é ignorado). */
    protected function api(string $metodo, string $caminho, ?string $token, ?string $cookieSessao = null): ResponseInterface
    {
        $cabecalhos = ['Accept' => 'application/json'];
        if ($token !== null) {
            $cabecalhos['Authorization'] = 'Bearer ' . $token;
        }
        $pedido = $this->pedido($metodo, $caminho, $cabecalhos, $metodo === 'GET' ? null : [], false);
        if ($cookieSessao !== null) {
            $pedido = $pedido->withCookieParams(['urdi_sessao' => $cookieSessao]);
        }
        return $this->app()->handle($pedido);
    }

    /** Cria um token da API para a conta. */
    protected function token(int $contaId, string $permissao = 'ver_e_mudar'): string
    {
        return $this->servico(\App\Services\Acesso\TokensApi::class)->criar($contaId, 'Testes', $permissao)['token'];
    }

    /**
     * Pedido JSON à API de integração (/api/v1, por token).
     * @param array<string, mixed>|null $corpo
     * @param array<string, string> $cabecalhos
     */
    protected function apiJson(string $metodo, string $caminho, string $token, ?array $corpo = null, array $cabecalhos = []): ResponseInterface
    {
        $pedido = $this->pedido($metodo, '/api/v1' . $caminho, ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token] + $cabecalhos, $metodo === 'GET' ? null : ($corpo ?? []), false);
        return $this->app()->handle($pedido);
    }

    /**
     * Pedido JSON à API das telas (/app/v1, pela sessão e com CSRF).
     * @param array{token: string, id: int} $sessao
     * @param array<string, mixed>|null $corpo
     * @param array<string, string> $cabecalhos
     */
    protected function appJson(string $metodo, string $caminho, array $sessao, ?array $corpo = null, array $cabecalhos = [], bool $comCsrf = true): ResponseInterface
    {
        $cabecalhos += ['Accept' => 'application/json'];
        if ($metodo !== 'GET' && $comCsrf) {
            $cabecalhos['X-CSRF-Token'] = (new Csrf(self::SEGREDO))->token('ses:' . $sessao['id']);
        }
        $pedido = $this->pedido($metodo, '/app/v1' . $caminho, $cabecalhos, $metodo === 'GET' ? null : ($corpo ?? []), false)
            ->withCookieParams(['urdi_nav' => self::NAVEGADOR, 'urdi_sessao' => $sessao['token']]);
        return $this->app()->handle($pedido);
    }

    /** Os dados de uma resposta, conferindo o status. @return array<string, mixed> */
    protected function ok(ResponseInterface $resposta, int $status = 200): array
    {
        $corpo = (string) $resposta->getBody();
        $this->assertSame($status, $resposta->getStatusCode(), $corpo);
        return json_decode($corpo, true, 64, JSON_THROW_ON_ERROR);
    }

    /** O código de erro de uma resposta, conferindo o status. */
    protected function erro(ResponseInterface $resposta, int $status): string
    {
        $corpo = (string) $resposta->getBody();
        $this->assertSame($status, $resposta->getStatusCode(), $corpo);
        return (string) json_decode($corpo, true)['erro']['codigo'];
    }

    /** O código de 6 dígitos do último e-mail de acesso enviado. */
    protected function ultimoCodigo(): string
    {
        $mensagem = $this->correio->ultima('codigo_acesso');
        $this->assertNotNull($mensagem, 'Nenhum e-mail de código foi enviado');
        $this->assertSame(1, preg_match('/\b(\d{6})\b/', $mensagem->texto, $m));
        return $m[1];
    }

    /** Valor de um cookie definido na resposta (ou null). */
    protected function cookie(ResponseInterface $resposta, string $nome): ?string
    {
        foreach ($resposta->getHeader('Set-Cookie') as $linha) {
            if (str_starts_with($linha, $nome . '=')) {
                return rawurldecode(explode(';', substr($linha, strlen($nome) + 1))[0]);
            }
        }
        return null;
    }

    protected function linhaCookie(ResponseInterface $resposta, string $nome): string
    {
        foreach ($resposta->getHeader('Set-Cookie') as $linha) {
            if (str_starts_with($linha, $nome . '=')) {
                return $linha;
            }
        }
        return '';
    }

    /** @return array<string, mixed>|null */
    protected function linha(string $sql, array $parametros = []): ?array
    {
        $consulta = $this->pdo->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Pedido cru (para testes que montam tudo à mão). */
    protected function enviar(ServerRequestInterface $pedido): ResponseInterface
    {
        return $this->app()->handle($pedido);
    }
}
