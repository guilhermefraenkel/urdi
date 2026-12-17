<?php

declare(strict_types=1);

namespace App\Controllers\Tela;

use App\Services\Ajuda\Dicas;
use App\Services\Ajuda\Fichas;
use App\Services\Esteira\Areas;
use App\Services\Esteira\Filas;
use App\Services\Esteira\Itens;
use App\Services\Esteira\Rotinas;
use App\Services\Esteira\Validar;
use App\Services\Pomodoro\Acoes;
use App\Services\Pomodoro\Blocos;
use App\Services\Pomodoro\Indicadores;
use App\Services\Pomodoro\Ligacoes;
use App\Services\Pomodoro\Movimentos;
use App\Services\Pomodoro\Parametros;
use App\Services\Pomodoro\Pausas;
use App\Services\Pomodoro\Periodo;
use App\Services\Pomodoro\Recorrentes;
use App\Services\Pomodoro\ResumoDoDia;
use App\Services\Pomodoro\Vetores;
use App\Services\Preferencias;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Contexto;
use App\Suporte\Eventos\Eventos;
use App\Suporte\Idioma\Tradutor;
use App\Suporte\Visao\Visao;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/**
 * As telas do Pomodoro (Skuld, Verdandi e Urd). Aqui só se lê: tudo o que grava vai pela API das
 * telas (/app/v1/pomodoro), enviada por public/assets/js/formularios.js.
 */
final class PomodoroController extends ControladorDeTela
{
    private const ITENS_PARA_ESCOLHER = 100;
    private const PERIODOS = ['bloco', ...Periodo::TIPOS];

    /** @var array<string, mixed> bloco e triagem, lidos uma vez por pedido */
    private array $agora = [];

    public function __construct(
        private readonly Visao $visao,
        private readonly Vetores $vetores,
        private readonly Blocos $blocos,
        private readonly Pausas $pausas,
        private readonly Acoes $acoes,
        private readonly Movimentos $movimentos,
        private readonly Recorrentes $recorrentes,
        private readonly Parametros $parametros,
        private readonly ResumoDoDia $resumo,
        private readonly Indicadores $indicadores,
        private readonly Filas $filas,
        private readonly Itens $itens,
        private readonly Areas $areas,
        private readonly Rotinas $rotinas,
        private readonly Fichas $fichas,
        private readonly Dicas $dicas,
        private readonly Preferencias $preferencias,
        private readonly Tradutor $tradutor,
        private readonly RelogioDaConta $tempo,
        private readonly Eventos $eventos,
        private readonly Contexto $contexto,
    ) {
    }

    public function inicio(Pedido $pedido, Resposta $resposta): Resposta
    {
        $hoje = $this->tempo->hoje();
        $ontem = (new DateTimeImmutable($hoje))->modify('-1 day')->format('Y-m-d');
        $semana = $this->vetores->semanaAtual();
        $aAvaliar = $this->vetores->aAvaliar();
        $dia = $this->vetores->doDia($hoje);
        $blocosDeHoje = $this->blocos->doDia($hoje);
        $agora = $this->agora();
        $estado = $agora['bloco']['estado'] ?? null;
        $fimDeSemana = (int) (new DateTimeImmutable($hoje))->format('N') > 5;
        return $this->tela($pedido, $resposta, 'inicio', 'pomodoro.inicio', [
            // Uma sugestão só por vez: o que está em curso vem antes do planejamento.
            'proximo' => match (true) {
                in_array($estado, ['em_execucao', 'fechando'], true) => $estado,
                $agora['pausa'] !== null => 'pausa',
                $semana['semana'] === null && $estado === null => 'semana',
                ($aAvaliar !== [] || ($dia === [] && !$fimDeSemana)) && $estado === null => 'dia',
                default => $estado ?? 'programar',
            },
            'blocosDeHoje' => array_values(array_filter($blocosDeHoje, static fn (array $b) => $b['estado'] === 'fechado')),
            'ontem' => $blocosDeHoje === [] && $this->blocos->doDia($ontem) !== [] ? $ontem : null,
        ]);
    }

    // ---------------------------------------------------------------- Skuld

    public function semana(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->tela($pedido, $resposta, 'semana', 'pomodoro.semana', $this->vetores->semanaAtual() + [
            'inicioDaSemana' => Vetores::segunda($this->tempo->hoje()),
        ]);
    }

    public function dia(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->tela($pedido, $resposta, 'dia', 'pomodoro.dia', [
            'aAvaliar' => $this->vetores->aAvaliar(),
            'ucOpcional' => (int) (new DateTimeImmutable($this->tempo->hoje()))->format('N') > 5,
        ]);
    }

