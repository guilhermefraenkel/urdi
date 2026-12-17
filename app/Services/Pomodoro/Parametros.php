<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Autoria;
use App\Services\Esteira\Codigos;
use App\Services\Esteira\Rotinas;
use App\Services\Esteira\Validar;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Eventos\Eventos;

/**
 * Parâmetros do método: X (execução), Y (pausa curta), Z (descanso longo), N (blocos até o
 * descanso) e as rotinas do Orvalho que o planejamento fecha (regra 4), pelo código único.
 */
final class Parametros
{
    public const PADRAO = ['x_execucao_min' => 25, 'y_pausa_min' => 5, 'z_descanso_min' => 15, 'n_blocos_ate_descanso' => 4];
    public const FAIXAS = [
        'x_execucao_min' => [1, 180],
        'y_pausa_min' => [1, 60],
        'z_descanso_min' => [1, 180],
        'n_blocos_ate_descanso' => [1, 12],
    ];
    public const ROTINAS = ['rotina_planejamento_semanal', 'rotina_planejamento_diario'];

    public function __construct(
        private readonly DaConta $daConta,
        private readonly Codigos $codigos,
        private readonly Rotinas $rotinas,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly Eventos $eventos,
    ) {
    }

    /** @return array<string, int|null> */
    public function obter(): array
    {
        $linha = $this->daConta->buscarUm('parametros_pomodoro', []);
        $dados = [];
        foreach (self::PADRAO as $campo => $padrao) {
            $dados[$campo] = (int) ($linha[$campo] ?? $padrao);
        }
        foreach (self::ROTINAS as $campo) {
            $dados[$campo] = isset($linha[$campo . '_id']) ? (int) $linha[$campo . '_id'] : null;
        }
        return $dados;
    }

    /**
     * As rotinas entram pelo código (único ou fragmentado) e são gravadas pelo código único; null desliga.
     * @param array<string, mixed> $dados
     * @return array{parametros: array<string, int|null>, auditoria_id: int|null}
     */
    public function editar(array $dados): array
    {
        Validar::soCampos($dados, [...array_keys(self::PADRAO), ...self::ROTINAS]);
        $mudancas = [];
        foreach (self::FAIXAS as $campo => [$min, $max]) {
            if (array_key_exists($campo, $dados)) {
                $mudancas[$campo] = Validar::faixa($dados[$campo], $campo, $min, $max);
            }
        }
        foreach (self::ROTINAS as $campo) {
            if (array_key_exists($campo, $dados)) {
                $codigo = Validar::codigo($dados[$campo], $campo);
                $mudancas[$campo . '_id'] = $codigo === null ? null : $this->codigoDaRotina($codigo);
            }
        }
        if ($mudancas === []) {
            return ['parametros' => $this->obter(), 'auditoria_id' => null];
        }
        $auditoriaId = $this->transacao->executar(function () use ($mudancas): int {
            $antes = $this->obter();
            if ($this->daConta->buscarUm('parametros_pomodoro', []) === null) {
                $this->daConta->inserir('parametros_pomodoro', $mudancas + $this->autoria->nova());
            } else {
                $this->daConta->atualizar('parametros_pomodoro', [], $mudancas + $this->autoria->alteracao());
            }
            return $this->auditoria->registrar('parametros_pomodoro', $this->daConta->contaId(), 'editar', $antes, $this->obter());
        });
        $parametros = $this->obter();
        $tempos = array_intersect_key($parametros, self::PADRAO);
        if (array_intersect_key($mudancas, $tempos) !== []) {
            $this->eventos->emitir('pomodoro.parametros_alterados', ['conta_id' => $this->daConta->contaId()] + $tempos);
        }
        return ['parametros' => $parametros, 'auditoria_id' => $auditoriaId];
    }

    /**
     * Fecha como feito o agendamento da rotina indicada, se houver e se estiver na fila.
     * @return int|null o código único da rotina fechada
     */
    public function fecharRotina(string $campo): ?int
    {
        $codigo = $this->obter()[$campo];
        if ($codigo === null) {
            return null;
        }
        $linha = $this->rotinas->porCodigo('#' . $codigo);
        if (!$this->rotinas->naFila($linha)) {
            return null;
        }
        $this->rotinas->fechar('#' . $codigo, ['status' => 'feito']);
        return $codigo;
    }

    private function codigoDaRotina(string $codigo): int
    {
        return (int) $this->rotinas->linha($this->codigos->resolver($codigo, ['rotina'])['id'])['codigo_unico'];
    }
}
