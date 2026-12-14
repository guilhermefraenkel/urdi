<?php

declare(strict_types=1);

namespace App\Services\Esteira;

use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;

/**
 * Configuração da prioridade (regras 24 a 26): perfis prontos, ajuste fino, prévia sem gravar
 * e, ao confirmar, histórico + recálculo de todas as notas da conta + o aviso gentil.
 */
final class ConfigPrioridade
{
    public const SENTIDOS = ['mais_complexo', 'mais_simples', 'ignorar'];
    public const EXPOENTES = [1, 2, 3];
    public const DIVISORES_IDADE = [730, 365, 180];
    public const DIVISORES_PARADA = [180, 90, 30];

    /** Os perfis prontos. O fator de vínculo fica ligado em todos. */
    public const PERFIS = [
        'equilibrio' => [
            'sentido_complexidade_itens' => 'mais_complexo',
            'sentido_complexidade_rotinas' => 'mais_simples',
            'expoente_prioridade' => 2,
            'divisor_idade' => 365,
            'divisor_parada' => 90,
            'fator_vinculo_ligado' => true,
        ],
        'comecar_leve' => [
            'sentido_complexidade_itens' => 'mais_simples',
            'sentido_complexidade_rotinas' => 'mais_simples',
            'expoente_prioridade' => 2,
            'divisor_idade' => 365,
            'divisor_parada' => 90,
            'fator_vinculo_ligado' => true,
        ],
        'nada_para_tras' => [
            'sentido_complexidade_itens' => 'mais_complexo',
            'sentido_complexidade_rotinas' => 'mais_simples',
            'expoente_prioridade' => 2,
            'divisor_idade' => 365,
            'divisor_parada' => 30,
            'fator_vinculo_ligado' => true,
        ],
        'so_o_que_importa' => [
            'sentido_complexidade_itens' => 'ignorar',
            'sentido_complexidade_rotinas' => 'ignorar',
            'expoente_prioridade' => 3,
            'divisor_idade' => 730,
            'divisor_parada' => 180,
            'fator_vinculo_ligado' => true,
        ],
    ];

