<?php
/**
 * Verdandi · a pausa curta ou o descanso longo.
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $pausa
 * @var string $agora
 */
$nome = $v->tCru('pomodoro.pausa.' . $pausa['tipo']);
$v->definirTitulo($nome);
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'verdandi', 'nome' => $v->e($nome) . ' ' . $v->conceito('descanso')]);
$passouMuito = strtotime($agora) - strtotime($pausa['fim_previsto']) > 1800;
?>
<section class="urdi-cartao text-center">
    <p><?= $v->t("pomodoro.pausa.{$pausa['tipo']}_texto") ?></p>
    <?= $v->montar('pomodoro/_cronometro', ['tipo' => 'pausa', 'tempo' => $pausa, 'agora' => $agora]) ?>
    <div class="d-flex flex-wrap justify-content-center gap-2">
        <form method="post" data-api="/app/v1/pomodoro/pausa/encerrar">
            <?php if ($passouMuito): ?>
                <label for="fim" class="form-label"><?= $v->t('pomodoro.pausa.voltei_as') ?></label>
                <input type="datetime-local" class="form-control mb-2" id="fim" name="fim" data-tipo="opcional" min="<?= substr($pausa['inicio'], 0, 16) ?>" max="<?= substr($agora, 0, 16) ?>">
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.pausa.encerrar') ?></button>
        </form>
        <form method="post" data-api="/app/v1/pomodoro/pausa/estender">
            <button type="submit" name="minutos" data-tipo="numero" value="5" class="btn btn-outline-secondary"><?= $v->t('pomodoro.mais_minutos', ['n' => 5]) ?></button>
        </form>
    </div>
</section>
