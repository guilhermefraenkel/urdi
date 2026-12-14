<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Idioma\Tradutor;
use DateTimeImmutable;

/**
 * A nota (Prioridade, regras 22 a 28; "Fórmula de prioridade configurável -v4.md").
 *
 *   AC e PRJ: peso da área × fator × prioridade^E × C × idade × parada
 *   Rotina:   peso da área × peso da AC × prioridade^E × C_rotina × espera
 *
 * - Só itens ativos (nunca agrupadores) e só rotinas ativas têm nota; os demais ficam com null.
 * - Os dias são contados no fuso da pessoa, em dias inteiros, como na planilha.
 * - Recalculada no evento que a afeta e uma vez por dia (comando agendado ou primeiro acesso).
 * Os cálculos são funções puras (calcularItem, calcularRotina), usadas também na prévia.
 */
final class Notas
{
    private const SQL_ITENS = "SELECT i.id, i.codigo_unico, i.tipo, i.status, i.nome, i.prioridade, i.complexidade, i.peso_ac,
            i.data_referencia, i.ultima_movimentacao, i.nota, a.peso AS peso_area, av.peso_ac AS peso_vinculada,
            " . Codigos::SQL_ITEM . " AS codigo_fragmentado
        FROM item i JOIN area a ON a.id = i.area_id LEFT JOIN item av ON av.id = i.ac_vinculada_id";

    private const SQL_ROTINAS = "SELECT r.id, r.status, r.status_agendamento, r.frequencia_tipo, r.prioridade, r.complexidade,
            r.entra_na_fila_em, a.peso AS peso_area, i.peso_ac
        FROM rotina r JOIN item i ON i.id = r.item_id JOIN area a ON a.id = i.area_id";

    public function __construct(
        private readonly DaConta $daConta,
        private readonly RelogioDaConta $tempo,
        private readonly Tradutor $tradutor,
    ) {
    }

    /** A configuração da conta (a do perfil Equilíbrio, se ainda não houver). @return array<string, mixed> */
    public function config(): array
    {
        $linha = $this->daConta->buscarUm('config_prioridade', []);
        if ($linha === null) {
            return ['perfil' => 'equilibrio'] + ConfigPrioridade::PERFIS['equilibrio'];
        }
        return [
            'perfil' => (string) $linha['perfil'],
            'sentido_complexidade_itens' => (string) $linha['sentido_complexidade_itens'],
            'sentido_complexidade_rotinas' => (string) $linha['sentido_complexidade_rotinas'],
            'expoente_prioridade' => (int) $linha['expoente_prioridade'],
            'divisor_idade' => $linha['divisor_idade'] === null ? null : (int) $linha['divisor_idade'],
            'divisor_parada' => $linha['divisor_parada'] === null ? null : (int) $linha['divisor_parada'],
            'fator_vinculo_ligado' => (bool) $linha['fator_vinculo_ligado'],
        ];
    }

    /**
     * Nota de uma AC ou de um projeto.
     * @param array{tipo: string, peso_area: int, peso_ac: ?int, peso_vinculada: ?int, prioridade: ?int,
     *              complexidade: ?int, referencia: ?string, movimento: ?string} $d datas locais (Y-m-d)
     * @param array<string, mixed> $config
     * @return array{nota: float, fatores: list<array<string, mixed>>}
     */
    public static function calcularItem(array $d, array $config, string $hoje): array
    {
        $prioridade = $d['prioridade'] ?? 1;
        $complexidade = $d['complexidade'] ?? 1;
        $fatores = [['fator' => 'peso_area', 'valor' => $d['peso_area'], 'efeito' => (float) $d['peso_area']]];
        if ($d['tipo'] === 'ac') {
            $peso = $d['peso_ac'] ?? 1;
            $fatores[] = ['fator' => 'peso_ac', 'valor' => $peso, 'efeito' => (float) $peso];
        } else {
            $ligado = (bool) $config['fator_vinculo_ligado'];
            $peso = $ligado && $d['peso_vinculada'] !== null ? $d['peso_vinculada'] : 1;
            $fatores[] = ['fator' => 'vinculo', 'valor' => $d['peso_vinculada'], 'ligado' => $ligado, 'efeito' => (float) $peso];
        }
        $fatores[] = self::fatorPrioridade($prioridade, (int) $config['expoente_prioridade']);
        $fatores[] = self::fatorComplexidade($complexidade, (string) $config['sentido_complexidade_itens']);

        $referencia = $d['referencia'] ?? $hoje;
        $fatores[] = self::fatorDias('idade', self::dias($referencia, $hoje), $config['divisor_idade']);
        $fatores[] = self::fatorDias('parada', self::dias($d['movimento'] ?? $referencia, $hoje), $config['divisor_parada']);
        return ['nota' => self::produto($fatores), 'fatores' => $fatores];
    }

