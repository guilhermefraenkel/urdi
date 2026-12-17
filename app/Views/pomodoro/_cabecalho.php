<?php
/**
 * O topo de cada tela do Pomodoro: o caminho de volta, a Norna e o nome da tela.
 * @var App\Suporte\Visao\Visao $v
 * @var string $norna skuld | verdandi | urd
 * @var string $nome o título da tela, já em HTML
 */
?>
<nav class="small mb-2" aria-label="<?= $v->t('pomodoro.caminho') ?>">
    <a href="/pomodoro"><?= $v->t('pomodoro.nome') ?></a> <span aria-hidden="true">/</span> <?= $v->titulo($norna) ?>
</nav>
<h1 class="h3 mb-3"><?= $nome ?></h1>
