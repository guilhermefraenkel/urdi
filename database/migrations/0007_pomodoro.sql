-- Urdi · Pomodoro · Fase 1 (Prompt do módulo Pomodoro -v11; Modelo de dados -v5, seção 8).
-- Ligações com a esteira guardam sempre o código único, que nunca muda; o fragmentado só é montado na exibição.
-- "data" é o dia local da pessoa; os momentos são gravados em UTC.

CREATE TABLE parametros_pomodoro (
    conta_id                        BIGINT UNSIGNED NOT NULL,
    x_execucao_min                  SMALLINT UNSIGNED NOT NULL DEFAULT 25,
    y_pausa_min                     SMALLINT UNSIGNED NOT NULL DEFAULT 5,
    z_descanso_min                  SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    n_blocos_ate_descanso           TINYINT UNSIGNED NOT NULL DEFAULT 4,
    rotina_planejamento_semanal_id  INT UNSIGNED NULL COMMENT 'código único da rotina que o planejamento fecha',
    rotina_planejamento_diario_id   INT UNSIGNED NULL COMMENT 'código único da rotina que o planejamento fecha',
    origem_registro                 VARCHAR(12) NOT NULL,
    criado_em                       DATETIME NOT NULL,
    atualizado_em                   DATETIME NOT NULL,
    criado_por                      BIGINT UNSIGNED NOT NULL,
    alterado_por                    BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (conta_id),
    CONSTRAINT fk_param_pomodoro_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meta_semana (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    texto            VARCHAR(500) NOT NULL,
    origem_registro  VARCHAR(12) NOT NULL,
    criado_em        DATETIME NOT NULL,
    atualizado_em    DATETIME NOT NULL,
    criado_por       BIGINT UNSIGNED NOT NULL,
    alterado_por     BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY ix_meta_conta (conta_id),
    CONSTRAINT fk_meta_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE semana (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    inicio           DATE NOT NULL COMMENT 'sempre uma segunda-feira',
    meta_semana_id   BIGINT UNSIGNED NOT NULL,
    desfecho         VARCHAR(10) NOT NULL DEFAULT 'em_aberto' COMMENT 'em_aberto | concluida | mantida | abandonada',
    avaliada_em      DATETIME NULL,
    origem_registro  VARCHAR(12) NOT NULL,
    criado_em        DATETIME NOT NULL,
    atualizado_em    DATETIME NOT NULL,
    criado_por       BIGINT UNSIGNED NOT NULL,
    alterado_por     BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_semana (conta_id, inicio),
    CONSTRAINT fk_semana_conta FOREIGN KEY (conta_id) REFERENCES conta (id),
    CONSTRAINT fk_semana_meta FOREIGN KEY (meta_semana_id) REFERENCES meta_semana (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vetor_dia (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    data             DATE NOT NULL,
    tipo             VARCHAR(3) NOT NULL COMMENT 'uc | atv',
    ordem            TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 a 3 nas 3ATV',
    texto            VARCHAR(500) NOT NULL,
    uc_id            BIGINT UNSIGNED NULL,
    avaliacao        VARCHAR(12) NULL COMMENT 'atendi | parcial | nao_atendi',
    avaliada_em      DATETIME NULL,
    origem_registro  VARCHAR(12) NOT NULL,
    criado_em        DATETIME NOT NULL,
    atualizado_em    DATETIME NOT NULL,
    criado_por       BIGINT UNSIGNED NOT NULL,
    alterado_por     BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vetor_dia (conta_id, data, tipo, ordem),
    CONSTRAINT fk_vetor_conta FOREIGN KEY (conta_id) REFERENCES conta (id),
    CONSTRAINT fk_vetor_uc FOREIGN KEY (uc_id) REFERENCES vetor_dia (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE acao_recorrente (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    texto            VARCHAR(500) NOT NULL,
    ativa            TINYINT(1) NOT NULL DEFAULT 1,
    ordem            INT NOT NULL DEFAULT 0,
    item_esteira_id  INT UNSIGNED NULL COMMENT 'código único',
    energia          VARCHAR(6) NULL COMMENT 'baixa | media | alta',
    origem_registro  VARCHAR(12) NOT NULL,
    criado_em        DATETIME NOT NULL,
    atualizado_em    DATETIME NOT NULL,
    criado_por       BIGINT UNSIGNED NOT NULL,
    alterado_por     BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY ix_recorrente (conta_id, ativa, ordem),
    CONSTRAINT fk_recorrente_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE acao (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id            BIGINT UNSIGNED NOT NULL,
    texto               VARCHAR(500) NOT NULL,
    origem_inicial      VARCHAR(10) NOT NULL COMMENT 'programada | fuga | recorrente | backlog | roe | captura',
    acao_pai_id         BIGINT UNSIGNED NULL,
    item_esteira_id     INT UNSIGNED NULL COMMENT 'código único de AC, projeto, tarefa ou rotina',
    energia             VARCHAR(6) NULL COMMENT 'baixa | media | alta',
    lugar               VARCHAR(12) NOT NULL COMMENT 'bloco | backlog_dia | roe | concluida | descartada | promovida | desdobrada',
    backlog_data        DATE NULL,
    promovida_para_id   INT UNSIGNED NULL COMMENT 'código único da tarefa ou do projeto criado',
    espurgada           TINYINT(1) NOT NULL DEFAULT 0,
    acao_recorrente_id  BIGINT UNSIGNED NULL,
    recorrente_data     DATE NULL COMMENT 'o dia em que a Ação Recorrente gerou esta ação',
    origem_registro     VARCHAR(12) NOT NULL,
    criado_em           DATETIME NOT NULL,
    atualizado_em       DATETIME NOT NULL,
    criado_por          BIGINT UNSIGNED NOT NULL,
    alterado_por        BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_acao_recorrente_dia (acao_recorrente_id, recorrente_data),
    KEY ix_acao_lugar (conta_id, lugar, backlog_data),
    KEY ix_acao_pai (acao_pai_id),
    CONSTRAINT fk_acao_conta FOREIGN KEY (conta_id) REFERENCES conta (id),
    CONSTRAINT fk_acao_pai FOREIGN KEY (acao_pai_id) REFERENCES acao (id),
    CONSTRAINT fk_acao_recorrente FOREIGN KEY (acao_recorrente_id) REFERENCES acao_recorrente (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE acao_vetor (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id   BIGINT UNSIGNED NOT NULL,
    acao_id    BIGINT UNSIGNED NOT NULL,
    tipo       VARCHAR(3) NOT NULL COMMENT 'ms | uc | atv',
    vetor_id   BIGINT UNSIGNED NOT NULL COMMENT 'meta_semana.id (ms) ou vetor_dia.id (uc, atv)',
    PRIMARY KEY (id),
    UNIQUE KEY uq_acao_vetor (acao_id, tipo, vetor_id),
    KEY ix_acao_vetor_conta (conta_id, tipo, vetor_id),
    CONSTRAINT fk_acao_vetor_acao FOREIGN KEY (acao_id) REFERENCES acao (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bloco (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id           BIGINT UNSIGNED NOT NULL,
    data               DATE NOT NULL COMMENT 'o dia em que começou (ou o da programação, enquanto não começa)',
    sequencia_no_dia   SMALLINT UNSIGNED NOT NULL,
    estado             VARCHAR(12) NOT NULL DEFAULT 'programando' COMMENT 'programando | em_execucao | fechando | fechado',
    inicio             DATETIME NULL,
    minutos_previstos  SMALLINT UNSIGNED NULL COMMENT 'o X em vigor quando o bloco começou',
    fim_previsto       DATETIME NULL COMMENT 'muda quando o bloco é estendido',
    fim_real           DATETIME NULL,
    encerramento       VARCHAR(10) NULL COMMENT 'antes | no_tempo | estendido',
    vazio              TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'bloco sem movimento',
    aberto             TINYINT(1) GENERATED ALWAYS AS (IF(estado = 'fechado', NULL, 1)) STORED COMMENT 'garante um só bloco aberto por conta',
    origem_registro    VARCHAR(12) NOT NULL,
    criado_em          DATETIME NOT NULL,
    atualizado_em      DATETIME NOT NULL,
    criado_por         BIGINT UNSIGNED NOT NULL,
    alterado_por       BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bloco_aberto (conta_id, aberto),
    UNIQUE KEY uq_bloco_sequencia (conta_id, data, sequencia_no_dia),
    CONSTRAINT fk_bloco_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pausa (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id           BIGINT UNSIGNED NOT NULL,
    bloco_id           BIGINT UNSIGNED NOT NULL,
    tipo               VARCHAR(5) NOT NULL COMMENT 'curta | longa',
    inicio             DATETIME NOT NULL,
    minutos_previstos  SMALLINT UNSIGNED NOT NULL COMMENT 'o Y ou o Z em vigor quando a pausa começou',
    fim_previsto       DATETIME NOT NULL,
    fim_real           DATETIME NULL,
    encerramento       VARCHAR(10) NULL COMMENT 'antes | no_tempo | estendido',
    em_curso           TINYINT(1) GENERATED ALWAYS AS (IF(fim_real IS NULL, 1, NULL)) STORED COMMENT 'garante uma só pausa em curso por conta',
    origem_registro    VARCHAR(12) NOT NULL,
    criado_em          DATETIME NOT NULL,
    atualizado_em      DATETIME NOT NULL,
    criado_por         BIGINT UNSIGNED NOT NULL,
    alterado_por       BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pausa_bloco (bloco_id),
    UNIQUE KEY uq_pausa_em_curso (conta_id, em_curso),
    CONSTRAINT fk_pausa_conta FOREIGN KEY (conta_id) REFERENCES conta (id),
    CONSTRAINT fk_pausa_bloco FOREIGN KEY (bloco_id) REFERENCES bloco (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bloco_acao (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id     BIGINT UNSIGNED NOT NULL,
    bloco_id     BIGINT UNSIGNED NOT NULL,
    acao_id      BIGINT UNSIGNED NOT NULL,
    origem       VARCHAR(10) NOT NULL COMMENT 'programada | fuga',
    nasceu_fuga  TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'era fuga neste mesmo bloco e foi trazida para a execução',
    marca        VARCHAR(10) NULL COMMENT 'concluida | andou | nao_tocada',
    marcada_em   DATETIME NULL,
    retirada_em  DATETIME NULL COMMENT 'saiu do bloco antes do fechamento (a linha fica)',
    desfeito_em  DATETIME NULL COMMENT 'a entrada no bloco foi desfeita: não conta nos indicadores',
    criado_em    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bloco_acao (bloco_id, acao_id),
    KEY ix_bloco_acao_acao (acao_id),
    KEY ix_bloco_acao_conta (conta_id, bloco_id),
    CONSTRAINT fk_bloco_acao_bloco FOREIGN KEY (bloco_id) REFERENCES bloco (id),
    CONSTRAINT fk_bloco_acao_acao FOREIGN KEY (acao_id) REFERENCES acao (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE acao_movimento (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id             BIGINT UNSIGNED NOT NULL,
    acao_id              BIGINT UNSIGNED NOT NULL,
    datahora             DATETIME NOT NULL,
    tipo                 VARCHAR(12) NOT NULL COMMENT 'nascer | mover | programar | marcar | desdobrar | concluir_mae | promover | desfazer',
    de                   VARCHAR(12) NULL COMMENT 'lugar, marca ou origem anterior',
    para                 VARCHAR(12) NULL,
    bloco_id             BIGINT UNSIGNED NULL,
    observacao           VARCHAR(500) NULL,
    auditoria_id         BIGINT UNSIGNED NULL COMMENT 'guarda o estado anterior, para desfazer',
    origem_registro      VARCHAR(12) NOT NULL,
    criado_por           BIGINT UNSIGNED NOT NULL,
    desfeito_em          DATETIME NULL,
    desfaz_movimento_id  BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY ix_movimento_acao (conta_id, acao_id, id),
    KEY ix_movimento_data (conta_id, datahora),
    KEY ix_movimento_auditoria (auditoria_id),
    CONSTRAINT fk_movimento_acao FOREIGN KEY (acao_id) REFERENCES acao (id),
    CONSTRAINT fk_movimento_bloco FOREIGN KEY (bloco_id) REFERENCES bloco (id),
    CONSTRAINT fk_movimento_auditoria FOREIGN KEY (auditoria_id) REFERENCES auditoria (id),
    CONSTRAINT fk_movimento_desfaz FOREIGN KEY (desfaz_movimento_id) REFERENCES acao_movimento (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
