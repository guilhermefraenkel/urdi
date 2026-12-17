<?php

declare(strict_types=1);

namespace App\Services\Pomodoro;

use App\Services\Esteira\Busca;
use App\Services\Esteira\Codigos;
use App\Services\Esteira\Registro;
use App\Services\Esteira\Tarefas;
use App\Services\Esteira\Validar;

/** Ligação de ações e Ações Recorrentes com a esteira: entra qualquer forma do código, grava-se o único. */
final class Ligacoes
{
    public const ENERGIAS = ['baixa', 'media', 'alta'];

    public function __construct(
        private readonly Codigos $codigos,
        private readonly Busca $busca,
        private readonly Registro $registro,
        private readonly Tarefas $tarefas,
    ) {
    }

    /**
     * Áreas e agrupadores não recebem movimentos, por isso não se ligam a ações.
     * @return array{codigo: int, energia: string|null} o código único e a energia que a ação herda (só de tarefas)
     */
    public function resolver(string $codigo): array
    {
        $this->registro->donoComRegistro($codigo);
        $achado = $this->codigos->resolver($codigo, ['item', 'tarefa', 'rotina']);
        $energia = $achado['tipo'] === 'tarefa' ? $this->tarefas->linha($achado['id'])['energia'] : null;
        return ['codigo' => (int) $this->busca->resumo($achado['tipo'], $achado['id'])['codigo'], 'energia' => $energia];
    }

    /** O item como está hoje (o fragmentado é montado na hora). @return array<string, mixed>|null */
    public function apresentar(int|string|null $codigoUnico): ?array
    {
        if ($codigoUnico === null) {
            return null;
        }
        $achado = $this->codigos->resolver('#' . $codigoUnico);
        return $this->busca->resumo($achado['tipo'], $achado['id']);
    }

    /**
     * Item e energia de um pedido, prontos para gravar. Ao criar, herda-se a energia da tarefa,
     * a menos que venha outra (ou null) no pedido.
     * @param array<string, mixed> $dados
     * @return array<string, int|string|null>
     */
    public function valores(array $dados, bool $herdar): array
    {
        $valores = [];
        if (array_key_exists('item', $dados)) {
            $codigo = Validar::codigo($dados['item'], 'item');
            $item = $codigo === null ? null : $this->resolver($codigo);
            $valores['item_esteira_id'] = $item['codigo'] ?? null;
            if ($herdar && isset($item['energia'])) {
                $valores['energia'] = $item['energia'];
            }
        }
        if (array_key_exists('energia', $dados)) {
            $valores['energia'] = $dados['energia'] === null ? null : Validar::opcao($dados['energia'], 'energia', self::ENERGIAS);
        }
        return $valores;
    }
}
