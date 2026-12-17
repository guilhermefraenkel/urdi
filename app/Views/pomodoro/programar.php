<?php
/**
 * Programação do bloco, passo a passo (regra 8), com os vetores e o bloco sempre à vista.
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed>|null $bloco
 * @var array<string, mixed>|null $pausa
 * @var string $agora
 * @var string $hoje
 * @var list<array<string, mixed>> $triagem
 * @var list<string> $passos
 * @var string $passo
 * @var list<array<string, mixed>> $lista
 * @var array<string, mixed>|null $fila
 * @var string|null $energia
 * @var list<string> $energias
 * @var array<string, mixed>|null $semanaAtual
 * @var list<array<string, mixed>> $vetores
 */
$v->definirTitulo($v->tCru('pomodoro.tela.programar'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'skuld', 'nome' => $v->t('pomodoro.tela.programar')]);
echo $v->montar('pomodoro/_em_curso', ['bloco' => $bloco, 'pausa' => $pausa, 'agora' => $agora]);
?>
<?php if ($bloco === null): ?>
    <section class="urdi-cartao">
        <p><?= $v->t('pomodoro.programar.convite') ?></p>
        <form method="post" data-api="/app/v1/pomodoro/bloco/programar">
            <button type="submit" class="btn btn-primary btn-lg"><?= $v->t('pomodoro.inicio.programar.botao') ?></button>
        </form>
    </section>
    <?php return; ?>