    /**
     * Nota de uma rotina. A espera só vale nas escorregadias que estão na fila.
     * @param array{peso_area: int, peso_ac: ?int, prioridade: int, complexidade: int, escorregadia: bool,
     *              na_fila: bool, fila_desde: ?string} $d
     * @param array<string, mixed> $config
     * @return array{nota: float, fatores: list<array<string, mixed>>}
     */
    public static function calcularRotina(array $d, array $config, string $hoje): array
    {
        $pesoAc = $d['peso_ac'] ?? 1;
        $fatores = [
            ['fator' => 'peso_area', 'valor' => $d['peso_area'], 'efeito' => (float) $d['peso_area']],
            ['fator' => 'peso_ac', 'valor' => $pesoAc, 'efeito' => (float) $pesoAc],
            self::fatorPrioridade($d['prioridade'], (int) $config['expoente_prioridade']),
            self::fatorComplexidade($d['complexidade'], (string) $config['sentido_complexidade_rotinas']),
        ];
        if ($d['escorregadia'] && $d['na_fila'] && $d['fila_desde'] !== null) {
            $fatores[] = self::fatorDias('espera', self::dias($d['fila_desde'], $hoje), $config['divisor_parada']);
        } else {
            $fatores[] = ['fator' => 'espera', 'dias' => null, 'divisor' => null, 'efeito' => 1.0];
        }
        return ['nota' => self::produto($fatores), 'fatores' => $fatores];
    }

    /** @return array<string, mixed> */
    private static function fatorPrioridade(int $prioridade, int $expoente): array
    {
        return ['fator' => 'prioridade', 'valor' => $prioridade, 'expoente' => $expoente, 'efeito' => (float) ($prioridade ** $expoente)];
    }

    /** @return array<string, mixed> */
    private static function fatorComplexidade(int $complexidade, string $sentido): array
    {
        $efeito = match ($sentido) {
            'mais_complexo' => $complexidade,
            'mais_simples' => 6 - $complexidade,
            default => 1,
        };
        return ['fator' => 'complexidade', 'valor' => $complexidade, 'sentido' => $sentido, 'efeito' => (float) $efeito];
    }

    /** @return array<string, mixed> */
    private static function fatorDias(string $fator, int $dias, mixed $divisor): array
    {
        $efeito = $divisor === null ? 1.0 : 1 + $dias / (int) $divisor;
        return ['fator' => $fator, 'dias' => $dias, 'divisor' => $divisor, 'efeito' => (float) $efeito];
    }

    /** @param list<array<string, mixed>> $fatores */
    private static function produto(array $fatores): float
    {
        $nota = 1.0;
        foreach ($fatores as $fator) {
            $nota *= $fator['efeito'];
        }
        return round($nota, 4);
    }

    /** Dias inteiros entre duas datas locais (nunca negativo). */
    public static function dias(string $de, string $ate): int
    {
        $diferenca = (new DateTimeImmutable($de))->diff(new DateTimeImmutable($ate));
        return $diferenca->invert === 1 ? 0 : (int) $diferenca->days;
    }

    // ---------------------------------------------------------------- recálculo

    /** Recalcula um item e o que depende dele: projetos vinculados (se for AC) e as suas rotinas. */
    public function recalcularItem(int $itemId): void
    {
        $this->gravarItens(' WHERE i.conta_id = :conta_id AND (i.id = :item OR i.ac_vinculada_id = :item)', ['item' => $itemId]);
        $this->gravarRotinas(' WHERE r.conta_id = :conta_id AND r.item_id = :item', ['item' => $itemId]);
    }

    /** O peso da área mudou: os itens dela e as rotinas das suas ACs. */
    public function recalcularArea(int $areaId): void
    {
        $this->gravarItens(' WHERE i.conta_id = :conta_id AND i.area_id = :area', ['area' => $areaId]);
        $this->gravarRotinas(' WHERE r.conta_id = :conta_id AND i.area_id = :area', ['area' => $areaId]);
    }

    public function recalcularRotina(int $rotinaId): void
    {
        $this->gravarRotinas(' WHERE r.conta_id = :conta_id AND r.id = :rotina', ['rotina' => $rotinaId]);
    }

