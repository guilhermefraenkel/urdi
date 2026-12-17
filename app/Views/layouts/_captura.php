<?php
/**
 * Huginn (captura rápida), o painel de Bragi (ajuda) e o lugar dos recados: em toda tela com conta aberta.
 * @var App\Suporte\Visao\Visao $v
 */
?>
<div id="urdi-recados" class="urdi-recados" role="status" aria-live="polite"></div>

<button type="button" class="btn btn-primary urdi-huginn-botao" data-abrir-huginn aria-haspopup="dialog">
    <?= $v->titulo('huginn', null, false) ?>
</button>
<dialog id="urdi-huginn" class="urdi-dialogo" aria-labelledby="huginn-titulo">
    <form method="post">
        <div class="d-flex justify-content-between align-items-start gap-3">
            <h2 id="huginn-titulo" class="h5"><?= $v->titulo('huginn', null, false) ?></h2>
            <button type="button" class="btn-close" data-fechar aria-label="<?= $v->t('geral.fechar') ?>"></button>
        </div>
        <label for="huginn-texto" class="form-label"><?= $v->t('huginn.campo') ?></label>
        <input type="text" id="huginn-texto" class="form-control form-control-lg" maxlength="500" autocomplete="off" aria-describedby="huginn-ajuda">
        <p id="huginn-ajuda" class="form-text"><?= $v->t('huginn.explicacao') ?></p>
        <button type="submit" class="btn btn-primary"><?= $v->t('huginn.guardar') ?></button>
    </form>
</dialog>

<section id="urdi-bragi" class="offcanvas offcanvas-end" tabindex="-1" aria-labelledby="bragi-titulo">
    <div class="offcanvas-header">
        <p id="bragi-titulo" class="offcanvas-title h5"><?= $v->titulo('bragi', 'both', false) ?></p>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?= $v->t('geral.fechar') ?>"></button>
    </div>
    <div class="offcanvas-body" data-ficha></div>
    <div class="border-top p-3">
        <form class="d-flex gap-2" role="search" method="post">
            <label class="visually-hidden" for="bragi-busca"><?= $v->t('ajuda.buscar_em') ?></label>
            <input type="search" id="bragi-busca" name="q" class="form-control" maxlength="100" placeholder="<?= $v->t('ajuda.buscar_em') ?>">
            <button type="submit" class="btn btn-outline-secondary"><?= $v->t('ajuda.buscar') ?></button>
        </form>
        <?php /* Pontos de entrada prontos, à espera do manual navegável e do Ting (que receberá só a tela, nunca as ações). */ ?>
        <a hidden data-ponto="manual" href="/"><?= $v->t('ajuda.abrir_no_manual') ?></a>
        <a hidden data-ponto="ting" href="/"><?= $v->titulo('ting', 'both', false) ?></a>
    </div>
</section>
