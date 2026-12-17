<?php
/**
 * Verdandi · execução do bloco, em modo foco: o tempo, os vetores e as ações. Nada abre sozinho aqui.
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $bloco
 * @var string $agora
 * @var list<string> $energias
 * @var array<string, mixed>|null $semanaAtual
 * @var list<array<string, mixed>> $vetores
 */
$v->definirTitulo($v->tCru('pomodoro.execucao.titulo', ['n' => $bloco['sequencia_no_dia']]));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'verdandi', 'nome' => $v->t('pomodoro.execucao.titulo', ['n' => $bloco['sequencia_no_dia']])]);
$programadas = $fugas = [];
foreach ($bloco['acoes'] as $acao) {
    if ($acao['lugar'] === 'bloco' || $acao['lugar'] === 'concluida') {
        $acao['origem'] === 'fuga' ? $fugas[] = $acao : $programadas[] = $acao;
    }
}
$cartao = static fn (array $acao, array $destinos, string $antes = ''): string => $v->montar('pomodoro/_acao', ['acao' => $acao, 'destinos' => $destinos, 'energias' => $energias, 'antes' => $antes, 'recolher' => true]);
// Um bloco esquecido aberto aceita a hora em que a pessoa parou.
$passouMuito = strtotime($agora) - strtotime($bloco['fim_previsto']) > 1800;
?>
<div data-mostra-acoes>
<section class="urdi-cartao text-center">
    <?= $v->montar('pomodoro/_cronometro', ['tipo' => 'bloco', 'tempo' => $bloco, 'agora' => $agora]) ?>
    <div class="d-flex flex-wrap justify-content-center gap-2">
        <form method="post" data-api="/app/v1/pomodoro/bloco/encerrar">
            <?php if ($passouMuito): ?>
                <label for="fim" class="form-label"><?= $v->t('pomodoro.execucao.parei_as') ?></label>
                <input type="datetime-local" class="form-control mb-2" id="fim" name="fim" data-tipo="opcional" min="<?= substr($bloco['inicio'], 0, 16) ?>" max="<?= substr($agora, 0, 16) ?>">
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.execucao.encerrar') ?></button>
        </form>
        <form method="post" data-api="/app/v1/pomodoro/bloco/estender" class="d-flex gap-2">
            <?php foreach ([5, 10] as $minutos): ?>
                <button type="submit" name="minutos" data-tipo="numero" value="<?= $minutos ?>" class="btn btn-outline-secondary"><?= $v->t('pomodoro.mais_minutos', ['n' => $minutos]) ?></button>
            <?php endforeach; ?>
        </form>
    </div>
</section>

<div class="mt-3"><?= $v->montar('pomodoro/_vetores', ['semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?></div>

<section class="mt-4" aria-labelledby="sec-programadas">
    <h2 id="sec-programadas" class="h5"><?= $v->t('pomodoro.execucao.programadas') ?></h2>
    <?php if ($programadas === []): ?><p class="text-body-secondary"><?= $v->t('pomodoro.execucao.sem_programadas') ?></p><?php endif; ?>
    <ul class="urdi-acoes">
        <?php foreach ($programadas as $acao): $id = (int) $acao['id']; ?>
            <?php if ($acao['lugar'] === 'concluida'): ?>
                <li class="urdi-acao urdi-acao--concluida">
                    <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/desfazer" class="d-flex align-items-center gap-2">
                        <span class="flex-grow-1"><span aria-hidden="true">✓</span> <span class="visually-hidden"><?= $v->t('codigo.marca.concluida') ?>:</span> <span id="acao-texto-<?= $id ?>" translate="no"><?= $v->e($acao['texto']) ?></span></span>
                        <button type="submit" class="btn btn-sm btn-link" aria-describedby="acao-texto-<?= $id ?>"><?= $v->t('geral.desfazer') ?></button>
                    </form>
                </li>
            <?php else: ?>
                <?= $cartao($acao, ['backlog_dia', 'roe', 'descartada'],
                    '<form method="post" data-api="/app/v1/pomodoro/acoes/' . $id . '/marcar" data-recado="' . $v->t('pomodoro.execucao.concluida') . '" data-celebrar data-desfazer>'
                    . '<button type="submit" name="marca" value="concluida" class="urdi-concluir" aria-label="' . $v->t('pomodoro.execucao.concluir', ['texto' => $acao['texto']]) . '"></button></form>') ?>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
    <details id="incluir"><summary class="small"><?= $v->t('pomodoro.execucao.incluir') ?></summary>
        <div class="pt-2"><?= $v->montar('pomodoro/_nova_acao', ['lugar' => 'bloco', 'energias' => $energias, 'semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?></div></details>
</section>

<?php if ($fugas !== []): ?>
    <section class="mt-4" aria-labelledby="sec-fugas">
        <h2 id="sec-fugas" class="h5"><?= $v->t('pomodoro.execucao.fugas') ?> <?= $v->conceito('fuga') ?></h2>
        <p class="small text-body-secondary"><?= $v->t('pomodoro.execucao.fugas_texto') ?></p>
        <ul class="urdi-acoes"><?php foreach ($fugas as $acao): ?><?= $cartao($acao, ['bloco', 'backlog_dia', 'roe', 'descartada']) ?><?php endforeach; ?></ul>
    </section>
<?php endif; ?>
</div>
