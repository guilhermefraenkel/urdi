<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Autoria;
use App\Services\Esteira\Itens;
use App\Services\Esteira\Tarefas;
use App\Services\Esteira\Validar;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;

/** ROE (regras 18 a 20): espurgo em lote e promoção a tarefa ou projeto, pelos serviços da esteira. */
final class Roe
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly BlocoAtual $atual,
        private readonly Acoes $acoes,
        private readonly Movimentos $movimentos,
        private readonly Tarefas $tarefas,
        private readonly Itens $itens,
    ) {
    }

    /**
     * espurgar: devolve uma ou várias oportunidades ao universo. Ou todas, ou nenhuma; o histórico fica.
     * @return list<array<string, mixed>> um resultado por ação (cada um pode ser desfeito)
     */
    public function espurgar(mixed $ids): array
    {
        if (!is_array($ids) || $ids === []) {
            throw new ErroDominio('nenhuma_acao_escolhida', 422, [], ['campo' => 'acoes']);
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        return $this->transacao->executar(function () use ($ids): array {
            $this->atual->travar();
            foreach ($ids as $id) {
                $this->noRoe($id);
            }
            return array_map(fn (int $id) => $this->acoes->mover($id, 'descartada'), $ids);
        });
    }

    /**
     * promover: {tipo: tarefa, item} ou {tipo: projeto, area}; nome opcional (o padrão é o texto da ação).
     * A energia da ação passa para a tarefa.
     * @param array<string, mixed> $dados
     * @return array<string, mixed> acao, criado (a tarefa ou o projeto), auditoria_id, sugestao, avisos
     */
    public function promover(int $id, array $dados): array
    {
        $tipo = Validar::opcao($dados['tipo'] ?? null, 'tipo', ['tarefa', 'projeto']);
        $destino = $tipo === 'tarefa' ? 'item' : 'area';
        Validar::soCampos($dados, ['tipo', 'nome', $destino]);
        $dados[$destino] = Validar::codigo($dados[$destino] ?? null, $destino);
        return $this->transacao->executar(function () use ($id, $tipo, $dados): array {
            $this->atual->travar();
            $acao = $this->noRoe($id);
            $nome = $dados['nome'] ?? $acao['texto'];
            $novo = $tipo === 'tarefa'
                ? $this->tarefas->criar(['item' => $dados['item'], 'texto' => $nome, 'energia' => $acao['energia']])
                : $this->itens->criar(['tipo' => 'projeto', 'area' => $dados['area'], 'nome' => $nome]);
            $criado = $tipo === 'tarefa' ? $novo['tarefa'] : $novo['item'];
            $auditoriaId = $this->movimentos->registrar($id, 'promover', 'roe', 'promovida', null, function () use ($id, $criado): array {
                $this->daConta->atualizar('acao', ['id' => $id], ['lugar' => 'promovida', 'promovida_para_id' => (int) $criado['codigo']] + $this->autoria->alteracao());
                return ['promovida_para' => (int) $criado['codigo']];
            });
            return [
                'acao' => $this->acoes->ver($id),
                'criado' => $criado,
                'auditoria_id' => $auditoriaId,
                'sugestao' => $this->acoes->sugestao($id),
                'avisos' => $novo['avisos'],
            ];
        });
    }

    /** @return array<string, mixed> */
    private function noRoe(int $id): array
    {
        $acao = $this->daConta->obter('acao', ['id' => $id]);
        if ($acao['lugar'] !== 'roe') {
            throw new ErroDominio('so_no_roe', 409, [], ['acao' => $id, 'lugar' => $acao['lugar']]);
        }
        return $acao;
    }
}
