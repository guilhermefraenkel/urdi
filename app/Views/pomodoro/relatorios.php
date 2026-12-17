<?php
/**
 * Urd · Relatórios: os indicadores do bloco, do dia, da semana e do mês, em tabelas.
 * @var App\Suporte\Visao\Visao $v
 * @var string $tipo bloco | dia | semana | mes
 * @var list<string> $tipos
 * @var string $data
 * @var App\Services\Pomodoro\Periodo $periodo
 * @var array<string, mixed>|null $indicadores
 * @var list<array<string, mixed>> $blocosDoDia
 * @var list<array<string, mixed>> $parados
 * @var string $anterior
 * @var string|null $seguinte
 */
use App\Services\Pomodoro\Indicadores;
use App\Services\Pomodoro\Vetores;

$v->definirTitulo($v->tCru('pomodoro.tela.relatorios'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'urd', 'nome' => $v->t('pomodoro.tela.relatorios')]);
$ir = static fn (string $tipo, string $data): string => '/pomodoro/relatorios?periodo=' . $tipo . '&amp;data=' . $data;
$n = static fn (int|float|null $valor): ?string => $valor === null ? null : $v->numero($valor);
$taxa = static fn (?float $valor): ?string => $valor === null ? null : $v->porcentagem($valor);
?>
<nav aria-label="<?= $v->t('pomodoro.relatorios.escolher') ?>">
    <ul class="nav nav-underline mb-3">
        <?php foreach ($tipos as $opcao): ?>
            <li class="nav-item"><a class="nav-link<?= $opcao === $tipo ? ' active' : '' ?>" href="<?= $ir($opcao, $data) ?>"<?= $opcao === $tipo ? ' aria-current="page"' : '' ?>><?= $v->t("pomodoro.relatorios.periodo.{$opcao}") ?></a></li>
        <?php endforeach; ?>
    </ul>
</nav>
<p class="text-body-secondary">
    <?= $v->dia($periodo->inicio, $periodo->inicio === $periodo->fim ? 'completa' : 'longa') ?>
    <?php if ($periodo->inicio !== $periodo->fim): ?>– <?= $v->dia($periodo->fim, 'longa') ?><?php endif; ?>
</p>

<?php if ($tipo === 'bloco'): ?>
    <?php if ($blocosDoDia === []): ?>
        <p><?= $v->t('pomodoro.resumo.sem_blocos') ?></p>
    <?php else: ?>
        <?= $v->montar('pomodoro/_tabela_blocos', ['blocosDoDia' => $blocosDoDia]) ?>
    <?php endif; ?>
