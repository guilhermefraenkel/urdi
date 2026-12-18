<?php

/**
 * Urdi · monta um pacote .zip para publicar numa hospedagem sem SSH (envio pelo cPanel).
 *
 * Leva os arquivos versionados no Git (menos tests/, docs/ e ferramentas de desenvolvimento)
 * e a pasta vendor/ desta máquina. O pacote vai para publicacao/, que fica fora do Git.
 *
 *   php bin/empacotar.php                 pacote de atualização, SEM .env (não toca nas senhas do servidor)
 *   php bin/empacotar.php --env=arquivo   primeira instalação: inclui o arquivo como .env;
 *                                         se ele tiver "APP_SECRET=" vazio, gera a chave
 *
 * Veja docs/Guia de publicacao na web.md.
 */

declare(strict_types=1);

$raiz = dirname(__DIR__);
chdir($raiz);

$env = null;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--env=')) {
        $env = substr($arg, 6);
    } else {
        fwrite(STDERR, "Opção desconhecida: {$arg}\n");
        exit(1);
    }
}
if ($env !== null && !is_file($env)) {
    fwrite(STDERR, "Arquivo não encontrado: {$env}\n");
    exit(1);
}

$fora = ['tests/', 'docs/', 'phpunit.xml', '.github/', 'bin/empacotar.php'];
$arquivos = array_filter(explode("\n", (string) shell_exec('git ls-files --cached --others --exclude-standard')));
$arquivos = array_values(array_filter($arquivos, static function (string $a) use ($fora): bool {
    foreach ($fora as $f) {
        if (str_starts_with($a, $f)) {
            return false;
        }
    }
    return is_file($a);
}));
$vendor = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('vendor', FilesystemIterator::SKIP_DOTS));
foreach ($vendor as $f) {
    $arquivos[] = str_replace('\\', '/', $f->getPathname());
}

@mkdir($raiz . '/publicacao', 0777, true);
$tipo = $env === null ? 'atualizacao' : 'instalacao';
$destino = $raiz . '/publicacao/urdi-' . $tipo . '-' . date('Ymd-His') . '.zip';

$zip = new ZipArchive();
if ($zip->open($destino, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Não consegui criar {$destino}\n");
    exit(1);
}
foreach ($arquivos as $a) {
    if (str_ends_with($a, '.sh') || $a === 'bin/urdi') {
        // Scripts do servidor com fim de linha Unix, mesmo vindos do Windows
        $zip->addFromString($a, str_replace("\r\n", "\n", (string) file_get_contents($a)));
    } else {
        $zip->addFile($a, $a);
    }
}
if ($env !== null) {
    $conteudo = str_replace("\r\n", "\n", (string) file_get_contents($env));
    $conteudo = preg_replace('/^APP_SECRET=\s*$/m', 'APP_SECRET=' . bin2hex(random_bytes(32)), $conteudo);
    $zip->addFromString('.env', (string) $conteudo);
}
$zip->close();

printf("%d arquivos%s -> %s (%.1f MB)\n", count($arquivos), $env !== null ? ' + .env' : '', $destino, filesize($destino) / 1048576);
