<?php

declare(strict_types=1);

namespace App\Console;

use App\Aplicacao;
use App\Models\Contas;
use App\Services\Acesso\Convites;
use App\Services\Acesso\TokensApi;
use App\Services\Esteira\RecalculoDiario;
use App\Suporte\Erros\ErroDominio;
use Psr\Container\ContainerInterface;
use App\Suporte\Banco\Conexao;
use App\Suporte\Banco\Migrador;
use App\Suporte\Http\VerificadorPastaPublica;
use App\Suporte\Idioma\PseudoIdioma;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Idioma\VerificadorChaves;
use Throwable;

/**
 * Comandos de linha da Urdi: php bin/urdi <comando> [opções].
 * As mensagens também vêm dos arquivos de tradução (lang/{idioma}/cli.json).
 */
final class Console
{
    /** @var array<string, mixed> */
    private array $config;
    private Tradutor $t;
    private ContainerInterface $container;

    /** @param list<string> $argv */
    public static function executar(array $argv): int
    {
        Aplicacao::carregarAmbiente();
        return (new self())->rodar(array_slice($argv, 1));
    }

    public function __construct()
    {
        $this->config = Aplicacao::configuracao();
        // A linha de comando não precisa do APP_SECRET para os comandos que não o usam.
        $this->container = Aplicacao::container($this->config);
        $this->t = $this->container->get(Tradutor::class);
    }

    /** @param list<string> $args */
    public function rodar(array $args): int
    {
        $comando = $args[0] ?? 'ajuda';
        $opcoes = array_slice($args, 1);

        try {
            return match ($comando) {
                'migrar' => $this->migrar($opcoes),
                'migrar:situacao' => $this->situacao(),
                'chave:gerar' => $this->gerarChave($opcoes),
                'idioma:pseudo' => $this->pseudo(),
                'idioma:verificar' => $this->verificarChaves(),
                'verificar-publica' => $this->verificarPublica($opcoes),
                'conta:admin' => $this->contaAdmin($opcoes),
                'convite:criar' => $this->conviteCriar($opcoes),
                'token:criar' => $this->tokenCriar($opcoes),
                'token:listar' => $this->tokenListar($opcoes),
                'token:revogar' => $this->tokenRevogar($opcoes),
                'nota:recalcular-diario' => $this->recalcularDiario($opcoes),
                'ajuda', '--help', '-h' => $this->ajuda(),
                default => $this->desconhecido($comando),
            };
        } catch (ErroDominio $erro) {
            $this->erro($this->t->t('erro.' . $erro->codigo, $erro->parametros));
            return 1;
        } catch (Throwable $erro) {
            $this->erro($this->t->t('cli.falha', ['mensagem' => $erro->getMessage()]));
            return 1;
        }
    }

    private function ajuda(): int
    {
        $this->linha($this->t->t('cli.ajuda.titulo', ['marca' => $this->t->t('marca.nome')]));
        foreach (['migrar', 'migrar_situacao', 'chave_gerar', 'idioma_pseudo', 'idioma_verificar', 'verificar_publica', 'conta_admin', 'convite_criar', 'token_criar', 'token_listar', 'token_revogar', 'nota_recalcular_diario'] as $c) {
            $this->linha('  ' . $this->t->t("cli.ajuda.{$c}"));
        }
        return 0;
    }

    private function desconhecido(string $comando): int
    {
        $this->erro($this->t->t('cli.desconhecido', ['comando' => $comando]));
        $this->ajuda();
        return 1;
    }

    /** @param list<string> $opcoes */
    private function migrar(array $opcoes): int
    {
        $db = $this->config['db'];
        $banco = $this->opcao($opcoes, 'banco') ?? $db['banco'];
        if (in_array('--criar-banco', $opcoes, true)) {
            Conexao::criarBanco($db, $banco);
        }
        $this->aplicar($db, $banco, $this->config['caminhos']['migracoes']);

        // Com --banco=, é só aquele banco (o principal, com outro nome).
        if ($this->opcao($opcoes, 'banco') === null && $this->config['metricas']['ativas']) {
            $metricas = $this->config['metricas'];
            if (in_array('--criar-banco', $opcoes, true)) {
                Conexao::criarBanco($metricas, $metricas['banco']);
            }
            $this->aplicar($metricas, $metricas['banco'], $this->config['caminhos']['migracoes_metricas']);
        }
        return 0;
    }

    /** @param array<string, mixed> $db */
    private function aplicar(array $db, string $banco, string $pasta): void
    {
        $migrador = new Migrador(Conexao::criar($db, $banco), $pasta);
        foreach ($migrador->alterados() as $arquivo) {
            $this->erro($this->t->t('cli.migrar.alterado', ['arquivo' => $arquivo]));
        }
        $aplicados = $migrador->aplicarPendentes(fn (string $a) => $this->linha($this->t->t('cli.migrar.aplicado', ['arquivo' => $a])));
        $this->linha($aplicados === []
            ? $this->t->t('cli.migrar.nada_pendente', ['banco' => $banco])
            : $this->t->t('cli.migrar.concluido', ['n' => count($aplicados), 'banco' => $banco]));
    }

