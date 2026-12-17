<?php
/**
 * Filtro por energia: um nível mostra as ações daquele nível e as sem energia.
 * @var App\Suporte\Visao\Visao $v
 * @var list<string> $energias
 * @var string|null $energia o filtro atual
 * @var string $endereco a página, com os outros parâmetros (sem a energia)
 */
$liga = str_contains($endereco, '?') ? '&' : '?';
?>
<nav class="urdi-filtro mb-3" aria-label="<?= $v->t('pomodoro.energia.filtrar') ?>">
    <span class="small text-body-secondary"><?= $v->t('pomodoro.conceito.energia') ?> <?= $v->conceito('energia') ?></span>
    <a class="btn btn-sm <?= $energia === null ? 'btn-secondary' : 'btn-outline-secondary' ?>" href="<?= $v->e($endereco) ?>"<?= $energia === null ? ' aria-current="true"' : '' ?>><?= $v->t('pomodoro.energia.todas') ?></a>
    <?php foreach ($energias as $nivel): ?>
        <a class="btn btn-sm <?= $energia === $nivel ? 'btn-secondary' : 'btn-outline-secondary' ?>" href="<?= $v->e($endereco . $liga . 'energia=' . $nivel) ?>"<?= $energia === $nivel ? ' aria-current="true"' : '' ?>><?= $v->t('codigo.energia.' . $nivel) ?></a>
    <?php endforeach; ?>
</nav>
