<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;

/**
 * Os dois códigos de cada coisa da esteira (Códigos dos itens):
 * - código único: sequência só da conta, compartilhada por áreas, itens, tarefas e rotinas;
 *   nunca muda; incrementado com trava de linha (sem buracos por concorrência);
 * - código fragmentado (AR6-PRJ9-T15): montado na exibição a partir dos números de cada
 *   nível; os números só crescem dentro de cada pai e nunca são reaproveitados.
 * E o serviço único de leitura tolerante, usado por toda entrada de código.
 *
 * As gravações daqui devem acontecer dentro da transação de quem chama.
 */
final class Codigos
{
    public const ENTIDADES = ['area', 'item', 'tarefa', 'rotina'];

    /** Expressões SQL que montam o código fragmentado (a = area, i = item, t = tarefa, r = rotina). */
    public const SQL_AREA = "CONCAT('AR', a.numero)";
    public const SQL_ITEM = "CONCAT('AR', a.numero, '-', IF(i.tipo = 'ac', 'AC', 'PRJ'), i.numero)";
    public const SQL_TAREFA = "CONCAT('AR', a.numero, '-', IF(i.tipo = 'ac', 'AC', 'PRJ'), i.numero, '-T', t.numero)";
    public const SQL_ROTINA = "CONCAT('AR', a.numero, '-AC', i.numero, '-R', r.numero)";

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Relogio $relogio,
    ) {
    }

    /** Reserva o próximo código único da conta (trava a linha da sequência até o fim da transação). */
    public function novoCodigoUnico(): int
    {
        $this->daConta->executar(
            'INSERT INTO sequencia_conta (conta_id, proximo_codigo) VALUES (:conta_id, 1)
             ON DUPLICATE KEY UPDATE proximo_codigo = proximo_codigo'
        );
        $codigo = (int) $this->daConta->consultar(
            'SELECT proximo_codigo FROM sequencia_conta WHERE conta_id = :conta_id FOR UPDATE'
        )[0]['proximo_codigo'];
        $this->daConta->executar('UPDATE sequencia_conta SET proximo_codigo = proximo_codigo + 1 WHERE conta_id = :conta_id');
        return $codigo;
    }

    public function registrarCodigoUnico(int $codigo, string $entidadeTipo, int $entidadeId): void
    {
        $this->daConta->inserir('codigo_unico', [
            'codigo' => $codigo,
            'entidade_tipo' => $entidadeTipo,
            'entidade_id' => $entidadeId,
        ]);
    }

    /**
     * O próximo número dentro de um pai. Só cresce. Na migração da planilha (origem
     * "importacao") o importador pode pedir um número dado, desde que maior que os já usados.
     */
    public function proximoNumero(string $paiTipo, int $paiId, string $filhoTipo, ?int $numeroDado = null): int
    {
        $chave = ['pai_tipo' => $paiTipo, 'pai_id' => $paiId, 'filho_tipo' => $filhoTipo];
        $this->daConta->executar(
            'INSERT INTO contador_numero (conta_id, pai_tipo, pai_id, filho_tipo, ultimo_numero)
             VALUES (:conta_id, :pai_tipo, :pai_id, :filho_tipo, 0)
             ON DUPLICATE KEY UPDATE ultimo_numero = ultimo_numero',
            $chave,
        );
        $ultimo = (int) $this->daConta->consultar(
            'SELECT ultimo_numero FROM contador_numero
              WHERE conta_id = :conta_id AND pai_tipo = :pai_tipo AND pai_id = :pai_id AND filho_tipo = :filho_tipo FOR UPDATE',
            $chave,
        )[0]['ultimo_numero'];
        if ($numeroDado !== null && $numeroDado <= $ultimo) {
            throw new ErroDominio('numero_ja_usado', 409, ['numero' => $numeroDado]);
        }
        $numero = $numeroDado ?? $ultimo + 1;
        $this->daConta->executar(
            'UPDATE contador_numero SET ultimo_numero = :numero
              WHERE conta_id = :conta_id AND pai_tipo = :pai_tipo AND pai_id = :pai_id AND filho_tipo = :filho_tipo',
            $chave + ['numero' => $numero],
        );
        return $numero;
    }

    /** O código fragmentado atual de uma entidade. */
    public function fragmentado(string $tipo, int $id): string
    {
        $sql = match ($tipo) {
            'area' => 'SELECT ' . self::SQL_AREA . ' AS c FROM area a WHERE a.conta_id = :conta_id AND a.id = :id',
            'item' => 'SELECT ' . self::SQL_ITEM . ' AS c FROM item i JOIN area a ON a.id = i.area_id
                        WHERE i.conta_id = :conta_id AND i.id = :id',
            'tarefa' => 'SELECT ' . self::SQL_TAREFA . ' AS c FROM tarefa t JOIN item i ON i.id = t.item_id
                          JOIN area a ON a.id = i.area_id WHERE t.conta_id = :conta_id AND t.id = :id',
            'rotina' => 'SELECT ' . self::SQL_ROTINA . ' AS c FROM rotina r JOIN item i ON i.id = r.item_id
                          JOIN area a ON a.id = i.area_id WHERE r.conta_id = :conta_id AND r.id = :id',
            default => throw new \LogicException("Entidade sem código: {$tipo}"),
        };
        return (string) ($this->daConta->consultar($sql, ['id' => $id])[0]['c'] ?? throw new ErroDominio('nao_encontrado', 404));
    }

    /**
     * Guarda os códigos fragmentados de agora, antes de uma mudança de lugar.
     * @param list<array{0: string, 1: int}> $entidades pares [tipo, id]
     */
    public function guardarHistorico(array $entidades): void
    {
        $agora = Datas::paraBanco($this->relogio->agora());
        foreach ($entidades as [$tipo, $id]) {
            $this->daConta->inserir('codigo_historico', [
                'entidade_tipo' => $tipo,
                'entidade_id' => $id,
                'codigo_fragmentado' => $this->fragmentado($tipo, $id),
                'valido_ate' => $agora,
            ]);
        }
    }

    /**
     * Leitura tolerante: "#1234", "1234", "AR006-PRJ009", "ar6-prj9"...
     * Devolve null quando o texto nem tem forma de código.
     * @return array{unico: int}|array{fragmentado: string, partes: list<array{0: string, 1: int}>}|null
     */
    public static function normalizar(string $entrada): ?array
    {
        $texto = strtoupper((string) preg_replace('/\s+/', '', $entrada));
        if (preg_match('/^#?0*(\d{1,9})$/', $texto, $m)) {
            return (int) $m[1] > 0 ? ['unico' => (int) $m[1]] : null;
        }
        $partes = [];
        foreach (explode('-', $texto) as $segmento) {
            if (!preg_match('/^(AR|AC|PRJ|T|R|P)0*(\d{1,9})$/', $segmento, $m) || (int) $m[2] === 0) {
                return null;
            }
            $partes[] = [$m[1], (int) $m[2]];
        }
        $forma = implode('-', array_column($partes, 0));
        if (!in_array($forma, ['AR', 'AR-AC', 'AR-PRJ', 'AR-AC-T', 'AR-PRJ-T', 'AR-AC-R', 'AR-AC-R-P'], true)) {
            return null;
        }
        $fragmentado = implode('-', array_map(static fn (array $p) => $p[0] . $p[1], $partes));
        return ['fragmentado' => $fragmentado, 'partes' => $partes];
    }

    /**
     * Acha uma entidade da conta pelo código (único ou fragmentado, com ou sem zeros).
     * Procura primeiro nos códigos atuais e depois no histórico; achando pelo histórico,
     * avisa que mudou de lugar. Código de outra conta: codigo_nao_encontrado.
     *
     * @param list<string> $tipos os tipos aceitos nesta operação
     * @return array{tipo: string, id: int, mudou_de_lugar: bool, codigo_procurado: string}
     */
    public function resolver(string $entrada, array $tipos = self::ENTIDADES): array
    {
        $forma = self::normalizar($entrada);
        if ($forma === null) {
            throw new ErroDominio('codigo_nao_encontrado', 404, ['codigo' => mb_substr($entrada, 0, 40)]);
        }
        $achado = isset($forma['unico']) ? $this->porUnico($forma['unico']) : $this->porFragmentado($forma['partes']);
        $mudou = false;
        if ($achado === null && isset($forma['fragmentado'])) {
            $historico = $this->daConta->consultar(
                'SELECT entidade_tipo, entidade_id FROM codigo_historico
                  WHERE conta_id = :conta_id AND codigo_fragmentado = :codigo ORDER BY valido_ate DESC, id DESC LIMIT 1',
                ['codigo' => $forma['fragmentado']],
            )[0] ?? null;
            if ($historico !== null) {
                $achado = [(string) $historico['entidade_tipo'], (int) $historico['entidade_id']];
                $mudou = true;
            }
        }
        if ($achado === null || !in_array($achado[0], $tipos, true)) {
            throw new ErroDominio('codigo_nao_encontrado', 404, ['codigo' => mb_substr($entrada, 0, 40)]);
        }
        return [
            'tipo' => $achado[0],
            'id' => $achado[1],
            'mudou_de_lugar' => $mudou,
            'codigo_procurado' => $forma['fragmentado'] ?? (string) $forma['unico'],
        ];
    }

    /** @return array{0: string, 1: int}|null */
    private function porUnico(int $codigo): ?array
    {
        $linha = $this->daConta->buscarUm('codigo_unico', ['codigo' => $codigo]);
        return $linha === null ? null : [(string) $linha['entidade_tipo'], (int) $linha['entidade_id']];
    }

    /**
     * Comparação sempre do código inteiro: cada nível casa pelo número exato.
     * @param list<array{0: string, 1: int}> $partes
     * @return array{0: string, 1: int}|null
     */
    private function porFragmentado(array $partes): ?array
    {
        $niveis = count($partes);
        $parametros = ['area' => $partes[0][1]];
        if ($niveis === 1) {
            $linha = $this->daConta->consultar('SELECT a.id FROM area a WHERE a.conta_id = :conta_id AND a.numero = :area', $parametros)[0] ?? null;
            return $linha === null ? null : ['area', (int) $linha['id']];
        }
        $tiposItem = $partes[1][0] === 'AC' ? "('ac')" : "('projeto', 'agrupador')";
        $parametros['item'] = $partes[1][1];
        $base = "FROM item i JOIN area a ON a.id = i.area_id
                 WHERE i.conta_id = :conta_id AND a.numero = :area AND i.numero = :item AND i.tipo IN {$tiposItem}";
        if ($niveis === 2) {
            $linha = $this->daConta->consultar("SELECT i.id {$base}", $parametros)[0] ?? null;
            return $linha === null ? null : ['item', (int) $linha['id']];
        }
        $parametros['filho'] = $partes[2][1];
        if ($partes[2][0] === 'T') {
            $linha = $this->daConta->consultar(
                "SELECT t.id FROM tarefa t JOIN item i ON i.id = t.item_id JOIN area a ON a.id = i.area_id
                  WHERE t.conta_id = :conta_id AND a.numero = :area AND i.numero = :item AND i.tipo IN {$tiposItem} AND t.numero = :filho",
                $parametros,
            )[0] ?? null;
            return $linha === null ? null : ['tarefa', (int) $linha['id']];
        }
        if ($niveis === 3) {
            $linha = $this->daConta->consultar(
                "SELECT r.id FROM rotina r JOIN item i ON i.id = r.item_id JOIN area a ON a.id = i.area_id
                  WHERE r.conta_id = :conta_id AND a.numero = :area AND i.numero = :item AND i.tipo = 'ac' AND r.numero = :filho",
                $parametros,
            )[0] ?? null;
            return $linha === null ? null : ['rotina', (int) $linha['id']];
        }
        return null; // passo de rotina: não tem código único nem é entidade própria
    }
}
