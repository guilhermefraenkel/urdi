<?php

declare(strict_types=1);

namespace App\Suporte\Banco;

use PDO;
use Throwable;

/**
 * Transação que aceita ser aninhada: só a mais de fora abre e fecha.
 * Assim um serviço pode chamar outro sem se preocupar com quem começou.
 */
final class Transacao
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @template T
     * @param callable(): T $trabalho
     * @return T
     */
    public function executar(callable $trabalho): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $trabalho();
        }
        $this->pdo->beginTransaction();
        try {
            $resultado = $trabalho();
            $this->pdo->commit();
            return $resultado;
        } catch (Throwable $erro) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $erro;
        }
    }
}
