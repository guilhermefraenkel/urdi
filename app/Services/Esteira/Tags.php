<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;

/**
 * Tags (Runas), regras 17 e 18: nome sem vírgula e único na conta; descrição, cor, arquivada.
 * marcar_tags substitui o conjunto de tags do item e não movimenta o item.
 */
final class Tags
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly Eventos $eventos,
        private readonly RelogioDaConta $tempo,
        private readonly Itens $itens,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function listar(bool $comArquivadas = false): array
    {
        return array_map($this->apresentar(...), $this->daConta->consultar(
            'SELECT tg.*, (SELECT COUNT(*) FROM item_tag it WHERE it.tag_id = tg.id) AS itens
               FROM tag tg WHERE tg.conta_id = :conta_id' . ($comArquivadas ? '' : ' AND tg.arquivada = 0') . ' ORDER BY tg.nome'
        ));
    }

    /** A tag pelo id ou pelo nome. @return array<string, mixed> */
    public function porReferencia(mixed $referencia): array
    {
        $linha = is_int($referencia) || (is_string($referencia) && ctype_digit($referencia))
            ? $this->daConta->buscarUm('tag', ['id' => (int) $referencia])
            : (is_string($referencia) ? $this->daConta->buscarUm('tag', ['nome' => trim($referencia)]) : null);
        return $linha ?? throw new ErroDominio('tag_nao_encontrada', 404, ['tag' => is_scalar($referencia) ? (string) $referencia : ''], ['tag' => $referencia]);
    }

    /**
     * @param array<string, mixed> $dados nome, descricao, cor
     * @return array{tag: array<string, mixed>, auditoria_id: int, avisos: list<array<string, mixed>>}
     */
    public function criar(array $dados): array
    {
        Validar::soCampos($dados, ['nome', 'descricao', 'cor']);
        $valores = $this->valores($dados, null);
        if (!isset($valores['nome'])) {
            throw new ErroDominio('nome_obrigatorio', 422, [], ['campo' => 'nome']);
        }
        [$id, $auditoriaId] = $this->transacao->executar(function () use ($valores): array {
            $agora = $this->autoria->agora();
            $id = $this->daConta->inserir('tag', $valores + [
                'criada_em' => $agora,
                'atualizado_em' => $agora,
                'arquivada' => 0,
                'origem_registro' => $this->autoria->origem(),
                'criado_por' => $this->autoria->autor(),
                'alterado_por' => $this->autoria->autor(),
            ]);
            return [$id, $this->auditoria->registrar('tag', $id, 'criar', null, $this->apresentar($this->linha($id)))];
        });
        return ['tag' => $this->apresentar($this->linha($id)), 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /**
     * editar_tag (nome, descrição, cor) e arquivar_tag (arquivada).
     * @param array<string, mixed> $dados
     * @return array{tag: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function editar(int $id, array $dados, string $acao = 'editar'): array
    {
        Validar::soCampos($dados, ['nome', 'descricao', 'cor', 'arquivada']);
        $linha = $this->linha($id);
        $mudancas = $this->valores($dados, $id);
        if (array_key_exists('arquivada', $dados)) {
            $mudancas['arquivada'] = Validar::booleano($dados['arquivada'], 'arquivada') ? 1 : 0;
        }
        $mudancas = array_filter($mudancas, static fn ($v, $k) => (string) $v !== (string) $linha[$k], ARRAY_FILTER_USE_BOTH);
        if ($mudancas === []) {
            return ['tag' => $this->apresentar($linha), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $antes = $this->apresentar($linha);
        $auditoriaId = $this->transacao->executar(function () use ($id, $mudancas, $antes, $acao): int {
            $this->daConta->atualizar('tag', ['id' => $id], $mudancas + $this->autoria->alteracao());
            return $this->auditoria->registrar('tag', $id, $acao, $antes, $this->apresentar($this->linha($id)));
        });
        return ['tag' => $this->apresentar($this->linha($id)), 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /** @return array{tag: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>} */
    public function arquivar(int $id, bool $arquivada = true): array
    {
        return $this->editar($id, ['arquivada' => $arquivada], $arquivada ? 'arquivar' : 'desarquivar');
    }

    /**
     * marcar_tags: o conjunto novo substitui o antigo. Aceita nomes ou ids.
     * @return array{item: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function marcar(string $codigoItem, mixed $tags): array
    {
        if (!is_array($tags)) {
            throw new ErroDominio('requisicao_invalida', 422, [], ['campo' => 'tags']);
        }
        $item = $this->itens->porCodigo($codigoItem)['linha'];
        $novas = [];
        foreach ($tags as $referencia) {
            $tag = $this->porReferencia($referencia);
            if ((int) $tag['arquivada'] === 1) {
                throw new ErroDominio('tag_arquivada', 422, ['tag' => (string) $tag['nome']], ['tag' => (string) $tag['nome']]);
            }
            $novas[(int) $tag['id']] = (string) $tag['nome'];
        }
        $atuais = [];
        foreach ($this->daConta->consultar(
            'SELECT tg.id, tg.nome FROM item_tag it JOIN tag tg ON tg.id = it.tag_id WHERE it.conta_id = :conta_id AND it.item_id = :item',
            ['item' => $item['id']],
        ) as $linha) {
            $atuais[(int) $linha['id']] = (string) $linha['nome'];
        }
        if (count($novas) === count($atuais) && array_diff_key($novas, $atuais) === []) {
            return ['item' => $this->itens->apresentar($item), 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $auditoriaId = $this->transacao->executar(function () use ($item, $novas, $atuais): int {
            foreach (array_diff_key($atuais, $novas) as $tagId => $_) {
                $this->daConta->executar('DELETE FROM item_tag WHERE conta_id = :conta_id AND item_id = :item AND tag_id = :tag', ['item' => $item['id'], 'tag' => $tagId]);
            }
            foreach (array_diff_key($novas, $atuais) as $tagId => $_) {
                $this->daConta->inserir('item_tag', ['item_id' => $item['id'], 'tag_id' => $tagId, 'marcada_em' => $this->autoria->agora()]);
            }
            $ordenar = static function (array $nomes): array {
                $lista = array_values($nomes);
                sort($lista);
                return $lista;
            };
            // Marcar tags não movimenta o item (regra 18): nem ultima_movimentacao nem atualizado_em mudam.
            return $this->auditoria->registrar('item', (int) $item['id'], 'marcar_tags', ['tags' => $ordenar($atuais)], ['tags' => $ordenar($novas)]);
        });
        $apresentado = $this->itens->apresentar($this->itens->linha((int) $item['id']));
        $this->eventos->emitir('item.tags_mudaram', ['conta_id' => $this->daConta->contaId(), 'tipo_entidade' => 'item'] + $apresentado);
        return ['item' => $apresentado, 'auditoria_id' => $auditoriaId, 'avisos' => []];
    }

    /** @param array<string, mixed> $dados @return array<string, string|null> */
    private function valores(array $dados, ?int $id): array
    {
        $valores = [];
        if (array_key_exists('nome', $dados)) {
            if (is_string($dados['nome']) && str_contains($dados['nome'], ',')) {
                throw new ErroDominio('nome_de_tag_com_virgula', 422, [], ['campo' => 'nome']);
            }
            $nome = Validar::texto($dados['nome'], 'nome', 60);
            $igual = $this->daConta->consultar(
                'SELECT id FROM tag WHERE conta_id = :conta_id AND nome = :nome AND id <> :id',
                ['nome' => $nome, 'id' => $id ?? 0],
            );
            if ($igual !== []) {
                throw new ErroDominio('tag_ja_existe', 409, ['tag' => $nome], ['campo' => 'nome']);
            }
            $valores['nome'] = $nome;
        }
        if (array_key_exists('descricao', $dados)) {
            $valores['descricao'] = $dados['descricao'] === null || trim((string) $dados['descricao']) === ''
                ? null : Validar::texto($dados['descricao'], 'descricao', 300);
        }
        if (array_key_exists('cor', $dados)) {
            if ($dados['cor'] !== null && $dados['cor'] !== '' && (!is_string($dados['cor']) || !preg_match('/^#[0-9a-fA-F]{6}$/', $dados['cor']))) {
                throw new ErroDominio('cor_nao_reconhecida', 422, [], ['campo' => 'cor', 'formato' => '#RRGGBB']);
            }
            $valores['cor'] = $dados['cor'] === null || $dados['cor'] === '' ? null : strtolower($dados['cor']);
        }
        return $valores;
    }

    /** @return array<string, mixed> */
    private function linha(int $id): array
    {
        return $this->daConta->consultar(
            'SELECT tg.*, (SELECT COUNT(*) FROM item_tag it WHERE it.tag_id = tg.id) AS itens FROM tag tg WHERE tg.conta_id = :conta_id AND tg.id = :id',
            ['id' => $id],
        )[0] ?? throw new ErroDominio('tag_nao_encontrada', 404, ['tag' => (string) $id], ['tag' => $id]);
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    public function apresentar(array $linha): array
    {
        return [
            'id' => (int) $linha['id'],
            'nome' => (string) $linha['nome'],
            'descricao' => $linha['descricao'] === null ? null : (string) $linha['descricao'],
            'cor' => $linha['cor'] === null ? null : (string) $linha['cor'],
            'arquivada' => (bool) $linha['arquivada'],
            'itens' => (int) ($linha['itens'] ?? 0),
            'criada_em' => $this->tempo->iso($linha['criada_em']),
        ];
    }
}
