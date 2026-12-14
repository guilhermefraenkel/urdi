<?php

declare(strict_types=1);

namespace App\Middlewares;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;
use PDO;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Repetição segura (cabeçalho Idempotency-Key): o mesmo pedido repetido, por falha de rede,
 * devolve a mesma resposta sem criar nada de novo. A mesma chave com outro pedido é recusada.
 * As chaves valem por 24 horas; as velhas são limpas aos poucos, a cada pedido novo.
 */
final class IdempotenciaMiddleware implements MiddlewareInterface
{
    public const CABECALHO = 'Idempotency-Key';
    private const VALIDADE_HORAS = 24;

    public function __construct(
        private readonly DaConta $daConta,
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
        private readonly ResponseFactoryInterface $respostas,
    ) {
    }

    public function process(ServerRequestInterface $requisicao, RequestHandlerInterface $proximo): ResponseInterface
    {
        $chave = trim($requisicao->getHeaderLine(self::CABECALHO));
        if ($chave === '' || in_array(strtoupper($requisicao->getMethod()), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $proximo->handle($requisicao);
        }
        if (strlen($chave) > 100 || !preg_match('/^[\x21-\x7E]+$/', $chave)) {
            throw new ErroDominio('chave_de_repeticao_invalida', 422, [], ['cabecalho' => self::CABECALHO, 'maximo' => 100]);
        }

        $rota = strtoupper($requisicao->getMethod()) . ' ' . $requisicao->getUri()->getPath();
        $corpo = hash('sha256', (string) json_encode($requisicao->getParsedBody(), JSON_UNESCAPED_UNICODE));
        $limite = Datas::paraBanco($this->relogio->agora()->modify('-' . self::VALIDADE_HORAS . ' hours'));

        $guardado = $this->daConta->consultar(
            'SELECT * FROM idempotencia WHERE conta_id = :conta_id AND chave = :chave AND criado_em > :limite',
            ['chave' => $chave, 'limite' => $limite],
        )[0] ?? null;
        if ($guardado !== null) {
            if ($guardado['rota'] !== $rota || $guardado['corpo_hash'] !== $corpo) {
                throw new ErroDominio('chave_de_repeticao_usada', 422, [], ['cabecalho' => self::CABECALHO]);
            }
            $resposta = $this->respostas->createResponse((int) $guardado['status_resposta']);
            $resposta->getBody()->write((string) $guardado['resposta']);
            return $resposta
                ->withHeader('Content-Type', 'application/json; charset=utf-8')
                ->withHeader('Idempotency-Replayed', 'true');
        }

        $resposta = $proximo->handle($requisicao);
        if ($resposta->getStatusCode() < 500) {
            $this->daConta->executar(
                'DELETE FROM idempotencia WHERE conta_id = :conta_id AND (chave = :chave OR criado_em <= :limite)',
                ['chave' => $chave, 'limite' => $limite],
            );
            $this->daConta->inserir('idempotencia', [
                'chave' => $chave,
                'rota' => $rota,
                'corpo_hash' => $corpo,
                'status_resposta' => $resposta->getStatusCode(),
                'resposta' => (string) $resposta->getBody(),
                'criado_em' => Datas::paraBanco($this->relogio->agora()),
            ]);
        }
        return $resposta;
    }
}
