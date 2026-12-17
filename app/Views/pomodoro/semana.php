<?php
/**
 * Planejamento semanal: o desfecho da {MS} anterior e a desta semana (regra 1).
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed>|null $semana
 * @var array<string, mixed>|null $a_avaliar
 * @var array<string, mixed>|null $mantida
 * @var string $inicioDaSemana
 */
$v->definirTitulo($v->tCru('pomodoro.tela.semana'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'skuld', 'nome' => $v->t('pomodoro.tela.semana') . ' ' . $v->conceito('ms')]);
?>
<?php if ($a_avaliar !== null && $semana === null): ?>
    <section class="urdi-cartao" aria-labelledby="sec-anterior">
        <h2 id="sec-anterior" class="h5"><?= $v->t('pomodoro.semana.anterior') ?></h2>
        <p class="small text-body-secondary mb-1"><?= $v->t('pomodoro.semana.de') ?> <?= $v->dia($a_avaliar['inicio'], 'longa') ?></p>
        <blockquote class="fs-5" translate="no"><?= $v->e($a_avaliar['texto']) ?></blockquote>
        <p><?= $v->t('pomodoro.semana.como_foi') ?></p>
        <form method="post" data-api="/app/v1/pomodoro/semana/avaliar" class="d-flex flex-wrap gap-2">
            <?php foreach (['concluida', 'mantida', 'abandonada'] as $desfecho): ?>
                <button type="submit" name="desfecho" value="<?= $desfecho ?>" class="btn btn-outline-primary"><?= $v->t("codigo.desfecho.{$desfecho}") ?></button>
            <?php endforeach; ?>
        </form>
        <p class="form-text mb-0"><?= $v->t('pomodoro.semana.desfechos') ?></p>
    </section>
<?php elseif ($semana !== null): ?>
    <section class="urdi-cartao">
        <h2 class="h5"><?= $v->t('pomodoro.semana.esta') ?></h2>
        <blockquote class="fs-5" translate="no"><?= $v->e($semana['texto']) ?></blockquote>
        <p class="mb-0"><a href="/pomodoro/dia"><?= $v->t('pomodoro.semana.ir_ao_dia') ?></a></p>
    </section>
<?php else: ?>
    <section class="urdi-cartao">
        <h2 class="h5"><?= $v->t('pomodoro.semana.esta') ?></h2>
        <p class="small text-body-secondary"><?= $v->t('pomodoro.semana.de') ?> <?= $v->dia($inicioDaSemana, 'longa') ?></p>
        <?php if ($mantida !== null): ?>
            <blockquote class="fs-5" translate="no"><?= $v->e($mantida['texto']) ?></blockquote>
            <form method="post" data-api="/app/v1/pomodoro/semana">
                <input type="hidden" name="manter" value="1" data-tipo="booleano">
                <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.semana.seguir') ?></button>
            </form>
            <form method="post" data-api="/app/v1/pomodoro/semana/avaliar" class="mt-2">
                <button type="submit" name="desfecho" value="abandonada" class="btn btn-sm btn-link px-0"><?= $v->t('pomodoro.semana.trocar') ?></button>
            </form>
        <?php else: ?>
            <form method="post" data-api="/app/v1/pomodoro/semana">
                <label class="form-label" for="ms"><?= $v->t('pomodoro.semana.campo') ?></label>
                <input type="text" class="form-control form-control-lg mb-2" id="ms" name="texto" maxlength="500" required autocomplete="off" aria-describedby="ms-ajuda">
                <p id="ms-ajuda" class="form-text"><?= $v->t('pomodoro.semana.ajuda') ?></p>
                <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.semana.definir') ?></button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
