<?php
/**
 * @var App\Suporte\Visao\Visao $v
 * @var string $nome
 * @var string $codigo
 * @var int $minutos
 */
?>
<p><?= $v->t('email.ola', ['nome' => $nome]) ?></p>
<p><?= $v->t('email.codigo_acesso.pedido', ['marca' => $v->tCru('marca.nome')]) ?></p>
<p style="font-size:28px;letter-spacing:6px;font-weight:700;margin:20px 0;" translate="no"><?= $v->e($codigo) ?></p>
<p><?= $v->t('email.codigo_acesso.validade', ['minutos' => $minutos]) ?></p>
<p><?= $v->t('email.codigo_acesso.nao_fui') ?></p>
