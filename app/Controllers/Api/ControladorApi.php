<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Esteira\Validar;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Base das operações da API (as duas portas: /api/v1 por token e /app/v1 pelas telas).
 * Respostas:
 * - leitura: {"dados": ...}; listas com {"paginacao": {pagina, por_pagina, total}};
 * - gravação: {"dados": ..., "auditoria_id": n, "avisos": [{codigo, mensagem, ...}]}.
 * Dados e códigos neutros; só as mensagens dos avisos vêm na língua da pessoa.
 */
abstract class ControladorApi
{
    public const POR_PAGINA_PADRAO = 25;
    public const POR_PAGINA_MAXIMO = 100;

    public function __construct(protected readonly Tradutor $tradutor)
    {
    }

    /** O corpo JSON do pedido (objeto). @return array<string, mixed> */
    protected function corpo(ServerRequestInterface $requisicao): array
    {
        $corpo = $requisicao->getParsedBody();
        if ($corpo === null || $corpo === []) {
            return [];
        }
        if (!is_array($corpo) || array_is_list($corpo)) {
            throw new ErroDominio('requisicao_invalida', 400);
        }
        unset($corpo['_csrf']);
        return $corpo;
    }

    /**
     * O corpo, recusando os campos que a operação não conhece e os obrigatórios que faltarem.
     * @param list<string> $permitidos
     * @param list<string> $obrigatorios
     * @return array<string, mixed>
     */
    protected function campos(ServerRequestInterface $requisicao, array $permitidos, array $obrigatorios = []): array
    {
        $corpo = $this->corpo($requisicao);
        Validar::soCampos($corpo, $permitidos);
        foreach ($obrigatorios as $campo) {
            if (!array_key_exists($campo, $corpo)) {
                throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => $campo]);
            }
        }
        return $corpo;
    }

    /** @return array{0: int, 1: int} página e itens por página */
    protected function paginacao(ServerRequestInterface $requisicao): array
    {
        $q = $requisicao->getQueryParams();
        $pagina = filter_var($q['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $porPagina = filter_var($q['por_pagina'] ?? self::POR_PAGINA_PADRAO, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::POR_PAGINA_MAXIMO]]);
        if ($pagina === false || $porPagina === false) {
            throw new ErroDominio('valor_fora_da_faixa', 422, ['minimo' => 1, 'maximo' => self::POR_PAGINA_MAXIMO], ['campo' => 'por_pagina', 'minimo' => 1, 'maximo' => self::POR_PAGINA_MAXIMO]);
        }
        return [$pagina, $porPagina];
    }

    protected function marcado(ServerRequestInterface $requisicao, string $nome): bool
    {
        $valor = $requisicao->getQueryParams()[$nome] ?? null;
        return $valor !== null && filter_var($valor, FILTER_VALIDATE_BOOL);
    }

    /** @param array<string, mixed> $corpo */
    protected function json(ResponseInterface $resposta, array $corpo, int $status = 200): ResponseInterface
    {
        $resposta->getBody()->write((string) json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
        return $resposta->withStatus($status)->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    protected function dados(ResponseInterface $resposta, mixed $dados, int $status = 200): ResponseInterface
    {
        return $this->json($resposta, ['dados' => $dados], $status);
    }

    /** @param list<array<string, mixed>> $lista */
    protected function lista(ResponseInterface $resposta, array $lista, int $pagina, int $porPagina, int $total): ResponseInterface
    {
        return $this->json($resposta, [
            'dados' => $lista,
            'paginacao' => ['pagina' => $pagina, 'por_pagina' => $porPagina, 'total' => $total],
        ]);
    }

    /**
     * Resposta de uma gravação: os dados, o identificador da auditoria e os avisos traduzidos.
     * @param array<string, mixed> $resultado o que o serviço devolveu
     * @param string $chave a chave dos dados principais (item, tarefa, area...)
     */
    protected function gravacao(ResponseInterface $resposta, array $resultado, string $chave, int $status = 200): ResponseInterface
    {
        $corpo = ['dados' => $resultado[$chave] ?? null];
        foreach ($resultado as $nome => $valor) {
            if (!in_array($nome, [$chave, 'auditoria_id', 'avisos'], true)) {
                $corpo[$nome] = $valor;
            }
        }
        $corpo['auditoria_id'] = $resultado['auditoria_id'] ?? null;
        $corpo['avisos'] = $this->avisos($resultado['avisos'] ?? []);
        return $this->json($resposta, $corpo, $status);
    }

    /**
     * @param list<array<string, mixed>> $avisos
     * @return list<array<string, mixed>>
     */
    protected function avisos(array $avisos): array
    {
        return array_map(function (array $aviso): array {
            $parametros = $aviso;
            unset($parametros['codigo']);
            if (isset($aviso['campos']) && is_array($aviso['campos'])) {
                $parametros['campos'] = implode(', ', array_map(fn (string $c) => $this->tradutor->t("esteira.campo.{$c}"), $aviso['campos']));
            }
            return $aviso + ['mensagem' => $this->tradutor->t('aviso.' . $aviso['codigo'], $parametros)];
        }, $avisos);
    }

    /** Aviso para quem usou um código antigo (achado pelo histórico). @return list<array<string, mixed>> */
    protected function avisoDeLugar(bool $mudou, string $procurado, string $atual): array
    {
        return $mudou ? [['codigo' => 'codigo_mudou', 'anterior' => $procurado, 'atual' => $atual]] : [];
    }

    protected function arg(array $args, string $nome): string
    {
        return rawurldecode((string) ($args[$nome] ?? ''));
    }
}
