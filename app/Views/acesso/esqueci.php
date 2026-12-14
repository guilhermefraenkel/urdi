<?php
/**
 * Esqueci a senha: pede o link (a resposta é a mesma exista o e-mail ou não).
 * @var App\Suporte\Visao\Visao $v
 * @var bool $enviado
 * @var string $email
 */
$v->definirTitulo($v->tCru('acesso.esqueci.titulo'));
$aviso = $enviado ? 'recuperacao_enviada' : null;
?>
<div class="urdi-estreito">
    <h1 class="h3 mb-3"><?= $v->t('acesso.esqueci.titulo') ?></h1>
    <?php require __DIR__ . '/_mensagens.php'; ?>
    <?php if (!$enviado): ?>
        <form method="post" action="/senha/esqueci" class="urdi-cartao" novalidate>
            <?= $v->csrfCampo() ?>
            <p><?= $v->t('acesso.esqueci.explicacao') ?></p>
            <label for="email" class="form-label"><?= $v->t('acesso.campo.email') ?></label>
            <input type="email" class="form-control" id="email" name="email" value="<?= $v->e($email) ?>" autocomplete="email" required autofocus>
            <button type="submit" class="btn btn-primary mt-3"><?= $v->t('acesso.esqueci.enviar') ?></button>
        </form>
    <?php endif; ?>
    <p class="mt-3"><a href="/entrar"><?= $v->t('acesso.voltar_entrar') ?></a></p>
</div>
