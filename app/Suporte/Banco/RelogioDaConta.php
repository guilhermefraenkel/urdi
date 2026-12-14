<?php

declare(strict_types=1);

namespace App\Suporte\Banco;

use App\Suporte\Relogio;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * O tempo visto pela conta: "agora" em UTC, mas "hoje", início e fim do dia no fuso
 * da pessoa (Multilíngue, regra 6). Funciona também fora de uma requisição (linha de
 * comando, tarefas agendadas), porque lê o fuso da própria conta.
 */
final class RelogioDaConta
{
    /** @var array<int, DateTimeZone> */
    private array $fusos = [];

    public function __construct(
        private readonly Relogio $relogio,
        private readonly DaConta $daConta,
    ) {
    }

    public function agora(): DateTimeImmutable
    {
        return $this->relogio->agora();
    }

    public function fuso(): DateTimeZone
    {
        $contaId = $this->daConta->contaId();
        if (!isset($this->fusos[$contaId])) {
            $linha = $this->daConta->consultar('SELECT fuso_horario FROM conta WHERE id = :conta_id')[0] ?? null;
            $this->fusos[$contaId] = new DateTimeZone((string) ($linha['fuso_horario'] ?? 'UTC'));
        }
        return $this->fusos[$contaId];
    }

    /** O dia de hoje no fuso da pessoa (Y-m-d). */
    public function hoje(): string
    {
        return $this->dataLocal($this->agora());
    }

    /** O dia local (Y-m-d) de um momento em UTC. */
    public function dataLocal(DateTimeInterface $momento): string
    {
        return DateTimeImmutable::createFromInterface($momento)->setTimezone($this->fuso())->format('Y-m-d');
    }

    /** 00:00 do dia local, em UTC. */
    public function inicioDoDia(string $data): DateTimeImmutable
    {
        return (new DateTimeImmutable($data . ' 00:00:00', $this->fuso()))->setTimezone(new DateTimeZone('UTC'));
    }

    /** Momento em ISO 8601, no fuso da pessoa (com o deslocamento). */
    public function iso(?string $valorDoBanco): ?string
    {
        $momento = Datas::doBanco($valorDoBanco);
        return $momento?->setTimezone($this->fuso())->format(DateTimeInterface::ATOM);
    }
}
