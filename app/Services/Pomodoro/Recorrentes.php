<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Autoria;
use App\Services\Esteira\Validar;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;

/**
 * Ações Recorrentes: formais e leves, entram sozinhas no 1º bloco do dia (ver Blocos).
 * Não são rotinas da esteira. Não se apagam: ficam ativas ou inativas.
 */
final class Recorrentes
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly BlocoAtual $atual,
        private readonly Ligacoes $ligacoes,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function listar(): array
    {
        return array_map($this->apresentar(...), $this->daConta->buscar('acao_recorrente', [], 'ordem, id'));
    }

    /**
     * @param array<string, mixed> $dados texto, item (código), energia
     * @return array{recorrente: array<string, mixed>, auditoria_id: int}
     */
    public function criar(array $dados): array
    {
        Validar::soCampos($dados, ['texto', 'item', 'energia']);
        $valores = ['texto' => Validar::texto($dados['texto'] ?? null, 'texto', 500, 'texto_obrigatorio')] + $this->ligacoes->valores($dados, true);
        return $this->transacao->executar(function () use ($valores): array {
            $this->atual->travar();
            $ordem = (int) $this->daConta->consultar('SELECT COALESCE(MAX(ordem), 0) + 1 AS n FROM acao_recorrente WHERE conta_id = :conta_id')[0]['n'];
            $id = $this->daConta->inserir('acao_recorrente', $valores + ['ordem' => $ordem] + $this->autoria->nova());
            return $this->resultado($id, 'criar', null);
        });
    }

    /**
     * @param array<string, mixed> $dados texto, item, energia, ativa
     * @return array{recorrente: array<string, mixed>, auditoria_id: int|null}
     */
    public function editar(int $id, array $dados): array
    {
        Validar::soCampos($dados, ['texto', 'item', 'energia', 'ativa']);
        $mudancas = $this->ligacoes->valores($dados, false);
        if (array_key_exists('texto', $dados)) {
            $mudancas['texto'] = Validar::texto($dados['texto'], 'texto', 500, 'texto_obrigatorio');
        }
        if (array_key_exists('ativa', $dados)) {
            $mudancas['ativa'] = Validar::booleano($dados['ativa'], 'ativa') ? 1 : 0;
        }
        return $this->transacao->executar(function () use ($id, $mudancas): array {
            $this->atual->travar();
            $antes = $this->apresentar($this->daConta->obter('acao_recorrente', ['id' => $id]));
            if ($mudancas === []) {
                return ['recorrente' => $antes, 'auditoria_id' => null];
            }
            $this->daConta->atualizar('acao_recorrente', ['id' => $id], $mudancas + $this->autoria->alteracao());
            return $this->resultado($id, 'editar', $antes);
        });
    }

    /** Recebe todas, cada uma uma vez, na ordem desejada. @return array{recorrentes: list<array<string, mixed>>, auditoria_id: int} */
    public function reordenar(mixed $ids): array
    {
        $ids = is_array($ids) ? array_map('intval', array_values($ids)) : [];
        return $this->transacao->executar(function () use ($ids): array {
            $this->atual->travar();
            $atuais = array_map(static fn (array $r) => (int) $r['id'], $this->daConta->buscar('acao_recorrente', [], 'id'));
            $antes = array_column($this->listar(), 'id');
            $pedidos = $ids;
            sort($pedidos);
            if ($pedidos !== $atuais) {
                throw new ErroDominio('ordem_das_recorrentes_incompleta', 422, [], ['campo' => 'acoes']);
            }
            foreach ($ids as $posicao => $id) {
                $this->daConta->atualizar('acao_recorrente', ['id' => $id], ['ordem' => $posicao + 1] + $this->autoria->alteracao());
            }
            return [
                'recorrentes' => $this->listar(),
                'auditoria_id' => $this->auditoria->registrar('acao_recorrente', $ids[0] ?? 0, 'reordenar', ['acoes' => $antes], ['acoes' => $ids]),
            ];
        });
    }

    /** @param array<string, mixed>|null $antes @return array{recorrente: array<string, mixed>, auditoria_id: int} */
    private function resultado(int $id, string $operacao, ?array $antes): array
    {
        $recorrente = $this->apresentar($this->daConta->obter('acao_recorrente', ['id' => $id]));
        return ['recorrente' => $recorrente, 'auditoria_id' => $this->auditoria->registrar('acao_recorrente', $id, $operacao, $antes, $recorrente)];
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function apresentar(array $linha): array
    {
        return [
            'id' => (int) $linha['id'],
            'texto' => (string) $linha['texto'],
            'ativa' => (int) $linha['ativa'] === 1,
            'ordem' => (int) $linha['ordem'],
            'item' => $this->ligacoes->apresentar($linha['item_esteira_id']),
            'energia' => $linha['energia'],
        ];
    }
}
