<?php

declare(strict_types=1);

namespace Tests\Integracao\Pomodoro;

use App\Services\Esteira\Areas;
use App\Services\Esteira\Itens;
use App\Services\Esteira\Tarefas;
use App\Services\Pomodoro\Acoes;
use App\Services\Pomodoro\Blocos;
use App\Services\Pomodoro\Parametros;
use App\Services\Pomodoro\Pausas;
use App\Services\Pomodoro\Recorrentes;
use App\Services\Pomodoro\Roe;
use App\Services\Pomodoro\Vetores;
use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use Psr\Container\ContainerInterface;
use Tests\CasoDeTesteBanco;

/** Base dos testes de regras do Pomodoro: os serviços chamados direto, como as telas e a API farão. */
abstract class CasoPomodoro extends CasoDeTesteBanco
{
    protected ContainerInterface $c;
    protected int $conta;
    protected Acoes $acoes;
    protected Blocos $blocos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conta = $this->criarConta();
        $this->entrarComo($this->conta);
    }

    protected function entrarComo(int $conta, string $origem = 'tela'): void
    {
        $this->c = $this->app()->getContainer();
        $contexto = $this->c->get(Contexto::class);
        $contexto->contaId = $conta;
        $contexto->origemRegistro = $origem;
        $this->acoes = $this->c->get(Acoes::class);
        $this->blocos = $this->c->get(Blocos::class);
    }

    protected function vetores(): Vetores
    {
        return $this->c->get(Vetores::class);
    }

    protected function pausas(): Pausas
    {
        return $this->c->get(Pausas::class);
    }

    protected function roe(): Roe
    {
        return $this->c->get(Roe::class);
    }

    protected function recorrentes(): Recorrentes
    {
        return $this->c->get(Recorrentes::class);
    }

    protected function parametros(): Parametros
    {
        return $this->c->get(Parametros::class);
    }

    /** AR1 (#1), AR1-PRJ1 (#2) e AR1-PRJ1-T1 (#3, energia baixa). */
    protected function montarEsteira(): void
    {
        $this->c->get(Areas::class)->criar(['nome' => 'Trabalho']);
        $this->c->get(Itens::class)->criar(['tipo' => 'projeto', 'area' => 'AR1', 'nome' => 'Livro']);
        $this->c->get(Tarefas::class)->criar(['item' => 'AR1-PRJ1', 'texto' => 'Revisar o capítulo 1', 'energia' => 'baixa']);
    }

    /** @param array<string, mixed> $mais @return int o id da ação criada */
    protected function acao(string $texto, string $lugar = 'bloco', array $mais = []): int
    {
        return $this->acoes->criar(['texto' => $texto, 'lugar' => $lugar] + $mais)['acao']['id'];
    }

    /** @param array<int, string> $marcas */
    protected function encerrarEFechar(array $marcas = []): array
    {
        $this->blocos->encerrar();
        return $this->blocos->fechar($marcas)['bloco'];
    }

    protected function lugar(int $id): string
    {
        return $this->acoes->ver($id)['lugar'];
    }

    /** @return list<int> */
    protected function naTriagem(): array
    {
        return array_column($this->blocos->aberto()['triagem'], 'id');
    }

    protected function assertErro(string $codigo, callable $chamada): ErroDominio
    {
        try {
            $chamada();
        } catch (ErroDominio $erro) {
            $this->assertSame($codigo, $erro->codigo);
            return $erro;
        }
        $this->fail("Esperava o erro {$codigo}");
    }
}
