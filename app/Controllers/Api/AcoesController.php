<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Esteira\Validar;
use App\Services\Pomodoro\Acoes;
use App\Services\Pomodoro\Movimentos;
use App\Services\Pomodoro\Recorrentes;
use App\Services\Pomodoro\Roe;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/** Pomodoro · ações, Huginn, Backlog do dia, ROE, Muninn da ação e Ações Recorrentes (API e MCP -v3, 3.7). */
final class AcoesController extends ControladorApi
{
    public function __construct(
        Tradutor $tradutor,
        private readonly Acoes $acoes,
        private readonly Roe $roe,
        private readonly Movimentos $movimentos,
        private readonly Recorrentes $recorrentes,
    ) {
        parent::__construct($tradutor);
    }

    // ---------------------------------------------------------------- ações

    public function criar(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->acao($resposta, $this->acoes->criar($this->corpo($pedido)), 201);
    }

    public function capturar(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->acao($resposta, $this->acoes->capturar($this->campos($pedido, ['texto'])['texto'] ?? null), 201);
    }

    /** @param array<string, string> $args */
    public function ver(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->dados($resposta, $this->acoes->arvore((int) $args['id']));
    }

    /** @param array<string, string> $args */
    public function editar(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->acao($resposta, $this->acoes->editar((int) $args['id'], $this->corpo($pedido)));
    }

    /** @param array<string, string> $args */
    public function definirEnergia(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->acao($resposta, $this->acoes->definirEnergia((int) $args['id'], $this->campos($pedido, ['energia'], ['energia'])['energia']));
    }

    /** @param array<string, string> $args */
    public function mover(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $corpo = $this->campos($pedido, ['destino', 'observacao']);
        $observacao = isset($corpo['observacao']) ? Validar::textoLivre($corpo['observacao'], 'observacao', 500) : null;
        return $this->acao($resposta, $this->acoes->mover((int) $args['id'], $corpo['destino'] ?? null, $observacao));
    }

    /** @param array<string, string> $args */
    public function triar(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->acao($resposta, $this->acoes->triar((int) $args['id'], $this->campos($pedido, ['destino'])['destino'] ?? null));
    }

    /** @param array<string, string> $args */
    public function desdobrar(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $id = (int) $args['id'];
        $resultado = $this->acoes->desdobrar($id, $this->campos($pedido, ['filhas'])['filhas'] ?? null);
        $resultado['acao'] = $this->acoes->arvore($id);
        return $this->acao($resposta, $resultado, 201);
    }

    /** @param array<string, string> $args */
    public function marcar(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->acao($resposta, $this->acoes->marcar((int) $args['id'], $this->campos($pedido, ['marca'])['marca'] ?? null));
    }

    /** @param array<string, string> $args */
    public function concluirMae(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $this->campos($pedido, []);
        return $this->acao($resposta, $this->acoes->concluirMae((int) $args['id']));
    }

    /** @param array<string, string> $args */
    public function desfazer(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        $this->campos($pedido, []);
        return $this->acao($resposta, $this->acoes->desfazer((int) $args['id']));
    }

    /** @param array<string, string> $args */
    public function historico(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->dados($resposta, $this->movimentos->historico((int) $args['id']));
    }

    // ---------------------------------------------------------------- Backlog do dia e ROE

    public function backlog(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->doLugar($pedido, $resposta, 'backlog_dia');
    }

    public function roe(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->doLugar($pedido, $resposta, 'roe');
    }

    public function espurgar(Pedido $pedido, Resposta $resposta): Resposta
    {
        $resultados = $this->roe->espurgar($this->campos($pedido, ['acoes'])['acoes'] ?? null);
        return $this->json($resposta, [
            'dados' => array_column($resultados, 'acao'),
            'auditoria_ids' => array_column($resultados, 'auditoria_id'),
            'avisos' => $this->avisos($this->sugestoes($resultados)),
        ]);
    }

    /** @param array<string, string> $args */
    public function promover(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->acao($resposta, $this->roe->promover((int) $args['id'], $this->corpo($pedido)), 201);
    }

    // ---------------------------------------------------------------- Ações Recorrentes

    public function listarRecorrentes(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->recorrentes->listar());
    }

    public function criarRecorrente(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->recorrentes->criar($this->corpo($pedido)), 'recorrente', 201);
    }

    /** @param array<string, string> $args */
    public function editarRecorrente(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->gravacao($resposta, $this->recorrentes->editar((int) $args['id'], $this->corpo($pedido)), 'recorrente');
    }

    public function reordenarRecorrentes(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->recorrentes->reordenar($this->campos($pedido, ['acoes'])['acoes'] ?? null), 'recorrentes');
    }

    // ---------------------------------------------------------------- por dentro

    /**
     * A sugestão de concluir a mãe vira um aviso, com a pergunta na língua da pessoa.
     * @param array<string, mixed> $resultado
     */
    private function acao(Resposta $resposta, array $resultado, int $status = 200): Resposta
    {
        $avisos = [...($resultado['avisos'] ?? []), ...$this->sugestoes([$resultado])];
        if ($resultado['auditoria_id'] === null) {
            $avisos[] = ['codigo' => 'nada_mudou'];
        }
        unset($resultado['sugestao']);
        return $this->gravacao($resposta, ['avisos' => $avisos] + $resultado, 'acao', $status);
    }

    /** @param list<array<string, mixed>> $resultados @return list<array<string, mixed>> um aviso por mãe */
    private function sugestoes(array $resultados): array
    {
        $avisos = [];
        foreach ($resultados as $resultado) {
            $mae = $resultado['sugestao']['acao'] ?? null;
            if ($mae !== null) {
                $avisos[$mae['id']] = ['codigo' => 'concluir_mae', 'acao_id' => $mae['id'], 'texto' => $mae['texto']];
            }
        }
        return array_values($avisos);
    }

    private function doLugar(Pedido $pedido, Resposta $resposta, string $lugar): Resposta
    {
        [$pagina, $porPagina] = $this->paginacao($pedido);
        $energia = $pedido->getQueryParams()['energia'] ?? null;
        return $this->lista(
            $resposta,
            $this->acoes->listar($lugar, $energia, $porPagina, ($pagina - 1) * $porPagina),
            $pagina,
            $porPagina,
            $this->acoes->contar($lugar, $energia),
        );
    }
}
