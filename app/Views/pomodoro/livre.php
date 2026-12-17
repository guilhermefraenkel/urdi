<?php
/**
 * Verdandi · nada em curso: a pausa depois do bloco ou o próximo bloco, sem pressa.
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed>|null $ultimo
 * @var bool $pausaPossivel
 * @var array<string, mixed>|null $bloco
 */
$v->definirTitulo($v->tCru('pomodoro.tela.agora'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'verdandi', 'nome' => $v->t('pomodoro.tela.agora')]);
?>
<section class="urdi-cartao">
    <?php if ($pausaPossivel): ?>
        <h2 class="h5"><?= $v->t('pomodoro.livre.bloco_fechado') ?></h2>
        <?php if ($ultimo['sem_movimento']): ?><p><?= $v->t('pomodoro.fechamento.sem_movimento') ?> <?= $v->conceito('bloco_sem_movimento') ?></p><?php endif; ?>
        <p><?= $v->t('pomodoro.livre.hora_da_pausa') ?></p>
    <?php else: ?>
        <p><?= $v->t('pomodoro.livre.nada_em_curso') ?></p>
    <?php endif; ?>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($pausaPossivel): ?>
            <form method="post" data-api="/app/v1/pomodoro/pausa/iniciar"><button type="submit" class="btn btn-primary btn-lg"><?= $v->t('pomodoro.pausa.iniciar') ?></button></form>
        <?php endif; ?>
        <form method="post" data-api="/app/v1/pomodoro/bloco/programar" data-ir="/pomodoro/programar">
            <button type="submit" class="btn btn-lg <?= $pausaPossivel ? 'btn-outline-secondary' : 'btn-primary' ?>"><?= $bloco === null ? $v->t('pomodoro.inicio.programar.botao') : $v->t('pomodoro.inicio.programando.botao') ?></button>
        </form>
        <a class="btn btn-link btn-lg" href="/pomodoro/resumo"><?= $v->titulo('skald', null, false) ?></a>
    </div>
</section>
