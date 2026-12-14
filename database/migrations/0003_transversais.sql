-- Urdi · núcleo · códigos, auditoria, idempotência e limites de uso (Modelo de dados -v4, seções 3 e 12).

CREATE TABLE sequencia_conta (
    conta_id         BIGINT UNSIGNED NOT NULL,
    proximo_codigo   INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'incremento com trava de linha, sem buracos',
    PRIMARY KEY (conta_id),
    CONSTRAINT fk_sequencia_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE codigo_unico (
    conta_id       BIGINT UNSIGNED NOT NULL,
    codigo         INT UNSIGNED NOT NULL,
    entidade_tipo  VARCHAR(10) NOT NULL COMMENT 'area | item | tarefa | rotina',
    entidade_id    BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (conta_id, codigo),
    KEY ix_codigo_entidade (conta_id, entidade_tipo, entidade_id),
    CONSTRAINT fk_codigo_unico_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contador_numero (
    conta_id       BIGINT UNSIGNED NOT NULL,
    pai_tipo       VARCHAR(10) NOT NULL COMMENT 'conta | area | item | rotina',
    pai_id         BIGINT UNSIGNED NOT NULL,
    filho_tipo     VARCHAR(14) NOT NULL COMMENT 'area | ac | prj | tarefa | rotina | passo_rotina',
    ultimo_numero  INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'só cresce: números nunca são reaproveitados',
    PRIMARY KEY (conta_id, pai_tipo, pai_id, filho_tipo),
    CONSTRAINT fk_contador_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE codigo_historico (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id            BIGINT UNSIGNED NOT NULL,
    entidade_tipo       VARCHAR(10) NOT NULL,
    entidade_id         BIGINT UNSIGNED NOT NULL,
    codigo_fragmentado  VARCHAR(60) NOT NULL COMMENT 'normalizado, sem zeros à esquerda',
    valido_ate          DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_codigo_hist_busca (conta_id, codigo_fragmentado),
    KEY ix_codigo_hist_entidade (conta_id, entidade_tipo, entidade_id),
    CONSTRAINT fk_codigo_hist_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auditoria (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id             BIGINT UNSIGNED NOT NULL,
    entidade_tipo        VARCHAR(20) NOT NULL,
    entidade_id          BIGINT UNSIGNED NOT NULL,
    acao                 VARCHAR(40) NOT NULL,
    antes                JSON NULL,
    depois               JSON NULL,
    origem_registro      VARCHAR(12) NOT NULL,
    autor_id             BIGINT UNSIGNED NOT NULL,
    em                   DATETIME NOT NULL,
    desfeita_em          DATETIME NULL,
    desfaz_auditoria_id  BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY ix_auditoria_entidade (conta_id, entidade_tipo, entidade_id, em),
    CONSTRAINT fk_auditoria_conta FOREIGN KEY (conta_id) REFERENCES conta (id),
    CONSTRAINT fk_auditoria_desfaz FOREIGN KEY (desfaz_auditoria_id) REFERENCES auditoria (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE idempotencia (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id        BIGINT UNSIGNED NOT NULL,
    chave           VARCHAR(100) NOT NULL,
    rota            VARCHAR(200) NOT NULL,
    corpo_hash      CHAR(64) NOT NULL,
    status_resposta SMALLINT UNSIGNED NOT NULL,
    resposta        MEDIUMTEXT NOT NULL,
    criado_em       DATETIME NOT NULL COMMENT 'limpeza periódica (24 horas)',
    PRIMARY KEY (id),
    UNIQUE KEY uq_idempotencia (conta_id, chave),
    KEY ix_idempotencia_limpeza (criado_em),
    CONSTRAINT fk_idempotencia_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limite de uso por token e por minuto: contador por janela de um minuto (funciona em hospedagem compartilhada).
CREATE TABLE limite_uso (
    token_id   BIGINT UNSIGNED NOT NULL,
    janela     DATETIME NOT NULL COMMENT 'início do minuto, em UTC',
    pedidos    INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (token_id, janela),
    CONSTRAINT fk_limite_token FOREIGN KEY (token_id) REFERENCES token_api (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
