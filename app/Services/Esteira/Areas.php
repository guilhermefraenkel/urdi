<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;
use App\Suporte\Idioma\Tradutor;

/** Áreas (Mundos), regras 1 e 2: nome, peso 1–3 (padrão 1), ordem, arquivada. */
final class Areas
{
    /** As áreas sugeridas para o primeiro acesso: só textos de tradução (esteira.areas_sugeridas.*). */
    public const SUGERIDAS = ['trabalho', 'estudo', 'casa_financas', 'saude_bem_estar', 'relacoes', 'criatividade_lazer'];

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Codigos $codigos,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly Eventos $eventos,
        private readonly RelogioDaConta $tempo,
        private readonly Tradutor $tradutor,
        private readonly Notas $notas,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function listar(bool $comArquivadas = false): array
    {
        $linhas = $this->daConta->consultar(
            'SELECT * FROM area WHERE conta_id = :conta_id' . ($comArquivadas ? '' : ' AND arquivada = 0') . ' ORDER BY ordem, numero'
        );
        return array_map($this->apresentar(...), $linhas);
    }

    /** @return array<string, mixed> a linha da área */
    public function porCodigo(string $codigo): array
    {
        $achado = $this->codigos->resolver($codigo, ['area']);
        return $this->daConta->obter('area', ['id' => $achado['id']]);
    }

    /** @return list<array{chave: string, nome: string}> */
    public function sugeridas(): array
    {
        return array_map(fn (string $chave) => [
            'chave' => $chave,
            'nome' => $this->tradutor->t("esteira.areas_sugeridas.{$chave}"),
        ], self::SUGERIDAS);
    }

    /**
     * @param array<string, mixed> $dados nome, peso, ordem (e numero, só na importação)
     * @return array{area: array<string, mixed>, auditoria_id: int, avisos: list<array<string, mixed>>}
     */
    public function criar(array $dados): array
    {
        Validar::soCampos($dados, ['nome', 'peso', 'ordem', 'numero']);
        $nome = Validar::texto($dados['nome'] ?? null, 'nome', 150);
        $avisos = [];
        if (!isset($dados['peso'])) {
            $avisos[] = ['codigo' => 'padrao_aplicado', 'campos' => ['peso']];
        }
        $peso = isset($dados['peso']) ? Validar::faixa($dados['peso'], 'peso', 1, 3) : 1;
        $numeroDado = $this->numeroDaImportacao($dados);

        [$id, $auditoriaId] = $this->transacao->executar(function () use ($nome, $peso, $dados, $numeroDado): array {
            $ordem = isset($dados['ordem'])
                ? Validar::faixa($dados['ordem'], 'ordem', 0, 1000000)
                : (int) ($this->daConta->consultar('SELECT COALESCE(MAX(ordem), 0) + 1 AS o FROM area WHERE conta_id = :conta_id')[0]['o']);
            $codigo = $this->codigos->novoCodigoUnico();
            $numero = $this->codigos->proximoNumero('conta', $this->daConta->contaId(), 'area', $numeroDado);
            $id = $this->daConta->inserir('area', [
                'codigo_unico' => $codigo,
                'numero' => $numero,
                'nome' => $nome,
                'peso' => $peso,
                'ordem' => $ordem,
                'arquivada' => 0,
            ] + $this->autoria->nova());
            $this->codigos->registrarCodigoUnico($codigo, 'area', $id);
            $area = $this->apresentar($this->daConta->obter('area', ['id' => $id]));
            return [$id, $this->auditoria->registrar('area', $id, 'criar', null, $area)];
        });
        $area = $this->apresentar($this->daConta->obter('area', ['id' => $id]));
        $this->eventos->emitir('area.criada', $this->evento($area));
        return ['area' => $area, 'auditoria_id' => $auditoriaId, 'avisos' => $avisos];
    }

    /**
     * @param array<string, mixed> $dados nome, peso, ordem, arquivada
     * @return array{area: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function editar(string $codigo, array $dados): array
    {
        Validar::soCampos($dados, ['nome', 'peso', 'ordem', 'arquivada']);
        $linha = $this->porCodigo($codigo);
        $mudancas = [];
        if (array_key_exists('nome', $dados)) {
            $mudancas['nome'] = Validar::texto($dados['nome'], 'nome', 150);
        }
        if (array_key_exists('peso', $dados)) {
            $mudancas['peso'] = Validar::faixa($dados['peso'], 'peso', 1, 3);
        }
        if (array_key_exists('ordem', $dados)) {
            $mudancas['ordem'] = Validar::faixa($dados['ordem'], 'ordem', 0, 1000000);
        }
        if (array_key_exists('arquivada', $dados)) {
            $mudancas['arquivada'] = Validar::booleano($dados['arquivada'], 'arquivada') ? 1 : 0;
        }
        $mudancas = array_filter($mudancas, static fn ($v, $k) => (string) $v !== (string) $linha[$k], ARRAY_FILTER_USE_BOTH);
        if ($mudancas === []) {
            return ['area' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $antes = $this->apresentar($linha);
        $auditoriaId = $this->transacao->executar(function () use ($linha, $mudancas, $antes): int {
            $this->daConta->atualizar('area', ['id' => $linha['id']], $mudancas + $this->autoria->alteracao());
            if (isset($mudancas['peso'])) {
                $this->notas->recalcularArea((int) $linha['id']);
            }
            $depois = $this->apresentar($this->daConta->obter('area', ['id' => $linha['id']]));
            return $this->auditoria->registrar('area', (int) $linha['id'], 'editar', $antes, $depois);
        });
        $area = $this->apresentar($this->daConta->obter('area', ['id' => $linha['id']]));
        if (isset($mudancas['nome'])) {
            $this->eventos->emitir('area.renomeada', $this->evento($area));
        }
        if (isset($mudancas['arquivada'])) {
            $this->eventos->emitir($mudancas['arquivada'] ? 'area.arquivada' : 'area.desarquivada', $this->evento($area));
        }
        if (isset($mudancas['peso'])) {
            $this->eventos->emitir('area.peso_mudou', $this->evento($area));
        }
        return ['area' => $area, 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    public function apresentar(array $linha): array
    {
        return [
            'codigo' => (int) $linha['codigo_unico'],
            'codigo_fragmentado' => 'AR' . $linha['numero'],
            'nome' => (string) $linha['nome'],
            'peso' => (int) $linha['peso'],
            'ordem' => (int) $linha['ordem'],
            'arquivada' => (bool) $linha['arquivada'],
            'criado_em' => $this->tempo->iso($linha['criado_em']),
            'atualizado_em' => $this->tempo->iso($linha['atualizado_em']),
        ];
    }

    /** @param array<string, mixed> $dados */
    private function numeroDaImportacao(array $dados): ?int
    {
        if (!isset($dados['numero'])) {
            return null;
        }
        if ($this->autoria->origem() !== 'importacao') {
            throw new ErroDominio('campo_desconhecido', 422, ['campo' => 'numero'], ['campos' => ['numero']]);
        }
        return Validar::faixa($dados['numero'], 'numero', 1, 1000000000);
    }

    /** @param array<string, mixed> $area @return array<string, mixed> */
    private function evento(array $area): array
    {
        return ['conta_id' => $this->daConta->contaId(), 'tipo' => 'area'] + $area;
    }
}
