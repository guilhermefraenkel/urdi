<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Autoria;
use App\Services\Esteira\Registro;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Erros\ErroDominio;

/**
 * Muninn da ação (regras 21 a 23): toda mudança de lugar ou de marca gera uma linha, e nada é apagado.
 * Cada movimento guarda na auditoria o estado anterior da ação e da sua linha no bloco; desfazer
 * devolve esse estado e grava um movimento novo, que aponta o desfeito.
 */
final class Movimentos
{
    public const ACAO = 'pomodoro_movimento';
    public const ABERTOS = ['bloco', 'backlog_dia', 'roe'];
    private const ESTADO = ['lugar', 'backlog_data', 'espurgada', 'promovida_para_id'];
    private const LINHA = ['origem', 'nasceu_fuga', 'marca', 'marcada_em', 'retirada_em', 'desfeito_em'];

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Registro $registro,
        private readonly RelogioDaConta $tempo,
        private readonly BlocoAtual $atual,
    ) {
    }

    /**
     * Executa a mudança e grava o movimento com o estado de antes.
     * @param callable(): array<string, mixed> $mudar devolve o que for útil guardar no "depois" (ex.: registro_id)
     * @return int o identificador da alteração
     */
    public function registrar(int $acaoId, string $tipo, ?string $de, ?string $para, ?int $blocoId, callable $mudar, ?string $observacao = null): int
    {
        $antes = $tipo === 'nascer' ? null : [
            'acao' => array_intersect_key($this->daConta->obter('acao', ['id' => $acaoId]), array_flip(self::ESTADO)),
            'bloco_id' => $blocoId,
            'linha' => $blocoId === null ? null : $this->linhaDoBloco($blocoId, $acaoId),
        ];
        $depois = ['tipo' => $tipo, 'de' => $de, 'para' => $para] + $mudar();
        $auditoriaId = $this->auditoria->registrar('acao', $acaoId, self::ACAO, $antes, $depois);
        $this->inserir($acaoId, $tipo, $de, $para, $blocoId, $observacao, $auditoriaId);
        return $auditoriaId;
    }

    /** O último movimento que ainda vale. @return array<string, mixed>|null */
    public function ultimo(int $acaoId): ?array
    {
        return $this->daConta->consultar(
            'SELECT * FROM acao_movimento WHERE conta_id = :conta_id AND acao_id = :acao
                AND desfeito_em IS NULL AND desfaz_movimento_id IS NULL ORDER BY id DESC LIMIT 1',
            ['acao' => $acaoId],
        )[0] ?? null;
    }

    /** @return int o identificador da alteração que desfez */
    public function desfazerUltimo(int $acaoId): int
    {
        $this->daConta->obter('acao', ['id' => $acaoId]);
        $ultimo = $this->ultimo($acaoId) ?? throw new ErroDominio('nada_a_desfazer', 409);
        return $this->auditoria->desfazer((int) $ultimo['auditoria_id'])['auditoria_id'];
    }

    /**
     * Chamado pela Auditoria, dentro da transação dela (também pela operação geral de desfazer).
     * @param array<string, mixed> $auditoria
     */
    public function desfazerPelaAuditoria(array $auditoria): void
    {
        $this->atual->travar();
        $movimento = $this->daConta->obter('acao_movimento', ['auditoria_id' => (int) $auditoria['id']]);
        $acao = $this->daConta->obter('acao', ['id' => (int) $movimento['acao_id']]);
        if (($this->ultimo((int) $acao['id'])['id'] ?? null) !== $movimento['id']) {
            throw new ErroDominio('movimento_nao_e_o_ultimo', 409);
        }
        if ($movimento['tipo'] === 'promover') {
            throw new ErroDominio('promocao_nao_se_desfaz', 422);
        }
        if ($acao['acao_pai_id'] !== null
            && $this->daConta->obter('acao', ['id' => (int) $acao['acao_pai_id']])['lugar'] === 'concluida') {
            throw new ErroDominio('mae_ja_concluida', 409, [], ['mae' => (int) $acao['acao_pai_id']]);
        }
        if ($movimento['tipo'] === 'desdobrar') {
            $this->recolherFilhas((int) $acao['id']);
        }
        if ($movimento['tipo'] === 'nascer') {
            $this->recolher($movimento);
            return;
        }
        $this->restaurar($movimento, $auditoria['antes'] ?? []);
        if (isset($auditoria['depois']['registro_id'])) {
            $this->registro->desfazerPomodoro((int) $auditoria['depois']['registro_id']);
        }
        $this->anotarDesfeito($movimento);
    }

    /** Muninn: do mais novo para o mais antigo. @return list<array<string, mixed>> */
    public function historico(int $acaoId): array
    {
        $this->daConta->obter('acao', ['id' => $acaoId]);
        return array_map(fn (array $m) => [
            'id' => (int) $m['id'],
            'em' => $this->tempo->iso((string) $m['datahora']),
            'tipo' => (string) $m['tipo'],
            'de' => $m['de'],
            'para' => $m['para'],
            'bloco_id' => $m['bloco_id'] === null ? null : (int) $m['bloco_id'],
            'observacao' => $m['observacao'],
            'origem_registro' => (string) $m['origem_registro'],
            'auditoria_id' => $m['auditoria_id'] === null ? null : (int) $m['auditoria_id'],
            'desfeito_em' => $this->tempo->iso($m['desfeito_em']),
            'desfaz_movimento_id' => $m['desfaz_movimento_id'] === null ? null : (int) $m['desfaz_movimento_id'],
        ], $this->daConta->buscar('acao_movimento', ['acao_id' => $acaoId], 'id DESC'));
    }

    /** Só vale se nenhuma filha foi mexida desde que nasceu. */
    private function recolherFilhas(int $maeId): void
    {
        foreach ($this->daConta->buscar('acao', ['acao_pai_id' => $maeId]) as $filha) {
            $movimentos = $this->daConta->buscar('acao_movimento', ['acao_id' => (int) $filha['id']]);
            $nascimento = $movimentos[0];
            if ($nascimento['desfeito_em'] !== null) {
                continue; // de um desdobramento anterior, já desfeito
            }
            if (count($movimentos) > 1) {
                throw new ErroDominio('filhas_ja_mexidas', 409, [], ['acao' => (int) $filha['id']]);
            }
            $this->recolher($nascimento);
        }
    }

    /** Desfaz um nascimento: a ação não some; fica descartada, fora do bloco e das contagens. @param array<string, mixed> $nascimento */
    private function recolher(array $nascimento): void
    {
        $acaoId = (int) $nascimento['acao_id'];
        $agora = $this->autoria->agora();
        $this->daConta->atualizar('acao', ['id' => $acaoId], ['lugar' => 'descartada', 'backlog_data' => null] + $this->autoria->alteracao());
        if ($nascimento['bloco_id'] !== null) {
            $this->daConta->atualizar('bloco_acao', ['bloco_id' => (int) $nascimento['bloco_id'], 'acao_id' => $acaoId], ['retirada_em' => $agora, 'desfeito_em' => $agora]);
        }
        $this->anotarDesfeito($nascimento, 'descartada');
    }

    /** @param array<string, mixed> $movimento @param array<string, mixed> $antes */
    private function restaurar(array $movimento, array $antes): void
    {
        $acaoId = (int) $movimento['acao_id'];
        $this->daConta->atualizar('acao', ['id' => $acaoId], $antes['acao'] + $this->autoria->alteracao());
        if ($antes['bloco_id'] === null) {
            return;
        }
        $bloco = $this->daConta->obter('bloco', ['id' => (int) $antes['bloco_id']]);
        $chave = ['bloco_id' => (int) $bloco['id'], 'acao_id' => $acaoId];
        if ($bloco['estado'] === 'fechado') {
            $this->restaurarEmBlocoFechado($movimento, $chave);
            return;
        }
        $agora = $this->autoria->agora();
        $this->daConta->atualizar('bloco_acao', $chave, $antes['linha'] ?? ['retirada_em' => $agora, 'desfeito_em' => $agora]);
    }

    /**
     * Num bloco já fechado, a marca desfeita vira Não tocada (toda programada sai com uma marca),
     * e a ação volta a esperar a próxima triagem. Os demais movimentos não mexem no bloco fechado.
     * @param array<string, mixed> $movimento
     * @param array{bloco_id: int, acao_id: int} $chave
     */
    private function restaurarEmBlocoFechado(array $movimento, array $chave): void
    {
        if ($movimento['tipo'] !== 'marcar') {
            return;
        }
        if ($movimento['para'] === 'nao_tocada') {
            throw new ErroDominio('bloco_ja_fechado', 409);
        }
        $this->daConta->atualizar('bloco_acao', $chave, ['marca' => 'nao_tocada', 'marcada_em' => $this->autoria->agora()]);
        $this->daConta->atualizar('bloco', ['id' => $chave['bloco_id']], ['vazio' => $this->semMovimento($chave['bloco_id']) ? 1 : 0] + $this->autoria->alteracao());
    }

    /** Bloco sem movimento (regra 15): nenhuma Concluída e nenhuma Andou. */
    public function semMovimento(int $blocoId): bool
    {
        return (int) $this->daConta->consultar(
            "SELECT COUNT(*) AS n FROM bloco_acao WHERE conta_id = :conta_id AND bloco_id = :bloco AND marca IN ('concluida', 'andou')",
            ['bloco' => $blocoId],
        )[0]['n'] === 0;
    }

    /** @param array<string, mixed> $movimento */
    private function anotarDesfeito(array $movimento, ?string $para = null): void
    {
        $this->daConta->atualizar('acao_movimento', ['id' => (int) $movimento['id']], ['desfeito_em' => $this->autoria->agora()]);
        $this->inserir(
            (int) $movimento['acao_id'],
            'desfazer',
            $movimento['para'],
            $para ?? $movimento['de'],
            $movimento['bloco_id'] === null ? null : (int) $movimento['bloco_id'],
            null,
            null,
            (int) $movimento['id'],
        );
    }

    private function inserir(int $acaoId, string $tipo, ?string $de, ?string $para, ?int $blocoId, ?string $observacao, ?int $auditoriaId, ?int $desfaz = null): void
    {
        $this->daConta->inserir('acao_movimento', [
            'acao_id' => $acaoId,
            'datahora' => $this->autoria->agora(),
            'tipo' => $tipo,
            'de' => $de,
            'para' => $para,
            'bloco_id' => $blocoId,
            'observacao' => $observacao,
            'auditoria_id' => $auditoriaId,
            'origem_registro' => $this->autoria->origem(),
            'criado_por' => $this->autoria->autor(),
            'desfaz_movimento_id' => $desfaz,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function linhaDoBloco(int $blocoId, int $acaoId): ?array
    {
        $linha = $this->daConta->buscarUm('bloco_acao', ['bloco_id' => $blocoId, 'acao_id' => $acaoId]);
        return $linha === null ? null : array_intersect_key($linha, array_flip(self::LINHA));
    }
}
