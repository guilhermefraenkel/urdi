<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Esteira\ConfigPrioridade;
use App\Services\Esteira\Filas;
use App\Suporte\Idioma\Tradutor;
use Psr\Http\Message\ResponseInterface as Resposta;
use Psr\Http\Message\ServerRequestInterface as Pedido;

/** Verdandi · filas, modo foco, adiar, "por que está aqui?" e a configuração da prioridade (API e MCP -v3, 3.1 e 3.6). */
final class FilasController extends ControladorApi
{
    public function __construct(
        Tradutor $tradutor,
        private readonly Filas $filas,
        private readonly ConfigPrioridade $config,
    ) {
        parent::__construct($tradutor);
    }

    public function acs(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->fila($resposta, $this->filas->itens('ac', $this->filtros($pedido), $this->marcado($pedido, 'tudo')));
    }

    public function prjs(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->fila($resposta, $this->filas->itens('projeto', $this->filtros($pedido), $this->marcado($pedido, 'tudo')));
    }

    public function tarefas(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->fila($resposta, $this->filas->tarefas($this->filtros($pedido), $this->marcado($pedido, 'tudo')));
    }

    public function proximo(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->filas->proximo($this->filtros($pedido)));
    }

    public function adiar(Pedido $pedido, Resposta $resposta): Resposta
    {
        $resultado = $this->filas->adiar((string) ($this->corpo($pedido)['codigo'] ?? ''));
        $resultado['proximo'] = $this->filas->proximo([]);
        return $this->gravacao($resposta, $resultado, 'dados');
    }

    /** @param array<string, string> $args */
    public function porQue(Pedido $pedido, Resposta $resposta, array $args): Resposta
    {
        return $this->dados($resposta, $this->filas->porQue($this->arg($args, 'codigo')));
    }

    public function verConfig(Pedido $pedido, Resposta $resposta): Resposta
    {
        $config = $this->config->ver();
        foreach ($config['perfis'] as $n => $perfil) {
            $config['perfis'][$n] += $this->nomeDoPerfil((string) $perfil['perfil']);
        }
        $config['config'] += $this->nomeDoPerfil((string) $config['config']['perfil']);
        return $this->dados($resposta, $config);
    }

    public function previaConfig(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->dados($resposta, $this->config->previa($pedido->getQueryParams()));
    }

    public function editarConfig(Pedido $pedido, Resposta $resposta): Resposta
    {
        return $this->gravacao($resposta, $this->config->editar($this->corpo($pedido)), 'config');
    }

    /** @return array{nome: string, descricao: string} */
    private function nomeDoPerfil(string $perfil): array
    {
        return [
            'nome' => $this->tradutor->t('esteira.perfil.' . $perfil . '.nome'),
            'descricao' => $this->tradutor->t('esteira.perfil.' . $perfil . '.descricao'),
        ];
    }

    /** @return array<string, mixed> */
    private function filtros(Pedido $pedido): array
    {
        return array_intersect_key($pedido->getQueryParams(), array_flip(['energia', 'area', 'tag']));
    }

    /** @param array{dados: list<array<string, mixed>>, total: int, mostrando: int, alem: int} $fila */
    private function fila(Resposta $resposta, array $fila): Resposta
    {
        return $this->json($resposta, ['dados' => $fila['dados'], 'fila' => ['total' => $fila['total'], 'mostrando' => $fila['mostrando'], 'alem' => $fila['alem']]]);
    }
}
