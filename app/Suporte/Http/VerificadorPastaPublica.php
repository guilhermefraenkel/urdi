<?php

declare(strict_types=1);

namespace App\Suporte\Http;

/**
 * Confere, com pedidos HTTP de verdade, que só a pasta public/ é servida:
 * os caminhos sensíveis devem ser recusados (403 ou 404) e não devolver o conteúdo dos arquivos.
 */
final class VerificadorPastaPublica
{
    /** Caminhos que nunca podem ser servidos. */
    public const PROIBIDOS = [
        '/.env', '/.env.example', '/.git/config', '/.gitignore', '/.htaccess',
        '/composer.json', '/composer.lock', '/phpunit.xml', '/README.md',
        '/docs/', '/docs/api.md', '/vendor/', '/vendor/autoload.php',
        '/database/', '/database/migrations/', '/lang/pt-BR/marca.json',
        '/config/settings.php', '/app/Aplicacao.php', '/storage/logs/', '/tests/', '/bin/urdi',
        '/public/.htaccess', '/urdi/.env', '/urdi/docs/', '/urdi/composer.json',
    ];

    /** Caminhos que devem ser servidos (prova de que public/ funciona). */
    public const PERMITIDOS = ['/entrar', '/assets/css/urdi.css'];

    /** Trechos que denunciariam um arquivo sensível entregue por engano. */
    private const SINAIS = ['APP_SECRET', 'DB_PASSWORD', '"require"', '<?php', 'vendor/autoload', '[core]', 'Require all denied'];

    /**
     * @return list<array{caminho: string, esperado: string, status: int, ok: bool, motivo: string}>
     */
    public function verificar(string $base): array
    {
        $base = rtrim($base, '/');
        $resultados = [];
        foreach (self::PROIBIDOS as $caminho) {
            [$status, $corpo] = $this->pedir($base . $caminho);
            $vazou = $this->vazou($corpo);
            $ok = in_array($status, [403, 404], true) && !$vazou;
            $resultados[] = [
                'caminho' => $caminho,
                'esperado' => '403/404',
                'status' => $status,
                'ok' => $ok,
                'motivo' => $vazou ? 'conteudo' : ($ok ? '' : 'status'),
            ];
        }
        foreach (self::PERMITIDOS as $caminho) {
            [$status] = $this->pedir($base . $caminho);
            $resultados[] = ['caminho' => $caminho, 'esperado' => '200', 'status' => $status, 'ok' => $status === 200, 'motivo' => $status === 200 ? '' : 'status'];
        }
        return $resultados;
    }

    private function vazou(string $corpo): bool
    {
        foreach (self::SINAIS as $sinal) {
            if (str_contains($corpo, $sinal)) {
                return true;
            }
        }
        return false;
    }

    /** @return array{0: int, 1: string} */
    private function pedir(string $url): array
    {
        $contexto = stream_context_create(['http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
            'header' => "Accept: text/html\r\n",
        ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $corpo = @file_get_contents($url, false, $contexto);
        $status = 0;
        foreach ($http_response_header ?? [] as $linha) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $linha, $m)) {
                $status = (int) $m[1];
            }
        }
        return [$status, $corpo === false ? '' : $corpo];
    }
}
