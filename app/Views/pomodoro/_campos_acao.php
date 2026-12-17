<?php
/**
 * Os campos opcionais de uma ação: item da esteira, energia e vetores.
 * @var App\Suporte\Visao\Visao $v
 * @var string $prefixo para os ids
 * @var list<string> $energias
 * @var array<string, mixed>|null $acao os valores atuais, ao editar
 * @var array<string, mixed>|null $semanaAtual nulo também quando não há vetores a oferecer
 * @var list<array<string, mixed>> $vetores
 */
$acao ??= null;
$ligados = array_map(static fn (array $x) => $x['tipo'] . ':' . $x['id'], $acao['vetores'] ?? []);
$opcoes = $semanaAtual === null ? [] : ['ms:' . $semanaAtual['meta_id'] => [$v->tCru('pomodoro.conceito.ms'), $semanaAtual['texto']]];
foreach ($vetores as $x) {
    $opcoes[$x['tipo'] . ':' . $x['id']] = [$x['tipo'] === 'uc' ? $v->tCru('pomodoro.conceito.uc') : $v->tCru('pomodoro.vetores.atv', ['n' => $x['ordem']]), $x['texto']];
}
// Ao editar, "vazio" tira a ligação; ao criar, o campo vazio não vai (e a energia pode ser herdada).
$vazio = $acao === null ? 'opcional' : 'nulo';
?>
<div class="row g-3">
    <div class="col-sm-6">
        <label class="form-label" for="<?= $prefixo ?>-item"><?= $v->t('pomodoro.acao.item') ?></label>
        <input type="text" class="form-control" id="<?= $prefixo ?>-item" name="item" data-tipo="<?= $vazio ?>" maxlength="40" autocomplete="off"
               value="<?= isset($acao['item']) ? $v->e($acao['item']['codigo_fragmentado']) : '' ?>" aria-describedby="<?= $prefixo ?>-item-ajuda">
        <div class="form-text" id="<?= $prefixo ?>-item-ajuda"><?= $v->t('pomodoro.acao.item_ajuda') ?></div>
    </div>
    <div class="col-sm-6">
        <label class="form-label" for="<?= $prefixo ?>-energia"><?= $v->t('pomodoro.conceito.energia') ?></label> <?= $v->conceito('energia') ?>
        <select class="form-select" id="<?= $prefixo ?>-energia" name="energia" data-tipo="<?= $vazio ?>">
            <option value=""><?= $v->t('pomodoro.energia.sem') ?></option>
            <?php foreach ($energias as $nivel): ?>
                <option value="<?= $nivel ?>"<?= ($acao['energia'] ?? null) === $nivel ? ' selected' : '' ?>><?= $v->t('codigo.energia.' . $nivel) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</div>
<?php /* Ligações com vetores de outros dias não aparecem como opção, mas continuam valendo. */ ?>
<?php foreach (array_diff($ligados, array_keys($opcoes)) as $valor): ?>
    <input type="hidden" name="vetores[]" data-tipo="vetor" value="<?= $valor ?>">
<?php endforeach; ?>
<?php if ($opcoes !== []): ?>
    <fieldset class="mt-3">
        <legend class="form-label fs-6"><?= $v->t('pomodoro.acao.vetores') ?></legend>
        <?php foreach ($opcoes as $valor => [$rotulo, $texto]): ?>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="vetores[]" data-tipo="vetor" id="<?= $prefixo . '-' . str_replace(':', '-', $valor) ?>" value="<?= $valor ?>"<?= in_array($valor, $ligados, true) ? ' checked' : '' ?>>
                <label class="form-check-label" for="<?= $prefixo . '-' . str_replace(':', '-', $valor) ?>"><?= $v->e($rotulo) ?>: <span translate="no"><?= $v->e($texto) ?></span></label>
            </div>
        <?php endforeach; ?>
    </fieldset>
<?php endif; ?>
