<?php
/**
 * Aceitar convite: nome e e-mail, sem senha.
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed>|null $convite
 * @var string $token
 * @var string $nome
 * @var string $email
 * @var bool $emailFixo
 */
$v->definirTitulo($v->tCru('acesso.convite.titulo_pagina'));
$aviso = null;
$erroParametros = [];
?>
<div class="urdi-estreito">
    <h1 class="h3 mb-3"><?= $v->t('acesso.convite.titulo', ['marca' => $v->tCru('marca.nome')]) ?></h1>
    <?php if ($convite === null): ?>
        <div class="alert urdi-alerta" role="alert"><?= $v->t('erro.convite_invalido') ?></div>
        <p><a href="/entrar"><?= $v->t('acesso.convite.ja_tenho_conta') ?></a></p>
    <?php else: ?>
        <?php require __DIR__ . '/_mensagens.php'; ?>
        <form method="post" action="/convite/<?= $v->e(rawurlencode($token)) ?>" class="urdi-cartao" novalidate>
            <?= $v->csrfCampo() ?>
            <p><?= $v->t('acesso.convite.explicacao') ?></p>
            <label for="nome" class="form-label"><?= $v->t('acesso.campo.nome') ?></label>
            <input type="text" class="form-control" id="nome" name="nome" value="<?= $v->e($nome) ?>" maxlength="120" autocomplete="name" required autofocus>
            <label for="email" class="form-label mt-3"><?= $v->t('acesso.campo.email') ?></label>
            <input type="email" class="form-control" id="email" name="email" value="<?= $v->e($email) ?>" autocomplete="email" required<?= $emailFixo ? ' readonly aria-describedby="email-fixo"' : '' ?>>
            <?php if ($emailFixo): ?>
                <div class="form-text" id="email-fixo"><?= $v->t('acesso.convite.email_fixo') ?></div>
            <?php endif; ?>
            <p class="form-text mt-3"><?= $v->t('acesso.convite.sem_senha') ?></p>
            <button type="submit" class="btn btn-primary"><?= $v->t('acesso.convite.criar') ?></button>
        </form>
    <?php endif; ?>
</div>
