<?php
/**
 * @var App\Suporte\Visao\Visao $v
 * @var string $nome
 * @var string $link
 * @var int $minutos
 */
?>
<p><?= $v->t('email.ola', ['nome' => $nome]) ?></p>
<p><?= $v->t('email.recuperacao_senha.pedido') ?></p>
<p><a href="<?= $v->e($link) ?>"><?= $v->t('email.recuperacao_senha.botao') ?></a></p>
<p><?= $v->t('email.recuperacao_senha.validade', ['minutos' => $minutos]) ?></p>
<p><?= $v->t('email.recuperacao_senha.nao_fui') ?></p>
