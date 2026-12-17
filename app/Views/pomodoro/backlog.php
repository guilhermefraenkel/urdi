<?php
/**
 * Backlog do dia: o que fica para os próximos blocos de hoje.
 * @var App\Suporte\Visao\Visao $v
 * @var list<array<string, mixed>> $lista
 * @var string|null $energia
 * @var list<string> $energias
 * @var array<string, mixed>|null $bloco
 * @var array<string, mixed>|null $pausa
 * @var string $agora
 * @var list<array<string, mixed>> $triagem
 * @var array<string, mixed>|null $semanaAtual
 * @var list<array<string, mixed>> $vetores
 */
$v->definirTitulo($v->tCru('pomodoro.tela.backlog'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'skuld', 'nome' => $v->t('pomodoro.tela.backlog') . ' ' . $v->conceito('backlog')]);
echo $v->montar('pomodoro/_em_curso', ['bloco' => $bloco, 'pausa' => $pausa, 'agora' => $agora]);
$noBloco = $bloco !== null && $bloco['estado'] !== 'fechando' && $triagem === [];
$linha = static fn (array $acao): string => $v->montar('pomodoro/_acao', [
    'acao' => $acao, 'energias' => $energias, 'destinos' => $noBloco ? ['bloco', 'roe', 'descartada'] : ['roe', 'descartada'],
]);
?>
<div data-mostra-acoes>
    <?= $v->montar('pomodoro/_nova_acao', ['lugar' => 'backlog_dia', 'energias' => $energias, 'semanaAtual' => $semanaAtual, 'vetores' => $vetores]) ?>
    <?php if ($lista !== [] || $energia !== null): ?>
        <?= $v->montar('pomodoro/_energia', ['energias' => $energias, 'energia' => $energia, 'endereco' => '/pomodoro/backlog']) ?>
    <?php endif; ?>
    <?php if ($lista !== []): ?>
        <?= $v->montar('pomodoro/_grupos', ['lista' => $lista, 'linha' => $linha]) ?>
    <?php elseif ($energia !== null): ?>
        <p class="urdi-vazio"><?= $v->t('pomodoro.energia.nada_neste_nivel') ?></p>
    <?php else: ?>
        <?= $v->montar('pomodoro/_vazio', ['chave' => 'backlog', 'conceito' => 'backlog']) ?>
    <?php endif; ?>
</div>
