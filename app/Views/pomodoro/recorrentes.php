<?php
/**
 * Ações Recorrentes: entram sozinhas no 1º bloco do dia, na ordem daqui.
 * @var App\Suporte\Visao\Visao $v
 * @var list<array<string, mixed>> $recorrentes
 * @var list<string> $energias
 * @var array<string, mixed>|null $bloco
 * @var array<string, mixed>|null $pausa
 * @var string $agora
 */
$v->definirTitulo($v->tCru('pomodoro.tela.recorrentes'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'skuld', 'nome' => $v->t('pomodoro.tela.recorrentes') . ' ' . $v->conceito('acoes_recorrentes')]);
echo $v->montar('pomodoro/_em_curso', ['bloco' => $bloco, 'pausa' => $pausa, 'agora' => $agora]);
$ids = array_column($recorrentes, 'id');
$trocar = static function (int $a, int $b) use ($ids): array {
    [$ids[$a], $ids[$b]] = [$ids[$b], $ids[$a]];
    return $ids;
};
$sem = ['semanaAtual' => null, 'vetores' => [], 'energias' => $energias];
?>
<form method="post" data-api="/app/v1/pomodoro/recorrentes" data-foco="nova-recorrente" class="mb-3">
    <label for="nova-recorrente" class="form-label"><?= $v->t('pomodoro.recorrentes.nova') ?></label>
    <div class="d-flex gap-2">
        <input type="text" id="nova-recorrente" name="texto" class="form-control" maxlength="500" required autocomplete="off" placeholder="<?= $v->t('pomodoro.recorrentes.exemplo') ?>">
        <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.acao.criar') ?></button>
    </div>
    <details class="mt-2"><summary class="small"><?= $v->t('pomodoro.recorrentes.mais_campos') ?></summary>
        <div class="pt-2"><?= $v->montar('pomodoro/_campos_acao', ['prefixo' => 'recorrente'] + $sem) ?></div></details>
</form>

<?php if ($recorrentes === []): ?>
    <?= $v->montar('pomodoro/_vazio', ['chave' => 'recorrentes', 'conceito' => 'acoes_recorrentes']) ?>
<?php else: ?>
    <ul class="urdi-acoes">
        <?php foreach ($recorrentes as $n => $r): $id = (int) $r['id']; $codigo = $r['item'] === null ? '' : $v->codigo($r['item']); ?>
            <li class="urdi-acao<?= $r['ativa'] ? '' : ' urdi-acao--repouso' ?>">
                <span id="recorrente-<?= $id ?>" translate="no"><?= $v->e($r['texto']) ?></span>
                <div class="small text-body-secondary urdi-acao__sinais">
                    <?php if (!$r['ativa']): ?><span><?= $v->t('pomodoro.recorrentes.em_repouso') ?></span><?php endif; ?>
                    <?php if ($r['energia'] !== null): ?><span><?= $v->t('pomodoro.energia.' . $r['energia']) ?></span><?php endif; ?>
                    <?php if ($r['item'] !== null): ?><span translate="no"><?= $codigo !== '' ? $codigo . ' · ' : '' ?><?= $v->e($r['item']['nome']) ?></span><?php endif; ?>
                </div>
                <div class="urdi-acao__acoes">
                    <?php foreach (['subir' => $n - 1, 'descer' => $n + 1] as $sentido => $outro): if (!isset($ids[$outro])) { continue; } ?>
                        <form method="post" data-metodo="PUT" data-api="/app/v1/pomodoro/recorrentes/ordem">
                            <?php foreach ($trocar($n, $outro) as $x): ?><input type="hidden" name="acoes[]" data-tipo="numero" value="<?= (int) $x ?>"><?php endforeach; ?>
                            <button type="submit" class="btn btn-sm btn-outline-secondary" aria-describedby="recorrente-<?= $id ?>"><?= $v->t("pomodoro.recorrentes.{$sentido}") ?></button>
                        </form>
                    <?php endforeach; ?>
                    <form method="post" data-metodo="PATCH" data-api="/app/v1/pomodoro/recorrentes/<?= $id ?>">
                        <button type="submit" name="ativa" data-tipo="booleano" value="<?= $r['ativa'] ? '0' : '1' ?>" class="btn btn-sm btn-outline-secondary" aria-describedby="recorrente-<?= $id ?>"><?= $r['ativa'] ? $v->t('pomodoro.recorrentes.desativar') : $v->t('pomodoro.recorrentes.ativar') ?></button>
                    </form>
                    <details id="editar-<?= $id ?>">
                        <summary class="btn btn-sm btn-link" aria-describedby="recorrente-<?= $id ?>"><?= $v->t('pomodoro.acao.editar') ?></summary>
                        <form method="post" data-metodo="PATCH" data-api="/app/v1/pomodoro/recorrentes/<?= $id ?>" class="urdi-acao__gaveta">
                            <label class="form-label" for="texto-<?= $id ?>"><?= $v->t('pomodoro.acao.texto') ?></label>
                            <input type="text" class="form-control mb-3" id="texto-<?= $id ?>" name="texto" maxlength="500" required value="<?= $v->e($r['texto']) ?>">
                            <?= $v->montar('pomodoro/_campos_acao', ['prefixo' => 'editar-' . $id . '-r', 'acao' => $r] + $sem) ?>
                            <button type="submit" class="btn btn-sm btn-primary mt-3"><?= $v->t('pomodoro.gravar') ?></button>
                        </form>
                    </details>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
