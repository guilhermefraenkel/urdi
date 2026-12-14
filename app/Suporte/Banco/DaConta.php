<?php

declare(strict_types=1);

namespace App\Suporte\Banco;

use App\Suporte\Contexto;
use App\Suporte\Erros\ErroDominio;
use LogicException;
use PDO;

/**
 * A camada comum da separação entre contas (regra 52): toda leitura e gravação de dados
 * do usuário passa por aqui e é sempre filtrada pelo conta_id da requisição.
 * - Os métodos simples (buscar, inserir, atualizar, contar) acrescentam o conta_id sozinhos.
 * - Consultas escritas à mão (consultar, executar) precisam usar :conta_id; sem ele, a
 *   consulta é recusada antes de chegar ao banco.
 * Registro de outra conta simplesmente "não existe": quem pede recebe nao_encontrado.
 */
final class DaConta
{
    private ?int $contaFixa = null;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Contexto $contexto,
    ) {
    }

    /** Escopo para uma conta dada (linha de comando, tarefas agendadas, serviços internos). */
    public function daConta(int $contaId): self
    {
        $copia = clone $this;
        $copia->contaFixa = $contaId;
        return $copia;
    }

    public function contaId(): int
    {
        $id = $this->contaFixa ?? $this->contexto->contaId;
        if ($id === null) {
            throw new ErroDominio('nao_autenticado', 401);
        }
        return $id;
    }

    /**
     * @param array<string, scalar|null> $filtros
     * @return list<array<string, mixed>>
     */
    public function buscar(string $tabela, array $filtros = [], string $ordem = 'id'): array
    {
        [$onde, $parametros] = $this->onde($filtros);
        $sql = sprintf('SELECT * FROM %s WHERE %s ORDER BY %s', $this->nome($tabela), $onde, $this->ordem($ordem));
        $consulta = $this->pdo->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<string, scalar|null> $filtros @return array<string, mixed>|null */
    public function buscarUm(string $tabela, array $filtros): ?array
    {
        [$onde, $parametros] = $this->onde($filtros);
        $consulta = $this->pdo->prepare(sprintf('SELECT * FROM %s WHERE %s LIMIT 1', $this->nome($tabela), $onde));
        $consulta->execute($parametros);
        $linha = $consulta->fetch(PDO::FETCH_ASSOC);
        return $linha === false ? null : $linha;
    }

    /** Como buscarUm, mas a ausência vira nao_encontrado (sem dizer se existe em outra conta). @param array<string, scalar|null> $filtros @return array<string, mixed> */
    public function obter(string $tabela, array $filtros): array
    {
        return $this->buscarUm($tabela, $filtros) ?? throw new ErroDominio('nao_encontrado', 404);
    }

    /** @param array<string, scalar|null> $filtros */
    public function contar(string $tabela, array $filtros = []): int
    {
        [$onde, $parametros] = $this->onde($filtros);
        $consulta = $this->pdo->prepare(sprintf('SELECT COUNT(*) FROM %s WHERE %s', $this->nome($tabela), $onde));
        $consulta->execute($parametros);
        return (int) $consulta->fetchColumn();
    }

    /** @param array<string, scalar|null> $dados */
    public function inserir(string $tabela, array $dados): int
    {
        $dados['conta_id'] = $this->contaId();
        $colunas = array_map($this->nome(...), array_keys($dados));
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->nome($tabela),
            implode(', ', $colunas),
            implode(', ', array_map(static fn (string $c) => ':v_' . $c, array_keys($dados))),
        );
        $parametros = [];
        foreach ($dados as $coluna => $valor) {
            $parametros['v_' . $coluna] = $valor;
        }
        $this->pdo->prepare($sql)->execute($parametros);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, scalar|null> $filtros
     * @param array<string, scalar|null> $dados
     * @return int linhas alteradas
     */
    public function atualizar(string $tabela, array $filtros, array $dados): int
    {
        if ($dados === [] || array_key_exists('conta_id', $dados)) {
            throw new LogicException('Nada para atualizar, ou tentativa de trocar o conta_id.');
        }
        [$onde, $parametros] = $this->onde($filtros);
        $sets = [];
        foreach ($dados as $coluna => $valor) {
            $sets[] = $this->nome($coluna) . ' = :s_' . $coluna;
            $parametros['s_' . $coluna] = $valor;
        }
        $consulta = $this->pdo->prepare(sprintf('UPDATE %s SET %s WHERE %s', $this->nome($tabela), implode(', ', $sets), $onde));
        $consulta->execute($parametros);
        return $consulta->rowCount();
    }

    /**
     * Consulta escrita à mão: precisa usar :conta_id (preenchido aqui).
     * @param array<string, scalar|null> $parametros
     * @return list<array<string, mixed>>
     */
    public function consultar(string $sql, array $parametros = []): array
    {
        [$sql, $parametros] = self::numerarRepetidos($this->exigirConta($sql), ['conta_id' => $this->contaId()] + $parametros);
        $consulta = $this->pdo->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<string, scalar|null> $parametros */
    public function executar(string $sql, array $parametros = []): int
    {
        [$sql, $parametros] = self::numerarRepetidos($this->exigirConta($sql), ['conta_id' => $this->contaId()] + $parametros);
        $consulta = $this->pdo->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->rowCount();
    }

    /**
     * Com o preparo nativo (sem emulação), um nome não pode se repetir na consulta.
     * Aqui cada repetição ganha um nome próprio (:conta_id, :conta_id__2...) com o mesmo valor.
     * @param array<string, scalar|null> $parametros
     * @return array{0: string, 1: array<string, scalar|null>}
     */
    private static function numerarRepetidos(string $sql, array $parametros): array
    {
        $vistos = [];
        $sql = (string) preg_replace_callback('/(?<![:\w]):([a-z_][a-z0-9_]*)\b/i', static function (array $m) use (&$vistos, &$parametros): string {
            $nome = $m[1];
            $vistos[$nome] = ($vistos[$nome] ?? 0) + 1;
            if ($vistos[$nome] === 1 || !array_key_exists($nome, $parametros)) {
                return $m[0];
            }
            $novo = $nome . '__' . $vistos[$nome];
            $parametros[$novo] = $parametros[$nome];
            return ':' . $novo;
        }, $sql);
        // Só os nomes que a consulta usa (o PDO recusa parâmetro sobrando).
        $usados = array_filter($parametros, static fn ($v, $k) => isset($vistos[$k]) || preg_match('/__\d+$/', (string) $k), ARRAY_FILTER_USE_BOTH);
        return [$sql, $usados];
    }

    private function exigirConta(string $sql): string
    {
        if (!preg_match('/:conta_id\b/', $sql)) {
            throw new LogicException('Consulta de dados do usuário sem filtro por :conta_id.');
        }
        return $sql;
    }

    /** @param array<string, scalar|null> $filtros @return array{0: string, 1: array<string, scalar|null>} */
    private function onde(array $filtros): array
    {
        unset($filtros['conta_id']);
        $partes = ['conta_id = :f_conta_id'];
        $parametros = ['f_conta_id' => $this->contaId()];
        foreach ($filtros as $coluna => $valor) {
            if ($valor === null) {
                $partes[] = $this->nome($coluna) . ' IS NULL';
                continue;
            }
            $partes[] = $this->nome($coluna) . ' = :f_' . $coluna;
            $parametros['f_' . $coluna] = $valor;
        }
        return [implode(' AND ', $partes), $parametros];
    }

    private function nome(string $nome): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $nome)) {
            throw new LogicException("Nome de tabela ou coluna inválido: {$nome}");
        }
        return '`' . $nome . '`';
    }

    private function ordem(string $ordem): string
    {
        $partes = [];
        foreach (explode(',', $ordem) as $parte) {
            if (!preg_match('/^\s*([a-z_][a-z0-9_]*)(?:\s+(ASC|DESC))?\s*$/i', $parte, $m)) {
                throw new LogicException("Ordem inválida: {$ordem}");
            }
            $partes[] = '`' . $m[1] . '`' . (isset($m[2]) ? ' ' . strtoupper($m[2]) : '');
        }
        return implode(', ', $partes);
    }
}
