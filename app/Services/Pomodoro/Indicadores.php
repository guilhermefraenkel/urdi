<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Registro;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Banco\RelogioDaConta;
use DateTimeImmutable;

/**
 * Os indicadores do Pomodoro: dados da pessoa, para a pessoa. Só se lê; nada aqui é guardado,
 * tudo sai do que os blocos, as ações e os movimentos já registram.
 *
 * Regras de contagem:
 * - só contam blocos fechados, no dia em que começaram;
 * - "programadas" conta todas as passagens; a Fuga trazida para a execução conta como Fuga e como programada;
 * - da ação desdobrada contam as filhas, não a mãe; o que foi desfeito não conta;
 * - o que saiu do bloco antes de ele começar não chegou a passar por ele;
 * - as taxas saem dos totais do período; com denominador zero, são null.
 */
final class Indicadores
{
    public const DIAS_PARADO = 30;
    private const NUCLEO = ['programadas', 'concluidas', 'andaram', 'fugas'];
    private const ENCERRAMENTOS = ['antes', 'no_tempo', 'estendido'];

    public function __construct(
        private readonly DaConta $daConta,
        private readonly RelogioDaConta $tempo,
        private readonly Ligacoes $ligacoes,
        private readonly Registro $registro,
    ) {
    }

    /** Cada bloco fechado de um dia, na ordem. @return list<array<string, mixed>> */
    public function dosBlocos(string $data): array
    {
        return array_map(fn (array $b) => [
            'id' => (int) $b['id'],
            'data' => (string) $b['data'],
            'sequencia_no_dia' => (int) $b['sequencia_no_dia'],
            'inicio' => $this->tempo->iso((string) $b['inicio']),
            'sem_movimento' => (int) $b['vazio'] === 1,
            'encerramento' => $b['encerramento'],
            'duracao_real_min' => round((int) $b['segundos'] / 60, 1),
            'duracao_prevista_min' => (int) $b['minutos_previstos'],
        ] + self::nucleo([$b]), $this->blocos($data, $data));
    }

    /** @return array<string, mixed> os indicadores de um dia, uma semana ou um mês */
    public function doPeriodo(Periodo $periodo): array
    {
        $hoje = $this->tempo->hoje();
        $blocos = $this->blocos($periodo->inicio, $periodo->fim);
        $indicadores = [
            'periodo' => $periodo->tipo,
            'inicio' => $periodo->inicio,
            'fim' => $periodo->fim,
            'em_curso' => $periodo->contem($hoje),
            'nucleo' => self::nucleo($blocos),
            'blocos' => [
                'quantidade' => count($blocos),
                'sem_movimento' => count(array_filter($blocos, static fn (array $b) => (int) $b['vazio'] === 1)),
                'encerramentos' => self::encerramentos($blocos),
                'duracoes' => ['execucao' => self::duracao($blocos)] + $this->pausas($periodo),
            ],
            'esteira' => [
                'itens_tocados' => $this->itensTocados($periodo),
                // Só se sabe o que está parado hoje: em períodos passados, não há como contar.
                'itens_parados' => $periodo->contem($hoje) ? count($this->linhasParadas()) : null,
            ],
            'roe' => $this->roe($periodo),
            'vetores' => $this->vetores($periodo),
        ];
        if ($periodo->tipo === 'semana') {
            $indicadores['meta'] = $this->metaDaSemana($periodo, $hoje);
        }
        if ($periodo->tipo === 'mes') {
            $indicadores['meta'] = $this->metasDoMes($periodo);
        }
        return $indicadores;
    }

    /** Os itens ativos sem movimento há mais de 30 dias, do mais antigo para o mais novo. @return list<array<string, mixed>> */
    public function itensParados(): array
    {
        $agora = $this->tempo->agora();
        return array_map(fn (array $l) => $this->ligacoes->apresentar((int) $l['codigo_unico']) + [
            'ultima_movimentacao' => $this->tempo->iso((string) $l['desde']),
            'dias_parado' => (int) Datas::doBanco((string) $l['desde'])->diff($agora)->days,
        ], $this->linhasParadas());
    }