    /** Recalcula a conta inteira e marca o dia (o recálculo diário não roda de novo hoje). */
    public function recalcularConta(): void
    {
        $this->gravarItens(' WHERE i.conta_id = :conta_id', []);
        $this->gravarRotinas(' WHERE r.conta_id = :conta_id', []);
        $this->daConta->executar('UPDATE conta SET notas_recalculadas_dia = :dia WHERE id = :conta_id', ['dia' => $this->tempo->hoje()]);
    }

    /**
     * Garantia da regra 28: se o recálculo do dia ainda não rodou para a conta, roda agora,
     * antes de montar a fila. Devolve true quando recalculou.
     */
    public function garantirDoDia(): bool
    {
        $dia = $this->daConta->consultar('SELECT notas_recalculadas_dia AS d FROM conta WHERE id = :conta_id')[0]['d'] ?? null;
        if ($dia === $this->tempo->hoje()) {
            return false;
        }
        $this->recalcularConta();
        return true;
    }

    /** @param array<string, scalar|null> $parametros */
    private function gravarItens(string $onde, array $parametros): void
    {
        $config = $this->config();
        $hoje = $this->tempo->hoje();
        $agora = Datas::paraBanco($this->tempo->agora());
        foreach ($this->daConta->consultar(self::SQL_ITENS . $onde, $parametros) as $linha) {
            $nota = $this->notaDoItem($linha, $config, $hoje);
            $atual = $linha['nota'] === null ? null : round((float) $linha['nota'], 4);
            if ($nota === $atual && $nota === null) {
                continue;
            }
            $this->daConta->atualizar('item', ['id' => $linha['id']], ['nota' => $nota, 'nota_calculada_em' => $nota === null ? null : $agora]);
        }
    }

    /** @param array<string, scalar|null> $parametros */
    private function gravarRotinas(string $onde, array $parametros): void
    {
        $config = $this->config();
        $hoje = $this->tempo->hoje();
        foreach ($this->daConta->consultar(self::SQL_ROTINAS . $onde, $parametros) as $linha) {
            $this->daConta->atualizar('rotina', ['id' => $linha['id']], ['nota' => $this->notaDaRotina($linha, $config, $hoje)]);
        }
    }

    /** @param array<string, mixed> $linha @param array<string, mixed> $config */
    public function notaDoItem(array $linha, array $config, string $hoje): ?float
    {
        if ($linha['status'] !== 'ativo' || $linha['tipo'] === 'agrupador') {
            return null;
        }
        return self::calcularItem($this->dadosDoItem($linha), $config, $hoje)['nota'];
    }