<?php else:
    $nucleo = $indicadores['nucleo'];
    $blocos = $indicadores['blocos'];
    $roe = $indicadores['roe'];
    if (isset($indicadores['meta']['situacao'])): $meta = $indicadores['meta']; ?>
        <section class="urdi-cartao mb-4" aria-labelledby="meta">
            <h2 id="meta" class="h5"><?= $v->t('pomodoro.conceito.ms') ?> <?= $v->conceito('ms') ?></h2>
            <?php if ($meta['texto'] !== null): ?><p class="mb-1" translate="no"><?= $v->e($meta['texto']) ?></p><?php endif; ?>
            <p class="small text-body-secondary mb-0"><?= $meta['situacao'] === 'fechada' ? $v->t('codigo.desfecho.' . $meta['desfecho']) : $v->t('pomodoro.relatorios.semana.' . $meta['situacao']) ?></p>
        </section>
    <?php endif; ?>
    <div class="row g-4">
        <?= $v->montar('pomodoro/_medidas', ['titulo' => 'acoes', 'linhas' => [
            ['programadas', $n($nucleo['programadas'])],
            ['concluidas', $n($nucleo['concluidas'])],
            ['andaram', $n($nucleo['andaram']), 'andou'],
            ['fugas', $n($nucleo['fugas']), 'fuga'],
            ['taxa_execucao', $taxa($nucleo['taxa_execucao']), 'taxa_execucao', 'programadas'],
            ['taxa_fuga', $taxa($nucleo['taxa_fuga']), 'taxa_fuga', 'programadas'],
            ['taxa_dispersao', $taxa($nucleo['taxa_dispersao']), 'taxa_dispersao', 'movimento'],
        ]]) ?>
        <?php
        $linhas = [
            ['quantidade', $n($blocos['quantidade'])],
            ['sem_movimento', $n($blocos['sem_movimento']), 'bloco_sem_movimento'],
        ];
        foreach ($blocos['encerramentos'] as $codigo => $encerramento) {
            $linhas[] = ['encerrados_' . $codigo, $encerramento['taxa'] === null ? null : $n($encerramento['quantidade']) . ' · ' . $taxa($encerramento['taxa']), null, 'blocos'];
        }
        foreach ($blocos['duracoes'] as $parte => $duracao) {
            $linhas[] = ['duracao_' . $parte, $duracao['quantidade'] === 0 ? null : $v->t('pomodoro.relatorios.duracao', ['real' => $duracao['media_real_min'], 'prevista' => $duracao['media_prevista_min']]), null, $parte === 'execucao' ? 'blocos' : $parte];
        }
        echo $v->montar('pomodoro/_medidas', ['titulo' => 'blocos', 'linhas' => $linhas]);

        echo $v->montar('pomodoro/_medidas', ['titulo' => 'roe', 'linhas' => [
            ['tamanho', $n($roe['tamanho']), 'roe'],
            ['entradas', $n($roe['entradas'])],
            ['espurgos', $n($roe['espurgos']), 'espurgo'],
            ['taxa_espurgo', $taxa($roe['taxa_espurgo']), 'taxa_espurgo', 'roe'],
            ['variacao', $v->t('pomodoro.relatorios.variacao.' . ['menor', 'igual', 'maior'][($roe['variacao'] <=> 0) + 1], ['n' => abs($roe['variacao'])])],
        ]]);

        echo $v->montar('pomodoro/_medidas', ['titulo' => 'esteira', 'linhas' => [
            ['itens_tocados', $n($indicadores['esteira']['itens_tocados'])],
            ['itens_parados', $n($indicadores['esteira']['itens_parados']), 'item_parado', 'parados_passado'],
        ]]);

        foreach (['uc', 'atv'] as $vetor) {
            echo $v->montar('pomodoro/_medidas', ['titulo' => $vetor, 'linhas' => array_map(
                static fn (string $avaliacao) => [$avaliacao, $n($indicadores['vetores'][$vetor][$avaliacao])],
                [...Vetores::AVALIACOES, 'sem_avaliacao'],
            )]);
        }
        if ($tipo === 'mes') {
            $meta = $indicadores['meta'];
            echo $v->montar('pomodoro/_medidas', ['titulo' => 'metas', 'linhas' => [
                ...array_map(static fn (string $d) => ['ms_' . $d, $n($meta[$d])], Vetores::DESFECHOS),
                ['semanas_ate_concluir', $n($meta['semanas_ate_concluir']), null, 'metas'],
                ['semanas_ate_abandonar', $n($meta['semanas_ate_abandonar']), null, 'metas'],
            ]]);
        }
        ?>
    </div>

    <?php if ($blocosDoDia !== []): ?>
        <h2 class="h5 mt-4"><?= $v->t('pomodoro.relatorios.blocos_do_dia') ?></h2>
        <?= $v->montar('pomodoro/_tabela_blocos', ['blocosDoDia' => $blocosDoDia]) ?>
    <?php endif; ?>

    <?php if (($indicadores['vetores']['detalhe'] ?? []) !== []): ?>
        <h2 class="h5 mt-4"><?= $v->t('pomodoro.relatorios.escolhas') ?></h2>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><?php foreach (['dia', 'escolha', 'como_ficou'] as $coluna): ?><th scope="col"><?= $v->t("pomodoro.relatorios.coluna.{$coluna}") ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                    <?php foreach ($indicadores['vetores']['detalhe'] as $vetor): ?>
                        <tr>
                            <td><?= $v->dia($vetor['data'], 'curta') ?></td>
                            <td><span class="d-block small text-body-secondary"><?= $vetor['tipo'] === 'uc' ? $v->t('pomodoro.conceito.uc') : $v->t('pomodoro.vetores.atv', ['n' => (int) $vetor['ordem']]) ?></span><span translate="no"><?= $v->e($vetor['texto']) ?></span></td>
                            <td><?= $vetor['avaliacao'] === null ? $v->t('pomodoro.relatorios.medida.sem_avaliacao') : $v->t('codigo.avaliacao.' . $vetor['avaliacao']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<nav class="d-flex gap-3 mt-3" aria-label="<?= $v->t('pomodoro.relatorios.outros_periodos') ?>">
    <a href="<?= $ir($tipo, $anterior) ?>"><?= $v->t('pomodoro.relatorios.anterior') ?></a>
    <?php if ($seguinte !== null): ?><a href="<?= $ir($tipo, $seguinte) ?>"><?= $v->t('pomodoro.relatorios.seguinte') ?></a><?php endif; ?>
</nav>

<?php if ($parados !== []): ?>
    <section class="urdi-cartao mt-4" aria-labelledby="parados">
        <h2 id="parados" class="h5"><?= $v->t('pomodoro.relatorios.retomar') ?> <?= $v->conceito('item_parado') ?></h2>
        <p class="text-body-secondary"><?= $v->t('pomodoro.relatorios.retomar_texto', ['dias' => Indicadores::DIAS_PARADO]) ?></p>
        <ul class="mb-0">
            <?php foreach ($parados as $item): $codigo = $v->codigo($item); ?>
                <li><span translate="no"><?= $codigo !== '' ? $codigo . ' · ' : '' ?><?= $v->e($item['nome']) ?></span> <span class="small text-body-secondary"><?= $v->t('pomodoro.relatorios.ha_dias', ['n' => $item['dias_parado']]) ?></span></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