    // ---------------------------------------------------------------- blocos e ações

    /** Os blocos fechados do período, cada um com as suas contagens. @return list<array<string, mixed>> */
    private function blocos(string $inicio, string $fim): array
    {
        return $this->daConta->consultar(
            "SELECT b.id, b.data, b.sequencia_no_dia, b.inicio, b.minutos_previstos, b.encerramento, b.vazio,
                    TIMESTAMPDIFF(SECOND, b.inicio, b.fim_real) AS segundos,
                    COALESCE(SUM(ba.origem = 'programada'), 0) AS programadas,
                    COALESCE(SUM(ba.marca = 'concluida'), 0) AS concluidas,
                    COALESCE(SUM(ba.marca = 'andou'), 0) AS andaram,
                    COALESCE(SUM(ba.origem = 'fuga' OR ba.nasceu_fuga = 1), 0) AS fugas
               FROM bloco b
               LEFT JOIN bloco_acao ba ON ba.bloco_id = b.id AND ba.desfeito_em IS NULL
                    AND (ba.retirada_em IS NULL OR ba.retirada_em > b.inicio)
                    AND NOT EXISTS (SELECT 1 FROM acao_movimento m
                                     WHERE m.acao_id = ba.acao_id AND m.bloco_id = ba.bloco_id
                                       AND m.tipo = 'desdobrar' AND m.desfeito_em IS NULL)
              WHERE b.conta_id = :conta_id AND b.estado = 'fechado' AND b.data BETWEEN :inicio AND :fim
              GROUP BY b.id ORDER BY b.data, b.sequencia_no_dia",
            ['inicio' => $inicio, 'fim' => $fim],
        );
    }

    /** @param list<array<string, mixed>> $blocos @return array<string, int|float|null> */
    private static function nucleo(array $blocos): array
    {
        $n = [];
        foreach (self::NUCLEO as $campo) {
            $n[$campo] = (int) array_sum(array_column($blocos, $campo));
        }
        return $n + [
            'taxa_execucao' => self::taxa($n['concluidas'], $n['programadas']),
            'taxa_fuga' => self::taxa($n['fugas'], $n['programadas']),
            'taxa_dispersao' => self::taxa($n['fugas'], $n['concluidas'] + $n['andaram']),
        ];
    }

    /** @param list<array<string, mixed>> $blocos @return array<string, array{quantidade: int, taxa: float|null}> */
    private static function encerramentos(array $blocos): array
    {
        $contagem = array_count_values(array_filter(array_column($blocos, 'encerramento')));
        $encerramentos = [];
        foreach (self::ENCERRAMENTOS as $codigo) {
            $n = $contagem[$codigo] ?? 0;
            $encerramentos[$codigo] = ['quantidade' => $n, 'taxa' => self::taxa($n, count($blocos))];
        }
        return $encerramentos;
    }

    /** @param list<array<string, mixed>> $linhas com segundos e minutos_previstos @return array{quantidade: int, media_real_min: float|null, media_prevista_min: float|null} */
    private static function duracao(array $linhas): array
    {
        $n = count($linhas);
        return [
            'quantidade' => $n,
            'media_real_min' => $n === 0 ? null : round(array_sum(array_column($linhas, 'segundos')) / $n / 60, 1),
            'media_prevista_min' => $n === 0 ? null : round(array_sum(array_column($linhas, 'minutos_previstos')) / $n, 1),
        ];
    }

    /** A pausa pertence ao dia do bloco que ela segue. @return array<string, array<string, int|float|null>> */
    private function pausas(Periodo $periodo): array
    {
        $linhas = $this->daConta->consultar(
            'SELECT p.tipo, p.minutos_previstos, TIMESTAMPDIFF(SECOND, p.inicio, p.fim_real) AS segundos
               FROM pausa p JOIN bloco b ON b.id = p.bloco_id
              WHERE p.conta_id = :conta_id AND p.fim_real IS NOT NULL AND b.data BETWEEN :inicio AND :fim',
            ['inicio' => $periodo->inicio, 'fim' => $periodo->fim],
        );
        $doTipo = static fn (string $tipo): array => array_values(array_filter($linhas, static fn (array $l) => $l['tipo'] === $tipo));
        return ['pausa' => self::duracao($doTipo('curta')), 'descanso' => self::duracao($doTipo('longa'))];
    }

