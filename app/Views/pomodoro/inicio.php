<?php
/**
 * A porta do Pomodoro: um próximo passo só, os vetores do dia e o caminho para as três Nornas.
 * @var App\Suporte\Visao\Visao $v
 * @var string $proximo
 * @var list<array<string, mixed>> $blocosDeHoje
 * @var string|null $ontem
 * @var string $hoje
 * @var array<string, mixed>|null $semanaAtual
 * @var list<array<string, mixed>> $vetores
 */
$v->definirTitulo($v->tCru('pomodoro.nome'));
$destinos = ['em_execucao' => 'agora', 'fechando' => 'agora', 'pausa' => 'agora', 'semana' => 'semana', 'dia' => 'dia', 'programando' => 'programar'];
$secoes = [
    'skuld' => ['semana', 'dia', 'programar', 'backlog', 'roe', 'recorrentes'],
    'verdandi' => ['agora'],
    'urd' => ['resumo', 'relatorios'],
];
?>
<h1 class="h3 mb-1"><?= $v->t('pomodoro.nome') ?></h1>
<p class="text-body-secondary"><?= $v->dia($hoje) ?></p>

<section class="urdi-cartao mb-4" aria-labelledby="proximo">
    <h2 id="proximo" class="h5"><?= $v->t("pomodoro.inicio.{$proximo}.titulo") ?></h2>
    <p><?= $v->t("pomodoro.inicio.{$proximo}.texto") ?></p>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($proximo === 'programar'): ?>
            <form method="post" data-api="/app/v1/pomodoro/bloco/programar" data-ir="/pomodoro/programar">
                <button type="submit" class="btn btn-primary btn-lg"><?= $v->t('pomodoro.inicio.programar.botao') ?></button>
            </form>
        <?php else: ?>
            <a class="btn btn-primary btn-lg" href="/pomodoro/<?= $destinos[$proximo] ?>"><?= $v->t("pomodoro.inicio.{$proximo}.botao") ?></a>
        <?php endif; ?>
        <?php if ($proximo === 'semana' || $proximo === 'dia'): ?>
            <form method="post" data-api="/app/v1/pomodoro/bloco/programar" data-ir="/pomodoro/programar">
                <button type="submit" class="btn btn-outline-secondary btn-lg"><?= $v->t('pomodoro.inicio.ir_direto') ?></button>
            </form>
        <?php endif; ?>
        <?php if ($ontem !== null): ?>
            <a class="btn btn-link btn-lg" href="/pomodoro/resumo?data=<?= $v->e($ontem) ?>"><?= $v->t('pomodoro.inicio.ver_ontem') ?></a>
        <?php endif; ?>
    </div>
    <?php if ($blocosDeHoje !== []): ?>
        <p class="small text-body-secondary mt-3 mb-0"><?= $v->t('pomodoro.inicio.blocos_hoje', ['n' => count($blocosDeHoje)]) ?></p>
    <?php endif; ?>
</section>

<?= $v->montar('pomodoro/_vetores', ['semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?>

<div class="row g-4 mt-1">
    <?php foreach ($secoes as $norna => $telas): ?>
        <section class="col-md-4">
            <h2 class="h5"><?= $v->titulo($norna) ?></h2>
            <ul class="list-unstyled">
                <?php foreach ($telas as $tela): ?>
                    <li class="py-1"><a href="/pomodoro/<?= $tela ?>"><?= $tela === 'resumo' ? $v->titulo('skald', null, false) : $v->t("pomodoro.tela.{$tela}") ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
</div>
<p><a class="small" href="/pomodoro/parametros"><?= $v->t('pomodoro.tela.parametros') ?></a></p>
