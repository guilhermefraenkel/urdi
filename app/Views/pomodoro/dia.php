<?php
/**
 * Planejamento do dia: primeiro cada elemento anterior, depois a UC e as 3ATV de hoje (regras 2 e 3).
 * @var App\Suporte\Visao\Visao $v
 * @var list<array<string, mixed>> $aAvaliar
 * @var list<array<string, mixed>> $vetores
 * @var array<string, mixed>|null $semanaAtual
 * @var bool $ucOpcional
 * @var string $hoje
 */
$v->definirTitulo($v->tCru('pomodoro.tela.dia'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'skuld', 'nome' => $v->t('pomodoro.tela.dia')]);
$atuais = [];
foreach ($vetores as $vetor) {
    $atuais[$vetor['tipo'] . $vetor['ordem']] = $vetor;
}
?>
<?php if ($aAvaliar !== []): ?>
    <section class="urdi-cartao" aria-labelledby="sec-avaliar">
        <h2 id="sec-avaliar" class="h5"><?= $v->t('pomodoro.dia.antes') ?></h2>
        <p><?= $v->t('pomodoro.dia.antes_texto') ?></p>
        <ul class="urdi-acoes">
            <?php foreach ($aAvaliar as $vetor): ?>
                <li class="urdi-acao">
                    <p class="mb-1" id="vetor-<?= (int) $vetor['id'] ?>">
                        <strong><?= $vetor['tipo'] === 'uc' ? $v->t('pomodoro.conceito.uc') : $v->t('pomodoro.vetores.atv', ['n' => $vetor['ordem']]) ?></strong>
                        <span translate="no"><?= $v->e($vetor['texto']) ?></span>
                        <span class="small text-body-secondary d-block"><?= $v->dia($vetor['data'], 'longa') ?></span>
                    </p>
                    <form method="post" data-api="/app/v1/pomodoro/vetores/<?= (int) $vetor['id'] ?>/avaliar" class="d-flex flex-wrap gap-2">
                        <?php foreach (['atendi', 'parcial', 'nao_atendi'] as $avaliacao): ?>
                            <button type="submit" name="avaliacao" value="<?= $avaliacao ?>" class="btn btn-sm btn-outline-primary" aria-describedby="vetor-<?= (int) $vetor['id'] ?>"><?= $v->t("codigo.avaliacao.{$avaliacao}") ?></button>
                        <?php endforeach; ?>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php else: ?>
    <?php if ($semanaAtual !== null): ?>
        <p><strong><?= $v->t('pomodoro.conceito.ms') ?></strong> <?= $v->conceito('ms') ?> <span translate="no"><?= $v->e($semanaAtual['texto']) ?></span></p>
    <?php endif; ?>
    <section class="urdi-cartao">
        <p class="text-body-secondary"><?= $v->dia($hoje) ?></p>
        <form method="post" data-api="/app/v1/pomodoro/dia" data-sem-vazios="atividades" data-listas="atividades" data-recado="<?= $v->t('pomodoro.dia.gravado') ?>">
            <label class="form-label fw-semibold" for="uc"><?= $v->t('pomodoro.conceito.uc') ?></label> <?= $v->conceito('uc') ?>
            <input type="text" class="form-control form-control-lg" id="uc" name="uc" data-tipo="opcional" maxlength="500" autocomplete="off"
                   value="<?= $v->e($atuais['uc1']['texto'] ?? '') ?>"<?= $ucOpcional ? '' : ' required' ?> aria-describedby="uc-ajuda">
            <p id="uc-ajuda" class="form-text"><?= $ucOpcional ? $v->t('pomodoro.dia.uc_opcional') : $v->t('pomodoro.dia.uc_ajuda') ?></p>
            <fieldset class="mt-4">
                <legend class="fs-6 fw-semibold"><?= $v->t('pomodoro.conceito.atv') ?> <?= $v->conceito('atv') ?></legend>
                <?php for ($n = 0; $n < 3; $n++): $atual = $atuais['atv' . ($n + 1)] ?? null; ?>
                    <div class="mb-3">
                        <label class="visually-hidden" for="atv-<?= $n ?>"><?= $v->t('pomodoro.vetores.atv', ['n' => $n + 1]) ?></label>
                        <input type="text" class="form-control" id="atv-<?= $n ?>" name="atividades[<?= $n ?>][texto]" maxlength="500" autocomplete="off" value="<?= $v->e($atual['texto'] ?? '') ?>">
                        <div class="form-check mt-1">
                            <input class="form-check-input" type="checkbox" id="atv-<?= $n ?>-uc" name="atividades[<?= $n ?>][ligada_a_uc]" data-tipo="booleano"<?= ($atual['uc_id'] ?? null) !== null ? ' checked' : '' ?>>
                            <label class="form-check-label small" for="atv-<?= $n ?>-uc"><?= $v->t('pomodoro.dia.ligada') ?></label>
                        </div>
                    </div>
                <?php endfor; ?>
            </fieldset>
            <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.dia.gravar') ?></button>
        </form>
    </section>
    <?php if ($vetores !== []): ?>
        <form method="post" data-api="/app/v1/pomodoro/bloco/programar" data-ir="/pomodoro/programar" class="mt-3">
            <button type="submit" class="btn btn-outline-primary"><?= $v->t('pomodoro.inicio.programar.botao') ?></button>
        </form>
    <?php endif; ?>
<?php endif; ?>
