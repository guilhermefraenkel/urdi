<?php
/**
 * Entrar: e-mail primeiro; depois receber código, entrar com senha ou esqueci a senha.
 * @var App\Suporte\Visao\Visao $v
 * @var string $etapa email | opcoes | codigo | senha
 * @var string $email
 * @var bool $lembrar
 * @var int $digitos
 */
$v->definirTitulo($v->tCru('acesso.entrar.titulo_pagina'));
$descrito = !empty($erro) ? ' aria-describedby="erro-formulario"' : '';
$caixaLembrar = function () use ($v, $lembrar): string {
    return '<div class="form-check my-3"><input class="form-check-input" type="checkbox" name="lembrar" value="1" id="lembrar"'
        . ($lembrar ? ' checked' : '') . '><label class="form-check-label" for="lembrar">' . $v->t('acesso.entrar.lembrar')
        . '</label><div class="form-text">' . $v->t('acesso.entrar.lembrar_ajuda') . '</div></div>';
};
?>
<div class="urdi-estreito">
    <h1 class="h3 mb-3"><?= $v->t('acesso.entrar.titulo', ['marca' => $v->tCru('marca.nome')]) ?></h1>
    <?php require __DIR__ . '/_mensagens.php'; ?>

    <?php if ($etapa === 'email'): ?>
        <form method="post" action="/entrar" class="urdi-cartao" novalidate>
            <?= $v->csrfCampo() ?>
            <label for="email" class="form-label"><?= $v->t('acesso.campo.email') ?></label>
            <input type="email" class="form-control" id="email" name="email" value="<?= $v->e($email) ?>"
                   autocomplete="email" inputmode="email" required autofocus<?= $descrito ?>>
            <button type="submit" class="btn btn-primary mt-3"><?= $v->t('acesso.entrar.continuar') ?></button>
        </form>

    <?php elseif ($etapa === 'opcoes'): ?>
        <div class="urdi-cartao">
            <p class="mb-3"><?= $v->t('acesso.entrar.como', ['email' => $email]) ?></p>
            <form method="post" action="/entrar/codigo/pedir">
                <?= $v->csrfCampo() ?>
                <input type="hidden" name="email" value="<?= $v->e($email) ?>">
                <?= $caixaLembrar() ?>
                <button type="submit" class="btn btn-primary"><?= $v->t('acesso.entrar.receber_codigo') ?></button>
                <p class="form-text"><?= $v->t('acesso.entrar.receber_codigo_ajuda') ?></p>
            </form>
            <hr>
            <div class="d-flex flex-wrap gap-2">
                <form method="post" action="/entrar">
                    <?= $v->csrfCampo() ?>
                    <input type="hidden" name="email" value="<?= $v->e($email) ?>">
                    <input type="hidden" name="etapa" value="senha">
                    <button type="submit" class="btn btn-outline-secondary"><?= $v->t('acesso.entrar.com_senha') ?></button>
                </form>
                <a class="btn btn-link" href="/senha/esqueci"><?= $v->t('acesso.entrar.esqueci') ?></a>
                <a class="btn btn-link" href="/entrar"><?= $v->t('acesso.entrar.outro_email') ?></a>
            </div>
        </div>

    <?php elseif ($etapa === 'codigo'): ?>
        <form method="post" action="/entrar/codigo" class="urdi-cartao" novalidate>
            <?= $v->csrfCampo() ?>
            <input type="hidden" name="email" value="<?= $v->e($email) ?>">
            <p><?= $v->t('acesso.entrar.codigo_explicacao', ['email' => $email, 'minutos' => App\Services\Acesso\CodigosDeAcesso::VALIDADE_MINUTOS]) ?></p>
            <label for="codigo" class="form-label"><?= $v->t('acesso.campo.codigo', ['digitos' => $digitos]) ?></label>
            <input type="text" class="form-control urdi-codigo" id="codigo" name="codigo" inputmode="numeric"
                   autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="<?= $digitos + 2 ?>" required autofocus<?= $descrito ?>>
            <?= $caixaLembrar() ?>
            <button type="submit" class="btn btn-primary"><?= $v->t('acesso.entrar.entrar') ?></button>
        </form>
        <form method="post" action="/entrar/codigo/pedir" class="mt-3">
            <?= $v->csrfCampo() ?>
            <input type="hidden" name="email" value="<?= $v->e($email) ?>">
            <button type="submit" class="btn btn-link px-0"><?= $v->t('acesso.entrar.outro_codigo') ?></button>
            <span class="form-text d-block"><?= $v->t('acesso.entrar.outro_codigo_ajuda') ?></span>
        </form>

    <?php else: /* senha */ ?>
        <form method="post" action="/entrar/senha" class="urdi-cartao" novalidate>
            <?= $v->csrfCampo() ?>
            <input type="hidden" name="email" value="<?= $v->e($email) ?>">
            <input type="email" class="visually-hidden" name="usuario" value="<?= $v->e($email) ?>" autocomplete="username" tabindex="-1" aria-hidden="true">
            <p><?= $v->t('acesso.entrar.senha_para', ['email' => $email]) ?></p>
            <label for="senha" class="form-label"><?= $v->t('acesso.campo.senha') ?></label>
            <input type="password" class="form-control" id="senha" name="senha" autocomplete="current-password" required autofocus<?= $descrito ?>>
            <?= $caixaLembrar() ?>
            <button type="submit" class="btn btn-primary"><?= $v->t('acesso.entrar.entrar') ?></button>
        </form>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <form method="post" action="/entrar/codigo/pedir">
                <?= $v->csrfCampo() ?>
                <input type="hidden" name="email" value="<?= $v->e($email) ?>">
                <button type="submit" class="btn btn-link px-0"><?= $v->t('acesso.entrar.sem_senha_codigo') ?></button>
            </form>
            <a class="btn btn-link" href="/senha/esqueci"><?= $v->t('acesso.entrar.esqueci') ?></a>
        </div>
    <?php endif; ?>
</div>
