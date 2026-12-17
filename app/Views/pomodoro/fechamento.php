<?php
/**
 * Verdandi · fechamento do bloco: cada ação programada que ficou recebe Andou ou Não tocada (regras 14 e 15).
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $bloco
 * @var list<string> $energias
 */
$v->definirTitulo($v->tCru('pomodoro.fechamento.titulo'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'verdandi', 'nome' => $v->t('pomodoro.fechamento.titulo')]);
$programadas = array_filter($bloco['acoes'], static fn (array $a) => $a['origem'] === 'programada' && in_array($a['lugar'], ['bloco', 'concluida'], true));
$fugas = array_filter($bloco['acoes'], static fn (array $a) => $a['origem'] === 'fuga' && $a['lugar'] === 'bloco');
$faltam = count(array_filter($programadas, static fn (array $a) => $a['marca'] === null));
$andou = array_filter($programadas, static fn (array $a) => in_array($a['marca'], ['concluida', 'andou'], true));
?>
<div data-mostra-acoes>
<p><?= $v->t('pomodoro.fechamento.encerrado.' . $bloco['encerramento']) ?></p>
<section class="urdi-cartao" aria-labelledby="sec-marcas">
    <h2 id="sec-marcas" class="h5"><?= $v->t('pomodoro.fechamento.como_ficou') ?></h2>
    <p class="small text-body-secondary"><?= $v->t('codigo.marca.andou') ?> <?= $v->conceito('andou') ?> · <?= $v->t('codigo.marca.nao_tocada') ?> <?= $v->conceito('nao_tocada') ?></p>
    <?php if ($programadas === []): ?><p><?= $v->t('pomodoro.execucao.sem_programadas') ?></p><?php endif; ?>
    <ul class="urdi-acoes">
        <?php foreach ($programadas as $acao): $id = (int) $acao['id']; ?>
            <li class="urdi-acao">
                <p class="mb-1" id="acao-texto-<?= $id ?>" translate="no"><?= $v->e($acao['texto']) ?></p>
                <div class="urdi-acao__acoes">
                    <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/marcar" class="d-flex flex-wrap gap-2">
                        <?php foreach (['concluida', 'andou', 'nao_tocada'] as $marca): $atual = $acao['marca'] === $marca; ?>
                            <button type="submit" name="marca" value="<?= $marca ?>" aria-pressed="<?= $atual ? 'true' : 'false' ?>" class="btn btn-sm <?= $atual ? 'btn-primary' : 'btn-outline-secondary' ?>" aria-describedby="acao-texto-<?= $id ?>"><?= $v->t("codigo.marca.{$marca}") ?></button>
                        <?php endforeach; ?>
                    </form>
                    <?php if ($acao['marca'] === null): ?>
                        <details id="desdobrar-<?= $id ?>">
                            <summary class="btn btn-sm btn-link" aria-describedby="acao-texto-<?= $id ?>"><?= $v->t('pomodoro.acao.desdobrar') ?></summary>
                            <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/desdobrar" data-recado="<?= $v->t('pomodoro.acao.desdobrada') ?>" data-desfazer class="urdi-acao__gaveta">
                                <label class="form-label small" for="filhas-<?= $id ?>"><?= $v->t('pomodoro.acao.filhas') ?></label>
                                <textarea class="form-control mb-2" id="filhas-<?= $id ?>" name="filhas" data-tipo="linhas" rows="3" required></textarea>
                                <button type="submit" class="btn btn-sm btn-primary"><?= $v->t('pomodoro.acao.desdobrar') ?></button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($fugas !== []): ?>
        <p class="mb-1"><?= $v->t('pomodoro.fechamento.fugas', ['n' => count($fugas)]) ?> <?= $v->conceito('fuga') ?></p>
        <ul><?php foreach ($fugas as $acao): ?><li translate="no"><?= $v->e($acao['texto']) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <?php if ($faltam > 0): ?>
        <p class="mb-0"><?= $v->t('pomodoro.fechamento.faltam', ['n' => $faltam]) ?></p>
    <?php else: ?>
        <p><?php if ($andou === []): ?><?= $v->t('pomodoro.fechamento.sem_movimento') ?> <?= $v->conceito('bloco_sem_movimento') ?><?php else: ?><?= $v->t('pomodoro.fechamento.andaram', ['n' => count($andou)]) ?><?php endif; ?></p>
        <form method="post" data-api="/app/v1/pomodoro/bloco/fechar">
            <button type="submit" class="btn btn-primary btn-lg"><?= $v->t('pomodoro.fechamento.fechar') ?></button>
        </form>
    <?php endif; ?>
</section>
</div>
