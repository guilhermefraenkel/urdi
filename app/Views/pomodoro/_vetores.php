<?php
/**
 * Os vetores, sempre à vista na programação e na execução (regra 9).
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed>|null $semanaAtual
 * @var list<array<string, mixed>> $vetores
 */
?>
<section class="urdi-cartao urdi-vetores" aria-label="<?= $v->t('pomodoro.vetores.titulo') ?>">
    <dl class="mb-0">
        <dt><?= $v->t('pomodoro.conceito.ms') ?> <?= $v->conceito('ms') ?></dt>
        <dd translate="no"><?= $semanaAtual !== null ? $v->e($semanaAtual['texto']) : '<a href="/pomodoro/semana" translate="yes">' . $v->t('pomodoro.vetores.definir_ms') . '</a>' ?></dd>
        <?php if ($vetores === []): ?>
            <dt><?= $v->t('pomodoro.conceito.uc') ?> <?= $v->conceito('uc') ?></dt>
            <dd><a href="/pomodoro/dia"><?= $v->t('pomodoro.vetores.definir_dia') ?></a></dd>
        <?php endif; ?>
        <?php foreach ($vetores as $vetor): ?>
            <dt><?= $vetor['tipo'] === 'uc' ? $v->t('pomodoro.conceito.uc') : $v->t('pomodoro.vetores.atv', ['n' => $vetor['ordem']]) ?>
                <?= $vetor['tipo'] === 'uc' ? $v->conceito('uc') : ($vetor['ordem'] === 1 ? $v->conceito('atv') : '') ?></dt>
            <dd translate="no"><?= $v->e($vetor['texto']) ?></dd>
        <?php endforeach; ?>
    </dl>
</section>
