<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Erros\ErroDominio;

/**
 * Muninn · Histórico do item (regra 58): as mudanças da auditoria e os códigos anteriores
 * de qualquer área, item, tarefa ou rotina.
 */
final class Historico
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Codigos $codigos,
        private readonly Auditoria $auditoria,
        private readonly Busca $busca,
        private readonly RelogioDaConta $tempo,
    ) {
    }

    /** @return array{entidade: array<string, mixed>, mudancas: list<array<string, mixed>>, codigos_anteriores: list<array<string, mixed>>, total: int} */
    public function deCodigo(string $codigo, int $pagina, int $porPagina): array
    {
        $achado = $this->codigos->resolver($codigo);
        $entidade = $this->busca->resumo($achado['tipo'], $achado['id']) ?? throw new ErroDominio('nao_encontrado', 404);
        $resultado = $this->auditoria->daEntidade($achado['tipo'], $achado['id'], $pagina, $porPagina);
        $anteriores = $this->daConta->consultar(
            'SELECT codigo_fragmentado, valido_ate FROM codigo_historico
              WHERE conta_id = :conta_id AND entidade_tipo = :tipo AND entidade_id = :id ORDER BY valido_ate DESC, id DESC',
            ['tipo' => $achado['tipo'], 'id' => $achado['id']],
        );
        return [
            'entidade' => $entidade,
            'mudancas' => array_map(fn (array $l) => [
                'auditoria_id' => (int) $l['id'],
                'acao' => (string) $l['acao'],
                'antes' => $l['antes'],
                'depois' => $l['depois'],
                'origem_registro' => (string) $l['origem_registro'],
                'autor' => $l['autor_nome'] === null ? null : (string) $l['autor_nome'],
                'em' => $this->tempo->iso($l['em']),
                'desfeita_em' => $this->tempo->iso($l['desfeita_em']),
                'desfaz_auditoria_id' => $l['desfaz_auditoria_id'] === null ? null : (int) $l['desfaz_auditoria_id'],
                'pode_desfazer' => $l['desfeita_em'] === null && $l['desfaz_auditoria_id'] === null && $this->auditoria->desfazivel((string) $l['acao']),
            ], $resultado['linhas']),
            'codigos_anteriores' => array_map(fn (array $l) => [
                'codigo_fragmentado' => (string) $l['codigo_fragmentado'],
                'valido_ate' => $this->tempo->iso($l['valido_ate']),
            ], $anteriores),
            'total' => $resultado['total'],
        ];
    }
}
