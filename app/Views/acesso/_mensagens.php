<?php
/**
 * Aviso e erro das telas de acesso (mensagens gentis, lidas pelos leitores de tela).
 * @var App\Suporte\Visao\Visao $v
 * @var string|null $aviso chave em acesso.aviso.*
 * @var string|null $erro código neutro (erro.*)
 * @var array<string, mixed> $erroParametros
 */
?>
<?php if (!empty($aviso)): ?>
    <div class="alert alert-success urdi-aviso" role="status"><?= $v->t('acesso.aviso.' . $aviso) ?></div>
<?php endif; ?>
<?php if (!empty($erro)): ?>
    <div class="alert urdi-alerta" role="alert" id="erro-formulario"><?= $v->t('erro.' . $erro, $erroParametros ?? []) ?></div>
<?php endif; ?>
