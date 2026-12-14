<?php

declare(strict_types=1);

namespace App\Console;

use App\Aplicacao;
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
        $this->t = Aplicacao::container($this->config)->get(Tradutor::class);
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
                'ajuda', '--help', '-h' => $this->ajuda(),
                default => $this->desconhecido($comando),
            };
        } catch (Throwable $erro) {
            $this->erro($this->t->t('cli.falha', ['mensagem' => $erro->getMessage()]));
            return 1;
        }
    }

    private function ajuda(): int
    {
        $this->linha($this->t->t('cli.ajuda.titulo', ['marca' => $this->t->t('marca.nome')]));
        foreach (['migrar', 'migrar_situacao', 'chave_gerar', 'idioma_pseudo', 'idioma_verificar', 'verificar_publica'] as $c) {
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
        $migrador = new Migrador(Conexao::criar($db, $banco), $this->config['caminhos']['migracoes']);

        foreach ($migrador->alterados() as $arquivo) {
            $this->erro($this->t->t('cli.migrar.alterado', ['arquivo' => $arquivo]));
        }
        $aplicados = $migrador->aplicarPendentes(fn (string $a) => $this->linha($this->t->t('cli.migrar.aplicado', ['arquivo' => $a])));
        $this->linha($aplicados === []
            ? $this->t->t('cli.migrar.nada_pendente', ['banco' => $banco])
            : $this->t->t('cli.migrar.concluido', ['n' => count($aplicados), 'banco' => $banco]));
        return 0;
    }

    private function situacao(): int
    {
        $migrador = new Migrador(Conexao::criar($this->config['db']), $this->config['caminhos']['migracoes']);
        $aplicados = $migrador->aplicados();
        foreach (array_keys($migrador->scripts()) as $arquivo) {
            $this->linha(($aplicados[$arquivo] ?? null) !== null
                ? $this->t->t('cli.situacao.aplicado', ['arquivo' => $arquivo])
                : $this->t->t('cli.situacao.pendente', ['arquivo' => $arquivo]));
        }
        foreach ($migrador->alterados() as $arquivo) {
            $this->erro($this->t->t('cli.migrar.alterado', ['arquivo' => $arquivo]));
        }
        return 0;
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

    private function linha(string $texto): void
    {
        fwrite(STDOUT, $texto . PHP_EOL);
    }

    private function erro(string $texto): void
    {
        fwrite(STDERR, $texto . PHP_EOL);
    }
}
