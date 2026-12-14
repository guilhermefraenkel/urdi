<?php
/**
 * Definir a nova senha a partir do link do e-mail.
 * @var App\Suporte\Visao\Visao $v
 * @var bool $valido
 * @var string $token
 * @var int $minimo
 */
$v->definirTitulo($v->tCru('acesso.nova_senha.titulo'));
$aviso = null;
?>
<div class="urdi-estreito">
    <h1 class="h3 mb-3"><?= $v->t('acesso.nova_senha.titulo') ?></h1>
    <?php if (!$valido): ?>
        <div class="alert urdi-alerta" role="alert"><?= $v->t('erro.recuperacao_invalida') ?></div>
        <p><a href="/senha/esqueci"><?= $v->t('acesso.nova_senha.pedir_outro') ?></a></p>
    <?php else: ?>
        <?php require __DIR__ . '/_mensagens.php'; ?>
        <form method="post" action="/senha/nova/<?= $v->e(rawurlencode($token)) ?>" class="urdi-cartao" novalidate>
            <?= $v->csrfCampo() ?>
            <label for="senha" class="form-label"><?= $v->t('acesso.campo.nova_senha') ?></label>
            <input type="password" class="form-control" id="senha" name="senha" autocomplete="new-password" minlength="<?= $minimo ?>" required autofocus aria-describedby="senha-ajuda">
            <div class="form-text" id="senha-ajuda"><?= $v->t('acesso.senha_ajuda', ['minimo' => $minimo]) ?></div>
            <label for="confirmacao" class="form-label mt-3"><?= $v->t('acesso.campo.confirmacao') ?></label>
            <input type="password" class="form-control" id="confirmacao" name="confirmacao" autocomplete="new-password" required>
            <div class="form-check my-3">
                <input class="form-check-input" type="checkbox" name="desconectar_outras" value="1" id="desconectar_outras" checked>
                <label class="form-check-label" for="desconectar_outras"><?= $v->t('acesso.nova_senha.desconectar') ?></label>
            </div>
            <button type="submit" class="btn btn-primary"><?= $v->t('acesso.nova_senha.gravar') ?></button>
        </form>
    <?php endif; ?>
    <p class="mt-3"><a href="/entrar"><?= $v->t('acesso.voltar_entrar') ?></a></p>
</div>
