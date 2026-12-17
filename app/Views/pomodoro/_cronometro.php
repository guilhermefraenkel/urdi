<?php
/**
 * O cronômetro de um bloco ou de uma pausa. Só avisa; quem encerra é a pessoa.
 * @var App\Suporte\Visao\Visao $v
 * @var string $tipo bloco | pausa
 * @var array<string, mixed> $tempo fim_previsto e id
 * @var string $agora a hora do servidor
 */
?>
<div class="urdi-cronometro" data-cronometro data-fim="<?= $v->e($tempo['fim_previsto']) ?>" data-agora="<?= $v->e($agora) ?>"
     data-chave="<?= $tipo . (int) $tempo['id'] ?>" data-aviso="<?= $v->t("pomodoro.cronometro.aviso_{$tipo}") ?>">
    <div class="urdi-cronometro__tempo" role="timer" aria-label="<?= $v->t('pomodoro.cronometro.rotulo') ?>" data-mostrador>--:--</div>
    <p class="mb-2 text-body-secondary" data-passou hidden><?= $v->t("pomodoro.cronometro.passou_{$tipo}") ?></p>
    <button type="button" class="btn btn-sm btn-link" data-pedir-aviso hidden><?= $v->t('pomodoro.cronometro.pedir_aviso') ?></button>
</div>
