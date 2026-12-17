<?php
/**
 * Backlog e ROE em árvore: as partes de uma ação desdobrada ficam embaixo dela.
 * @var App\Suporte\Visao\Visao $v
 * @var list<array{mae: array<string, mixed>|null, acoes: list<array<string, mixed>>}> $lista
 * @var callable(array<string, mixed>): string $linha monta cada ação
 */
?>
<ul class="urdi-acoes">
    <?php foreach ($lista as $grupo): ?>
        <?php if ($grupo['mae'] === null): ?>
            <?= $linha($grupo['acoes'][0]) ?>
        <?php else: ?>
            <li class="urdi-ramo">
                <a href="/pomodoro/acoes/<?= (int) $grupo['mae']['id'] ?>" translate="no"><?= $v->e($grupo['mae']['texto']) ?></a>
                <span class="small text-body-secondary"><?= $v->t('pomodoro.acao.andamento', $grupo['mae']['filhas']) ?></span>
                <ul class="urdi-acoes">
                    <?php foreach ($grupo['acoes'] as $acao): ?><?= $linha(['mae' => null] + $acao) ?><?php endforeach; ?>
                </ul>
            </li>
        <?php endif; ?>
    <?php endforeach; ?>
</ul>
