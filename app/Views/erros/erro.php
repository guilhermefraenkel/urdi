<?php
/**
 * Página gentil de erro (nada de vermelho nem de "falhou").
 * @var App\Suporte\Visao\Visao $v
 * @var string $codigo
 * @var string $mensagem
 * @var int $status
 * @var Throwable|null $depuracao
 */
$v->definirTitulo($v->tCru('erro.titulo_pagina'));
?>
<section class="urdi-cartao mx-auto" aria-labelledby="erro-titulo">
    <h1 id="erro-titulo" class="h4"><?= $v->t('erro.titulo_pagina') ?></h1>
    <p class="lead"><?= $v->e($mensagem) ?></p>
    <p><a class="btn btn-primary" href="/"><?= $v->t('geral.voltar_ao_inicio') ?></a></p>
    <p class="text-body-secondary small mb-0"><?= $v->t('erro.referencia', ['codigo' => $codigo, 'status' => $status]) ?></p>
    <?php if ($depuracao !== null): ?>
        <pre class="urdi-depuracao mt-3 small"><?= $v->e($depuracao::class . ': ' . $depuracao->getMessage() . "\n" . $depuracao->getFile() . ':' . $depuracao->getLine() . "\n\n" . $depuracao->getTraceAsString()) ?></pre>
    <?php endif; ?>
</section>