<?php endif; ?>
<?php
$cartao = static fn (array $acao, array $destinos, array $mais = []): string => $v->montar('pomodoro/_acao', ['acao' => $acao, 'destinos' => $destinos, 'energias' => $energias] + $mais);
$seguinte = $passos[array_search($passo, $passos, true) + 1] ?? null;
$sinais = ['triagem' => 'triagem', 'recorrentes' => 'acoes_recorrentes', 'backlog' => 'backlog', 'roe' => 'roe'];
// O que já está na lista do passo não aparece de novo na coluna do bloco.
$noBloco = array_filter($bloco['acoes'], static fn (array $a) => $a['lugar'] === 'bloco' && !in_array($a['id'], array_column($lista, 'id'), true));
?>
<div data-mostra-acoes>
<?= $v->montar('pomodoro/_vetores', ['semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?>

<?php if ($bloco['data'] !== $hoje): ?>
    <form method="post" data-api="/app/v1/pomodoro/bloco/programar" class="urdi-cartao mt-3">
        <p class="mb-2"><?= $v->t('pomodoro.programar.de_outro_dia') ?></p>
        <button type="submit" class="btn btn-sm btn-outline-primary"><?= $v->t('pomodoro.programar.trazer_para_hoje') ?></button>
    </form>
<?php endif; ?>

<ol class="urdi-passos" aria-label="<?= $v->t('pomodoro.programar.passos') ?>">
    <?php foreach ($passos as $nome): ?>
        <li<?= $nome === $passo ? ' aria-current="step"' : '' ?>>
            <?php if ($triagem === [] && $nome !== $passo): ?><a href="/pomodoro/programar?passo=<?= $nome ?>"><?= $v->t("pomodoro.programar.{$nome}.titulo") ?></a>
            <?php else: ?><span><?= $v->t("pomodoro.programar.{$nome}.titulo") ?></span><?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>

<div class="row g-4">
    <section class="col-lg-7" aria-labelledby="passo-titulo">
        <h2 id="passo-titulo" class="h5"><?= $v->t("pomodoro.programar.{$passo}.titulo") ?> <?= isset($sinais[$passo]) ? $v->conceito($sinais[$passo]) : '' ?></h2>
        <p><?= $v->t("pomodoro.programar.{$passo}.texto") ?></p>
        <?php if (in_array($passo, ['backlog', 'fila', 'roe'], true)): ?>
            <?= $v->montar('pomodoro/_energia', ['energias' => $energias, 'energia' => $energia, 'endereco' => '/pomodoro/programar?passo=' . $passo]) ?>
        <?php endif; ?>

        <?php if ($passo === 'fila' && $fila['dados'] !== []): ?>
            <ul class="urdi-acoes">
                <?php foreach ($fila['dados'] as $entrada): $dono = $entrada['tipo'] === 'rotina' ? $entrada['ac'] : $entrada['item']; $codigo = $v->codigo($entrada); $n = (int) $entrada['codigo']; ?>
                    <li class="urdi-acao">
                        <p class="mb-1" id="fila-<?= $n ?>" translate="no"><?= $v->e($entrada['texto'] ?? $entrada['nome']) ?>
                            <span class="small text-body-secondary d-block"><?= $codigo !== '' ? $codigo . ' · ' : '' ?><?= $v->e($dono['nome']) ?><?php if (($entrada['energia'] ?? null) !== null): ?> · <span translate="yes"><?= $v->t('pomodoro.energia.' . $entrada['energia']) ?></span><?php endif; ?></span></p>
                        <form method="post" data-api="/app/v1/pomodoro/acoes" data-recado="<?= $v->t('pomodoro.acao.no_bloco') ?>" data-desfazer data-foco="micro-<?= $n ?>" class="d-flex gap-2">
                            <input type="hidden" name="item" value="#<?= $n ?>">
                            <label class="visually-hidden" for="micro-<?= $n ?>"><?= $v->t('pomodoro.programar.fila.micro') ?></label>
                            <input type="text" class="form-control form-control-sm" id="micro-<?= $n ?>" name="texto" maxlength="500" required autocomplete="off" placeholder="<?= $v->t('pomodoro.programar.fila.micro') ?>" aria-describedby="fila-<?= $n ?>">
                            <button type="submit" class="btn btn-sm btn-outline-primary"><?= $v->t('pomodoro.acao.criar') ?></button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($fila['alem'] > 0): ?>
                <a href="/pomodoro/programar?passo=fila&amp;tudo=1<?= $energia !== null ? '&amp;energia=' . $energia : '' ?>"><?= $v->t('pomodoro.programar.fila.ver_tudo', ['n' => $fila['alem']]) ?></a>
            <?php endif; ?>
        <?php elseif ($lista === []): ?>
            <p class="urdi-vazio"><?= $v->t("pomodoro.programar.{$passo}.vazio") ?></p>
        <?php else: ?>
            <ul class="urdi-acoes">
                <?php foreach ($lista as $acao): ?>
                    <?= match ($passo) {
                        'triagem' => $cartao($acao, ['bloco', 'backlog_dia', 'roe', 'descartada'], ['triar' => true]),
                        'recorrentes' => $cartao($acao, ['descartada'], ['descarte' => 'pomodoro.programar.recorrentes.hoje_nao']),
                        default => $cartao($acao, ['bloco']),
                    } ?>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($triagem === [] && $seguinte !== null): ?>
            <a class="btn btn-primary mt-3" href="/pomodoro/programar?passo=<?= $seguinte ?>"><?= $v->t('pomodoro.programar.seguinte', ['passo' => $v->tCru("pomodoro.programar.{$seguinte}.titulo")]) ?></a>
        <?php endif; ?>
    </section>

    <section class="col-lg-5" aria-labelledby="sec-bloco">
        <div class="urdi-cartao">
            <h2 id="sec-bloco" class="h5"><?= $v->t('pomodoro.programar.bloco', ['n' => $bloco['sequencia_no_dia']]) ?></h2>
            <?php if ($triagem !== []): ?>
                <p><?= $v->t('pomodoro.programar.faltam', ['n' => count($triagem)]) ?></p>
            <?php else: ?>
                <?= $v->montar('pomodoro/_nova_acao', ['lugar' => 'bloco', 'energias' => $energias, 'semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?>
            <?php endif; ?>
            <?php if ($noBloco !== []): ?>
                <ul class="urdi-acoes">
                    <?php foreach ($noBloco as $acao): ?><?= $cartao($acao, ['backlog_dia', 'roe', 'descartada']) ?><?php endforeach; ?>
                </ul>
            <?php elseif ($lista === []): ?>
                <p class="text-body-secondary"><?= $v->t('pomodoro.programar.bloco_vazio') ?></p>
            <?php endif; ?>
            <?php if ($triagem === [] && $pausa === null): ?>
                <form method="post" data-api="/app/v1/pomodoro/bloco/iniciar" data-ir="/pomodoro/agora" class="mt-3">
                    <button type="submit" class="btn <?= $seguinte === null ? 'btn-primary' : 'btn-outline-primary' ?> btn-lg w-100"><?= $v->t('pomodoro.programar.iniciar') ?></button>
                </form>
            <?php endif; ?>
        </div>
    </section>
</div>
</div>
