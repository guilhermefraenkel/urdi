<?php
/**
 * ROE: as oportunidades que marinam, com espurgo em lote e promoção (regras 18 a 20).
 * @var App\Suporte\Visao\Visao $v
 * @var list<array<string, mixed>> $lista
 * @var string|null $energia
 * @var list<string> $energias
 * @var list<array<string, mixed>> $itens ACs e projetos ativos
 * @var list<array<string, mixed>> $areas
 * @var array<string, mixed>|null $bloco
 * @var array<string, mixed>|null $pausa
 * @var string $agora
 * @var list<array<string, mixed>> $triagem
 * @var array<string, mixed>|null $semanaAtual
 * @var list<array<string, mixed>> $vetores
 */
$v->definirTitulo($v->tCru('pomodoro.tela.roe'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'skuld', 'nome' => $v->t('pomodoro.tela.roe') . ' ' . $v->conceito('roe')]);
echo $v->montar('pomodoro/_em_curso', ['bloco' => $bloco, 'pausa' => $pausa, 'agora' => $agora]);
$noBloco = $bloco !== null && $bloco['estado'] !== 'fechando' && $triagem === [];
$linha = static function (array $acao) use ($v, $energias, $noBloco, $itens, $areas): string {
    $id = (int) $acao['id'];
    $marcar = '<input type="checkbox" class="form-check-input mt-2" form="espurgo" name="acoes[]" data-tipo="numero" value="' . $id . '" aria-label="' . $v->t('pomodoro.roe.escolher', ['texto' => $acao['texto']]) . '">';
    return $v->montar('pomodoro/_acao', [
        'acao' => $acao, 'energias' => $energias, 'antes' => $marcar,
        'destinos' => $noBloco ? ['bloco', 'backlog_dia', 'descartada'] : ['backlog_dia', 'descartada'],
        'descarte' => 'pomodoro.roe.espurgar',
        'depois' => $v->montar('pomodoro/_promover', ['acao' => $acao, 'itens' => $itens, 'areas' => $areas]),
    ]);
};
?>
<div data-mostra-acoes>
    <?= $v->montar('pomodoro/_nova_acao', ['lugar' => 'roe', 'energias' => $energias, 'semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?>
    <?php if ($lista !== [] || $energia !== null): ?>
        <?= $v->montar('pomodoro/_energia', ['energias' => $energias, 'energia' => $energia, 'endereco' => '/pomodoro/roe']) ?>
    <?php endif; ?>
    <?php if ($lista !== []): ?>
        <?= $v->montar('pomodoro/_grupos', ['lista' => $lista, 'linha' => $linha]) ?>
        <form id="espurgo" method="post" data-api="/app/v1/pomodoro/roe/espurgar" data-listas="acoes" data-recado="<?= $v->t('pomodoro.roe.espurgadas') ?>" data-desfazer class="mt-3">
            <button type="submit" class="btn btn-outline-secondary"><?= $v->t('pomodoro.roe.espurgar_escolhidas') ?></button> <?= $v->conceito('espurgo') ?>
        </form>
    <?php elseif ($energia !== null): ?>
        <p class="urdi-vazio"><?= $v->t('pomodoro.energia.nada_neste_nivel') ?></p>
    <?php else: ?>
        <?= $v->montar('pomodoro/_vazio', ['chave' => 'roe', 'conceito' => 'roe']) ?>
    <?php endif; ?>
</div>
