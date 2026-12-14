<?php
/**
 * @var App\Suporte\Visao\Visao $v
 * @var string $nome
 * @var string $aparelho
 * @var DateTimeImmutable $momento
 * @var string $link
 */
?>
<p><?= $v->t('email.ola', ['nome' => $nome]) ?></p>
<p><?= $v->t('email.novo_acesso.aviso', ['marca' => $v->tCru('marca.nome'), 'aparelho' => $aparelho]) ?> <?= $v->dataHora($momento, 'longa') ?>.</p>
<p><?= $v->t('email.novo_acesso.se_foi') ?></p>
<p><?= $v->t('email.novo_acesso.se_nao_foi') ?> <a href="<?= $v->e($link) ?>"><?= $v->t('email.novo_acesso.ver_acessos') ?></a></p>
