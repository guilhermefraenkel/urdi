-- Urdi · núcleo · esteira (Modelo de dados -v4, seção 5). Usada a partir da Fase 3.
-- Autoria em todas as tabelas de dados do usuário; origem_registro definida pelo servidor.
-- pasta_id fica sem chave estrangeira até o módulo do Drive criar a tabela de pastas.

CREATE TABLE area (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    codigo_unico     INT UNSIGNED NOT NULL,
    numero           INT UNSIGNED NOT NULL,
    nome             VARCHAR(150) NOT NULL,
    peso             TINYINT UNSIGNED NOT NULL DEFAULT 2,
    ordem            INT NOT NULL DEFAULT 0,
    arquivada        TINYINT(1) NOT NULL DEFAULT 0,
    pasta_id         BIGINT UNSIGNED NULL,
    origem_registro  VARCHAR(12) NOT NULL,
    criado_em        DATETIME NOT NULL,
    atualizado_em    DATETIME NOT NULL,
    criado_por       BIGINT UNSIGNED NOT NULL,
    alterado_por     BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_area_codigo (conta_id, codigo_unico),
    UNIQUE KEY uq_area_numero (conta_id, numero),
    CONSTRAINT fk_area_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE item (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id             BIGINT UNSIGNED NOT NULL,
    codigo_unico         INT UNSIGNED NOT NULL,
    area_id              BIGINT UNSIGNED NOT NULL,
    tipo                 VARCHAR(10) NOT NULL COMMENT 'ac | projeto | agrupador',
    numero               INT UNSIGNED NOT NULL,
    nome                 VARCHAR(200) NOT NULL,
    status               VARCHAR(12) NOT NULL COMMENT 'ativo | pausado | ideia | encerrado | descartado',
    prioridade           TINYINT UNSIGNED NULL,
    complexidade         TINYINT UNSIGNED NULL,
    peso_ac              TINYINT UNSIGNED NULL,
    agrupador_id         BIGINT UNSIGNED NULL,
    ac_vinculada_id      BIGINT UNSIGNED NULL,
    data_criacao         DATE NOT NULL,
    data_referencia      DATE NULL,
    ultima_movimentacao  DATETIME NULL,
    nota                 DECIMAL(12,4) NULL,
    nota_calculada_em    DATETIME NULL,
    pasta_id             BIGINT UNSIGNED NULL,
    origem_registro      VARCHAR(12) NOT NULL,
    criado_em            DATETIME NOT NULL,
    atualizado_em        DATETIME NOT NULL,
    criado_por           BIGINT UNSIGNED NOT NULL,
    alterado_por         BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_item_codigo (conta_id, codigo_unico),
    KEY ix_item_area (conta_id, area_id, tipo, numero),
    KEY ix_item_fila (conta_id, status, nota),
    CONSTRAINT fk_item_conta FOREIGN KEY (conta_id) REFERENCES conta (id),
    CONSTRAINT fk_item_area FOREIGN KEY (area_id) REFERENCES area (id),
    CONSTRAINT fk_item_agrupador FOREIGN KEY (agrupador_id) REFERENCES item (id),
    CONSTRAINT fk_item_ac FOREIGN KEY (ac_vinculada_id) REFERENCES item (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tarefa (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    codigo_unico     INT UNSIGNED NOT NULL,
    item_id          BIGINT UNSIGNED NOT NULL,
    numero           INT UNSIGNED NOT NULL,
    texto            VARCHAR(500) NOT NULL,
    status           VARCHAR(14) NOT NULL DEFAULT 'a_fazer' COMMENT 'a_fazer | em_andamento | feita | cancelada',
    prazo            DATE NULL,
    energia          VARCHAR(6) NULL COMMENT 'baixa | media | alta',
    criada_em        DATETIME NOT NULL,
    atualizada_em    DATETIME NOT NULL COMMENT 'a última atualização do método',
    concluida_em     DATETIME NULL,
    pasta_id         BIGINT UNSIGNED NULL,
    origem_registro  VARCHAR(12) NOT NULL,
    criado_por       BIGINT UNSIGNED NOT NULL,
    alterado_por     BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tarefa_codigo (conta_id, codigo_unico),
    KEY ix_tarefa_item (conta_id, item_id, status),
    CONSTRAINT fk_tarefa_conta FOREIGN KEY (conta_id) REFERENCES conta (id),
    CONSTRAINT fk_tarefa_item FOREIGN KEY (item_id) REFERENCES item (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tarefa_passo (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id   BIGINT UNSIGNED NOT NULL,
    tarefa_id  BIGINT UNSIGNED NOT NULL,
    texto      VARCHAR(300) NOT NULL,
    ordem      INT NOT NULL DEFAULT 0,
    feito      TINYINT(1) NOT NULL DEFAULT 0,
    feito_em   DATETIME NULL,
    arquivado  TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY ix_passo_tarefa (conta_id, tarefa_id, ordem),
    CONSTRAINT fk_passo_tarefa FOREIGN KEY (tarefa_id) REFERENCES tarefa (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rotina (
    id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id              BIGINT UNSIGNED NOT NULL,
    codigo_unico          INT UNSIGNED NOT NULL,
    item_id               BIGINT UNSIGNED NOT NULL COMMENT 'a AC',
    numero                INT UNSIGNED NOT NULL,
    nome                  VARCHAR(200) NOT NULL,
    status                VARCHAR(10) NOT NULL DEFAULT 'ativa' COMMENT 'ativa | pausada | encerrada',
    status_agendamento    VARCHAR(20) NOT NULL DEFAULT 'nao_feito' COMMENT 'nao_feito | feito | feito_parcialmente | abandonado',
    frequencia_tipo       VARCHAR(30) NOT NULL,
    frequencia_parametro  VARCHAR(20) NULL,
    prioridade            TINYINT UNSIGNED NOT NULL,
    complexidade          TINYINT UNSIGNED NOT NULL,
    cadastro_em           DATETIME NOT NULL,
    ultima_realizacao     DATETIME NULL,
    proxima_realizacao    DATETIME NULL,
    entra_na_fila_em      DATETIME NULL,
    nota                  DECIMAL(12,4) NULL,
    pasta_id              BIGINT UNSIGNED NULL,
    origem_registro       VARCHAR(12) NOT NULL,
    criado_em             DATETIME NOT NULL,
    atualizado_em         DATETIME NOT NULL,
    criado_por            BIGINT UNSIGNED NOT NULL,
    alterado_por          BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rotina_codigo (conta_id, codigo_unico),
    KEY ix_rotina_fila (conta_id, status, entra_na_fila_em),
    CONSTRAINT fk_rotina_conta FOREIGN KEY (conta_id) REFERENCES conta (id),
    CONSTRAINT fk_rotina_item FOREIGN KEY (item_id) REFERENCES item (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rotina_passo (
    id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id                 BIGINT UNSIGNED NOT NULL,
    rotina_id                BIGINT UNSIGNED NOT NULL,
    numero                   INT UNSIGNED NOT NULL,
    texto                    VARCHAR(300) NOT NULL,
    ordem                    INT NOT NULL DEFAULT 0,
    feito_neste_agendamento  TINYINT(1) NOT NULL DEFAULT 0,
    arquivado                TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY ix_rpasso_rotina (conta_id, rotina_id, ordem),
    CONSTRAINT fk_rpasso_rotina FOREIGN KEY (rotina_id) REFERENCES rotina (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rotina_fechamento (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    rotina_id        BIGINT UNSIGNED NOT NULL,
    fechado_em       DATETIME NOT NULL,
    agendamento      DATETIME NULL COMMENT 'a próxima realização que foi fechada',
    status           VARCHAR(20) NOT NULL,
    passos_feitos    JSON NULL COMMENT 'número e texto no momento',
    observacao       TEXT NULL,
    oferta_aceita    TINYINT(1) NOT NULL DEFAULT 0,
    origem_registro  VARCHAR(12) NOT NULL,
    criado_por       BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY ix_fechamento_rotina (conta_id, rotina_id, fechado_em),
    CONSTRAINT fk_fechamento_rotina FOREIGN KEY (rotina_id) REFERENCES rotina (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE registro_andamento (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id          BIGINT UNSIGNED NOT NULL,
    item_id           BIGINT UNSIGNED NOT NULL,
    data              DATE NOT NULL COMMENT 'dia local do usuário',
    texto             TEXT NULL,
    tipo              VARCHAR(10) NOT NULL COMMENT 'texto | vi_hoje | pomodoro',
    acao_pomodoro_id  BIGINT UNSIGNED NULL,
    vi_hoje_ativo     TINYINT(1) GENERATED ALWAYS AS (IF(tipo = 'vi_hoje' AND desfeito_em IS NULL, 1, NULL)) STORED
                      COMMENT 'garante um "vi hoje" por item por dia (o desfeito não conta)',
    desfeito_em       DATETIME NULL,
    origem_registro   VARCHAR(12) NOT NULL,
    criado_em         DATETIME NOT NULL,
    criado_por        BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_vi_hoje (item_id, data, vi_hoje_ativo),
    KEY ix_registro_item (conta_id, item_id, data),
    CONSTRAINT fk_registro_item FOREIGN KEY (item_id) REFERENCES item (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tag (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    nome             VARCHAR(60) NOT NULL,
    descricao        VARCHAR(300) NULL,
    cor              VARCHAR(20) NULL,
    criada_em        DATETIME NOT NULL,
    arquivada        TINYINT(1) NOT NULL DEFAULT 0,
    origem_registro  VARCHAR(12) NOT NULL,
    criado_por       BIGINT UNSIGNED NOT NULL,
    alterado_por     BIGINT UNSIGNED NOT NULL,
    atualizado_em    DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tag_nome (conta_id, nome),
    CONSTRAINT fk_tag_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE item_tag (
    conta_id    BIGINT UNSIGNED NOT NULL,
    item_id     BIGINT UNSIGNED NOT NULL,
    tag_id      BIGINT UNSIGNED NOT NULL,
    marcada_em  DATETIME NOT NULL,
    PRIMARY KEY (item_id, tag_id),
    KEY ix_item_tag_tag (conta_id, tag_id),
    CONSTRAINT fk_item_tag_item FOREIGN KEY (item_id) REFERENCES item (id),
    CONSTRAINT fk_item_tag_tag FOREIGN KEY (tag_id) REFERENCES tag (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE adiamento (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id       BIGINT UNSIGNED NOT NULL,
    entidade_tipo  VARCHAR(10) NOT NULL COMMENT 'tarefa | rotina',
    entidade_id    BIGINT UNSIGNED NOT NULL,
    ate            DATETIME NOT NULL COMMENT 'fim do dia local, em UTC',
    criado_em      DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_adiamento (conta_id, entidade_tipo, entidade_id, ate),
    CONSTRAINT fk_adiamento_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE config_prioridade (
    conta_id                      BIGINT UNSIGNED NOT NULL,
    perfil                        VARCHAR(20) NOT NULL DEFAULT 'equilibrio',
    sentido_complexidade_itens    VARCHAR(14) NOT NULL DEFAULT 'mais_complexo',
    sentido_complexidade_rotinas  VARCHAR(14) NOT NULL DEFAULT 'mais_simples',
    expoente_prioridade           TINYINT UNSIGNED NOT NULL DEFAULT 2,
    divisor_idade                 SMALLINT UNSIGNED NULL DEFAULT 365,
    divisor_parada                SMALLINT UNSIGNED NULL DEFAULT 90,
    fator_vinculo_ligado          TINYINT(1) NOT NULL DEFAULT 1,
    atualizado_em                 DATETIME NOT NULL,
    PRIMARY KEY (conta_id),
    CONSTRAINT fk_config_prioridade_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE config_prioridade_historico (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id          BIGINT UNSIGNED NOT NULL,
    configuracao      JSON NOT NULL COMMENT 'a configuração anterior completa',
    mudou_em          DATETIME NOT NULL,
    origem_registro   VARCHAR(12) NOT NULL,
    autor_id          BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY ix_config_hist (conta_id, mudou_em),
    CONSTRAINT fk_config_hist_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
