<?php
/**
 * Tela vazia que ensina: o que vai aqui e um exemplo. O campo para criar fica logo acima.
 * @var App\Suporte\Visao\Visao $v
 * @var string $chave pomodoro.vazio.<chave>
 * @var string $conceito a ficha para saber mais
 */
?>
<div class="urdi-vazio">
    <p class="fw-semibold mb-1"><?= $v->t("pomodoro.vazio.{$chave}.titulo") ?></p>
    <p class="mb-1"><?= $v->t("pomodoro.vazio.{$chave}.texto") ?></p>
    <p class="mb-2"><em><?= $v->t("pomodoro.vazio.{$chave}.exemplo") ?></em></p>
    <button type="button" class="btn btn-sm btn-link p-0" data-ajuda="conceito.<?= $conceito ?>"><?= $v->t('ajuda.saber_mais') ?></button>
</div>
