<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Erros\ErroDominio;

/**
 * buscar: por código (inteiro: AR6-PRJ1 nunca acha AR6-PRJ10) e por nome.
 * Os módulos seguintes acrescentam fontes de texto (FonteDeBusca), como as anotações.
 */
final class Busca
{
    /** @param iterable<FonteDeBusca> $fontes */
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Codigos $codigos,
        private readonly iterable $fontes = [],
    ) {
    }

    /** @return array{resultados: list<array<string, mixed>>, por_codigo: array<string, mixed>|null} */
    public function buscar(mixed $texto, int $limite = 20): array
    {
        if (!is_string($texto) || trim($texto) === '') {
            throw new ErroDominio('texto_obrigatorio', 422, [], ['campo' => 'q']);
        }
        $texto = mb_substr(trim($texto), 0, 200);
        $limite = max(1, min(100, $limite));

        $porCodigo = null;
        if (Codigos::normalizar($texto) !== null) {
            try {
                $achado = $this->codigos->resolver($texto);
                $porCodigo = ($this->resumo($achado['tipo'], $achado['id']) ?? []) + ['mudou_de_lugar' => $achado['mudou_de_lugar']];
            } catch (ErroDominio) {
                $porCodigo = null;
            }
        }

        $parametros = ['busca' => '%' . addcslashes($texto, '%_\\') . '%'];
        $linhas = $this->daConta->consultar(
            "SELECT * FROM (
                SELECT 'area' AS tipo, a.id, a.codigo_unico, " . Codigos::SQL_AREA . " AS codigo_fragmentado, a.nome,
                       IF(a.arquivada = 1, 'arquivada', 'ativa') AS status
                  FROM area a WHERE a.conta_id = :conta_id AND a.nome LIKE :busca
                UNION ALL
                SELECT 'item', i.id, i.codigo_unico, " . Codigos::SQL_ITEM . ", i.nome, i.status
                  FROM item i JOIN area a ON a.id = i.area_id WHERE i.conta_id = :conta_id AND i.nome LIKE :busca
                UNION ALL
                SELECT 'tarefa', t.id, t.codigo_unico, " . Codigos::SQL_TAREFA . ", t.texto, t.status
                  FROM tarefa t JOIN item i ON i.id = t.item_id JOIN area a ON a.id = i.area_id
                 WHERE t.conta_id = :conta_id AND t.texto LIKE :busca
                UNION ALL
                SELECT 'rotina', r.id, r.codigo_unico, " . Codigos::SQL_ROTINA . ", r.nome, r.status
                  FROM rotina r JOIN item i ON i.id = r.item_id JOIN area a ON a.id = i.area_id
                 WHERE r.conta_id = :conta_id AND r.nome LIKE :busca
             ) achados ORDER BY FIELD(tipo, 'area', 'item', 'rotina', 'tarefa'), nome LIMIT " . $limite,
            $parametros,
        );
        $resultados = array_map(static fn (array $l) => self::formatar($l), $linhas);

        foreach ($this->fontes as $fonte) {
            foreach ($fonte->buscar($this->daConta->contaId(), $texto, $limite) as $achado) {
                $resumo = $this->resumo($achado['tipo'], $achado['id']);
                if ($resumo !== null) {
                    $resultados[] = $resumo + ['trecho' => $achado['trecho']];
                }
            }
        }
        return ['resultados' => array_slice($resultados, 0, $limite), 'por_codigo' => $porCodigo];
    }

    /** Resumo de uma entidade da esteira: tipo, os dois códigos, nome e status. @return array<string, mixed>|null */
    public function resumo(string $tipo, int $id): ?array
    {
        $sql = match ($tipo) {
            'area' => "SELECT 'area' AS tipo, a.id, a.codigo_unico, " . Codigos::SQL_AREA . " AS codigo_fragmentado, a.nome,
                              IF(a.arquivada = 1, 'arquivada', 'ativa') AS status
                         FROM area a WHERE a.conta_id = :conta_id AND a.id = :id",
            'item' => "SELECT 'item' AS tipo, i.id, i.codigo_unico, " . Codigos::SQL_ITEM . " AS codigo_fragmentado, i.nome, i.status
                         FROM item i JOIN area a ON a.id = i.area_id WHERE i.conta_id = :conta_id AND i.id = :id",
            'tarefa' => "SELECT 'tarefa' AS tipo, t.id, t.codigo_unico, " . Codigos::SQL_TAREFA . " AS codigo_fragmentado, t.texto AS nome, t.status
                           FROM tarefa t JOIN item i ON i.id = t.item_id JOIN area a ON a.id = i.area_id
                          WHERE t.conta_id = :conta_id AND t.id = :id",
            'rotina' => "SELECT 'rotina' AS tipo, r.id, r.codigo_unico, " . Codigos::SQL_ROTINA . " AS codigo_fragmentado, r.nome, r.status
                           FROM rotina r JOIN item i ON i.id = r.item_id JOIN area a ON a.id = i.area_id
                          WHERE r.conta_id = :conta_id AND r.id = :id",
            default => null,
        };
        if ($sql === null) {
            return null;
        }
        $linha = $this->daConta->consultar($sql, ['id' => $id])[0] ?? null;
        return $linha === null ? null : self::formatar($linha);
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private static function formatar(array $linha): array
    {
        return [
            'tipo' => (string) $linha['tipo'],
            'codigo' => (int) $linha['codigo_unico'],
            'codigo_fragmentado' => (string) $linha['codigo_fragmentado'],
            'nome' => (string) $linha['nome'],
            'status' => (string) $linha['status'],
        ];
    }
}
