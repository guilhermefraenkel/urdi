<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Auditoria;
use App\Services\Esteira\Autoria;
use App\Services\Esteira\Validar;
use App\Suporte\Banco\DaConta;
use App\Suporte\Banco\Datas;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Banco\Transacao;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Eventos\Eventos;

/** Pausa curta (Y) depois de cada bloco e descanso longo (Z) a cada N blocos do dia (regras 5 a 7). */
final class Pausas
{
    public function __construct(
        private readonly DaConta $daConta,
        private readonly Auditoria $auditoria,
        private readonly Autoria $autoria,
        private readonly Transacao $transacao,
        private readonly RelogioDaConta $tempo,
        private readonly Parametros $parametros,
        private readonly Cronometro $cronometro,
        private readonly BlocoAtual $atual,
        private readonly Eventos $eventos,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function emCurso(): ?array
    {
        $pausa = $this->daConta->buscarUm('pausa', ['em_curso' => 1]);
        return $pausa === null ? null : $this->apresentar($pausa);
    }

    /** A pausa que já foi feita depois de um bloco. @return array<string, mixed>|null */
    public function doBloco(int $blocoId): ?array
    {
        $pausa = $this->daConta->buscarUm('pausa', ['bloco_id' => $blocoId]);
        return $pausa === null ? null : $this->apresentar($pausa);
    }

    /** iniciar_pausa: depois do último bloco fechado, uma por bloco. @return array{pausa: array<string, mixed>, auditoria_id: int} */
    public function iniciar(): array
    {
        return $this->transacao->executar(function (): array {
            $this->atual->travar();
            $aberto = $this->atual->aberto();
            if ($aberto !== null && $aberto['estado'] !== 'programando') {
                throw $aberto['estado'] === 'fechando' ? new ErroDominio('bloco_a_fechar', 409) : new ErroDominio('bloco_em_curso', 409);
            }
            if ($this->emCurso() !== null) {
                throw new ErroDominio('pausa_em_curso', 409);
            }
            $bloco = $this->daConta->consultar("SELECT * FROM bloco WHERE conta_id = :conta_id AND estado = 'fechado' ORDER BY id DESC LIMIT 1")[0]
                ?? throw new ErroDominio('sem_bloco_para_pausa', 409);
            if ($this->daConta->contar('pausa', ['bloco_id' => (int) $bloco['id']]) > 0) {
                throw new ErroDominio('pausa_ja_feita', 409);
            }
            $parametros = $this->parametros->obter();
            $longa = (int) $bloco['sequencia_no_dia'] % (int) $parametros['n_blocos_ate_descanso'] === 0;
            $minutos = (int) $parametros[$longa ? 'z_descanso_min' : 'y_pausa_min'];
            $id = $this->daConta->inserir('pausa', [
                'bloco_id' => (int) $bloco['id'],
                'tipo' => $longa ? 'longa' : 'curta',
                'inicio' => $this->autoria->agora(),
                'minutos_previstos' => $minutos,
                'fim_previsto' => $this->cronometro->maisMinutos($minutos),
            ] + $this->autoria->nova());
            return $this->resultado($id, 'iniciar', null);
        });
    }

    /** @return array{pausa: array<string, mixed>, auditoria_id: int} */
    public function estender(mixed $minutos): array
    {
        $minutos = Validar::faixa($minutos, 'minutos', 1, Cronometro::EXTENSAO_MAXIMA);
        return $this->mudar('estender', fn (array $p) => ['fim_previsto' => $this->cronometro->estender((string) $p['fim_previsto'], $minutos)]);
    }

    /** $fim opcional, como no bloco. @return array{pausa: array<string, mixed>, auditoria_id: int} */
    public function encerrar(mixed $fim = null): array
    {
        $resultado = $this->mudar('encerrar', function (array $p) use ($fim): array {
            $momento = $this->cronometro->fim((string) $p['inicio'], $fim);
            return [
                'fim_real' => Datas::paraBanco($momento),
                'encerramento' => Cronometro::encerramento(Datas::doBanco((string) $p['inicio']), $momento, (int) $p['minutos_previstos']),
            ];
        });
        $this->eventos->emitir('pomodoro.pausa_encerrada', ['conta_id' => $this->daConta->contaId(), 'tipo' => $resultado['pausa']['tipo'], 'encerramento' => $resultado['pausa']['encerramento']]);
        return $resultado;
    }

    /** @param callable(array<string, mixed>): array<string, scalar|null> $mudancas @return array{pausa: array<string, mixed>, auditoria_id: int} */
    private function mudar(string $operacao, callable $mudancas): array
    {
        return $this->transacao->executar(function () use ($operacao, $mudancas): array {
            $this->atual->travar();
            $pausa = $this->daConta->buscarUm('pausa', ['em_curso' => 1]) ?? throw new ErroDominio('sem_pausa_em_curso', 409);
            $antes = $this->apresentar($pausa);
            $this->daConta->atualizar('pausa', ['id' => $pausa['id']], $mudancas($pausa) + $this->autoria->alteracao());
            return $this->resultado((int) $pausa['id'], $operacao, $antes);
        });
    }

    /** @param array<string, mixed>|null $antes @return array{pausa: array<string, mixed>, auditoria_id: int} */
    private function resultado(int $id, string $operacao, ?array $antes): array
    {
        $pausa = $this->apresentar($this->daConta->obter('pausa', ['id' => $id]));
        return ['pausa' => $pausa, 'auditoria_id' => $this->auditoria->registrar('pausa', $id, $operacao, $antes, $pausa)];
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function apresentar(array $linha): array
    {
        return [
            'id' => (int) $linha['id'],
            'bloco_id' => (int) $linha['bloco_id'],
            'tipo' => (string) $linha['tipo'],
            'inicio' => $this->tempo->iso((string) $linha['inicio']),
            'minutos_previstos' => (int) $linha['minutos_previstos'],
            'fim_previsto' => $this->tempo->iso((string) $linha['fim_previsto']),
            'fim_real' => $this->tempo->iso($linha['fim_real']),
            'encerramento' => $linha['encerramento'],
        ];
    }
}
