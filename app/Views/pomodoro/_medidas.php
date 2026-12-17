<?php
/**
 * Uma tabela de indicadores: uma medida por linha. Sem valor, "—" e um aviso discreto do porquê.
 * @var App\Suporte\Visao\Visao $v
 * @var string $titulo pomodoro.relatorios.grupo.<titulo>
 * @var list<array{0: string, 1: string|null, 2?: string|null, 3?: string|null}> $linhas medida, valor em HTML (ou null), conceito e o aviso (pomodoro.relatorios.sem.<aviso>)
 */
?>
<section class="col-lg-6" aria-labelledby="grupo-<?= $titulo ?>">
    <h2 id="grupo-<?= $titulo ?>" class="h5"><?= $v->t("pomodoro.relatorios.grupo.{$titulo}") ?></h2>
    <table class="table table-sm align-middle urdi-medidas">
        <tbody>
            <?php foreach ($linhas as $linha): [$medida, $valor] = $linha; $conceito = $linha[2] ?? null; $aviso = $linha[3] ?? null; ?>
                <tr>
                    <th scope="row"><?= $v->t("pomodoro.relatorios.medida.{$medida}") ?><?= $conceito !== null ? ' ' . $v->conceito($conceito) : '' ?></th>
                    <td>
                        <?php if ($valor !== null): ?><?= $valor ?><?php else: ?>
                            <span aria-hidden="true">—</span>
                            <?php if ($aviso !== null): ?><span class="d-block small text-body-secondary"><?= $v->t("pomodoro.relatorios.sem.{$aviso}") ?></span><?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>
