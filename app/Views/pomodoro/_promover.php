<?php
/**
 * Promoção do ROE para a esteira: vira tarefa (pede o item dono) ou projeto (pede a área).
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $acao
 * @var list<array<string, mixed>> $itens
 * @var list<array<string, mixed>> $areas
 */
$id = (int) $acao['id'];
$opcoes = ['tarefa' => ['item', $itens], 'projeto' => ['area', $areas]];
?>
<details id="promover-<?= $id ?>">
    <summary class="btn btn-sm btn-link" aria-describedby="acao-texto-<?= $id ?>"><?= $v->t('pomodoro.roe.promover') ?></summary>
    <div class="urdi-acao__gaveta">
        <p class="small mb-2"><?= $v->t('pomodoro.roe.promover_ajuda') ?> <?= $v->conceito('promocao') ?></p>
        <?php foreach ($opcoes as $tipo => [$campo, $lista]): ?>
            <?php if ($lista === []): ?>
                <p class="small text-body-secondary"><?= $v->t("pomodoro.roe.sem_{$campo}") ?></p>
            <?php else: ?>
                <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/promover" data-recado="<?= $v->t("pomodoro.roe.virou_{$tipo}") ?>" class="mb-2">
                    <input type="hidden" name="tipo" value="<?= $tipo ?>">
                    <label class="form-label small" for="<?= $tipo . '-' . $id ?>"><?= $v->t("pomodoro.roe.{$campo}") ?></label>
                    <div class="d-flex gap-2">
                        <select class="form-select form-select-sm" id="<?= $tipo . '-' . $id ?>" name="<?= $campo ?>" required>
                            <option value=""><?= $v->t('pomodoro.roe.escolha') ?></option>
                            <?php foreach ($lista as $x): $codigo = $v->codigo($x); ?>
                                <option value="#<?= (int) $x['codigo'] ?>" translate="no"><?= $codigo !== '' ? $codigo . ' · ' : '' ?><?= $v->e($x['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap"><?= $v->t("pomodoro.roe.fazer_{$tipo}") ?></button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</details>
