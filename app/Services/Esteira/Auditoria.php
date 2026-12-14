<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Banco\Transacao;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;

/**
 * Auditoria (regras 56 a 58): toda gravação de dados do usuário deixa uma linha com
 * antes, depois, origem e autor. Desfazer nunca apaga: grava uma operação nova que aponta
 * a desfeita e marca a original como desfeita.
 *
 * Só as ações registradas como desfazíveis podem ser desfeitas. No núcleo, só o "vi hoje";
 * os módulos seguintes (Pomodoro, ROE) registram as suas com registrarDesfazivel().
 */
final class Auditoria
{
    /** @var array<string, callable(array<string, mixed>): void> */
    private array $desfaziveis = [];

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Contexto $contexto,
        private readonly Relogio $relogio,
        private readonly Transacao $transacao,
    ) {
    }

    /**
     * @param array<string, mixed>|null $antes
     * @param array<string, mixed>|null $depois
     * @return int o identificador da alteração (devolvido em toda gravação da API)
     */
    public function registrar(string $entidadeTipo, int $entidadeId, string $acao, ?array $antes, ?array $depois): int
    {
        return $this->daConta->inserir('auditoria', [
            'entidade_tipo' => $entidadeTipo,
            'entidade_id' => $entidadeId,
            'acao' => $acao,
            'antes' => $antes === null ? null : self::json($antes),
            'depois' => $depois === null ? null : self::json($depois),
            'origem_registro' => $this->contexto->origemRegistro,
            'autor_id' => $this->contexto->contaId ?? $this->daConta->contaId(),
            'em' => Datas::paraBanco($this->relogio->agora()),
        ]);
    }

    /**
     * Ensina a desfazer uma ação. A função recebe a linha da auditoria original
     * (antes e depois já decodificados) e reverte o efeito, sem apagar nada.
     * @param callable(array<string, mixed>): void $desfazer
     */
    public function registrarDesfazivel(string $acao, callable $desfazer): void
    {
        $this->desfaziveis[$acao] = $desfazer;
    }

    public function desfazivel(string $acao): bool
    {
        return isset($this->desfaziveis[$acao]);
    }

    /** @return array{auditoria_id: int, desfeita: array<string, mixed>} */
    public function desfazer(int $auditoriaId): array
    {
        return $this->transacao->executar(function () use ($auditoriaId): array {
            $linha = $this->daConta->consultar(
                'SELECT * FROM auditoria WHERE conta_id = :conta_id AND id = :id FOR UPDATE',
                ['id' => $auditoriaId],
            )[0] ?? throw new ErroDominio('nao_encontrado', 404);
            if ($linha['desfeita_em'] !== null) {
                throw new ErroDominio('ja_desfeita', 409);
            }
            if ($linha['desfaz_auditoria_id'] !== null || !isset($this->desfaziveis[$linha['acao']])) {
                throw new ErroDominio('desfazer_nao_permitido', 422, [], ['acao' => $linha['acao']]);
            }
            $linha['antes'] = self::decodificar($linha['antes']);
            $linha['depois'] = self::decodificar($linha['depois']);
            ($this->desfaziveis[$linha['acao']])($linha);

            $agora = Datas::paraBanco($this->relogio->agora());
            $this->daConta->atualizar('auditoria', ['id' => $auditoriaId], ['desfeita_em' => $agora]);
            $novo = $this->daConta->inserir('auditoria', [
                'entidade_tipo' => $linha['entidade_tipo'],
                'entidade_id' => $linha['entidade_id'],
                'acao' => 'desfazer',
                'antes' => $linha['depois'] === null ? null : self::json($linha['depois']),
                'depois' => self::json(['desfaz' => $linha['acao']]),
                'origem_registro' => $this->contexto->origemRegistro,
                'autor_id' => $this->contexto->contaId ?? $this->daConta->contaId(),
                'em' => $agora,
                'desfaz_auditoria_id' => $auditoriaId,
            ]);
            return ['auditoria_id' => $novo, 'desfeita' => ['auditoria_id' => $auditoriaId, 'acao' => $linha['acao']]];
        });
    }

    /**
     * As linhas de uma entidade, da mais nova para a mais antiga (Muninn).
     * @return array{linhas: list<array<string, mixed>>, total: int}
     */
    public function daEntidade(string $tipo, int $id, int $pagina, int $porPagina): array
    {
        $total = $this->daConta->contar('auditoria', ['entidade_tipo' => $tipo, 'entidade_id' => $id]);
        $linhas = $this->daConta->consultar(
            'SELECT a.*, c.nome AS autor_nome FROM auditoria a LEFT JOIN conta c ON c.id = a.autor_id
              WHERE a.conta_id = :conta_id AND a.entidade_tipo = :tipo AND a.entidade_id = :id
              ORDER BY a.em DESC, a.id DESC LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina),
            ['tipo' => $tipo, 'id' => $id],
        );
        foreach ($linhas as &$linha) {
            $linha['antes'] = self::decodificar($linha['antes']);
            $linha['depois'] = self::decodificar($linha['depois']);
        }
        return ['linhas' => $linhas, 'total' => $total];
    }

    /** @param array<string, mixed> $dados */
    private static function json(array $dados): string
    {
        return (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed>|null */
    private static function decodificar(mixed $valor): ?array
    {
        if ($valor === null) {
            return null;
        }
        $dados = json_decode((string) $valor, true);
        return is_array($dados) ? $dados : null;
    }
}
