<?php
/**
 * Uma ação por inteiro: editar, a árvore de partes e Muninn, o histórico.
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $acao
 * @var list<array<string, mixed>> $historico
 * @var list<string> $energias
 * @var array<string, mixed>|null $bloco
 * @var array<string, mixed>|null $pausa
 * @var string $agora
 * @var list<array<string, mixed>> $triagem
 * @var array<string, mixed>|null $semanaAtual
 * @var list<array<string, mixed>> $vetores
 */
$v->definirTitulo($acao['texto']);
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'urd', 'nome' => '<span translate="no">' . $v->e($acao['texto']) . '</span>']);
echo $v->montar('pomodoro/_em_curso', ['bloco' => $bloco, 'pausa' => $pausa, 'agora' => $agora]);
$id = (int) $acao['id'];
$aberta = in_array($acao['lugar'], ['bloco', 'backlog_dia', 'roe'], true);
$emAberto = array_filter($acao['arvore'], static fn (array $f) => !in_array($f['lugar'], ['concluida', 'descartada', 'promovida'], true));
$ramo = static function (array $partes) use (&$ramo, $v): string {
    $html = '<ul class="urdi-arvore">';
    foreach ($partes as $p) {
        $html .= '<li><a href="/pomodoro/acoes/' . (int) $p['id'] . '" translate="no">' . $v->e($p['texto']) . '</a> <span class="small text-body-secondary">'
            . ($p['filhas'] !== null ? $v->t('pomodoro.acao.andamento', $p['filhas']) : $v->t('codigo.lugar.' . $p['lugar'])) . '</span>'
            . ($p['arvore'] !== [] ? $ramo($p['arvore']) : '') . '</li>';
    }
    return $html . '</ul>';
};
$destinos = array_values(array_diff($bloco !== null && $bloco['estado'] !== 'fechando' && $triagem === [] ? ['bloco', 'backlog_dia', 'roe', 'descartada'] : ['backlog_dia', 'roe', 'descartada'], [$acao['lugar']]));
?>
<div data-mostra-acoes>
<dl class="urdi-dados">
    <dt><?= $v->t('pomodoro.acao.lugar') ?></dt><dd><?= $acao['espurgada'] ? $v->t('pomodoro.acao.espurgada') : $v->t('codigo.lugar.' . $acao['lugar']) ?></dd>
    <dt><?= $v->t('pomodoro.acao.como_nasceu') ?></dt><dd><?= $v->t('codigo.origem_inicial.' . $acao['origem_inicial']) ?></dd>
    <?php if ($acao['mae'] !== null): ?><dt><?= $v->t('pomodoro.acao.mae') ?></dt><dd><a href="/pomodoro/acoes/<?= (int) $acao['mae']['id'] ?>" translate="no"><?= $v->e($acao['mae']['texto']) ?></a></dd><?php endif; ?>
    <?php if ($acao['item'] !== null): ?><dt><?= $v->t('pomodoro.acao.item') ?></dt><dd translate="no"><?= trim($v->codigo($acao['item']) . ' ' . $v->e($acao['item']['nome'])) ?></dd><?php endif; ?>
    <?php if ($acao['promovida_para'] !== null): ?><dt><?= $v->t('pomodoro.acao.virou') ?></dt><dd translate="no"><?= trim($v->codigo($acao['promovida_para']) . ' ' . $v->e($acao['promovida_para']['nome'])) ?></dd><?php endif; ?>
</dl>

<?php if ($acao['arvore'] !== []): ?>
    <section class="urdi-cartao mb-4" aria-labelledby="sec-partes">
        <h2 id="sec-partes" class="h5"><?= $v->t('pomodoro.acao.partes') ?> <?= $v->conceito('desdobrar') ?></h2>
        <p class="small text-body-secondary"><?= $v->t('pomodoro.acao.andamento', $acao['filhas']) ?></p>
        <?= $ramo($acao['arvore']) ?>
        <?php if ($acao['lugar'] === 'desdobrada' && $emAberto === []): ?>
            <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/concluir-mae" data-recado="<?= $v->t('pomodoro.execucao.concluida') ?>" data-desfazer data-celebrar>
                <p><?= $v->t('aviso.concluir_mae', ['texto' => $acao['texto']]) ?></p>
                <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.acao.concluir_mae') ?></button>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($aberta): ?>
    <section class="urdi-cartao mb-4">
        <ul class="urdi-acoes"><?= $v->montar('pomodoro/_acao', ['acao' => $acao, 'destinos' => $destinos, 'energias' => $energias]) ?></ul>
        <details id="editar">
            <summary><?= $v->t('pomodoro.acao.editar') ?></summary>
            <form method="post" data-metodo="PATCH" data-api="/app/v1/pomodoro/acoes/<?= $id ?>" data-listas="vetores" data-recado="<?= $v->t('pomodoro.gravado') ?>" class="pt-3">
                <label class="form-label" for="texto"><?= $v->t('pomodoro.acao.texto') ?></label>
                <input type="text" class="form-control mb-3" id="texto" name="texto" maxlength="500" required value="<?= $v->e($acao['texto']) ?>">
                <?= $v->montar('pomodoro/_campos_acao', ['prefixo' => 'acao', 'acao' => $acao, 'energias' => $energias, 'semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?>
                <button type="submit" class="btn btn-primary mt-3"><?= $v->t('pomodoro.gravar') ?></button>
            </form>
        </details>
    </section>
<?php endif; ?>

<section aria-labelledby="sec-historico">
    <h2 id="sec-historico" class="h5"><?= $v->titulo('muninn') ?></h2>
    <ol class="list-unstyled urdi-historico">
        <?php foreach ($historico as $n => $m): ?>
            <li<?= $m['desfeito_em'] !== null ? ' class="urdi-acao--repouso"' : '' ?>>
                <?= $v->dataHora(new DateTimeImmutable($m['em'])) ?> ·
                <?= $v->t('codigo.movimento.' . $m['tipo']) ?><?php if ($m['para'] !== null && in_array($m['tipo'], ['nascer', 'mover', 'marcar', 'desfazer'], true)): ?>: <strong><?= $v->t('pomodoro.historico.' . $m['para']) ?></strong><?php endif; ?>
                <?php if ($m['origem_registro'] !== 'tela'): ?><span class="small text-body-secondary">(<?= $v->t('codigo.origem_registro.' . $m['origem_registro']) ?>)</span><?php endif; ?>
                <?php if ($m['desfeito_em'] !== null): ?><span class="small">(<?= $v->t('pomodoro.historico.desfeito') ?>)</span><?php endif; ?>
                <?php if ($m['observacao'] !== null): ?><div class="small" translate="no"><?= $v->e($m['observacao']) ?></div><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php if ($acao['lugar'] !== 'promovida'): ?>
        <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/desfazer" data-recado="<?= $v->t('geral.desfeito') ?>">
            <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $v->t('pomodoro.historico.desfazer_ultimo') ?></button>
        </form>
    <?php endif; ?>
</section>
</div>