    /** O passo a passo da regra 8. Com ação sem destino, só existe o primeiro passo. */
    public function programar(Pedido $pedido, Resposta $resposta): Resposta
    {
        $agora = $this->agora();
        $estado = $agora['bloco']['estado'] ?? null;
        if (in_array($estado, ['em_execucao', 'fechando'], true)) {
            return $this->ir($resposta, '/pomodoro/agora');
        }
        $energia = $this->energia($pedido);
        $passos = ($agora['bloco']['sequencia_no_dia'] ?? 0) === 1
            ? ['triagem', 'recorrentes', 'backlog', 'fila', 'roe']
            : ['triagem', 'backlog', 'fila', 'roe'];
        $pedida = $pedido->getQueryParams()['passo'] ?? 'triagem';
        $passo = $agora['triagem'] === [] && in_array($pedida, $passos, true) ? $pedida : 'triagem';
        $dados = ['passos' => $passos, 'passo' => $passo, 'energia' => $energia, 'lista' => [], 'fila' => null];
        if ($estado === 'programando') {
            $dados['lista'] = match ($passo) {
                'triagem' => $agora['triagem'],
                'recorrentes' => array_values(array_filter($agora['bloco']['acoes'], static fn (array $a) => $a['origem_inicial'] === 'recorrente')),
                'backlog' => $this->acoes->listar('backlog_dia', $energia),
                'roe' => $this->acoes->listar('roe', $energia),
                default => [],
            };
            $dados['fila'] = $passo === 'fila' ? $this->filas->tarefas(['energia' => $energia], isset($pedido->getQueryParams()['tudo'])) : null;
        }
        return $this->tela($pedido, $resposta, 'programar', 'pomodoro.programar', $dados);
    }

    public function backlog(Pedido $pedido, Resposta $resposta): Resposta
    {
        $energia = $this->energia($pedido);
        return $this->tela($pedido, $resposta, 'backlog', 'pomodoro.backlog', [
            'energia' => $energia,
            'lista' => $this->emArvore($this->acoes->listar('backlog_dia', $energia)),
        ]);
    }

    public function roe(Pedido $pedido, Resposta $resposta): Resposta
    {
        $energia = $this->energia($pedido);
        $itens = [];
        foreach (['ac', 'projeto'] as $tipo) {
            array_push($itens, ...$this->itens->listar(['tipo' => $tipo, 'status' => 'ativo'], 'uso_recente', 1, self::ITENS_PARA_ESCOLHER)['itens']);
        }
        return $this->tela($pedido, $resposta, 'roe', 'pomodoro.roe', [
            'energia' => $energia,
            'lista' => $this->emArvore($this->acoes->listar('roe', $energia)),
            'itens' => $itens,
            'areas' => $this->areas->listar(),
        ]);
    }

    public function recorrentes(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->tela($pedido, $resposta, 'recorrentes', 'pomodoro.recorrentes', ['recorrentes' => $this->recorrentes->listar()]);
    }

    // ---------------------------------------------------------------- Verdandi

    /** Uma tela só para o que está acontecendo: execução, fechamento, pausa ou um convite para começar. */
    public function agoraMesmo(Pedido $pedido, Resposta $resposta): Resposta
    {
        $agora = $this->agora();
        $estado = $agora['bloco']['estado'] ?? null;
        $modelo = match (true) {
            $estado === 'em_execucao' => 'execucao',
            $estado === 'fechando' => 'fechamento',
            $agora['pausa'] !== null => 'pausa',
            default => 'livre',
        };
        $dados = [];
        if ($modelo === 'livre') {
            $fechados = array_values(array_filter($this->blocos->doDia($this->tempo->hoje()), static fn (array $b) => $b['estado'] === 'fechado'));
            $dados['ultimo'] = $fechados === [] ? null : end($fechados);
            $dados['pausaPossivel'] = $dados['ultimo'] !== null && $this->pausas->doBloco($dados['ultimo']['id']) === null;
        }
        return $this->tela($pedido, $resposta, $modelo, 'pomodoro.' . ($modelo === 'livre' ? 'inicio' : $modelo), $dados);
    }

    // ---------------------------------------------------------------- Urd

    public function resumoDoDia(Pedido $pedido, Resposta $resposta): Resposta
    {
        $hoje = $this->tempo->hoje();
        $pedida = $pedido->getQueryParams()['data'] ?? '';
        $data = $pedida === '' ? $hoje : Validar::data($pedida, 'data');
        $dia = new DateTimeImmutable($data);
        $this->eventos->emitir('pomodoro.fechamento_dia_aberto', ['conta_id' => $this->contexto->contaId]);
        return $this->tela($pedido, $resposta, 'resumo', 'pomodoro.resumo', [
            'resumo' => $this->resumo->doDia($data),
            'blocosDoDia' => array_values(array_filter($this->blocos->doDia($data), static fn (array $b) => $b['estado'] === 'fechado')),
            'anterior' => $dia->modify('-1 day')->format('Y-m-d'),
            'seguinte' => $data < $hoje ? $dia->modify('+1 day')->format('Y-m-d') : null,
        ]);
    }

