<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Suporte\Banco\Datas;
use App\Suporte\Erros\ErroDominio;
use App\Suporte\Relogio;
use App\Suporte\Seguranca\Segredos;
use PDO;

/**
 * Limite de tentativas de acesso, por e-mail e por endereço de origem (guardado só como hash).
 * Conta igual exista o e-mail ou não, para o limite não revelar quem tem conta.
 */
final class LimiteTentativas
{
    /**
     * tipo => [janela em minutos, máximo por e-mail, máximo por origem, contar só falhas?]
     * @var array<string, array{0: int, 1: int, 2: int, 3: bool}>
     */
    public const REGRAS = [
        'pedido_codigo' => [60, 5, 30, false],
        'codigo' => [60, 10, 50, true],
        'senha' => [15, 5, 30, true],
        'recuperacao' => [60, 3, 20, false],
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Relogio $relogio,
        private readonly Segredos $segredos,
    ) {
    }

    public function origemHash(?string $endereco): ?string
    {
        return $endereco === null || $endereco === '' ? null : $this->segredos->hash('origem', $endereco);
    }

    /** Recusa (429, muitas_tentativas) se o e-mail ou a origem passaram do limite. */
    public function verificar(string $tipo, string $email, ?string $origemHash): void
    {
        [$janela, $porEmail, $porOrigem, $soFalhas] = self::REGRAS[$tipo];
        $desde = Datas::paraBanco($this->relogio->agora()->modify("-{$janela} minutes"));
        $falhas = $soFalhas ? ' AND sucesso = 0' : '';

        $consulta = $this->pdo->prepare("SELECT COUNT(*) FROM tentativa_login WHERE tipo = ? AND email = ? AND em > ?{$falhas}");
        $consulta->execute([$tipo, $email, $desde]);
        $excedeu = (int) $consulta->fetchColumn() >= $porEmail;

        if (!$excedeu && $origemHash !== null) {
            $consulta = $this->pdo->prepare("SELECT COUNT(*) FROM tentativa_login WHERE tipo = ? AND origem_hash = ? AND em > ?{$falhas}");
            $consulta->execute([$tipo, $origemHash, $desde]);
            $excedeu = (int) $consulta->fetchColumn() >= $porOrigem;
        }

        if ($excedeu) {
            throw new ErroDominio('muitas_tentativas', 429, ['minutos' => $janela]);
        }
    }

    public function registrar(string $tipo, string $email, ?string $origemHash, bool $sucesso): void
    {
        $this->pdo->prepare('INSERT INTO tentativa_login (tipo, email, origem_hash, sucesso, em) VALUES (?, ?, ?, ?, ?)')
            ->execute([$tipo, $email, $origemHash, $sucesso ? 1 : 0, Datas::paraBanco($this->relogio->agora())]);
    }
}
