<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Limite de uso por token e por minuto (API de integração). Um contador por janela de um
 * minuto no banco: funciona em hospedagem compartilhada, sem Redis nem processo à parte.
 * Passou do limite: 429 limite_de_uso, com Retry-After; toda resposta traz quanto resta.
 */
final class LimiteUsoMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
        private readonly int $porMinuto,
    ) {
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        $token = $requisicao->getAttribute(AutenticacaoMiddleware::ATRIBUTO_TOKEN);
        if (!is_array($token) || $this->porMinuto <= 0) {
            return $proximo->handle($requisicao);
        }
        $agora = $this->relogio->agora();
        $janela = $agora->setTime((int) $agora->format('H'), (int) $agora->format('i'), 0);
        $tokenId = (int) $token['id'];

        $this->pdo->prepare(
            'INSERT INTO limite_uso (token_id, janela, pedidos) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE pedidos = pedidos + 1'
        )->execute([$tokenId, Datas::paraBanco($janela)]);
        $consulta = $this->pdo->prepare('SELECT pedidos FROM limite_uso WHERE token_id = ? AND janela = ?');
        $consulta->execute([$tokenId, Datas::paraBanco($janela)]);
        $pedidos = (int) $consulta->fetchColumn();
        if ($pedidos === 1) {
            // Primeiro pedido do minuto: aproveita para limpar as janelas velhas deste token.
            $this->pdo->prepare('DELETE FROM limite_uso WHERE token_id = ? AND janela < ?')
                ->execute([$tokenId, Datas::paraBanco($janela->modify('-1 hour'))]);
        }

        $espera = max(1, 60 - (int) $agora->format('s'));
        $cabecalhos = [
            'X-RateLimit-Limit' => (string) $this->porMinuto,
            'X-RateLimit-Remaining' => (string) max(0, $this->porMinuto - $pedidos),
        ];
        if ($pedidos > $this->porMinuto) {
            throw new ErroDominio('limite_de_uso', 429, ['segundos' => $espera], ['limite_por_minuto' => $this->porMinuto, 'tentar_em_segundos' => $espera],
                $cabecalhos + ['Retry-After' => (string) $espera]);
        }
        $resposta = $proximo->handle($requisicao);
        foreach ($cabecalhos as $nome => $valor) {
            $resposta = $resposta->withHeader($nome, $valor);
        }
        return $resposta;
    }
}