    private function situacao(): int
    {
        $this->mostrarSituacao($this->config['db'], $this->config['caminhos']['migracoes']);
        if ($this->config['metricas']['ativas']) {
            $this->mostrarSituacao($this->config['metricas'], $this->config['caminhos']['migracoes_metricas']);
        }
        return 0;
    }

    /** @param array<string, mixed> $db */
    private function mostrarSituacao(array $db, string $pasta): void
    {
        $migrador = new Migrador(Conexao::criar($db), $pasta);
        $this->linha($this->t->t('cli.situacao.banco', ['banco' => $db['banco']]));
        $aplicados = $migrador->aplicados();
        foreach (array_keys($migrador->scripts()) as $arquivo) {
            $this->linha(($aplicados[$arquivo] ?? null) !== null
                ? $this->t->t('cli.situacao.aplicado', ['arquivo' => $arquivo])
                : $this->t->t('cli.situacao.pendente', ['arquivo' => $arquivo]));
        }
        foreach ($migrador->alterados() as $arquivo) {
            $this->erro($this->t->t('cli.migrar.alterado', ['arquivo' => $arquivo]));
        }
    }

    /** @param list<string> $opcoes */
    private function gerarChave(array $opcoes): int
    {
        $chave = bin2hex(random_bytes(32));
        if (!in_array('--gravar', $opcoes, true)) {
            $this->linha($chave);
            return 0;
        }
        $arquivo = $this->config['caminhos']['raiz'] . '/.env';
        $conteudo = is_file($arquivo) ? (string) file_get_contents($arquivo) : '';
        if (preg_match('/^APP_SECRET=\S+/m', $conteudo)) {
            $this->erro($this->t->t('cli.chave.ja_existe'));
            return 1;
        }
        $conteudo = preg_match('/^APP_SECRET=$/m', $conteudo)
            ? (string) preg_replace('/^APP_SECRET=$/m', 'APP_SECRET=' . $chave, $conteudo)
            : rtrim($conteudo) . "\nAPP_SECRET={$chave}\n";
        file_put_contents($arquivo, $conteudo);
        $this->linha($this->t->t('cli.chave.gravada'));
        return 0;
    }

    private function pseudo(): int
    {
        $n = PseudoIdioma::gerar($this->config['caminhos']['idiomas'], $this->t->padrao());
        $this->linha($this->t->t('cli.pseudo.gerado', ['n' => $n, 'codigo' => PseudoIdioma::CODIGO]));
        return 0;
    }

    private function verificarChaves(): int
    {
        $raiz = $this->config['caminhos']['raiz'];
        $verificador = new VerificadorChaves($this->t, [$raiz . '/app', $raiz . '/config', $raiz . '/public/assets/js']);
        $faltando = $verificador->faltando();
        foreach ($faltando as $chave => $arquivos) {
            $this->erro($this->t->t('cli.chaves.faltando', ['chave' => $chave, 'arquivos' => implode(', ', $arquivos)]));
        }
        foreach ($verificador->orfas() as $idioma => $chaves) {
            $this->erro($this->t->t('cli.chaves.orfas', ['idioma' => $idioma, 'chaves' => implode(', ', $chaves)]));
        }
        if ($faltando === []) {
            $this->linha($this->t->t('cli.chaves.ok', ['n' => count($verificador->chavesUsadas())]));
        }
        return $faltando === [] ? 0 : 1;
    }

    /** @param list<string> $opcoes */
    private function verificarPublica(array $opcoes): int
    {
        $base = $opcoes[0] ?? $this->config['app']['url'];
        if ($base === '') {
            $this->erro($this->t->t('cli.publica.sem_url'));
            return 1;
        }
        $this->linha($this->t->t('cli.publica.conferindo', ['url' => $base]));
        $falhas = 0;
        foreach ((new VerificadorPastaPublica())->verificar($base) as $r) {
            $chave = $r['ok'] ? 'cli.publica.ok' : 'cli.publica.problema_' . $r['motivo'];
            $texto = $this->t->t($chave, ['caminho' => $r['caminho'], 'status' => $r['status'], 'esperado' => $r['esperado']]);
            $r['ok'] ? $this->linha($texto) : $this->erro($texto);
            $falhas += $r['ok'] ? 0 : 1;
        }
        $this->linha($falhas === 0 ? $this->t->t('cli.publica.tudo_certo') : $this->t->t('cli.publica.resumo', ['n' => $falhas]));
        return $falhas === 0 ? 0 : 1;
    }

