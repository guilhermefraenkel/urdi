<?php
/**
 * Os blocos fechados de um dia, um por linha.
 * @var App\Suporte\Visao\Visao $v
 * @var list<array<string, mixed>> $blocosDoDia
 */
$colunas = ['programadas', 'concluidas', 'andaram', 'fugas', 'taxa_execucao', 'taxa_fuga', 'taxa_dispersao'];
?>
<div class="table-responsive">
    <table class="table table-sm align-middle">
        <caption class="visually-hidden"><?= $v->t('pomodoro.relatorios.blocos_do_dia') ?></caption>
        <thead>
            <tr>
                <th scope="col"><?= $v->t('pomodoro.relatorios.medida.bloco') ?></th>
                <?php foreach ($colunas as $coluna): ?><th scope="col" class="text-end"><?= $v->t("pomodoro.relatorios.medida.{$coluna}") ?></th><?php endforeach; ?>
                <th scope="col"><?= $v->t('pomodoro.relatorios.medida.duracao') ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($blocosDoDia as $bloco): ?>
                <tr>
                    <th scope="row">
                        <?= $v->numero($bloco['sequencia_no_dia']) ?>
                        <?php if ($bloco['sem_movimento']): ?><span class="d-block small fw-normal text-body-secondary"><?= $v->t('pomodoro.conceito.bloco_sem_movimento') ?></span><?php endif; ?>
                    </th>
                    <?php foreach ($colunas as $coluna): $valor = $bloco[$coluna]; ?>
                        <td class="text-end"><?= $valor === null ? '—' : (is_float($valor) ? $v->porcentagem($valor) : $v->numero($valor)) ?></td>
                    <?php endforeach; ?>
                    <td>
                        <?= $v->t('pomodoro.relatorios.minutos', ['n' => $bloco['duracao_real_min']]) ?>
                        <span class="d-block small text-body-secondary"><?= $v->t('pomodoro.relatorios.encerramento.' . $bloco['encerramento']) ?></span>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
