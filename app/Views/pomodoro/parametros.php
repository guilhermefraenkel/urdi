<?php
/**
 * Parâmetros do Pomodoro e o jeito de ver a Urdi (língua, fuso, nomes, visual).
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $parametros
 * @var list<array<string, mixed>> $rotinas as ativas, para escolher
 * @var array<string, mixed> $preferencias
 * @var array<string, string> $idiomas
 * @var list<string> $fusos
 */
use App\Services\Pomodoro\Parametros;
use App\Services\Preferencias;
use App\Suporte\Idioma\Titulos;

$v->definirTitulo($v->tCru('pomodoro.tela.parametros'));
echo $v->montar('pomodoro/_cabecalho', ['norna' => 'skuld', 'nome' => $v->t('pomodoro.tela.parametros')]);
$escolhas = [
    'modo_nomes' => [array_combine(Titulos::MODOS, array_map(fn (string $m) => $v->tCru('codigo.modo_nomes.' . $m), Titulos::MODOS)), $preferencias['modo_nomes']],
    'idioma' => [$idiomas, $preferencias['idioma']],
    'fuso_horario' => [array_combine($fusos, array_map(static fn (string $f) => str_replace('_', ' ', $f), $fusos)), $preferencias['fuso_horario']],
    'notacao_codigo' => [array_combine(Preferencias::NOTACOES, array_map(fn (string $m) => $v->tCru('codigo.notacao_codigo.' . $m), Preferencias::NOTACOES)), $preferencias['notacao_codigo']],
    'modo_escuro' => [array_combine(Preferencias::MODOS_ESCURO, array_map(fn (string $m) => $v->tCru('codigo.modo_escuro.' . $m), Preferencias::MODOS_ESCURO)), $preferencias['modo_escuro']],
];
?>
<section class="urdi-cartao mb-4" aria-labelledby="sec-tempos">
    <h2 id="sec-tempos" class="h5"><?= $v->t('pomodoro.parametros.tempos') ?></h2>
    <form method="post" data-metodo="PATCH" data-api="/app/v1/pomodoro/parametros" data-recado="<?= $v->t('pomodoro.gravado') ?>">
        <div class="row g-3">
            <?php foreach (Parametros::FAIXAS as $campo => [$minimo, $maximo]): ?>
                <div class="col-sm-6">
                    <label class="form-label" for="<?= $campo ?>"><?= $v->t("pomodoro.parametros.{$campo}") ?></label>
                    <input type="number" class="form-control" id="<?= $campo ?>" name="<?= $campo ?>" data-tipo="numero" min="<?= $minimo ?>" max="<?= $maximo ?>" required value="<?= (int) $parametros[$campo] ?>">
                </div>
            <?php endforeach; ?>
        </div>
        <h3 class="h6 mt-4"><?= $v->titulo('orvalho') ?></h3>
        <p class="form-text"><?= $v->t('pomodoro.parametros.rotinas') ?></p>
        <div class="row g-3">
            <?php foreach (Parametros::ROTINAS as $campo): $atual = $parametros[$campo]; $achou = $atual === null; ?>
                <div class="col-sm-6">
                    <label class="form-label" for="<?= $campo ?>"><?= $v->t("pomodoro.parametros.{$campo}") ?></label>
                    <select class="form-select" id="<?= $campo ?>" name="<?= $campo ?>" data-tipo="nulo">
                        <option value=""><?= $v->t('pomodoro.parametros.nenhuma_rotina') ?></option>
                        <?php foreach ($rotinas as $rotina): $achou = $achou || $rotina['codigo'] === $atual; $codigo = $v->codigo($rotina); ?>
                            <option value="#<?= (int) $rotina['codigo'] ?>" translate="no"<?= $rotina['codigo'] === $atual ? ' selected' : '' ?>><?= $codigo !== '' ? $codigo . ' · ' : '' ?><?= $v->e($rotina['nome']) ?></option>
                        <?php endforeach; ?>
                        <?php if (!$achou): ?><option value="#<?= (int) $atual ?>" selected translate="no">#<?= (int) $atual ?></option><?php endif; ?>
                    </select>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="submit" class="btn btn-primary mt-3"><?= $v->t('pomodoro.gravar') ?></button>
    </form>
</section>

<section class="urdi-cartao mb-4" aria-labelledby="sec-visual">
    <h2 id="sec-visual" class="h5"><?= $v->t('pomodoro.parametros.visual') ?></h2>
    <form method="post" data-metodo="PATCH" data-api="/app/v1/preferencias" data-ir="/pomodoro/parametros">
        <div class="row g-3">
            <?php foreach ($escolhas as $campo => [$opcoes, $atual]): ?>
                <div class="col-sm-6">
                    <label class="form-label" for="<?= $campo ?>"><?= $v->t("pomodoro.parametros.{$campo}") ?></label>
                    <select class="form-select" id="<?= $campo ?>" name="<?= $campo ?>"<?= in_array($campo, ['idioma', 'fuso_horario'], true) ? ' translate="no"' : '' ?>>
                        <?php foreach ($opcoes as $valor => $rotulo): ?><option value="<?= $v->e((string) $valor) ?>"<?= $valor === $atual ? ' selected' : '' ?>><?= $v->e($rotulo) ?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endforeach; ?>
        </div>
        <?php foreach (['reduzir_animacoes', 'celebracao'] as $campo): ?>
            <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" id="<?= $campo ?>" name="<?= $campo ?>" data-tipo="booleano"<?= $preferencias[$campo] ? ' checked' : '' ?>>
                <label class="form-check-label" for="<?= $campo ?>"><?= $v->t("pomodoro.parametros.{$campo}") ?></label>
            </div>
        <?php endforeach; ?>
        <button type="submit" class="btn btn-primary mt-3"><?= $v->t('pomodoro.gravar') ?></button>
    </form>
</section>

<section class="urdi-cartao" aria-labelledby="sec-privacidade">
    <h2 id="sec-privacidade" class="h5"><?= $v->t('pomodoro.parametros.privacidade') ?></h2>
    <form method="post" data-metodo="PATCH" data-api="/app/v1/preferencias/privacidade" data-recado="<?= $v->t('pomodoro.gravado') ?>">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="ajudar_melhorar" name="ajudar_melhorar" data-tipo="booleano" aria-describedby="ajudar_melhorar_texto"<?= $preferencias['ajudar_melhorar'] ? ' checked' : '' ?>>
            <label class="form-check-label" for="ajudar_melhorar"><?= $v->t('pomodoro.parametros.ajudar_melhorar', ['marca' => $v->tCru('marca.nome')]) ?></label>
        </div>
        <p id="ajudar_melhorar_texto" class="form-text"><?= $v->t('pomodoro.parametros.ajudar_melhorar_texto') ?></p>
        <button type="submit" class="btn btn-primary"><?= $v->t('pomodoro.gravar') ?></button>
    </form>
</section>
