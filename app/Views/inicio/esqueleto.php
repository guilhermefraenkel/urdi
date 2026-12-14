<?php
/**
 * Fase 1: demonstração do esqueleto. Na Fase 2 dá lugar à página inicial provisória.
 * @var App\Suporte\Visao\Visao $v
 * @var DateTimeImmutable $agora
 * @var array<string, string> $idiomas código => nome da língua, no próprio idioma (não se traduz)
 */
use App\Suporte\Idioma\Titulos;

$v->definirTitulo($v->tCru('inicio.titulo_pagina'));
$modoAtual = $v->contexto()->modoNomes;
?>
<h1 class="h3 mb-2"><?= $v->t('inicio.boas_vindas', ['marca' => $v->tCru('marca.nome')]) ?></h1>
<p class="text-body-secondary"><?= $v->t('inicio.a_caminho') ?></p>

<section class="urdi-cartao mt-4" aria-labelledby="sec-nornas">
    <h2 id="sec-nornas" class="h5"><?= $v->t('inicio.nornas.titulo') ?></h2>
    <p><?= $v->t('inicio.nornas.explicacao') ?></p>

    <ul class="urdi-nornas list-unstyled d-flex flex-wrap gap-4 my-3">
        <?php foreach (['skuld', 'verdandi', 'urd'] as $norna): ?>
            <li><?= $v->titulo($norna) ?></li>
        <?php endforeach; ?>
    </ul>

    <form method="get" action="/dev/esqueleto" class="row g-2 align-items-end">
        <div class="col-sm-auto">
            <label for="modo" class="form-label"><?= $v->t('inicio.nornas.modo') ?></label>
            <select id="modo" name="modo" class="form-select">
                <?php foreach (Titulos::MODOS as $modo): ?>
                    <option value="<?= $v->e($modo) ?>"<?= $modo === $modoAtual ? ' selected' : '' ?>><?= $v->t('codigo.modo_nomes.' . $modo) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if (count($idiomas) > 1): ?>
        <div class="col-sm-auto">
            <label for="idioma" class="form-label"><?= $v->t('inicio.idioma') ?></label>
            <select id="idioma" name="idioma" class="form-select">
                <?php foreach ($idiomas as $idioma => $nomeIdioma): ?>
                    <option value="<?= $v->e($idioma) ?>" translate="no"<?= $idioma === $v->idioma() ? ' selected' : '' ?>><?= $v->e($nomeIdioma) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="col-sm-auto">
            <button type="submit" class="btn btn-primary"><?= $v->t('inicio.nornas.aplicar') ?></button>
        </div>
    </form>
    <p class="small text-body-secondary mt-2 mb-0"><?= $v->t('inicio.nornas.nao_grava') ?></p>
</section>

<section class="urdi-cartao mt-4" aria-labelledby="sec-nomes">
    <h2 id="sec-nomes" class="h5"><?= $v->t('inicio.nomes.titulo') ?></h2>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
            <tr>
                <?php foreach (Titulos::MODOS as $modo): ?>
                    <th scope="col"><?= $v->t('codigo.modo_nomes.' . $modo) ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach (Titulos::CHAVES as $chave): ?>
                <tr>
                    <?php foreach (Titulos::MODOS as $modo): ?>
                        <td><?= $v->titulo($chave, $modo, false) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="mt-3 mb-0">
        <?= $v->t('inicio.nomes.pelo_js') ?>
        <span data-urdi-titulo="yggdrasil"></span>
    </p>
</section>

<section class="urdi-cartao mt-4" aria-labelledby="sec-formatos">
    <h2 id="sec-formatos" class="h5"><?= $v->t('inicio.formatos.titulo') ?></h2>
    <dl class="row mb-0">
        <dt class="col-sm-3"><?= $v->t('inicio.formatos.idioma') ?></dt>
        <dd class="col-sm-9"><code translate="no"><?= $v->e($v->idioma()) ?></code></dd>
        <dt class="col-sm-3"><?= $v->t('inicio.formatos.fuso') ?></dt>
        <dd class="col-sm-9"><code translate="no"><?= $v->e($v->contexto()->fuso) ?></code></dd>
        <dt class="col-sm-3"><?= $v->t('inicio.formatos.agora') ?></dt>
        <dd class="col-sm-9"><?= $v->dataHora($agora, 'completa', 'curta') ?></dd>
        <dt class="col-sm-3"><?= $v->t('inicio.formatos.numero') ?></dt>
        <dd class="col-sm-9"><?= $v->numero(1234567.891, 2) ?></dd>
        <dt class="col-sm-3"><?= $v->t('inicio.formatos.pelo_js') ?></dt>
        <dd class="col-sm-9"><span id="data-js" data-momento="<?= $v->e($agora->format(DATE_ATOM)) ?>"></span></dd>
    </dl>
</section>

<?php if (!$v->producao()): ?>
<section class="urdi-cartao mt-4" aria-labelledby="sec-csrf">
    <h2 id="sec-csrf" class="h5"><?= $v->t('inicio.csrf.titulo') ?></h2>
    <p><?= $v->t('inicio.csrf.explicacao') ?></p>
    <div class="d-flex flex-wrap gap-2">
        <form method="post" action="/dev/eco">
            <?= $v->csrfCampo() ?>
            <button type="submit" class="btn btn-outline-primary"><?= $v->t('inicio.csrf.formulario') ?></button>
        </form>
        <button type="button" class="btn btn-outline-primary" id="csrf-js"><?= $v->t('inicio.csrf.javascript') ?></button>
        <button type="button" class="btn btn-outline-primary" id="csrf-sem"><?= $v->t('inicio.csrf.sem_token') ?></button>
    </div>
    <p id="csrf-resultado" class="mt-3 mb-0" role="status" aria-live="polite"></p>
</section>
<?php endif; ?>