    /** @param array<string, mixed> $linha @param array<string, mixed> $config */
    public function notaDaRotina(array $linha, array $config, string $hoje): ?float
    {
        if ($linha['status'] !== 'ativa') {
            return null;
        }
        return self::calcularRotina($this->dadosDaRotina($linha), $config, $hoje)['nota'];
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function dadosDoItem(array $linha): array
    {
        $movimento = Datas::doBanco($linha['ultima_movimentacao'] === null ? null : (string) $linha['ultima_movimentacao']);
        return [
            'tipo' => (string) $linha['tipo'],
            'peso_area' => (int) $linha['peso_area'],
            'peso_ac' => $linha['peso_ac'] === null ? null : (int) $linha['peso_ac'],
            'peso_vinculada' => $linha['peso_vinculada'] === null ? null : (int) $linha['peso_vinculada'],
            'prioridade' => $linha['prioridade'] === null ? null : (int) $linha['prioridade'],
            'complexidade' => $linha['complexidade'] === null ? null : (int) $linha['complexidade'],
            'referencia' => $linha['data_referencia'] === null ? null : (string) $linha['data_referencia'],
            'movimento' => $movimento === null ? null : $this->tempo->dataLocal($movimento),
        ];
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function dadosDaRotina(array $linha): array
    {
        $entra = Datas::doBanco($linha['entra_na_fila_em'] === null ? null : (string) $linha['entra_na_fila_em']);
        $naFila = $linha['status'] === 'ativa' && $linha['status_agendamento'] === 'nao_feito'
            && $entra !== null && $entra <= $this->tempo->agora();
        return [
            'peso_area' => (int) $linha['peso_area'],
            'peso_ac' => $linha['peso_ac'] === null ? null : (int) $linha['peso_ac'],
            'prioridade' => (int) $linha['prioridade'],
            'complexidade' => (int) $linha['complexidade'],
            'escorregadia' => Frequencias::escorregadia((string) $linha['frequencia_tipo']),
            'na_fila' => $naFila,
            'fila_desde' => $entra === null ? null : $this->tempo->dataLocal($entra),
        ];
    }

    // ---------------------------------------------------------------- prévia e "por que está aqui?"

    /**
     * Os 5 primeiros de cada fila (ACs e PRJs) com uma configuração, sem gravar nada.
     * @param array<string, mixed> $config
     * @return array{acs: list<array<string, mixed>>, prjs: list<array<string, mixed>>}
     */
    public function primeiros(array $config, int $quantos = 5): array
    {
        $hoje = $this->tempo->hoje();
        $filas = ['acs' => [], 'prjs' => []];
        foreach ($this->daConta->consultar(self::SQL_ITENS . " WHERE i.conta_id = :conta_id AND i.status = 'ativo' AND i.tipo IN ('ac', 'projeto')") as $linha) {
            $filas[$linha['tipo'] === 'ac' ? 'acs' : 'prjs'][] = [
                'codigo' => (int) $linha['codigo_unico'],
                'codigo_fragmentado' => (string) $linha['codigo_fragmentado'],
                'nome' => (string) $linha['nome'],
                'nota' => $this->notaDoItem($linha, $config, $hoje),
                'id' => (int) $linha['id'],
            ];
        }
        foreach ($filas as $chave => $lista) {
            usort($lista, static fn (array $a, array $b) => [$b['nota'], $a['id']] <=> [$a['nota'], $b['id']]);
            $filas[$chave] = array_map(static function (array $l, int $n): array {
                unset($l['id']);
                return ['posicao' => $n + 1] + $l;
            }, array_slice($lista, 0, $quantos), array_keys(array_slice($lista, 0, $quantos)));
        }
        return $filas;
    }

    /**
     * "Por que está aqui?" (regra 27): cada fator, o valor e o efeito, e uma frase simples.
     * @return array{nota: float|null, fatores: list<array<string, mixed>>, frase: string}|null null quando não tem nota
     */
    public function explicarItem(int $itemId): ?array
    {
        $linha = $this->daConta->consultar(self::SQL_ITENS . ' WHERE i.conta_id = :conta_id AND i.id = :item', ['item' => $itemId])[0] ?? null;
        if ($linha === null || $linha['status'] !== 'ativo' || $linha['tipo'] === 'agrupador') {
            return null;
        }
        $calculo = self::calcularItem($this->dadosDoItem($linha), $this->config(), $this->tempo->hoje());
        return $calculo + ['frase' => $this->frase($calculo['fatores'])];
    }

    /** @return array{nota: float|null, fatores: list<array<string, mixed>>, frase: string}|null */
    public function explicarRotina(int $rotinaId): ?array
    {
        $linha = $this->daConta->consultar(self::SQL_ROTINAS . ' WHERE r.conta_id = :conta_id AND r.id = :rotina', ['rotina' => $rotinaId])[0] ?? null;
        if ($linha === null || $linha['status'] !== 'ativa') {
            return null;
        }
        $calculo = self::calcularRotina($this->dadosDaRotina($linha), $this->config(), $this->tempo->hoje());
        return $calculo + ['frase' => $this->frase($calculo['fatores'])];
    }

    /** @param list<array<string, mixed>> $fatores */
    private function frase(array $fatores): string
    {
        $partes = [];
        foreach ($fatores as $f) {
            $parte = match ($f['fator']) {
                'peso_area' => $this->tradutor->t('esteira.porque.area', ['peso' => $this->tradutor->t('esteira.peso.' . $f['valor'])]),
                'peso_ac' => $this->tradutor->t('esteira.porque.peso_ac', ['peso' => $this->tradutor->t('esteira.peso.' . $f['valor'])]),
                'vinculo' => $f['ligado'] && $f['valor'] !== null
                    ? $this->tradutor->t('esteira.porque.vinculo', ['peso' => $this->tradutor->t('esteira.peso.' . $f['valor'])])
                    : null,
                'prioridade' => $this->tradutor->t('esteira.porque.prioridade', ['nivel' => $this->tradutor->t('esteira.nivel.' . $f['valor'])]),
                'complexidade' => $f['sentido'] === 'ignorar' ? null
                    : $this->tradutor->t('esteira.porque.complexidade', ['nivel' => $this->tradutor->t('esteira.nivel.' . $f['valor'])]),
                'idade', 'parada', 'espera' => $f['divisor'] !== null && $f['dias'] > 0
                    ? $this->tradutor->t('esteira.porque.' . $f['fator'], ['dias' => $f['dias']])
                    : null,
                default => null,
            };
            if ($parte !== null) {
                $partes[] = $parte;
            }
        }
        return implode($this->tradutor->t('esteira.porque.separador'), $partes);
    }
}