    // ---------------------------------------------------------------- esteira

    /** Itens distintos; tarefas e rotinas contam pelo item dono, como no resumo do dia. */
    private function itensTocados(Periodo $periodo): int
    {
        $codigos = $this->daConta->consultar(
            "SELECT DISTINCT a.item_esteira_id AS codigo
               FROM bloco_acao ba JOIN bloco b ON b.id = ba.bloco_id JOIN acao a ON a.id = ba.acao_id
              WHERE ba.conta_id = :conta_id AND b.estado = 'fechado' AND b.data BETWEEN :inicio AND :fim
                AND ba.marca IN ('concluida', 'andou') AND ba.desfeito_em IS NULL AND a.item_esteira_id IS NOT NULL",
            ['inicio' => $periodo->inicio, 'fim' => $periodo->fim],
        );
        return count(array_unique(array_map(
            fn (array $l) => (int) $this->registro->donoComRegistro('#' . $l['codigo'])['codigo_unico'],
            $codigos,
        )));
    }

    /** @return list<array<string, mixed>> */
    private function linhasParadas(): array
    {
        return $this->daConta->consultar(
            "SELECT codigo_unico, COALESCE(ultima_movimentacao, data_referencia) AS desde FROM item
              WHERE conta_id = :conta_id AND status = 'ativo' AND tipo <> 'agrupador'
                AND COALESCE(ultima_movimentacao, data_referencia) < :limite
              ORDER BY desde, id",
            ['limite' => Datas::paraBanco($this->tempo->agora()->modify('-' . self::DIAS_PARADO . ' days'))],
        );
    }

    // ---------------------------------------------------------------- ROE