    /**
     * Primeiro administrador (ou promover uma conta). A conta nasce sem senha:
     * a pessoa entra com o código por e-mail.
     * @param list<string> $opcoes
     */
    private function contaAdmin(array $opcoes): int
    {
        $email = Contas::normalizarEmail((string) $this->opcao($opcoes, 'email'));
        $nome = trim((string) $this->opcao($opcoes, 'nome'));
        if (!Contas::emailValido($email)) {
            $this->erro($this->t->t('cli.conta.uso'));
            return 1;
        }
        $contas = $this->container->get(Contas::class);
        $conta = $contas->porEmail($email);
        if ($conta !== null) {
            if (!in_array('--promover', $opcoes, true)) {
                $this->erro($this->t->t('cli.conta.ja_existe', ['email' => $email]));
                return 1;
            }
            $contas->definirPapel((int) $conta['id'], 'administrador');
            $this->linha($this->t->t('cli.conta.promovida', ['email' => $email]));
            return 0;
        }
        if ($nome === '') {
            $this->erro($this->t->t('cli.conta.uso'));
            return 1;
        }
        $contas->transacao(fn () => $contas->criar($nome, $email, 'administrador', $this->config['app']['idioma_padrao'], $this->config['app']['fuso_padrao']));
        $this->linha($this->t->t('cli.conta.criada', ['email' => $email, 'url' => $this->config['app']['url'] . '/entrar']));
        return 0;
    }

    /** @param list<string> $opcoes */
    private function conviteCriar(array $opcoes): int
    {
        $dias = (int) ($this->opcao($opcoes, 'dias') ?? Convites::DIAS_PADRAO);
        $convite = $this->container->get(Convites::class)->gerar(null, $this->opcao($opcoes, 'email'), $dias);
        $this->linha($this->t->t('cli.convite.criado', ['dias' => $dias]));
        $this->linha($this->config['app']['url'] . '/convite/' . $convite['token']);
        return 0;
    }

    /** @param list<string> $opcoes */
    private function tokenCriar(array $opcoes): int
    {
        $conta = $this->contaDaOpcao($opcoes);
        $dias = $this->opcao($opcoes, 'dias');
        $token = $this->container->get(TokensApi::class)->criar(
            (int) $conta['id'],
            (string) $this->opcao($opcoes, 'nome'),
            $this->opcao($opcoes, 'permissao') ?? 'so_ver',
            $dias === null ? null : max(1, (int) $dias),
        );
        $this->linha($this->t->t('cli.token.criado', ['id' => $token['id']]));
        $this->linha($token['token']);
        return 0;
    }

    /** @param list<string> $opcoes */
    private function tokenListar(array $opcoes): int
    {
        $conta = $this->contaDaOpcao($opcoes);
        $tokens = $this->container->get(TokensApi::class)->listar((int) $conta['id']);
        if ($tokens === []) {
            $this->linha($this->t->t('cli.token.nenhum'));
        }
        foreach ($tokens as $token) {
            $this->linha($this->t->t('cli.token.linha', [
                'id' => $token['id'],
                'nome' => $token['nome'],
                'permissao' => $token['permissao'],
                'situacao' => $token['revogado_em'] !== null ? 'revogado' : 'ativo',
                'uso' => $token['ultimo_uso_em'] ?? '-',
            ]));
        }
        return 0;
    }

    /** @param list<string> $opcoes */
    private function tokenRevogar(array $opcoes): int
    {
        $conta = $this->contaDaOpcao($opcoes);
        $this->container->get(TokensApi::class)->revogar((int) $conta['id'], (int) $this->opcao($opcoes, 'id'));
        $this->linha($this->t->t('cli.token.revogado'));
        return 0;
    }

    /** @param list<string> $opcoes @return array<string, mixed> */
    private function contaDaOpcao(array $opcoes): array
    {
        $email = (string) $this->opcao($opcoes, 'email');
        return $this->container->get(Contas::class)->porEmail($email)
            ?? throw new \RuntimeException($this->t->t('cli.conta.nao_existe', ['email' => $email]));
    }

    /** @param list<string> $opcoes */
    private function opcao(array $opcoes, string $nome): ?string
    {
        foreach ($opcoes as $o) {
            if (str_starts_with($o, "--{$nome}=")) {
                return substr($o, strlen($nome) + 3);
            }
        }
        return null;
    }

    /**
     * Recálculo diário das notas: para o cron, de hora em hora. --hora= muda a hora local
     * a partir da qual a madrugada conta (padrão 3).
     * @param list<string> $opcoes
     */
    private function recalcularDiario(array $opcoes): int
    {
        $hora = $this->opcao($opcoes, 'hora');
        $resultado = $this->container->get(RecalculoDiario::class)->executar(
            $hora === null ? RecalculoDiario::HORA_PADRAO : max(0, min(23, (int) $hora)),
        );
        $this->linha($this->t->t('cli.nota.recalculadas', $resultado));
        return 0;
    }

    private function linha(string $texto): void
    {
        fwrite(STDOUT, $texto . PHP_EOL);
    }

    private function erro(string $texto): void
    {
        fwrite(STDERR, $texto . PHP_EOL);
    }
}
