<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;
use App\Suporte\Idioma\Tradutor;
use PDOException;

/**
 * Registro de andamento e "vi hoje" (regras 14 a 16).
 * - registrar_andamento: linha com texto curto numa AC ou num projeto, no dia local da pessoa.
 * - "vi hoje": em ACs, projetos e tarefas (na tarefa, grava no item dono); não existe em rotinas.
 *   Um por item por dia: o segundo toque não é erro, só avisa com gentileza. Pode ser desfeito.
 * - Pomodoro: o módulo grava os seus movimentos por registrarPomodoro(), sem passar pela rede.
 * Toda linha nova movimenta o item.
 */
final class Registro
{
    public const ACAO_VI_HOJE = 'vi_hoje';

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Codigos $codigos,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly RelogioDaConta $tempo,
        private readonly Movimentacao $movimentacao,
        private readonly Itens $itens,
        private readonly Eventos $eventos,
        private readonly Tradutor $tradutor,
    ) {
    }

    /** @return array<string, mixed> */
    public function registrarAndamento(string $codigo, mixed $texto): array
    {
        $item = $this->itemComRegistro($this->itens->porCodigo($codigo)['linha']);
        $texto = Validar::textoLivre($texto, 'texto', 2000);
        [$registroId, $auditoriaId] = $this->transacao->executar(function () use ($item, $texto): array {
            $id = $this->inserir((int) $item['id'], 'texto', $texto);
            $this->movimentacao->recalcular((int) $item['id']);
            return [$id, $this->auditoria->registrar('item', (int) $item['id'], 'registrar_andamento', null,
                ['registro_id' => $id, 'data' => $this->tempo->hoje(), 'texto' => $texto])];
        });
        $this->eventos->emitir('item.andamento', ['conta_id' => $this->daConta->contaId(), 'item_id' => (int) $item['id'], 'tipo' => 'texto']);
        return [
            'registro' => $this->apresentar($this->daConta->obter('registro_andamento', ['id' => $registroId])),
            'item' => $this->itens->apresentar($this->itens->linha((int) $item['id'])),
            'auditoria_id' => $auditoriaId,
            'avisos' => [],
        ];
    }

    /**
     * "Vi hoje" pelo código de uma AC, de um projeto ou de uma tarefa (vale para o item dono).
     * @return array<string, mixed> registro, item, ja_registrado, auditoria_id (null quando já havia)
     */
    public function viHoje(string $codigo): array
    {
        $achado = $this->codigos->resolver($codigo, ['item', 'tarefa', 'rotina']);
        if ($achado['tipo'] === 'rotina') {
            throw new ErroDominio('vi_hoje_nao_existe_em_rotina', 422);
        }
        $via = null;
        $itemId = $achado['id'];
        if ($achado['tipo'] === 'tarefa') {
            $tarefa = $this->daConta->obter('tarefa', ['id' => $achado['id']]);
            $itemId = (int) $tarefa['item_id'];
            $via = $this->codigos->fragmentado('tarefa', (int) $tarefa['id']);
        }
        $item = $this->itemComRegistro($this->itens->linha($itemId));
        $hoje = $this->tempo->hoje();

        $existente = $this->existenteHoje($itemId, $hoje);
        if ($existente === null) {
            try {
                [$registroId, $auditoriaId] = $this->transacao->executar(function () use ($itemId, $hoje, $via): array {
                    $id = $this->inserir($itemId, 'vi_hoje', null);
                    $this->movimentacao->recalcular($itemId);
                    $depois = ['registro_id' => $id, 'data' => $hoje];
                    if ($via !== null) {
                        $depois['pela_tarefa'] = $via;
                    }
                    return [$id, $this->auditoria->registrar('item', $itemId, self::ACAO_VI_HOJE, null, $depois)];
                });
                $this->eventos->emitir('item.andamento', ['conta_id' => $this->daConta->contaId(), 'item_id' => $itemId, 'tipo' => 'vi_hoje']);
                return [
                    'registro' => $this->apresentar($this->daConta->obter('registro_andamento', ['id' => $registroId])),
                    'item' => $this->itens->apresentar($this->itens->linha($itemId)),
                    'ja_registrado' => false,
                    'auditoria_id' => $auditoriaId,
                    'avisos' => [],
                ];
            } catch (PDOException $erro) {
                // Dois toques ao mesmo tempo: a chave única segura o segundo.
                if ($erro->getCode() !== '23000') {
                    throw $erro;
                }
                $existente = $this->existenteHoje($itemId, $hoje);
            }
        }
        return [
            'registro' => $existente === null ? null : $this->apresentar($existente),
            'item' => $this->itens->apresentar($this->itens->linha((int) $item['id'])),
            'ja_registrado' => true,
            'auditoria_id' => null,
            'avisos' => [['codigo' => 'vi_hoje_ja_registrado']],
        ];
    }

    /**
     * Desfaz um "vi hoje" (chamado pela Auditoria): marca a linha como desfeita, sem apagar.
     * @param array<string, mixed> $auditoria a linha original da auditoria
     */
    public function desfazerViHoje(array $auditoria): void
    {
        $registroId = (int) ($auditoria['depois']['registro_id'] ?? 0);
        $this->daConta->executar(
            'UPDATE registro_andamento SET desfeito_em = :agora WHERE conta_id = :conta_id AND id = :id AND desfeito_em IS NULL',
            ['agora' => $this->autoria->agora(), 'id' => $registroId],
        );
        $this->movimentacao->recalcular((int) $auditoria['entidade_id']);
    }

    /**
     * Gancho do Pomodoro: grava um movimento do item com o id da ação do Pomodoro.
     * O Pomodoro chama este serviço direto (sem rede), com o Contexto da conta.
     * A ação pode estar ligada a uma tarefa ou a uma rotina: o movimento vale para o item dono,
     * sem mudar o status da tarefa nem fechar a rotina.
     * @return array{registro: array<string, mixed>, auditoria_id: int}
     */
    public function registrarPomodoro(string $codigo, int $acaoPomodoroId, ?string $texto = null): array
    {
        $item = $this->donoComRegistro($codigo);
        $texto = $texto === null ? null : Validar::textoLivre($texto, 'texto', 2000);
        [$id, $auditoriaId] = $this->transacao->executar(function () use ($item, $acaoPomodoroId, $texto): array {
            $id = $this->inserir((int) $item['id'], 'pomodoro', $texto, $acaoPomodoroId);
            $this->movimentacao->recalcular((int) $item['id']);
            return [$id, $this->auditoria->registrar('item', (int) $item['id'], 'pomodoro', null,
                ['registro_id' => $id, 'acao_pomodoro_id' => $acaoPomodoroId])];
        });
        $this->eventos->emitir('item.andamento', ['conta_id' => $this->daConta->contaId(), 'item_id' => (int) $item['id'], 'tipo' => 'pomodoro']);
        return ['registro' => $this->apresentar($this->daConta->obter('registro_andamento', ['id' => $id])), 'auditoria_id' => $auditoriaId];
    }

    /** O item dono de um código (AC, projeto, tarefa ou rotina) que pode receber movimentos. @return array<string, mixed> */
    public function donoComRegistro(string $codigo): array
    {
        $achado = $this->codigos->resolver($codigo, ['item', 'tarefa', 'rotina']);
        $itemId = $achado['tipo'] === 'item'
            ? $achado['id']
            : (int) $this->daConta->obter($achado['tipo'], ['id' => $achado['id']])['item_id'];
        return $this->itemComRegistro($this->itens->linha($itemId));
    }

    /** Desfaz um movimento do Pomodoro: a linha fica, marcada como desfeita, e o item é recalculado. */
    public function desfazerPomodoro(int $registroId): void
    {
        $linha = $this->daConta->obter('registro_andamento', ['id' => $registroId, 'tipo' => 'pomodoro']);
        if ($linha['desfeito_em'] !== null) {
            return;
        }
        $this->transacao->executar(function () use ($linha): void {
            $this->daConta->atualizar('registro_andamento', ['id' => $linha['id']], ['desfeito_em' => $this->autoria->agora()]);
            $this->movimentacao->recalcular((int) $linha['item_id']);
            $this->auditoria->registrar('item', (int) $linha['item_id'], 'desfazer_pomodoro',
                ['registro_id' => (int) $linha['id'], 'acao_pomodoro_id' => (int) $linha['acao_pomodoro_id']], null);
        });
    }

    /**
     * As linhas do registro de um item, da mais nova para a mais antiga (sem as desfeitas).
     * @return list<array<string, mixed>>
     */
    public function doItem(int $itemId, int $limite = 30): array
    {
        return array_map($this->apresentar(...), $this->daConta->consultar(
            'SELECT * FROM registro_andamento WHERE conta_id = :conta_id AND item_id = :item AND desfeito_em IS NULL
              ORDER BY data DESC, id DESC LIMIT ' . max(1, min(200, $limite)),
            ['item' => $itemId],
        ));
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    public function apresentar(array $linha): array
    {
        return [
            'id' => (int) $linha['id'],
            'data' => (string) $linha['data'],
            'tipo' => (string) $linha['tipo'],
            // O "vi hoje" grava sem texto: o texto padrão é traduzido na língua de quem lê.
            'texto' => $linha['tipo'] === 'vi_hoje' && $linha['texto'] === null
                ? $this->tradutor->t('esteira.registro.vi_hoje')
                : ($linha['texto'] === null ? null : (string) $linha['texto']),
            'origem_registro' => (string) $linha['origem_registro'],
            'criado_em' => $this->tempo->iso($linha['criado_em']),
            'desfeito' => $linha['desfeito_em'] !== null,
        ];
    }

    /** @param array<string, mixed> $item @return array<string, mixed> */
    private function itemComRegistro(array $item): array
    {
        if ($item['tipo'] === 'agrupador') {
            throw new ErroDominio('agrupador_sem_registro', 422);
        }
        return $item;
    }

    /** @return array<string, mixed>|null */
    private function existenteHoje(int $itemId, string $hoje): ?array
    {
        return $this->daConta->buscarUm('registro_andamento', [
            'item_id' => $itemId,
            'data' => $hoje,
            'tipo' => 'vi_hoje',
            'desfeito_em' => null,
        ]);
    }

    private function inserir(int $itemId, string $tipo, ?string $texto, ?int $acaoPomodoroId = null): int
    {
        return $this->daConta->inserir('registro_andamento', [
            'item_id' => $itemId,
            'data' => $this->tempo->hoje(),
            'texto' => $texto,
            'tipo' => $tipo,
            'acao_pomodoro_id' => $acaoPomodoroId,
            'origem_registro' => $this->autoria->origem(),
            'criado_em' => $this->autoria->agora(),
            'criado_por' => $this->autoria->autor(),
        ]);
    }
}
