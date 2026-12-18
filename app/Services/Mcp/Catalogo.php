<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Suporte\Idioma\Tradutor;

/**
 * Urdi Bifrost · as 25 ferramentas do MCP (API e MCP -v4, seção 8.2).
 *
 * Cada ferramenta reúne operações da API: a ação escolhe o método e o caminho em /api/v1.
 * Nada aqui grava: o ServidorMcp repassa o pedido à API, com as mesmas regras e a origem "mcp".
 *
 * Parâmetros que toda ferramenta pode ter (só os que as suas ações usam aparecem no esquema):
 * - acao: qual operação (quando há mais de uma);
 * - codigo: o código do item, da tarefa ou da rotina, inteiro ou fragmentado ({codigo} no caminho);
 * - id: o número de uma ação do Pomodoro, de uma tag, de um vetor ou de uma ação recorrente ({id});
 * - passo: o número de um passo ({passo});
 * - dados: os campos da operação, como na API (corpo nas gravações, filtros nas leituras);
 * - chave_repeticao: Idempotency-Key, para repetir uma gravação sem duplicar.
 */
final class Catalogo
{
    /**
     * nome => [ações => [acao => [método, caminho]], campos extras que vão para "dados"].
     *
     * @var array<string, array{acoes: array<string, array{0: string, 1: string}>, campos?: array<string, array<string, mixed>>, codigo_no_corpo?: bool}>
     */
    private const FERRAMENTAS = [
        'ver_fila' => ['acoes' => [
            'tarefas' => ['GET', '/fila/tarefas'],
            'acs' => ['GET', '/fila/acs'],
            'prjs' => ['GET', '/fila/prjs'],
            'proximo' => ['GET', '/fila/proximo'],
        ]],
        'adiar' => ['acoes' => ['adiar' => ['POST', '/fila/adiar']], 'codigo_no_corpo' => true],
        'por_que_esta_aqui' => ['acoes' => ['explicar' => ['GET', '/por-que/{codigo}']]],
        'buscar' => ['acoes' => ['buscar' => ['GET', '/buscar']], 'campos' => [
            'q' => ['type' => 'string'],
            'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
        ]],
        'ver' => ['acoes' => [
            'item' => ['GET', '/itens/{codigo}'],
            'tarefa' => ['GET', '/tarefas/{codigo}'],
            'rotina' => ['GET', '/rotinas/{codigo}'],
            'area' => ['GET', '/areas/{codigo}'],
        ]],
        'areas' => ['acoes' => [
            'listar' => ['GET', '/areas'],
            'criar' => ['POST', '/areas'],
            'editar' => ['PATCH', '/areas/{codigo}'],
        ]],
        'tags' => ['acoes' => [
            'listar' => ['GET', '/tags'],
            'criar' => ['POST', '/tags'],
            'editar' => ['PATCH', '/tags/{id}'],
            'arquivar' => ['POST', '/tags/{id}/arquivar'],
        ]],
        'listar_itens' => ['acoes' => ['listar' => ['GET', '/itens']]],
        'item' => ['acoes' => [
            'criar' => ['POST', '/itens'],
            'editar' => ['PATCH', '/itens/{codigo}'],
            'mudar_status' => ['POST', '/itens/{codigo}/status'],
            'mover' => ['POST', '/itens/{codigo}/mover'],
            'marcar_tags' => ['PUT', '/itens/{codigo}/tags'],
            'registrar_andamento' => ['POST', '/itens/{codigo}/andamento'],
            'vi_hoje' => ['POST', '/itens/{codigo}/vi-hoje'],
        ]],
        'tarefa' => ['acoes' => [
            'criar' => ['POST', '/tarefas'],
            'editar' => ['PATCH', '/tarefas/{codigo}'],
            'mudar_status' => ['POST', '/tarefas/{codigo}/status'],
            'mover' => ['POST', '/tarefas/{codigo}/mover'],
            'vi_hoje' => ['POST', '/tarefas/{codigo}/vi-hoje'],
        ]],
        'passo_de_tarefa' => ['acoes' => [
            'criar' => ['POST', '/tarefas/{codigo}/passos'],
            'editar' => ['PATCH', '/tarefas/{codigo}/passos/{passo}'],
            'marcar' => ['POST', '/tarefas/{codigo}/passos/{passo}/marcar'],
            'reordenar' => ['PUT', '/tarefas/{codigo}/passos/ordem'],
            'arquivar' => ['POST', '/tarefas/{codigo}/passos/{passo}/arquivar'],
        ]],
        'listar_rotinas' => ['acoes' => ['listar' => ['GET', '/rotinas']]],
        'rotina' => ['acoes' => [
            'criar' => ['POST', '/rotinas'],
            'editar' => ['PATCH', '/rotinas/{codigo}'],
            'fechar_agendamento' => ['POST', '/rotinas/{codigo}/fechar'],
            'aceitar_oferta' => ['POST', '/rotinas/{codigo}/aceitar-oferta'],
            'mudar_status' => ['POST', '/rotinas/{codigo}/status'],
            'ver_fechamentos' => ['GET', '/rotinas/{codigo}/fechamentos'],
        ]],
        'passo_de_rotina' => ['acoes' => [
            'criar' => ['POST', '/rotinas/{codigo}/passos'],
            'editar' => ['PATCH', '/rotinas/{codigo}/passos/{passo}'],
            'marcar' => ['POST', '/rotinas/{codigo}/passos/{passo}/marcar'],
            'reordenar' => ['PUT', '/rotinas/{codigo}/passos/ordem'],
            'arquivar' => ['POST', '/rotinas/{codigo}/passos/{passo}/arquivar'],
        ]],
        'historico' => ['acoes' => ['ver' => ['GET', '/historico/{codigo}']]],
        'desfazer' => ['acoes' => ['desfazer' => ['POST', '/desfazer']], 'campos' => [
            'auditoria_id' => ['type' => 'integer'],
        ]],
        'ver_preferencias' => ['acoes' => [
            'preferencias' => ['GET', '/preferencias'],
            'prioridade' => ['GET', '/prioridade'],
        ]],
        'pomodoro_semana' => ['acoes' => [
            'ver' => ['GET', '/pomodoro/semana'],
            'definir_ms' => ['POST', '/pomodoro/semana'],
            'avaliar_ms' => ['POST', '/pomodoro/semana/avaliar'],
        ]],
        'pomodoro_dia' => ['acoes' => [
            'ver' => ['GET', '/pomodoro/dia'],
            'definir_vetores' => ['POST', '/pomodoro/dia'],
            'avaliar_vetor' => ['POST', '/pomodoro/vetores/{id}/avaliar'],
            'resumo' => ['GET', '/pomodoro/dia/resumo'],
        ]],
        'pomodoro_relogio' => ['acoes' => [
            'ver' => ['GET', '/pomodoro'],
            'ver_parametros' => ['GET', '/pomodoro/parametros'],
            'listar_blocos' => ['GET', '/pomodoro/blocos'],
            'programar' => ['POST', '/pomodoro/bloco/programar'],
            'iniciar_bloco' => ['POST', '/pomodoro/bloco/iniciar'],
            'estender_bloco' => ['POST', '/pomodoro/bloco/estender'],
            'encerrar_bloco' => ['POST', '/pomodoro/bloco/encerrar'],
            'fechar_bloco' => ['POST', '/pomodoro/bloco/fechar'],
            'iniciar_pausa' => ['POST', '/pomodoro/pausa/iniciar'],
            'estender_pausa' => ['POST', '/pomodoro/pausa/estender'],
            'encerrar_pausa' => ['POST', '/pomodoro/pausa/encerrar'],
        ]],
        'pomodoro_acao' => ['acoes' => [
            'criar' => ['POST', '/pomodoro/acoes'],
            'ver' => ['GET', '/pomodoro/acoes/{id}'],
            'editar' => ['PATCH', '/pomodoro/acoes/{id}'],
            'definir_energia' => ['POST', '/pomodoro/acoes/{id}/energia'],
            'mover' => ['POST', '/pomodoro/acoes/{id}/mover'],
            'triar' => ['POST', '/pomodoro/acoes/{id}/triar'],
            'desdobrar' => ['POST', '/pomodoro/acoes/{id}/desdobrar'],
            'marcar' => ['POST', '/pomodoro/acoes/{id}/marcar'],
            'concluir_mae' => ['POST', '/pomodoro/acoes/{id}/concluir-mae'],
            'desfazer' => ['POST', '/pomodoro/acoes/{id}/desfazer'],
            'historico' => ['GET', '/pomodoro/acoes/{id}/historico'],
        ]],
        'capturar' => ['acoes' => ['capturar' => ['POST', '/pomodoro/capturar']], 'campos' => [
            'texto' => ['type' => 'string'],
        ]],
        'backlog_e_roe' => ['acoes' => [
            'listar_backlog' => ['GET', '/pomodoro/backlog'],
            'listar_roe' => ['GET', '/pomodoro/roe'],
            'espurgar' => ['POST', '/pomodoro/roe/espurgar'],
            'promover' => ['POST', '/pomodoro/acoes/{id}/promover'],
        ]],
        'acoes_recorrentes' => ['acoes' => [
            'listar' => ['GET', '/pomodoro/recorrentes'],
            'criar' => ['POST', '/pomodoro/recorrentes'],
            'editar' => ['PATCH', '/pomodoro/recorrentes/{id}'],
            'reordenar' => ['PUT', '/pomodoro/recorrentes/ordem'],
        ]],
        'indicadores' => ['acoes' => [
            'periodo' => ['GET', '/pomodoro/indicadores'],
            'itens_parados' => ['GET', '/pomodoro/indicadores/itens-parados'],
        ]],
    ];

