<?php
/**
 * Moldura dos e-mails: simples, legível, sem imagens nem rastreio.
 * @var App\Suporte\Visao\Visao $v
 * @var string $conteudo
 */
?>
<!doctype html>
<html lang="<?= $v->e($v->idioma()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $v->t('marca.nome') ?></title>
</head>
<body style="margin:0;padding:24px;background:#f6f4ef;font-family:-apple-system,'Segoe UI',Roboto,Arial,sans-serif;color:#2f2a24;font-size:16px;line-height:1.55;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:12px;padding:28px;">
        <p style="margin:0 0 20px;font-weight:600;color:#7a5c2e;"><?= $v->t('marca.nome') ?></p>
        <?= $conteudo ?>
        <p style="margin:28px 0 0;font-size:13px;color:#6f675d;"><?= $v->t('email.rodape', ['marca' => $v->tCru('marca.nome')]) ?></p>
    </div>
</body>
</html>
