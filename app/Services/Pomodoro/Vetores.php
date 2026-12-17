<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Autoria;
use App\Services\Esteira\Validar;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;
use DateTimeImmutable;

/**
 * Vetores (regras 1 a 4): a Meta da Semana {MS}, a Única Coisa [UC] e as 3 atividades [3ATV].
 * A {MS} não se ajusta; o desfecho fica na semana a que pertence. Semana de segunda a domingo.
 */
final class Vetores
{
    public const DESFECHOS = ['concluida', 'mantida', 'abandonada'];
    public const AVALIACOES = ['atendi', 'parcial', 'nao_atendi'];
    public const MAXIMO_ATV = 3;

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly RelogioDaConta $tempo,
        private readonly Parametros $parametros,
        private readonly BlocoAtual $atual,
        private readonly Eventos $eventos,
    ) {
    }

    /** A segunda-feira da semana de um dia. */
    public static function segunda(string $data): string
    {
        $dia = new DateTimeImmutable($data);
        return $dia->modify('-' . ((int) $dia->format('N') - 1) . ' days')->format('Y-m-d');
    }

    // ---------------------------------------------------------------- {MS}

    /**
     * A semana atual, a anterior que espera desfecho e a Mantida que espera confirmação.
     * @return array{semana: array<string, mixed>|null, a_avaliar: array<string, mixed>|null, mantida: array<string, mixed>|null}
     */
    public function semanaAtual(): array
    {
        $inicio = self::segunda($this->tempo->hoje());
        $atual = $this->daConta->buscarUm('semana', ['inicio' => $inicio]);
        $anterior = $this->anterior($inicio);
        return [
            'semana' => $atual === null ? null : $this->apresentarSemana($atual),
            'a_avaliar' => $anterior !== null && $anterior['desfecho'] === 'em_aberto' ? $this->apresentarSemana($anterior) : null,
            'mantida' => $atual === null && $anterior !== null && $anterior['desfecho'] === 'mantida' ? $this->apresentarSemana($anterior) : null,
        ];
    }

    /**
     * definir_ms: {texto} para uma meta nova ou {manter: true} para seguir com a meta Mantida.
     * @param array<string, mixed> $dados
     * @return array{semana: array<string, mixed>, rotina_fechada: int|null, auditoria_id: int}
     */
    public function definirMs(array $dados): array
    {
        Validar::soCampos($dados, ['texto', 'manter']);
        $manter = isset($dados['manter']) && Validar::booleano($dados['manter'], 'manter');
        $texto = $manter ? null : Validar::texto($dados['texto'] ?? null, 'texto', 500, 'texto_obrigatorio');
        $resultado = $this->transacao->executar(function () use ($manter, $texto): array {
            $this->atual->travar();
            $inicio = self::segunda($this->tempo->hoje());
            if ($this->daConta->buscarUm('semana', ['inicio' => $inicio]) !== null) {
                throw new ErroDominio('ms_ja_definida', 409);
            }
            $anterior = $this->anterior($inicio);
            if ($anterior !== null && $anterior['desfecho'] === 'em_aberto') {
                throw new ErroDominio('semana_anterior_sem_desfecho', 409, [], ['semana' => $anterior['inicio']]);
            }
            $mantida = $anterior !== null && $anterior['desfecho'] === 'mantida';
            if ($manter !== $mantida) {
                throw $mantida ? new ErroDominio('ms_mantida', 409) : new ErroDominio('sem_ms_para_manter', 409);
            }
            $metaId = $mantida
                ? (int) $anterior['meta_semana_id']
                : $this->daConta->inserir('meta_semana', ['texto' => $texto] + $this->autoria->nova());
            $id = $this->daConta->inserir('semana', ['inicio' => $inicio, 'meta_semana_id' => $metaId] + $this->autoria->nova());
            $semana = $this->apresentarSemana($this->daConta->obter('semana', ['id' => $id]));
            return [
                'semana' => $semana,
                'rotina_fechada' => $this->parametros->fecharRotina('rotina_planejamento_semanal'),
                'auditoria_id' => $this->auditoria->registrar('semana', $id, 'definir_ms', null, $semana),
            ];
        });
        $this->eventos->emitir('pomodoro.ms_definida', ['conta_id' => $this->daConta->contaId(), 'mantida' => $manter]);
        return $resultado;
    }

    /**
     * avaliar_ms: o desfecho da última semana com meta, depois que ela terminou.
     * Pode ser corrigido enquanto a semana seguinte não tiver a sua meta.
     * @return array{semana: array<string, mixed>, auditoria_id: int}
     */
    public function avaliarMs(mixed $desfecho): array
    {
        $desfecho = Validar::opcao($desfecho, 'desfecho', self::DESFECHOS);
        return $this->transacao->executar(function () use ($desfecho): array {
            $this->atual->travar();
            $inicio = self::segunda($this->tempo->hoje());
            $atual = $this->daConta->buscarUm('semana', ['inicio' => $inicio]);
            $semana = $this->anterior($inicio);
            if ($semana === null) {
                throw $atual === null ? new ErroDominio('nao_encontrado', 404) : new ErroDominio('semana_em_curso', 409);
            }
            if ($atual !== null) {
                throw new ErroDominio('semana_ja_seguiu', 409);
            }
            $antes = $this->apresentarSemana($semana);
            $this->daConta->atualizar('semana', ['id' => $semana['id']], ['desfecho' => $desfecho, 'avaliada_em' => $this->autoria->agora()] + $this->autoria->alteracao());
            $depois = $this->apresentarSemana($this->daConta->obter('semana', ['id' => $semana['id']]));
            return ['semana' => $depois, 'auditoria_id' => $this->auditoria->registrar('semana', (int) $semana['id'], 'avaliar_ms', $antes, $depois)];
        });
    }

    // ---------------------------------------------------------------- UC e 3ATV

    /** A UC primeiro, depois as atividades na ordem. @return list<array<string, mixed>> */
    public function doDia(string $data): array
    {
        return array_map($this->apresentarVetor(...), $this->daConta->buscar('vetor_dia', ['data' => $data], 'tipo DESC, ordem'));
    }

    /** Os elementos de dias anteriores que ainda esperam avaliação. @return list<array<string, mixed>> */
    public function aAvaliar(): array
    {
        return array_map($this->apresentarVetor(...), $this->daConta->consultar(
            'SELECT * FROM vetor_dia WHERE conta_id = :conta_id AND avaliacao IS NULL AND data < :hoje ORDER BY data, tipo DESC, ordem',
            ['hoje' => $this->tempo->hoje()],
        ));
    }

    /**
     * definir_vetores_dia: uc (texto) e atividades (até 3: texto, ou {texto, ligada_a_uc}).
     * Definir de novo no mesmo dia troca os textos enviados e mantém os demais.
     * No sábado e no domingo, a UC é opcional.
     * @param array<string, mixed> $dados
     * @return array{vetores: list<array<string, mixed>>, rotina_fechada: int|null, auditoria_id: int}
     */
    public function definirDia(array $dados): array
    {
        Validar::soCampos($dados, ['uc', 'atividades']);
        $uc = isset($dados['uc']) && $dados['uc'] !== '' ? Validar::texto($dados['uc'], 'uc', 500, 'texto_obrigatorio') : null;
        $atividades = $this->validarAtividades($dados['atividades'] ?? []);
        if ($uc === null && $atividades === []) {
            throw new ErroDominio('texto_obrigatorio', 422, [], ['campo' => 'uc']);
        }
        $resultado = $this->transacao->executar(function () use ($uc, $atividades): array {
            $this->atual->travar();
            $hoje = $this->tempo->hoje();
            $pendentes = $this->aAvaliar();
            if ($pendentes !== []) {
                throw new ErroDominio('vetores_sem_avaliacao', 409, [], ['vetores' => array_column($pendentes, 'id')]);
            }
            $antes = $this->doDia($hoje);
            $ucId = $this->daConta->buscarUm('vetor_dia', ['data' => $hoje, 'tipo' => 'uc'])['id'] ?? null;
            $fimDeSemana = (int) (new DateTimeImmutable($hoje))->format('N') >= 6;
            if ($uc === null && $ucId === null && !$fimDeSemana) {
                throw new ErroDominio('uc_obrigatoria', 422, [], ['campo' => 'uc']);
            }
            if ($uc !== null) {
                $ucId = $this->gravarVetor($hoje, 'uc', 1, ['texto' => $uc]);
            }
            foreach ($atividades as $posicao => $atividade) {
                $this->gravarVetor($hoje, 'atv', $posicao + 1, [
                    'texto' => $atividade['texto'],
                    'uc_id' => $atividade['ligada_a_uc'] && $ucId !== null ? (int) $ucId : null,
                ]);
            }
            $depois = $this->doDia($hoje);
            return [
                'vetores' => $depois,
                'rotina_fechada' => $this->parametros->fecharRotina('rotina_planejamento_diario'),
                'auditoria_id' => $this->auditoria->registrar('vetor_dia', (int) $depois[0]['id'], 'definir_dia', ['vetores' => $antes], ['vetores' => $depois]),
            ];
        });
        if ($uc !== null) {
            $this->eventos->emitir('pomodoro.uc_definida', ['conta_id' => $this->daConta->contaId()]);
        }
        return $resultado;
    }

    /** avaliar_vetores_dia, um elemento por vez. @return array{vetor: array<string, mixed>, auditoria_id: int} */
    public function avaliar(int $vetorId, mixed $avaliacao): array
    {
        $avaliacao = Validar::opcao($avaliacao, 'avaliacao', self::AVALIACOES);
        return $this->transacao->executar(function () use ($vetorId, $avaliacao): array {
            $this->atual->travar();
            $antes = $this->apresentarVetor($this->daConta->obter('vetor_dia', ['id' => $vetorId]));
            $this->daConta->atualizar('vetor_dia', ['id' => $vetorId], ['avaliacao' => $avaliacao, 'avaliada_em' => $this->autoria->agora()] + $this->autoria->alteracao());
            $depois = $this->apresentarVetor($this->daConta->obter('vetor_dia', ['id' => $vetorId]));
            return ['vetor' => $depois, 'auditoria_id' => $this->auditoria->registrar('vetor_dia', $vetorId, 'avaliar', $antes, $depois)];
        });
    }

    /**
     * Confere uma lista de ligações {tipo: ms|uc|atv, id} e devolve sem repetições.
     * @return list<array{tipo: string, vetor_id: int}>
     */
    public function validarLigacoes(mixed $vetores): array
    {
        if (!is_array($vetores)) {
            throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'vetores']);
        }
        $ligacoes = [];
        foreach ($vetores as $vetor) {
            if (!is_array($vetor)) {
                throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'vetores']);
            }
            $tipo = Validar::opcao($vetor['tipo'] ?? null, 'tipo', ['ms', 'uc', 'atv']);
            $id = (int) ($vetor['id'] ?? 0);
            $existe = $tipo === 'ms'
                ? $this->daConta->buscarUm('meta_semana', ['id' => $id])
                : $this->daConta->buscarUm('vetor_dia', ['id' => $id, 'tipo' => $tipo]);
            if ($existe === null) {
                throw new ErroDominio('vetor_nao_encontrado', 404, [], ['tipo' => $tipo, 'id' => $id]);
            }
            $ligacoes[$tipo . $id] = ['tipo' => $tipo, 'vetor_id' => $id];
        }
        return array_values($ligacoes);
    }

    /** @return list<array{texto: string, ligada_a_uc: bool}> */
    private function validarAtividades(mixed $atividades): array
    {
        if (!is_array($atividades) || !array_is_list($atividades)) {
            throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'atividades']);
        }
        if (count($atividades) > self::MAXIMO_ATV) {
            throw new ErroDominio('atividades_demais', 422, ['maximo' => self::MAXIMO_ATV], ['campo' => 'atividades']);
        }
        return array_map(static function (mixed $a): array {
            $a = is_array($a) ? $a : ['texto' => $a];
            Validar::soCampos($a, ['texto', 'ligada_a_uc']);
            return [
                'texto' => Validar::texto($a['texto'] ?? null, 'atividades', 500, 'texto_obrigatorio'),
                'ligada_a_uc' => isset($a['ligada_a_uc']) && Validar::booleano($a['ligada_a_uc'], 'ligada_a_uc'),
            ];
        }, $atividades);
    }

    /** @param array<string, scalar|null> $valores */
    private function gravarVetor(string $data, string $tipo, int $ordem, array $valores): int
    {
        $chave = ['data' => $data, 'tipo' => $tipo, 'ordem' => $ordem];
        $existente = $this->daConta->buscarUm('vetor_dia', $chave);
        if ($existente === null) {
            return $this->daConta->inserir('vetor_dia', $chave + $valores + $this->autoria->nova());
        }
        $this->daConta->atualizar('vetor_dia', $chave, $valores + $this->autoria->alteracao());
        return (int) $existente['id'];
    }

    /** A última semana com meta antes de um início. @return array<string, mixed>|null */
    private function anterior(string $inicio): ?array
    {
        return $this->daConta->consultar(
            'SELECT * FROM semana WHERE conta_id = :conta_id AND inicio < :inicio ORDER BY inicio DESC LIMIT 1',
            ['inicio' => $inicio],
        )[0] ?? null;
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function apresentarSemana(array $linha): array
    {
        return [
            'inicio' => (string) $linha['inicio'],
            'meta_id' => (int) $linha['meta_semana_id'],
            'texto' => (string) $this->daConta->obter('meta_semana', ['id' => (int) $linha['meta_semana_id']])['texto'],
            'desfecho' => (string) $linha['desfecho'],
            'avaliada_em' => $this->tempo->iso($linha['avaliada_em']),
        ];
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function apresentarVetor(array $linha): array
    {
        return [
            'id' => (int) $linha['id'],
            'data' => (string) $linha['data'],
            'tipo' => (string) $linha['tipo'],
            'ordem' => (int) $linha['ordem'],
            'texto' => (string) $linha['texto'],
            'uc_id' => $linha['uc_id'] === null ? null : (int) $linha['uc_id'],
            'avaliacao' => $linha['avaliacao'],
            'avaliada_em' => $this->tempo->iso($linha['avaliada_em']),
        ];
    }
}