    public function __construct(private readonly Tradutor $tradutor)
    {
    }

    /** @return list<string> */
    public function nomes(): array
    {
        return array_keys(self::FERRAMENTAS);
    }

    public function existe(string $nome): bool
    {
        return isset(self::FERRAMENTAS[$nome]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public function acoes(string $nome): array
    {
        return self::FERRAMENTAS[$nome]['acoes'];
    }

    public function codigoNoCorpo(string $nome): bool
    {
        return self::FERRAMENTAS[$nome]['codigo_no_corpo'] ?? false;
    }

    /** @return list<string> os campos extras que vão para "dados" */
    public function campos(string $nome): array
    {
        return array_keys(self::FERRAMENTAS[$nome]['campos'] ?? []);
    }

    public function soLeitura(string $nome): bool
    {
        foreach (self::FERRAMENTAS[$nome]['acoes'] as [$metodo]) {
            if ($metodo !== 'GET') {
                return false;
            }
        }
        return true;
    }

    /**
     * A lista para tools/list, com descrições na língua da pessoa.
     *
     * @return list<array<string, mixed>>
     */
    public function paraListar(): array
    {
        $lista = [];
        foreach (self::FERRAMENTAS as $nome => $definicao) {
            $lista[] = [
                'name' => $nome,
                'description' => $this->descricao($nome),
                'inputSchema' => $this->esquema($nome, $definicao),
                'annotations' => ['readOnlyHint' => $this->soLeitura($nome)],
            ];
        }
        return $lista;
    }

    /**
     * @param array{acoes: array<string, array{0: string, 1: string}>, campos?: array<string, array<string, mixed>>, codigo_no_corpo?: bool} $definicao
     * @return array<string, mixed>
     */
    private function esquema(string $nome, array $definicao): array
    {
        $acoes = $definicao['acoes'];
        $caminhos = implode(' ', array_column($acoes, 1));
        $propriedades = [];
        $obrigatorios = [];
        if (count($acoes) > 1) {
            $propriedades['acao'] = ['type' => 'string', 'enum' => array_keys($acoes), 'description' => $this->tradutor->t('mcp.parametro.acao')];
            $obrigatorios[] = 'acao';
        }
        if (str_contains($caminhos, '{codigo}') || ($definicao['codigo_no_corpo'] ?? false)) {
            $propriedades['codigo'] = ['type' => 'string', 'description' => $this->tradutor->t('mcp.parametro.codigo')];
        }
        if (str_contains($caminhos, '{id}')) {
            $propriedades['id'] = ['type' => 'integer', 'description' => $this->tradutor->t('mcp.parametro.id')];
        }
        if (str_contains($caminhos, '{passo}')) {
            $propriedades['passo'] = ['type' => 'integer', 'description' => $this->tradutor->t('mcp.parametro.passo')];
        }
        foreach ($definicao['campos'] ?? [] as $campo => $tipo) {
            $propriedades[$campo] = $tipo;
            $obrigatorios[] = $campo;
        }
        if (array_diff(array_keys($acoes), ['explicar', 'ver']) !== [] || count($acoes) > 1) {
            $propriedades['dados'] = ['type' => 'object', 'description' => $this->tradutor->t('mcp.parametro.dados'), 'additionalProperties' => true];
        }
        if (!$this->soLeitura($nome)) {
            $propriedades['chave_repeticao'] = ['type' => 'string', 'maxLength' => 100, 'description' => $this->tradutor->t('mcp.parametro.chave_repeticao')];
        }
        $esquema = ['type' => 'object', 'properties' => $propriedades === [] ? new \stdClass() : $propriedades];
        if ($obrigatorios !== []) {
            $esquema['required'] = $obrigatorios;
        }
        return $esquema;
    }

    private function descricao(string $nome): string
    {
        $marca = ['marca' => $this->tradutor->t('marca.nome')];
        return match ($nome) {
            'ver_fila' => $this->tradutor->t('mcp.ferramenta.ver_fila', $marca),
            'adiar' => $this->tradutor->t('mcp.ferramenta.adiar', $marca),
            'por_que_esta_aqui' => $this->tradutor->t('mcp.ferramenta.por_que_esta_aqui', $marca),
            'buscar' => $this->tradutor->t('mcp.ferramenta.buscar', $marca),
            'ver' => $this->tradutor->t('mcp.ferramenta.ver', $marca),
            'areas' => $this->tradutor->t('mcp.ferramenta.areas', $marca),
            'tags' => $this->tradutor->t('mcp.ferramenta.tags', $marca),
            'listar_itens' => $this->tradutor->t('mcp.ferramenta.listar_itens', $marca),
            'item' => $this->tradutor->t('mcp.ferramenta.item', $marca),
            'tarefa' => $this->tradutor->t('mcp.ferramenta.tarefa', $marca),
            'passo_de_tarefa' => $this->tradutor->t('mcp.ferramenta.passo_de_tarefa', $marca),
            'listar_rotinas' => $this->tradutor->t('mcp.ferramenta.listar_rotinas', $marca),
            'rotina' => $this->tradutor->t('mcp.ferramenta.rotina', $marca),
            'passo_de_rotina' => $this->tradutor->t('mcp.ferramenta.passo_de_rotina', $marca),
            'historico' => $this->tradutor->t('mcp.ferramenta.historico', $marca),
            'desfazer' => $this->tradutor->t('mcp.ferramenta.desfazer', $marca),
            'ver_preferencias' => $this->tradutor->t('mcp.ferramenta.ver_preferencias', $marca),
            'pomodoro_semana' => $this->tradutor->t('mcp.ferramenta.pomodoro_semana', $marca),
            'pomodoro_dia' => $this->tradutor->t('mcp.ferramenta.pomodoro_dia', $marca),
            'pomodoro_relogio' => $this->tradutor->t('mcp.ferramenta.pomodoro_relogio', $marca),
            'pomodoro_acao' => $this->tradutor->t('mcp.ferramenta.pomodoro_acao', $marca),
            'capturar' => $this->tradutor->t('mcp.ferramenta.capturar', $marca),
            'backlog_e_roe' => $this->tradutor->t('mcp.ferramenta.backlog_e_roe', $marca),
            'acoes_recorrentes' => $this->tradutor->t('mcp.ferramenta.acoes_recorrentes', $marca),
            'indicadores' => $this->tradutor->t('mcp.ferramenta.indicadores', $marca),
        };
    }
}
