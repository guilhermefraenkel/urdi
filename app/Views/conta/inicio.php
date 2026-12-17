<?php
/**
 * Página inicial provisória (Fase 2).
 * @var App\Suporte\Visao\Visao $v
 * @var array<string, mixed> $conta
 * @var array<string, mixed> $preferencia
 * @var list<array<string, mixed>> $sessoes
 * @var int|null $sessaoAtual
 * @var array<string, string> $idiomas
 * @var list<string> $fusos
 * @var bool $administrador
 * @var list<array<string, mixed>> $convites
 * @var array<string, mixed>|null $conviteNovo
 * @var string|null $aviso
 * @var string|null $erro
 * @var array<string, mixed> $erroParametros
 * @var string|null $erroEm
 * @var int $minimoSenha
 */
use App\Suporte\Banco\Datas;
use App\Suporte\Idioma\Titulos;

$v->definirTitulo($v->tCru('conta.titulo_pagina'));
$modoAtual = (string) $preferencia['modo_nomes'];
$erroAqui = function (string $secao) use ($v, $erro, $erroEm, $erroParametros): string {
    return ($erro !== null && $erroEm === $secao)
        ? '<div class="alert urdi-alerta" role="alert">' . $v->t('erro.' . $erro, $erroParametros) . '</div>'
        : '';
};
?>
<h1 class="h3 mb-2"><?= $v->t('conta.boas_vindas', ['nome' => (string) $conta['nome']]) ?></h1>
<p class="text-body-secondary"><?= $v->t('conta.a_caminho') ?></p>

<?php if ($aviso !== null): ?>
    <div class="alert alert-success urdi-aviso" role="status"><?= $v->t('conta.aviso.' . $aviso) ?></div>
<?php endif; ?>

<section class="urdi-cartao mt-4" aria-labelledby="sec-pomodoro">
    <h2 id="sec-pomodoro" class="h5"><?= $v->t('pomodoro.nome') ?></h2>
    <p><?= $v->t('conta.pomodoro') ?></p>
    <a class="btn btn-primary" href="/pomodoro"><?= $v->t('conta.abrir_pomodoro') ?></a>
</section>