    private const AJUSTES = ['sentido_complexidade_itens', 'sentido_complexidade_rotinas', 'expoente_prioridade', 'divisor_idade', 'divisor_parada', 'fator_vinculo_ligado'];

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Notas $notas,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
    ) {
    }

    /** ver_config_prioridade: a configuração atual e os perfis prontos. @return array<string, mixed> */
    public function ver(): array
    {
        $perfis = [];
        foreach (self::PERFIS as $codigo => $ajustes) {
            $perfis[] = ['perfil' => $codigo] + $ajustes;
        }
        return ['config' => $this->notas->config(), 'perfis' => $perfis, 'padrao' => 'equilibrio'];
    }

    /**
     * A configuração que resulta do pedido: um perfil preenche os ajustes; ajustes avulsos
     * vão por cima. Se o resultado for igual a um perfil, é aquele perfil; senão, personalizado.
     * @param array<string, mixed> $dados perfil e/ou ajustes
     * @return array<string, mixed>
     */
    public function proposta(array $dados): array
    {
        Validar::soCampos($dados, ['perfil', ...self::AJUSTES]);
        $atual = $this->notas->config();
        unset($atual['perfil']);
        if (isset($dados['perfil'])) {
            $perfil = Validar::opcao($dados['perfil'], 'perfil', array_keys(self::PERFIS));
            $atual = self::PERFIS[$perfil];
        }
        foreach (['sentido_complexidade_itens', 'sentido_complexidade_rotinas'] as $campo) {
            if (array_key_exists($campo, $dados)) {
                $atual[$campo] = Validar::opcao($dados[$campo], $campo, self::SENTIDOS);
            }
        }
        if (array_key_exists('expoente_prioridade', $dados)) {
            $atual['expoente_prioridade'] = $this->umDe($dados['expoente_prioridade'], 'expoente_prioridade', self::EXPOENTES, false);
        }
        if (array_key_exists('divisor_idade', $dados)) {
            $atual['divisor_idade'] = $this->umDe($dados['divisor_idade'], 'divisor_idade', self::DIVISORES_IDADE, true);
        }
        if (array_key_exists('divisor_parada', $dados)) {
            $atual['divisor_parada'] = $this->umDe($dados['divisor_parada'], 'divisor_parada', self::DIVISORES_PARADA, true);
        }
        if (array_key_exists('fator_vinculo_ligado', $dados)) {
            $atual['fator_vinculo_ligado'] = Validar::booleano($dados['fator_vinculo_ligado'], 'fator_vinculo_ligado');
        }
        $perfil = 'personalizado';
        foreach (self::PERFIS as $codigo => $ajustes) {
            if ($ajustes === $atual) {
                $perfil = $codigo;
                break;
            }
        }
        return ['perfil' => $perfil] + $atual;
    }

    /**
     * previa_config_prioridade: os 5 primeiros de cada fila com a configuração proposta,
     * ao lado dos atuais. Não grava nada.
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    public function previa(array $dados): array
    {
        $proposta = $this->proposta($dados);
        return [
            'config_atual' => $this->notas->config(),
            'config_proposta' => $proposta,
            'atual' => $this->notas->primeiros($this->notas->config()),
            'proposta' => $this->notas->primeiros($proposta),
        ];
    }

    /**
     * editar_config_prioridade: grava o histórico, recalcula todas as notas e avisa.
     * @param array<string, mixed> $dados
     * @return array{config: array<string, mixed>, auditoria_id: int|null, avisos: list<array<string, mixed>>}
     */
    public function editar(array $dados): array
    {
        $antes = $this->notas->config();
        $nova = $this->proposta($dados);
        if ($nova === $antes) {
            return ['config' => $antes, 'auditoria_id' => null, 'avisos' => [['codigo' => 'nada_mudou']]];
        }
        $auditoriaId = $this->transacao->executar(function () use ($antes, $nova): int {
            $this->daConta->inserir('config_prioridade_historico', [
                'configuracao' => json_encode($antes, JSON_THROW_ON_ERROR),
                'mudou_em' => $this->autoria->agora(),
                'origem_registro' => $this->autoria->origem(),
                'autor_id' => $this->autoria->autor(),
            ]);
            $valores = $nova;
            $valores['fator_vinculo_ligado'] = $nova['fator_vinculo_ligado'] ? 1 : 0;
            $valores['atualizado_em'] = $this->autoria->agora();
            $this->daConta->executar(
                'INSERT INTO config_prioridade (conta_id, perfil, sentido_complexidade_itens, sentido_complexidade_rotinas,
                        expoente_prioridade, divisor_idade, divisor_parada, fator_vinculo_ligado, atualizado_em)
                 VALUES (:conta_id, :perfil, :sentido_complexidade_itens, :sentido_complexidade_rotinas,
                        :expoente_prioridade, :divisor_idade, :divisor_parada, :fator_vinculo_ligado, :atualizado_em)
                 ON DUPLICATE KEY UPDATE perfil = VALUES(perfil), sentido_complexidade_itens = VALUES(sentido_complexidade_itens),
                        sentido_complexidade_rotinas = VALUES(sentido_complexidade_rotinas), expoente_prioridade = VALUES(expoente_prioridade),
                        divisor_idade = VALUES(divisor_idade), divisor_parada = VALUES(divisor_parada),
                        fator_vinculo_ligado = VALUES(fator_vinculo_ligado), atualizado_em = VALUES(atualizado_em)',
                $valores,
            );
            $this->notas->recalcularConta();
            return $this->auditoria->registrar('config_prioridade', $this->daConta->contaId(), 'editar', $antes, $nova);
        });
        return ['config' => $nova, 'auditoria_id' => $auditoriaId, 'avisos' => [['codigo' => 'fila_reorganizada']]];
    }

    /** @param list<int> $opcoes */
    private function umDe(mixed $valor, string $campo, array $opcoes, bool $aceitaDesligado): ?int
    {
        if ($aceitaDesligado && ($valor === null || $valor === '' || $valor === false)) {
            return null;
        }
        if (is_numeric($valor) && in_array((int) $valor, $opcoes, true) && (string) (int) $valor === (string) $valor) {
            return (int) $valor;
        }
        throw new ErroDominio('opcao_desconhecida', 422, [], ['campo' => $campo, 'opcoes' => $aceitaDesligado ? [...$opcoes, null] : $opcoes]);
    }
}
