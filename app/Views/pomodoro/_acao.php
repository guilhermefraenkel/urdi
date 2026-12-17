<?php
/**
 * Uma ação numa lista: o texto, os sinais discretos, os destinos e o que mais se pode fazer com ela.
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $acao
 * @var list<string> $destinos bloco | backlog_dia | roe | descartada
 * @var list<string> $energias
 * @var bool $triar usa a operação da triagem
 * @var string|null $antes marcação antes do texto (caixa de seleção, botão de concluir)
 * @var string|null $depois marcação depois dos destinos (ex.: promover)
 * @var bool $recolher guarda as opções numa gaveta (tela de execução, mais enxuta)
 * @var string|null $descarte a chave do verbo de descartar nesta lista
 */
$triar ??= false;
$recolher ??= false;
$antes ??= '';
$depois ??= '';
$descarte ??= 'pomodoro.destino.descartada';
$id = (int) $acao['id'];
$aberta = in_array($acao['lugar'], ['bloco', 'backlog_dia', 'roe'], true);
$codigo = $acao['item'] === null ? '' : $v->codigo($acao['item']);
?>
<li class="urdi-acao" id="acao-<?= $id ?>">
    <div class="d-flex gap-2 align-items-start">
        <?= $antes ?>
        <div class="flex-grow-1">
            <a class="urdi-acao__texto" id="acao-texto-<?= $id ?>" href="/pomodoro/acoes/<?= $id ?>" translate="no"><?= $v->e($acao['texto']) ?></a>
            <div class="small text-body-secondary urdi-acao__sinais">
                <?php if ($acao['energia'] !== null): ?><span><?= $v->t('pomodoro.energia.' . $acao['energia']) ?></span><?php endif; ?>
                <?php if ($acao['item'] !== null): ?><span translate="no"><?= $codigo !== '' ? $codigo . ' · ' : '' ?><?= $v->e($acao['item']['nome']) ?></span><?php endif; ?>
                <?php foreach (array_unique(array_column($acao['vetores'], 'tipo')) as $tipo): ?><span><?= $v->t('pomodoro.conceito.' . $tipo) ?></span><?php endforeach; ?>
                <?php if ($acao['mae'] !== null): ?><span><?= $v->t('pomodoro.acao.parte_de', ['texto' => $acao['mae']['texto']]) ?></span><?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($aberta): ?>
        <?php if ($recolher): ?><details id="mudar-<?= $id ?>" class="urdi-acao__mudar"><summary class="small" aria-describedby="acao-texto-<?= $id ?>"><?= $v->t('pomodoro.acao.mudar') ?></summary><?php endif; ?>
        <div class="urdi-acao__acoes">
            <?php if ($destinos !== []): ?>
                <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/<?= $triar ? 'triar' : 'mover' ?>" data-recado="<?= $v->t('pomodoro.acao.movida') ?>" data-desfazer aria-describedby="acao-texto-<?= $id ?>">
                    <?php foreach ($destinos as $destino): ?>
                        <button type="submit" name="destino" value="<?= $destino ?>" class="btn btn-sm btn-outline-secondary" aria-describedby="acao-texto-<?= $id ?>"><?= $v->t($destino === 'descartada' ? $descarte : 'pomodoro.destino.' . $destino) ?></button>
                    <?php endforeach; ?>
                </form>
            <?php endif; ?>
            <details id="energia-<?= $id ?>">
                <summary class="btn btn-sm btn-link" aria-describedby="acao-texto-<?= $id ?>"><?= $v->t('pomodoro.conceito.energia') ?></summary>
                <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/energia" class="urdi-acao__gaveta">
                    <button type="submit" name="energia" value="" data-tipo="nulo" class="btn btn-sm <?= $acao['energia'] === null ? 'btn-secondary' : 'btn-outline-secondary' ?>"><?= $v->t('pomodoro.energia.sem') ?></button>
                    <?php foreach ($energias as $nivel): ?>
                        <button type="submit" name="energia" value="<?= $nivel ?>" class="btn btn-sm <?= $acao['energia'] === $nivel ? 'btn-secondary' : 'btn-outline-secondary' ?>"><?= $v->t('codigo.energia.' . $nivel) ?></button>
                    <?php endforeach; ?>
                </form>
            </details>
            <details id="desdobrar-<?= $id ?>">
                <summary class="btn btn-sm btn-link" aria-describedby="acao-texto-<?= $id ?>"><?= $v->t('pomodoro.acao.desdobrar') ?></summary>
                <form method="post" data-api="/app/v1/pomodoro/acoes/<?= $id ?>/desdobrar" data-recado="<?= $v->t('pomodoro.acao.desdobrada') ?>" data-desfazer class="urdi-acao__gaveta">
                    <label class="form-label small" for="filhas-<?= $id ?>"><?= $v->t('pomodoro.acao.filhas') ?></label>
                    <textarea class="form-control mb-2" id="filhas-<?= $id ?>" name="filhas" data-tipo="linhas" rows="3" required></textarea>
                    <button type="submit" class="btn btn-sm btn-primary"><?= $v->t('pomodoro.acao.desdobrar') ?></button>
                </form>
            </details>
            <?= $depois ?>
        </div>
        <?php if ($recolher): ?></details><?php endif; ?>
    <?php endif; ?>
</li>
