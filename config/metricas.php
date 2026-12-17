<?php

declare(strict_types=1);

/**
 * Os eventos de uso que a Urdi pode registrar, e o que cada um pode levar. O que não está aqui
 * não é gravado: nem evento, nem propriedade, nem valor fora do combinado.
 * Um módulo novo acrescenta aqui as suas linhas e emite o evento por App\Suporte\Eventos\Eventos.
 *
 * Cada propriedade é: 'sim_nao', uma faixa de inteiros ['de' => 1, 'ate' => 180] ou a lista de códigos neutros.
 * Nunca: texto da pessoa, código ou id de item, nada que indique saúde, humor ou produtividade.
 */
$minutos = ['de' => 1, 'ate' => 180];

return [
    'pomodoro.bloco_iniciado' => [],
    'pomodoro.bloco_encerrado' => ['encerramento' => ['antes', 'no_tempo', 'estendido']],
    'pomodoro.pausa_encerrada' => ['tipo' => ['curta', 'longa'], 'encerramento' => ['antes', 'no_tempo', 'estendido']],
    'pomodoro.captura' => ['dentro_do_bloco' => 'sim_nao'],
    'pomodoro.acao_desdobrada' => [],
    'pomodoro.triagem_concluida' => [],
    'pomodoro.filtro_energia' => ['energia' => ['baixa', 'media', 'alta']],
    'pomodoro.parametros_alterados' => [
        'x_execucao_min' => $minutos,
        'y_pausa_min' => $minutos,
        'z_descanso_min' => $minutos,
        'n_blocos_ate_descanso' => ['de' => 1, 'ate' => 12],
    ],
    'pomodoro.ms_definida' => ['mantida' => 'sim_nao'],
    'pomodoro.uc_definida' => [],
    'pomodoro.fechamento_dia_aberto' => [],
    'pomodoro.desfazer' => [],
];
