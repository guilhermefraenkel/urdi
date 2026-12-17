<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Esteira\Validar;
use App\Services\Pomodoro\Blocos;
use App\Services\Pomodoro\Indicadores;
use App\Services\Pomodoro\Parametros;
use App\Services\Pomodoro\Pausas;
use App\Services\Pomodoro\Periodo;
use App\Services\Pomodoro\ResumoDoDia;
use App\Services\Pomodoro\Vetores;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/** Pomodoro · o método e o relógio: parâmetros, {MS}, UC e 3ATV, blocos, pausas e o resumo do dia (API e MCP -v3, 3.7). */
final class PomodoroController extends ControladorApi
{
    public function __construct(
        Tradutor $tradutor,
        private readonly Parametros $parametros,
        private readonly Vetores $vetores,
        private readonly Blocos $blocos,
        private readonly Pausas $pausas,
        private readonly ResumoDoDia $resumo,
        private readonly Indicadores $indicadores,
        private readonly RelogioDaConta $tempo,
    ) {
        parent::__construct($tradutor);
    }

    /** Tudo o que está acontecendo: bloco aberto, triagem, pausa, {MS} e vetores de hoje. */
    public function agora(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, [
            'agora' => $this->tempo->agora()->setTimezone($this->tempo->fuso())->format(DATE_ATOM),
            'hoje' => $this->tempo->hoje(),
        ] + $this->blocos->aberto() + [
            'pausa' => $this->pausas->emCurso(),
            'semana' => $this->vetores->semanaAtual()['semana'],
            'vetores' => $this->vetores->doDia($this->tempo->hoje()),
        ]);
    }

    // ---------------------------------------------------------------- parâmetros

    public function verParametros(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->parametros->obter());
    }

    public function editarParametros(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->parametros->editar($this->corpo($pedido)), 'parametros');
    }

    // ---------------------------------------------------------------- {MS}, UC e 3ATV

    public function verSemana(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->vetores->semanaAtual());
    }

    public function definirMs(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->vetores->definirMs($this->corpo($pedido)), 'semana', 201);
    }

    public function avaliarMs(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->vetores->avaliarMs($this->campos($pedido, ['desfecho'])['desfecho'] ?? null), 'semana');
    }

    public function verDia(Pedido $pedido, Resposta $resposta): Resposta
    {
        $data = $this->dataPedida($pedido);
        return $this->dados($resposta, ['data' => $data, 'vetores' => $this->vetores->doDia($data), 'a_avaliar' => $this->vetores->aAvaliar()]);
    }

    public function definirDia(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->vetores->definirDia($this->corpo($pedido)), 'vetores');
    }

    /** @param array<string, string> $args */
    public function avaliarVetor(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->vetores->avaliar((int) $args['id'], $this->campos($pedido, ['avaliacao'])['avaliacao'] ?? null), 'vetor');
    }

    public function resumoDoDia(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->resumo->doDia($this->dataPedida($pedido)));
    }

    // ---------------------------------------------------------------- indicadores

    /** indicadores: ?periodo= bloco, dia (padrão), semana ou mes; o que contém ?data=. */
    public function indicadores(Pedido $pedido, Resposta $resposta): Resposta
    {
        $tipo = Validar::opcao($pedido->getQueryParams()['periodo'] ?? 'dia', 'periodo', ['bloco', ...Periodo::TIPOS]);
        $data = $this->dataPedida($pedido);
        return $this->dados($resposta, $tipo === 'bloco'
            ? ['periodo' => 'bloco', 'data' => $data, 'blocos' => $this->indicadores->dosBlocos($data)]
            : $this->indicadores->doPeriodo(Periodo::de($tipo, $data)));
    }

    public function itensParados(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->indicadores->itensParados());
    }

    // ---------------------------------------------------------------- blocos

    public function listarBlocos(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->blocos->doDia($this->dataPedida($pedido)));
    }

    /** @param array<string, string> $args */
    public function verBloco(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->dados($resposta, $this->blocos->ver((int) $args['id']));
    }

    public function programarBloco(Pedido $pedido, Resposta $resposta): Resposta
    {
        $this->campos($pedido, []);
        return $this->gravacao($resposta, $this->blocos->programar(), 'bloco');
    }

    public function iniciarBloco(Pedido $pedido, Resposta $resposta): Resposta
    {
        $this->campos($pedido, []);
        return $this->gravacao($resposta, $this->blocos->iniciar(), 'bloco');
    }

    public function estenderBloco(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->blocos->estender($this->campos($pedido, ['minutos'])['minutos'] ?? null), 'bloco');
    }

    public function encerrarBloco(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->blocos->encerrar($this->campos($pedido, ['fim'])['fim'] ?? null), 'bloco');
    }

    public function fecharBloco(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->blocos->fechar($this->campos($pedido, ['marcas'])['marcas'] ?? []), 'bloco');
    }

    // ---------------------------------------------------------------- pausas

    public function iniciarPausa(Pedido $pedido, Resposta $resposta): Resposta
    {
        $this->campos($pedido, []);
        return $this->gravacao($resposta, $this->pausas->iniciar(), 'pausa', 201);
    }

    public function estenderPausa(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->pausas->estender($this->campos($pedido, ['minutos'])['minutos'] ?? null), 'pausa');
    }

    public function encerrarPausa(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->pausas->encerrar($this->campos($pedido, ['fim'])['fim'] ?? null), 'pausa');
    }

    /** O dia de ?data=AAAA-MM-DD; sem ele, hoje no fuso da pessoa. */
    private function dataPedida(Pedido $pedido): string
    {
        $data = $pedido->getQueryParams()['data'] ?? null;
        return $data === null || $data === '' ? $this->tempo->hoje() : Validar::data($data, 'data');
    }
}
