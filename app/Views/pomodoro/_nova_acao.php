<?php
/**
 * Um campo e Enter para criar uma ação; o resto fica guardado em "mais".
 * @var App\Suporte\Visao\Visao $v
 * @var string $lugar bloco | backlog_dia | roe
 * @var list<string> $energias
 * @var array<string, mixed>|null $semanaAtual
 * @var list<array<string, mixed>> $vetores
 */
?>
<form method="post" data-api="/app/v1/pomodoro/acoes" data-foco="nova-acao" class="urdi-nova mb-3">
    <input type="hidden" name="lugar" value="<?= $lugar ?>">
    <label for="nova-acao" class="form-label"><?= $v->t('pomodoro.acao.nova') ?></label>
    <div class="d-flex gap-2">
        <input type="text" id="nova-acao" name="texto" class="form-control" maxlength="500" required autocomplete="off" placeholder="<?= $v->t('pomodoro.acao.exemplo') ?>">
        <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.acao.criar') ?></button>
    </div>
    <details class="mt-2">
        <summary class="small"><?= $v->t('pomodoro.acao.mais_campos') ?></summary>
        <div class="pt-2"><?= $v->montar('pomodoro/_campos_acao', ['prefixo' => 'nova', 'energias' => $energias, 'semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?></div>
    </details>
</form>
