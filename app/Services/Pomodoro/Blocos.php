<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Autoria;
use App\Services\Esteira\Validar;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;

/**
 * O bloco (regras 5 a 10 e 14 a 16): programando → em_execucao → fechando → fechado.
 * O tempo só avisa: o bloco nunca se encerra sozinho, nem na virada do dia, e pertence ao dia em que começou.
 */
final class Blocos
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly RelogioDaConta $tempo,
        private readonly Parametros $parametros,
        private readonly Cronometro $cronometro,
        private readonly BlocoAtual $atual,
        private readonly Acoes $acoes,
        private readonly Movimentos $movimentos,
        private readonly Eventos $eventos,
    ) {
    }

    /**
     * Abre a programação do próximo bloco, ou retoma a que já está aberta. No 1º bloco do dia,
     * as Ações Recorrentes entram sozinhas. Uma programação aberta em outro dia passa para hoje.
     * @return array<string, mixed> bloco, triagem (ações sem destino), auditoria_id (null ao retomar)
     */
    public function programar(): array
    {
        return $this->transacao->executar(function (): array {
            $this->atual->travar();
            $bloco = $this->atual->aberto();
            if ($bloco !== null && $bloco['estado'] !== 'programando') {
                throw $bloco['estado'] === 'fechando' ? new ErroDominio('bloco_a_fechar', 409) : new ErroDominio('bloco_em_curso', 409);
            }
            if ($bloco === null) {
                $id = $this->daConta->inserir('bloco', $this->lugarNoDia() + ['estado' => 'programando'] + $this->autoria->nova());
                $auditoriaId = $this->auditoria->registrar('bloco', $id, 'programar', null, ['data' => $this->tempo->hoje()]);
                $this->trazerRecorrentes($this->daConta->obter('bloco', ['id' => $id]));
            } else {
                $this->passarParaHoje($bloco);
            }
            return $this->aberto() + ['auditoria_id' => $auditoriaId ?? null];
        });
    }

    /** O bloco aberto como está, com a triagem pendente (leitura: não muda nada). @return array<string, mixed> */
    public function aberto(): array
    {
        $bloco = $this->atual->aberto();
        return [
            'bloco' => $bloco === null ? null : $this->apresentar($bloco),
            'triagem' => array_map($this->acoes->apresentar(...), $this->atual->pendentes()),
        ];
    }

    /** iniciar_bloco: exige a triagem feita. Sem limite de ações, nem mínimo. @return array{bloco: array<string, mixed>, auditoria_id: int} */
    public function iniciar(): array
    {
        $resultado = $this->transacao->executar(function (): array {
            $this->atual->travar();
            $bloco = $this->atual->aberto();
            if ($bloco === null || $bloco['estado'] !== 'programando') {
                throw match ($bloco['estado'] ?? null) {
                    'em_execucao' => new ErroDominio('bloco_em_curso', 409),
                    'fechando' => new ErroDominio('bloco_a_fechar', 409),
                    default => new ErroDominio('sem_programacao', 409),
                };
            }
            if ($this->daConta->contar('pausa', ['em_curso' => 1]) > 0) {
                throw new ErroDominio('pausa_em_curso', 409);
            }
            $this->passarParaHoje($bloco);
            $this->atual->exigirTriagemFeita();
            $minutos = (int) $this->parametros->obter()['x_execucao_min'];
            return $this->mudar((int) $bloco['id'], 'iniciar', [
                'estado' => 'em_execucao',
                'inicio' => $this->autoria->agora(),
                'minutos_previstos' => $minutos,
                'fim_previsto' => $this->cronometro->maisMinutos($minutos),
            ]);
        });
        $this->eventos->emitir('pomodoro.bloco_iniciado', ['conta_id' => $this->daConta->contaId()]);
        return $resultado;
    }

    /** estender_bloco: mais alguns minutos, a contar do fim previsto ou de agora. @return array{bloco: array<string, mixed>, auditoria_id: int} */
    public function estender(mixed $minutos): array
    {
        $minutos = Validar::faixa($minutos, 'minutos', 1, Cronometro::EXTENSAO_MAXIMA);
        return $this->transacao->executar(function () use ($minutos): array {
            $bloco = $this->emExecucao();
            return $this->mudar((int) $bloco['id'], 'estender', ['fim_previsto' => $this->cronometro->estender((string) $bloco['fim_previsto'], $minutos)]);
        });
    }

    /**
     * encerrar_bloco: para o relógio e abre o fechamento. $fim é opcional: a hora em que a pessoa
     * parou de fato, para o bloco que ficou aberto sem querer.
     * @return array{bloco: array<string, mixed>, auditoria_id: int}
     */
    public function encerrar(mixed $fim = null): array
    {
        $resultado = $this->transacao->executar(function () use ($fim): array {
            $bloco = $this->emExecucao();
            $momento = $this->cronometro->fim((string) $bloco['inicio'], $fim);
            return $this->mudar((int) $bloco['id'], 'encerrar', [
                'estado' => 'fechando',
                'fim_real' => Datas::paraBanco($momento),
                'encerramento' => Cronometro::encerramento(Datas::doBanco((string) $bloco['inicio']), $momento, (int) $bloco['minutos_previstos']),
            ]);
        });
        $this->eventos->emitir('pomodoro.bloco_encerrado', ['conta_id' => $this->daConta->contaId(), 'encerramento' => $resultado['bloco']['encerramento']]);
        return $resultado;
    }

    /**
     * Fecha o bloco. Toda programada não concluída precisa de Andou ou Não tocada, marcadas antes
     * ou enviadas aqui ({id da ação: marca}). O que não foi concluído segue para a próxima triagem.
     * @return array{bloco: array<string, mixed>, auditoria_id: int}
     */
    public function fechar(mixed $marcas = []): array
    {
        if (!is_array($marcas)) {
            throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'marcas']);
        }
        return $this->transacao->executar(function () use ($marcas): array {
            $this->atual->travar();
            $bloco = $this->atual->aberto('fechando') ?? throw new ErroDominio('sem_bloco_a_fechar', 409);
            $id = (int) $bloco['id'];
            foreach ($marcas as $acaoId => $marca) {
                $this->acoes->marcar((int) $acaoId, $marca);
            }
            $faltando = $this->daConta->consultar(
                "SELECT ba.acao_id FROM bloco_acao ba JOIN acao a ON a.id = ba.acao_id
                  WHERE ba.conta_id = :conta_id AND ba.bloco_id = :bloco AND ba.origem = 'programada'
                    AND ba.marca IS NULL AND ba.retirada_em IS NULL AND a.lugar = 'bloco' ORDER BY ba.acao_id",
                ['bloco' => $id],
            );
            if ($faltando !== []) {
                throw new ErroDominio('marcas_pendentes', 409, [], ['acoes' => array_map(static fn (array $l) => (int) $l['acao_id'], $faltando)]);
            }
            return $this->mudar($id, 'fechar', ['estado' => 'fechado', 'vazio' => $this->movimentos->semMovimento($id) ? 1 : 0]);
        });
    }

    /** Os blocos que começaram num dia, na ordem. @return list<array<string, mixed>> */
    public function doDia(string $data): array
    {
        return array_map($this->apresentar(...), $this->daConta->buscar('bloco', ['data' => $data], 'sequencia_no_dia'));
    }

    /** @return array<string, mixed> */
    public function ver(int $id): array
    {
        return $this->apresentar($this->daConta->obter('bloco', ['id' => $id]));
    }

    /** @return array<string, mixed> o bloco em execução, com a conta travada */
    private function emExecucao(): array
    {
        $this->atual->travar();
        return $this->atual->aberto('em_execucao') ?? throw new ErroDominio('sem_bloco_em_execucao', 409);
    }

    /** @param array<string, scalar|null> $mudancas @return array{bloco: array<string, mixed>, auditoria_id: int} */
    private function mudar(int $id, string $operacao, array $mudancas): array
    {
        $antes = $this->resumo($this->daConta->obter('bloco', ['id' => $id]));
        $this->daConta->atualizar('bloco', ['id' => $id], $mudancas + $this->autoria->alteracao());
        $linha = $this->daConta->obter('bloco', ['id' => $id]);
        $auditoriaId = $this->auditoria->registrar('bloco', $id, $operacao, $antes, $this->resumo($linha));
        return ['bloco' => $this->apresentar($linha), 'auditoria_id' => $auditoriaId];
    }

    /** O dia de hoje e o próximo número dele. @return array{data: string, sequencia_no_dia: int} */
    private function lugarNoDia(): array
    {
        $hoje = $this->tempo->hoje();
        $ultima = $this->daConta->consultar('SELECT COALESCE(MAX(sequencia_no_dia), 0) AS n FROM bloco WHERE conta_id = :conta_id AND data = :hoje', ['hoje' => $hoje])[0]['n'];
        return ['data' => $hoje, 'sequencia_no_dia' => (int) $ultima + 1];
    }

    /** @param array<string, mixed> $bloco */
    private function passarParaHoje(array $bloco): void
    {
        if ($bloco['data'] === $this->tempo->hoje()) {
            return;
        }
        $this->daConta->atualizar('bloco', ['id' => $bloco['id']], $this->lugarNoDia() + $this->autoria->alteracao());
        $this->trazerRecorrentes($this->daConta->obter('bloco', ['id' => $bloco['id']]));
    }

    /**
     * Só no 1º bloco do dia. Cada Ação Recorrente gera uma ação por dia; se a de antes ainda
     * está na programação aberta, não se repete.
     * @param array<string, mixed> $bloco
     */
    private function trazerRecorrentes(array $bloco): void
    {
        if ((int) $bloco['sequencia_no_dia'] !== 1) {
            return;
        }
        $recorrentes = $this->daConta->consultar(
            "SELECT r.* FROM acao_recorrente r WHERE r.conta_id = :conta_id AND r.ativa = 1
                AND NOT EXISTS (
                    SELECT 1 FROM acao a LEFT JOIN bloco_acao ba ON ba.acao_id = a.id AND ba.bloco_id = :bloco AND ba.retirada_em IS NULL
                     WHERE a.acao_recorrente_id = r.id AND (a.recorrente_data = :data OR (ba.id IS NOT NULL AND a.lugar = 'bloco')))
              ORDER BY r.ordem, r.id",
            ['bloco' => $bloco['id'], 'data' => $bloco['data']],
        );
        foreach ($recorrentes as $recorrente) {
            $this->acoes->nascerDeRecorrente($recorrente, $bloco);
        }
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function resumo(array $linha): array
    {
        return [
            'id' => (int) $linha['id'],
            'data' => (string) $linha['data'],
            'sequencia_no_dia' => (int) $linha['sequencia_no_dia'],
            'estado' => (string) $linha['estado'],
            'inicio' => $this->tempo->iso($linha['inicio']),
            'minutos_previstos' => $linha['minutos_previstos'] === null ? null : (int) $linha['minutos_previstos'],
            'fim_previsto' => $this->tempo->iso($linha['fim_previsto']),
            'fim_real' => $this->tempo->iso($linha['fim_real']),
            'encerramento' => $linha['encerramento'],
            'sem_movimento' => (int) $linha['vazio'] === 1,
            'origem_registro' => (string) $linha['origem_registro'],
        ];
    }

    /** O bloco com as suas ações (sem as retiradas). @param array<string, mixed> $linha @return array<string, mixed> */
    private function apresentar(array $linha): array
    {
        $acoes = $this->daConta->consultar(
            'SELECT a.*, ba.origem AS no_bloco_origem, ba.nasceu_fuga AS no_bloco_nasceu_fuga, ba.marca AS no_bloco_marca
               FROM bloco_acao ba JOIN acao a ON a.id = ba.acao_id
              WHERE ba.conta_id = :conta_id AND ba.bloco_id = :bloco AND ba.retirada_em IS NULL ORDER BY ba.id',
            ['bloco' => $linha['id']],
        );
        return $this->resumo($linha) + ['acoes' => array_map(fn (array $a) => [
            'origem' => (string) $a['no_bloco_origem'],
            'nasceu_fuga' => (int) $a['no_bloco_nasceu_fuga'] === 1,
            'marca' => $a['no_bloco_marca'],
        ] + $this->acoes->apresentar($a), $acoes)];
    }
}