<section class="urdi-cartao mt-4" aria-labelledby="sec-nornas">
    <h2 id="sec-nornas" class="h5"><?= $v->t('inicio.nornas.titulo') ?></h2>
    <p><?= $v->t('inicio.nornas.explicacao') ?></p>
    <ul class="urdi-nornas list-unstyled d-flex flex-wrap gap-4 my-3">
        <?php foreach (['skuld', 'verdandi', 'urd'] as $norna): ?>
            <li><?= $v->titulo($norna) ?></li>
        <?php endforeach; ?>
    </ul>
    <?= $erroAqui('preferencias') ?>
    <form method="post" action="/preferencias" class="row g-2 align-items-end">
        <?= $v->csrfCampo() ?>
        <div class="col-sm-auto">
            <label for="modo_nomes" class="form-label"><?= $v->t('inicio.nornas.modo') ?></label>
            <select id="modo_nomes" name="modo_nomes" class="form-select">
                <?php foreach (Titulos::MODOS as $modo): ?>
                    <option value="<?= $v->e($modo) ?>"<?= $modo === $modoAtual ? ' selected' : '' ?>><?= $v->t('codigo.modo_nomes.' . $modo) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-auto">
            <label for="idioma" class="form-label"><?= $v->t('inicio.idioma') ?></label>
            <select id="idioma" name="idioma" class="form-select">
                <?php foreach ($idiomas as $codigo => $nomeIdioma): ?>
                    <option value="<?= $v->e($codigo) ?>" translate="no"<?= $codigo === $conta['idioma'] ? ' selected' : '' ?>><?= $v->e($nomeIdioma) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-auto">
            <label for="fuso" class="form-label"><?= $v->t('conta.fuso') ?></label>
            <select id="fuso" name="fuso" class="form-select">
                <?php foreach ($fusos as $fuso): ?>
                    <option value="<?= $v->e($fuso) ?>" translate="no"<?= $fuso === $conta['fuso_horario'] ? ' selected' : '' ?>><?= $v->e(str_replace('_', ' ', $fuso)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-auto">
            <button type="submit" class="btn btn-primary"><?= $v->t('conta.gravar') ?></button>
        </div>
    </form>
    <p class="form-text mt-2"><?= $v->t('conta.agora') ?> <?= $v->dataHora($agora, 'longa') ?></p>
</section>

<section class="urdi-cartao mt-4" id="acessos" aria-labelledby="sec-acessos" tabindex="-1">
    <h2 id="sec-acessos" class="h5"><?= $v->t('conta.acessos.titulo') ?></h2>
    <p><?= $v->t('conta.acessos.explicacao') ?></p>
    <?= $erroAqui('acessos') ?>
    <ul class="list-unstyled urdi-sessoes">
        <?php foreach ($sessoes as $sessao): $atual = (int) $sessao['id'] === $sessaoAtual; ?>
            <li class="urdi-sessao">
                <div>
                    <strong translate="no"><?= $v->e((string) $sessao['nome']) ?></strong>
                    <?php if ($atual): ?><span class="badge text-bg-secondary ms-1"><?= $v->t('conta.acessos.este') ?></span><?php endif; ?>
                    <div class="small text-body-secondary">
                        <?= $v->t('conta.acessos.entrou', ['jeito' => $v->tCru('codigo.jeito_entrada.' . $sessao['jeito_entrada'])]) ?>
                        <?= $v->dataHora(Datas::doBanco((string) $sessao['criada_em'])) ?> ·
                        <?= $v->t('conta.acessos.ultimo_uso') ?> <?= $v->dataHora(Datas::doBanco((string) $sessao['ultimo_uso_em'])) ?>
                        <?php if ((int) $sessao['lembrar'] === 1): ?> · <?= $v->t('conta.acessos.lembrado') ?><?php endif; ?>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <form method="post" action="/sessoes/<?= (int) $sessao['id'] ?>/nome" class="d-flex gap-2">
                        <?= $v->csrfCampo() ?>
                        <label class="visually-hidden" for="nome-sessao-<?= (int) $sessao['id'] ?>"><?= $v->t('conta.acessos.novo_nome') ?></label>
                        <input type="text" class="form-control form-control-sm" id="nome-sessao-<?= (int) $sessao['id'] ?>" name="nome" value="<?= $v->e((string) $sessao['nome']) ?>" maxlength="80" required>
                        <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $v->t('conta.acessos.renomear') ?></button>
                    </form>
                    <form method="post" action="/sessoes/<?= (int) $sessao['id'] ?>/encerrar">
                        <?= $v->csrfCampo() ?>
                        <button type="submit" class="btn btn-sm btn-outline-secondary"><?= $atual ? $v->t('conta.acessos.sair_deste') : $v->t('conta.acessos.desconectar') ?></button>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if (count($sessoes) > 1): ?>
        <form method="post" action="/sessoes/encerrar-outras">
            <?= $v->csrfCampo() ?>
            <button type="submit" class="btn btn-outline-secondary"><?= $v->t('conta.acessos.desconectar_outras') ?></button>
        </form>
    <?php endif; ?>
</section>

<section class="urdi-cartao mt-4" id="senha" aria-labelledby="sec-senha" tabindex="-1">
    <?php $temSenha = $conta['senha_hash'] !== null; ?>
    <h2 id="sec-senha" class="h5"><?= $temSenha ? $v->t('conta.senha.trocar_titulo') : $v->t('conta.senha.criar_titulo') ?></h2>
    <p><?= $temSenha ? $v->t('conta.senha.trocar_explicacao') : $v->t('conta.senha.criar_explicacao') ?></p>
    <?= $erroAqui('senha') ?>
    <form method="post" action="/senha" novalidate>
        <?= $v->csrfCampo() ?>
        <input type="email" class="visually-hidden" name="usuario" value="<?= $v->e((string) $conta['email']) ?>" autocomplete="username" tabindex="-1" aria-hidden="true">
        <?php if ($temSenha): ?>
            <label for="senha_atual" class="form-label"><?= $v->t('acesso.campo.senha_atual') ?></label>
            <input type="password" class="form-control mb-3" id="senha_atual" name="senha_atual" autocomplete="current-password" required>
        <?php endif; ?>
        <label for="senha_nova" class="form-label"><?= $v->t('acesso.campo.nova_senha') ?></label>
        <input type="password" class="form-control" id="senha_nova" name="senha" autocomplete="new-password" minlength="<?= $minimoSenha ?>" required aria-describedby="senha-ajuda">
        <div class="form-text" id="senha-ajuda"><?= $v->t('acesso.senha_ajuda', ['minimo' => $minimoSenha]) ?></div>
        <label for="confirmacao" class="form-label mt-3"><?= $v->t('acesso.campo.confirmacao') ?></label>
        <input type="password" class="form-control" id="confirmacao" name="confirmacao" autocomplete="new-password" required>
        <div class="form-check my-3">
            <input class="form-check-input" type="checkbox" name="desconectar_outras" value="1" id="senha_desconectar">
            <label class="form-check-label" for="senha_desconectar"><?= $v->t('conta.senha.desconectar_outras') ?></label>
        </div>
        <button type="submit" class="btn btn-primary"><?= $temSenha ? $v->t('conta.senha.trocar') : $v->t('conta.senha.criar') ?></button>
    </form>
</section>

<?php if ($administrador): ?>
<section class="urdi-cartao mt-4" id="convites" aria-labelledby="sec-convites" tabindex="-1">
    <h2 id="sec-convites" class="h5"><?= $v->t('conta.convites.titulo') ?></h2>
    <p><?= $v->t('conta.convites.explicacao') ?></p>
    <?= $erroAqui('convites') ?>
    <?php if ($conviteNovo !== null): ?>
        <div class="alert alert-success" role="status">
            <p class="mb-2"><?= $conviteNovo['email'] !== '' ? $v->t('conta.convites.criado_email', ['email' => $conviteNovo['email']]) : $v->t('conta.convites.criado_link') ?></p>
            <label for="link-convite" class="form-label"><?= $v->t('conta.convites.link') ?></label>
            <div class="input-group">
                <input type="text" class="form-control" id="link-convite" value="<?= $v->e($conviteNovo['link']) ?>" readonly translate="no">
                <button type="button" class="btn btn-outline-secondary" data-copiar="link-convite" data-copiado="<?= $v->t('conta.convites.copiado') ?>"><?= $v->t('conta.convites.copiar') ?></button>
            </div>
            <p class="form-text mb-0"><?= $v->t('conta.convites.uma_vez') ?> <?= $v->t('conta.convites.valido_ate') ?> <?= $v->dataHora($conviteNovo['valido_ate']) ?></p>
        </div>
    <?php endif; ?>
    <form method="post" action="/admin/convites" class="row g-2 align-items-end">
        <?= $v->csrfCampo() ?>
        <div class="col-sm">
            <label for="convite_email" class="form-label"><?= $v->t('conta.convites.email') ?></label>
            <input type="email" class="form-control" id="convite_email" name="email" autocomplete="off" aria-describedby="convite-email-ajuda">
            <div class="form-text" id="convite-email-ajuda"><?= $v->t('conta.convites.email_ajuda') ?></div>
        </div>
        <div class="col-sm-auto">
            <label for="convite_dias" class="form-label"><?= $v->t('conta.convites.dias') ?></label>
            <input type="number" class="form-control" id="convite_dias" name="dias" value="<?= App\Services\Acesso\Convites::DIAS_PADRAO ?>" min="1" max="<?= App\Services\Acesso\Convites::DIAS_MAXIMO ?>">
        </div>
        <div class="col-sm-auto align-self-start mt-sm-4 pt-sm-2">
            <button type="submit" class="btn btn-primary"><?= $v->t('conta.convites.gerar') ?></button>
        </div>
    </form>
    <?php if ($convites !== []): ?>
        <div class="table-responsive mt-3">
            <table class="table table-sm align-middle">
                <thead><tr>
                    <th scope="col"><?= $v->t('conta.convites.col_para') ?></th>
                    <th scope="col"><?= $v->t('conta.convites.col_criado') ?></th>
                    <th scope="col"><?= $v->t('conta.convites.col_validade') ?></th>
                    <th scope="col"><?= $v->t('conta.convites.col_situacao') ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($convites as $convite): ?>
                    <tr>
                        <td><?= $convite['email'] !== null ? '<span translate="no">' . $v->e((string) $convite['email']) . '</span>' : $v->t('conta.convites.por_link') ?></td>
                        <td><?= $v->dataHora(Datas::doBanco((string) $convite['criado_em'])) ?></td>
                        <td><?= $v->dataHora(Datas::doBanco((string) $convite['valido_ate'])) ?></td>
                        <td><?= $v->t('codigo.situacao_convite.' . $convite['situacao']) ?><?= $convite['conta_nome'] !== null ? ' · <span translate="no">' . $v->e((string) $convite['conta_nome']) . '</span>' : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