    /** Os indicadores em tabelas: por bloco, dia, semana ou mês, com os itens parados. */
    public function relatorios(Pedido $pedido, Resposta $resposta): Resposta
    {
        $pedidos = $pedido->getQueryParams();
        $tipo = Validar::opcao($pedidos['periodo'] ?? 'dia', 'periodo', self::PERIODOS);
        $hoje = $this->tempo->hoje();
        $data = ($pedidos['data'] ?? '') === '' ? $hoje : Validar::data($pedidos['data'], 'data');
        $periodo = Periodo::de($tipo === 'bloco' ? 'dia' : $tipo, $data);
        return $this->tela($pedido, $resposta, 'relatorios', 'pomodoro.relatorios', [
            'tipo' => $tipo,
            'tipos' => self::PERIODOS,
            'data' => $data,
            'periodo' => $periodo,
            'indicadores' => $tipo === 'bloco' ? null : $this->indicadores->doPeriodo($periodo),
            'blocosDoDia' => in_array($tipo, ['bloco', 'dia'], true) ? $this->indicadores->dosBlocos($data) : [],
            'parados' => $periodo->contem($hoje) ? $this->indicadores->itensParados() : [],
            'anterior' => $periodo->anterior()->inicio,
            'seguinte' => $periodo->diaSeguinte() <= $hoje ? $periodo->seguinte()->inicio : null,
        ]);
    }

    /** @param array<string, string> $args */
    public function acao(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $id = (int) $args['id'];
        return $this->tela($pedido, $resposta, 'acao', 'pomodoro.acao', [
            'acao' => $this->acoes->arvore($id),
            'historico' => $this->movimentos->historico($id),
        ]);
    }

    public function parametros(Pedido $pedido, Resposta $resposta): Resposta
    {
        $idiomas = [];
        foreach ($this->tradutor->idiomasDisponiveis() as $codigo) {
            $idiomas[$codigo] = (string) ($this->tradutor->meta($codigo)['nome'] ?? $codigo);
        }
        return $this->tela($pedido, $resposta, 'parametros', 'pomodoro.parametros', [
            'parametros' => $this->parametros->obter(),
            'rotinas' => $this->rotinas->listar(['status' => 'ativa'], 1, self::ITENS_PARA_ESCOLHER)['rotinas'],
            'preferencias' => $this->preferencias->paraApi() + $this->preferencias->privacidade(),
            'idiomas' => $idiomas,
            'fusos' => DateTimeZone::listIdentifiers(),
        ]);
    }

    // ---------------------------------------------------------------- por dentro

    /** @return array<string, mixed> bloco, triagem e pausa */
    private function agora(): array
    {
        return $this->agora = $this->blocos->aberto() + ['pausa' => $this->pausas->emCurso()];
    }

    /**
     * O que toda tela do Pomodoro recebe: a hora do servidor, o bloco, a pausa, os vetores do dia,
     * a ficha de ajuda e, na primeira visita, a dica (nunca com um bloco em execução).
     * @param array<string, mixed> $dados
     */
    private function tela(Pedido $pedido, Resposta $resposta, string $modelo, string $ajuda, array $dados): Resposta
    {
        $agora = $this->agora === [] ? $this->agora() : $this->agora;
        $semDica = ($agora['bloco']['estado'] ?? null) === 'em_execucao' || $this->dicas->vista($ajuda);
        return $this->visao->renderizar($resposta, $pedido, 'pomodoro/' . $modelo, $dados + [
            'agora' => $this->tempo->agora()->setTimezone($this->tempo->fuso())->format(DATE_ATOM),
            'hoje' => $this->tempo->hoje(),
            'bloco' => $agora['bloco'],
            'triagem' => $agora['triagem'],
            'pausa' => $agora['pausa'],
            'semanaAtual' => $this->vetores->semanaAtual()['semana'],
            'vetores' => $this->vetores->doDia($this->tempo->hoje()),
            'energias' => Ligacoes::ENERGIAS,
            'ajuda' => $ajuda,
            'dica' => $semDica ? null : $this->fichas->ver($ajuda),
            'scripts' => ['assets/js/paginas/pomodoro.js'],
        ]);
    }

    private function energia(Pedido $pedido): ?string
    {
        $energia = $pedido->getQueryParams()['energia'] ?? '';
        if (!in_array($energia, Ligacoes::ENERGIAS, true)) {
            return null;
        }
        $this->eventos->emitir('pomodoro.filtro_energia', ['conta_id' => $this->contexto->contaId, 'energia' => $energia]);
        return $energia;
    }

    /**
     * As partes de uma mesma ação desdobrada ficam juntas, embaixo dela, com o andamento.
     * @param list<array<string, mixed>> $lista
     * @return list<array{mae: array<string, mixed>|null, acoes: list<array<string, mixed>>}>
     */
    private function emArvore(array $lista): array
    {
        $grupos = [];
        foreach ($lista as $acao) {
            $mae = $acao['mae']['id'] ?? null;
            $chave = $mae === null ? 'a' . $acao['id'] : 'm' . $mae;
            $grupos[$chave] ??= ['mae' => $mae === null ? null : $this->acoes->ver($mae), 'acoes' => []];
            $grupos[$chave]['acoes'][] = $acao;
        }
        return array_values($grupos);
    }
}
