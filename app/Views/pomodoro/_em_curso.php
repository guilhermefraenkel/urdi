<?php
/**
 * Fora da tela Agora, uma faixa lembra o que está em curso (e o aviso de tempo continua valendo).
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed>|null $bloco
 * @var array<string, mixed>|null $pausa
 * @var string $agora
 */
$tipo = ($bloco['estado'] ?? null) === 'em_execucao' ? 'bloco' : ($pausa !== null ? 'pausa' : null);
if ($tipo === null && ($bloco['estado'] ?? null) !== 'fechando') {
    return;
}
$tempo = $tipo === 'bloco' ? $bloco : $pausa;
?>
<div class="urdi-cartao urdi-em-curso mb-3"<?php if ($tipo !== null): ?> data-cronometro data-fim="<?= $v->e($tempo['fim_previsto']) ?>" data-agora="<?= $v->e($agora) ?>" data-chave="<?= $tipo . (int) $tempo['id'] ?>" data-aviso="<?= $v->t("pomodoro.cronometro.aviso_{$tipo}") ?>"<?php endif; ?>>
    <span><?= $v->t('pomodoro.em_curso.' . ($tipo ?? 'fechando')) ?></span>
    <?php if ($tipo !== null): ?><strong data-mostrador>--:--</strong><?php endif; ?>
    <a href="/pomodoro/agora"><?= $v->t('pomodoro.em_curso.voltar') ?></a>
</div>
