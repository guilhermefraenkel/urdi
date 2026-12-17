<?php
/**
 * Layout base das telas da Urdi.
 * @var App\Suporte\Visao\Visao $v
 * @var string $conteudo
 * @var string|null $tituloPagina
 * @var string|null $ajuda a ficha de ajuda desta tela (mostra o "?")
 * @var array<string, mixed>|null $dica a ficha a oferecer na primeira visita
 */
?>
<!doctype html>
<html lang="<?= $v->e($v->idioma()) ?>" data-tema="<?= $v->e((string) ($v->contexto()->preferencia['modo_escuro'] ?? 'sistema')) ?>" data-reduzir-animacoes="<?= (int) ($v->contexto()->preferencia['reduzir_animacoes'] ?? 0) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= $v->e($v->csrfToken()) ?>">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $v->tituloPagina() !== null ? $v->e($v->tituloPagina()) . ' · ' : '' ?><?= $v->t('marca.nome') ?></title>
    <link rel="stylesheet" href="<?= $v->asset('assets/vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= $v->asset('assets/css/urdi.css') ?>">
    <script src="<?= $v->asset('assets/js/tema.js') ?>"></script>
    <script type="application/json" id="urdi-config"><?= $v->configJs() ?></script>
</head>
<body>
<a class="visually-hidden-focusable urdi-pular" href="#conteudo"><?= $v->t('geral.pular_para_conteudo') ?></a>

<header class="urdi-topo border-bottom">
    <div class="container d-flex align-items-center justify-content-between py-2">
        <a class="urdi-marca text-decoration-none" href="/"><?= $v->t('marca.nome') ?></a>
        <?php if ($v->contexto()->conta !== null): ?>
            <div class="d-flex align-items-center gap-3">
                <?php if (isset($ajuda)): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary urdi-ajuda" data-ajuda-da-tela data-ajuda="<?= $v->e($ajuda) ?>" aria-label="<?= $v->t('ajuda.desta_tela') ?>">?</button>
                <?php endif; ?>
                <span class="small text-body-secondary d-none d-sm-inline" translate="no"><?= $v->e((string) $v->contexto()->conta['nome']) ?></span>
                <form method="post" action="/sair" class="m-0">
                    <?= $v->csrfCampo() ?>
                    <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $v->t('geral.sair') ?></button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</header>

<?php if (isset($dica)): ?>
    <aside class="container pt-4" data-dica="<?= $v->e((string) $dica['chave']) ?>" aria-label="<?= $v->t('ajuda.primeira_visita') ?>">
        <div class="urdi-cartao urdi-dica d-flex flex-wrap align-items-center gap-3">
            <p class="mb-0 flex-grow-1"><strong><?= $v->e((string) $dica['titulo']) ?>:</strong> <?= $v->e((string) $dica['resumo']) ?></p>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-ajuda="<?= $v->e((string) $dica['chave']) ?>"><?= $v->t('ajuda.saber_mais') ?></button>
            <button type="button" class="btn btn-sm btn-primary" data-dispensar><?= $v->t('ajuda.entendi') ?></button>
        </div>
    </aside>
<?php endif; ?>
<main id="conteudo" class="container py-4" tabindex="-1">
    <?= $conteudo ?>
</main>

<footer class="urdi-rodape border-top">
    <div class="container py-3 small">
        <details>
            <summary><?= $v->t('geral.cookies.titulo') ?></summary>
            <p class="mb-0 mt-2"><?= $v->t('geral.cookies.texto') ?></p>
        </details>
    </div>
</footer>

<?php if ($v->contexto()->conta !== null): ?>
<?= $v->montar('layouts/_captura') ?>
<?php endif; ?>

<script src="<?= $v->asset('assets/vendor/bootstrap/bootstrap.bundle.min.js') ?>" defer></script>
<script src="<?= $v->asset('assets/js/i18n.js') ?>" defer></script>
<script src="<?= $v->asset('assets/js/titulos.js') ?>" defer></script>
<script src="<?= $v->asset('assets/js/api.js') ?>" defer></script>
<?php if ($v->contexto()->conta !== null): ?>
<?php foreach (['recados', 'formularios', 'huginn', 'bragi'] as $script): ?>
<script src="<?= $v->asset("assets/js/{$script}.js") ?>" defer></script>
<?php endforeach; ?>
<?php endif; ?>
<?php foreach (($scripts ?? []) as $script): ?>
<script src="<?= $v->asset($script) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
