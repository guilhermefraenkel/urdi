<?php
/**
 * Urd · Skald, o resumo do dia: só o que andou, em tom de reconhecimento.
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $resumo
 * @var list<array<string, mixed>> $blocosDoDia
 * @var string $anterior
 * @var string|null $seguinte
 */
$v->definirTitulo($v->tCru('pomodoro.tela.resumo'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'urd', 'nome' => $v->titulo('skald')]);
$nConcluidas = count($resumo['concluidas']);
$nAndaram = count($resumo['andaram']);
?>
<p class="text-body-secondary"><?= $v->dia($resumo['data']) ?></p>
<section class="urdi-cartao">
    <?php if ($nConcluidas + $nAndaram === 0): ?>
        <p class="mb-0"><?= $blocosDoDia === [] ? $v->t('pomodoro.resumo.sem_blocos') : $v->t('pomodoro.resumo.sem_movimento', ['n' => count($blocosDoDia)]) ?></p>
    <?php else: ?>
        <p class="fs-5"><?= $v->t('pomodoro.resumo.frase', ['blocos' => count($blocosDoDia), 'acoes' => $nConcluidas + $nAndaram]) ?></p>
        <?php foreach (['concluidas', 'andaram'] as $grupo): if ($resumo[$grupo] === []) { continue; } ?>
            <h2 class="h6"><?= $v->t("pomodoro.resumo.{$grupo}") ?><?= $grupo === 'andaram' ? ' ' . $v->conceito('andou') : '' ?></h2>
            <ul>
                <?php foreach ($resumo[$grupo] as $acao): ?><li><a href="/pomodoro/acoes/<?= (int) $acao['id'] ?>" translate="no"><?= $v->e($acao['texto']) ?></a></li><?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
        <?php if ($resumo['itens_tocados'] !== []): ?>
            <h2 class="h6"><?= $v->t('pomodoro.resumo.itens') ?></h2>
            <ul class="mb-0"><?php foreach ($resumo['itens_tocados'] as $item): $codigo = $v->codigo($item); ?><li translate="no"><?= $codigo !== '' ? $codigo . ' · ' : '' ?><?= $v->e($item['nome']) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
    <?php endif; ?>
</section>
<nav class="d-flex gap-3 mt-3" aria-label="<?= $v->t('pomodoro.resumo.outros_dias') ?>">
    <a href="/pomodoro/resumo?data=<?= $anterior ?>"><?= $v->t('pomodoro.resumo.anterior') ?></a>
    <a href="/pomodoro/relatorios?periodo=dia&amp;data=<?= $v->e($resumo['data']) ?>"><?= $v->t('pomodoro.resumo.em_numeros') ?></a>
    <?php if ($seguinte !== null): ?><a href="/pomodoro/resumo?data=<?= $seguinte ?>"><?= $v->t('pomodoro.resumo.seguinte') ?></a><?php endif; ?>
</nav>
