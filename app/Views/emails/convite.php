<?php
/**
 * @var App\Suporte\Visao\Visao $v
 * @var string $link
 * @var DateTimeImmutable $validoAte
 * @var string $quem
 */
?>
<p><?= $v->t('email.convite.ola') ?></p>
<p><?= $v->t('email.convite.convidou', ['quem' => $quem, 'marca' => $v->tCru('marca.nome')]) ?></p>
<p><a href="<?= $v->e($link) ?>"><?= $v->t('email.convite.botao') ?></a></p>
<p><?= $v->t('email.convite.validade') ?> <?= $v->dataHora($validoAte) ?>.</p>
<p><?= $v->t('email.convite.sem_senha') ?></p>
