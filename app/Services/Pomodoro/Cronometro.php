<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Suporte\Banco\Datas;
use App\Suporte\Banco\RelogioDaConta;
use App\Suporte\Erros\ErroDominio;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Contas de tempo dos blocos e das pausas (regras 5 a 7). O aviso nunca encerra nada.
 * O encerramento compara a duração real com o tempo regulamentar, com um minuto de folga
 * para cada lado: é o tempo de ouvir o aviso e tocar no botão.
 */
final class Cronometro
{
    public const FOLGA_SEGUNDOS = 60;
    public const EXTENSAO_MAXIMA = 180;

    public function __construct(private readonly RelogioDaConta $tempo)
    {
    }

    public static function encerramento(DateTimeImmutable $inicio, DateTimeImmutable $fim, int $minutosPrevistos): string
    {
        $diferenca = $fim->getTimestamp() - $inicio->getTimestamp() - $minutosPrevistos * 60;
        return match (true) {
            $diferenca < -self::FOLGA_SEGUNDOS => 'antes',
            $diferenca > self::FOLGA_SEGUNDOS => 'estendido',
            default => 'no_tempo',
        };
    }

    public function maisMinutos(int $minutos): string
    {
        return Datas::paraBanco($this->tempo->agora()->modify("+{$minutos} minutes"));
    }

    /** O novo fim previsto: soma a partir do que vier depois, o previsto ou agora. */
    public function estender(string $fimPrevisto, int $minutos): string
    {
        $base = max(Datas::doBanco($fimPrevisto), $this->tempo->agora());
        return Datas::paraBanco($base->modify("+{$minutos} minutes"));
    }

    /**
     * Agora, ou a hora em que a pessoa diz que parou (bloco esquecido aberto).
     * Sem deslocamento, a hora vale no fuso da conta.
     */
    public function fim(string $inicio, mixed $informado): DateTimeImmutable
    {
        $agora = $this->tempo->agora();
        if ($informado === null || $informado === '') {
            return $agora;
        }
        if (!is_string($informado) || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})?$/', $informado)) {
            throw new ErroDominio('hora_nao_reconhecida', 422, [], ['campo' => 'fim']);
        }
        try {
            $fim = (new DateTimeImmutable($informado, $this->tempo->fuso()))->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            throw new ErroDominio('hora_nao_reconhecida', 422, [], ['campo' => 'fim']);
        }
        if ($fim < Datas::doBanco($inicio) || $fim > $agora) {
            throw new ErroDominio('hora_fora_do_periodo', 422, [], ['campo' => 'fim']);
        }
        return $fim;
    }
}