    /**
     * Tudo pelos movimentos que valem. Uma oportunidade que entrou e foi desdobrada no mesmo
     * período conta pelas filhas. Assim, início + entradas − saídas é sempre o tamanho do fim.
     * @return array<string, int|float|null>
     */
    private function roe(Periodo $periodo): array
    {
        $de = Datas::paraBanco($this->tempo->inicioDoDia($periodo->inicio));
        $ate = Datas::paraBanco($this->tempo->inicioDoDia($periodo->diaSeguinte()));
        $n = $this->daConta->consultar(
            "SELECT COALESCE(SUM(m.para = 'roe' AND COALESCE(m.de, '') <> 'roe' AND NOT EXISTS (
                        SELECT 1 FROM acao_movimento d
                         WHERE d.acao_id = m.acao_id AND d.tipo = 'desdobrar' AND d.de = 'roe'
                           AND d.desfeito_em IS NULL AND d.datahora >= :de AND d.datahora < :ate)), 0) AS entradas,
                    COALESCE(SUM(m.tipo = 'mover' AND m.de = 'roe' AND m.para = 'descartada'), 0) AS espurgos
               FROM acao_movimento m
              WHERE m.conta_id = :conta_id AND m.datahora >= :de AND m.datahora < :ate
                AND m.desfeito_em IS NULL AND m.desfaz_movimento_id IS NULL",
            ['de' => $de, 'ate' => $ate],
        )[0];
        $antes = $this->tamanhoDoRoe($de);
        $tamanho = $this->tamanhoDoRoe($ate);
        return [
            'tamanho' => $tamanho,
            'entradas' => (int) $n['entradas'],
            'espurgos' => (int) $n['espurgos'],
            'taxa_espurgo' => self::taxa((int) $n['espurgos'], $antes + (int) $n['entradas']),
            'tamanho_anterior' => $antes,
            'variacao' => $tamanho - $antes,
        ];
    }

    /** Quantas ações estavam no ROE num momento: as que tinham nele o seu último movimento válido. */
    private function tamanhoDoRoe(string $momento): int
    {
        return (int) $this->daConta->consultar(
            "SELECT COUNT(*) AS n FROM acao_movimento m
               JOIN (SELECT MAX(id) AS id FROM acao_movimento
                      WHERE conta_id = :conta_id AND datahora < :momento AND desfeito_em IS NULL AND desfaz_movimento_id IS NULL
                      GROUP BY acao_id) ultimo ON ultimo.id = m.id
              WHERE m.para = 'roe'",
            ['momento' => $momento],
        )[0]['n'];
    }

    // ---------------------------------------------------------------- vetores

    /** @return array<string, mixed> uc e atv com as contagens; no dia e na semana, também os elementos */
    private function vetores(Periodo $periodo): array
    {
        $linhas = $this->daConta->consultar(
            'SELECT data, tipo, ordem, texto, avaliacao FROM vetor_dia
              WHERE conta_id = :conta_id AND data BETWEEN :inicio AND :fim ORDER BY data, tipo DESC, ordem',
            ['inicio' => $periodo->inicio, 'fim' => $periodo->fim],
        );
        $vazio = array_fill_keys([...Vetores::AVALIACOES, 'sem_avaliacao'], 0);
        $vetores = ['uc' => $vazio, 'atv' => $vazio];
        foreach ($linhas as $linha) {
            $vetores[$linha['tipo']][$linha['avaliacao'] ?? 'sem_avaliacao']++;
        }
        return $periodo->tipo === 'mes' ? $vetores : $vetores + ['detalhe' => $linhas];
    }

    /**
     * A semana só está fechada com o desfecho da {MS} registrado.
     * @return array{situacao: string, texto: string|null, desfecho: string|null}
     */
    private function metaDaSemana(Periodo $periodo, string $hoje): array
    {
        $semana = $this->daConta->consultar(
            'SELECT s.desfecho, m.texto FROM semana s JOIN meta_semana m ON m.id = s.meta_semana_id WHERE s.conta_id = :conta_id AND s.inicio = :inicio',
            ['inicio' => $periodo->inicio],
        )[0] ?? null;
        return [
            'situacao' => match (true) {
                $semana === null => 'sem_meta',
                $semana['desfecho'] !== 'em_aberto' => 'fechada',
                $periodo->contem($hoje) => 'em_curso',
                default => 'espera_desfecho',
            },
            'texto' => $semana['texto'] ?? null,
            'desfecho' => $semana['desfecho'] ?? null,
        ];
    }

    /**
     * A semana conta no mês em que começa. "Semanas até" vai da primeira semana da meta à do
     * desfecho, com as duas dentro.
     * @return array{concluida: int, mantida: int, abandonada: int, semanas_ate_concluir: float|null, semanas_ate_abandonar: float|null}
     */
    private function metasDoMes(Periodo $periodo): array
    {
        $linhas = $this->daConta->consultar(
            'SELECT s.inicio, s.desfecho,
                    (SELECT MIN(p.inicio) FROM semana p WHERE p.conta_id = s.conta_id AND p.meta_semana_id = s.meta_semana_id) AS primeira
               FROM semana s WHERE s.conta_id = :conta_id AND s.inicio BETWEEN :inicio AND :fim',
            ['inicio' => $periodo->inicio, 'fim' => $periodo->fim],
        );
        $semanas = array_fill_keys(Vetores::DESFECHOS, []);
        foreach ($linhas as $linha) {
            if ($linha['desfecho'] !== 'em_aberto') {
                $dias = (new DateTimeImmutable((string) $linha['primeira']))->diff(new DateTimeImmutable((string) $linha['inicio']))->days;
                $semanas[$linha['desfecho']][] = intdiv((int) $dias, 7) + 1;
            }
        }
        $media = static fn (array $n): ?float => $n === [] ? null : round(array_sum($n) / count($n), 1);
        return array_map('count', $semanas) + [
            'semanas_ate_concluir' => $media($semanas['concluida']),
            'semanas_ate_abandonar' => $media($semanas['abandonada']),
        ];
    }

    private static function taxa(int $parte, int $todo): ?float
    {
        return $todo === 0 ? null : round($parte / $todo, 4);
    }
}
