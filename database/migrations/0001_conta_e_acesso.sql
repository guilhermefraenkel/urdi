-- Urdi · núcleo · conta, acesso e preferências (Modelo de dados -v4, seção 4).
-- Datas e horas em UTC. Valores fixos como códigos neutros. utf8mb4.

CREATE TABLE conta (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome                 VARCHAR(120) NOT NULL,
    email                VARCHAR(190) NOT NULL,
    senha_hash           VARCHAR(255) NULL COMMENT 'a conta pode não ter senha',
    google_sub           VARCHAR(64) NULL COMMENT 'Entrar com Google (módulo do Drive)',
    email_confirmado_em  DATETIME NULL,
    idioma               VARCHAR(16) NOT NULL DEFAULT 'pt-BR',
    fuso_horario         VARCHAR(64) NOT NULL DEFAULT 'America/Sao_Paulo',
    papel                VARCHAR(20) NOT NULL DEFAULT 'usuario' COMMENT 'usuario | atendente | administrador',
    plano                VARCHAR(30) NULL,
    ciclo                VARCHAR(10) NULL COMMENT 'mensal | anual',
    situacao_assinatura  VARCHAR(20) NOT NULL DEFAULT 'convidado' COMMENT 'convidado | em_teste | ativa | cancelada',
    preco_travado        DECIMAL(10,2) NULL,
    criada_em            DATETIME NOT NULL,
    ultimo_acesso_em     DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_conta_email (email),
    UNIQUE KEY uq_conta_google (google_sub)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE preferencia (
    conta_id              BIGINT UNSIGNED NOT NULL,
    notacao_codigo        VARCHAR(12) NOT NULL DEFAULT 'nenhum' COMMENT 'fragmentado | unico | nenhum',
    modo_nomes            VARCHAR(12) NOT NULL DEFAULT 'both' COMMENT 'both | titles | alternatives',
    fila_curta_qtd        TINYINT UNSIGNED NOT NULL DEFAULT 5,
    modo_escuro           VARCHAR(8) NOT NULL DEFAULT 'sistema' COMMENT 'sistema | claro | escuro',
    reduzir_animacoes     TINYINT(1) NOT NULL DEFAULT 0,
    celebracao            TINYINT(1) NOT NULL DEFAULT 1,
    ajudar_melhorar       TINYINT(1) NOT NULL DEFAULT 1,
    conversa_urdi_ligada  TINYINT(1) NOT NULL DEFAULT 0,
    ultima_visao          VARCHAR(60) NULL,
    filtros_visao         JSON NULL,
    atualizado_em         DATETIME NOT NULL,
    PRIMARY KEY (conta_id),
    CONSTRAINT fk_preferencia_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE convite (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email            VARCHAR(190) NULL COMMENT 'opcional: convite por link não tem e-mail',
    token_hash       CHAR(64) NOT NULL,
    criado_por       BIGINT UNSIGNED NULL COMMENT 'nulo quando criado pela linha de comando',
    criado_em        DATETIME NOT NULL,
    valido_ate       DATETIME NOT NULL,
    usado_em         DATETIME NULL,
    conta_criada_id  BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_convite_token (token_hash),
    CONSTRAINT fk_convite_criador FOREIGN KEY (criado_por) REFERENCES conta (id),
    CONSTRAINT fk_convite_conta FOREIGN KEY (conta_criada_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE codigo_acesso (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id        BIGINT UNSIGNED NULL COMMENT 'nulo: e-mail sem conta (nada é enviado)',
    email           VARCHAR(190) NOT NULL,
    codigo_hash     CHAR(64) NOT NULL,
    navegador_hash  CHAR(64) NOT NULL COMMENT 'o navegador que pediu; nunca o IP',
    canal           VARCHAR(10) NOT NULL DEFAULT 'email' COMMENT 'email (whatsapp e sms reservados)',
    criado_em       DATETIME NOT NULL,
    valido_ate      DATETIME NOT NULL,
    tentativas      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    usado_em        DATETIME NULL,
    anulado_em      DATETIME NULL,
    PRIMARY KEY (id),
    KEY ix_codigo_email (email, criado_em),
    CONSTRAINT fk_codigo_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sessao (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id             BIGINT UNSIGNED NOT NULL,
    token_hash           CHAR(64) NOT NULL,
    nome                 VARCHAR(80) NOT NULL COMMENT 'automático (ex.: Chrome no Windows); editável',
    agente_usuario       VARCHAR(255) NULL,
    navegador_hash       CHAR(64) NULL COMMENT 'para saber se é um aparelho novo (aviso de novo acesso)',
    jeito_entrada        VARCHAR(15) NOT NULL COMMENT 'codigo_email | senha | google',
    lembrar              TINYINT(1) NOT NULL DEFAULT 0,
    criada_em            DATETIME NOT NULL,
    ultimo_uso_em        DATETIME NOT NULL,
    expira_em            DATETIME NOT NULL,
    expira_no_maximo_em  DATETIME NOT NULL,
    encerrada_em         DATETIME NULL,
    encerrada_por        VARCHAR(15) NULL COMMENT 'usuario | outra_sessao | troca_senha | expiracao',
    PRIMARY KEY (id),
    UNIQUE KEY uq_sessao_token (token_hash),
    KEY ix_sessao_conta (conta_id, encerrada_em),
    CONSTRAINT fk_sessao_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE recuperacao_senha (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id    BIGINT UNSIGNED NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    criado_em   DATETIME NOT NULL,
    valido_ate  DATETIME NOT NULL,
    usado_em    DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_recuperacao_token (token_hash),
    CONSTRAINT fk_recuperacao_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tentativa_login (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipo        VARCHAR(20) NOT NULL COMMENT 'senha | codigo | pedido_codigo | recuperacao',
    email       VARCHAR(190) NULL,
    origem_hash CHAR(64) NULL COMMENT 'endereço de origem, só como hash (contra abuso)',
    sucesso     TINYINT(1) NOT NULL DEFAULT 0,
    em          DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_tentativa_email (tipo, email, em),
    KEY ix_tentativa_origem (tipo, origem_hash, em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE token_api (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conta_id         BIGINT UNSIGNED NOT NULL,
    nome             VARCHAR(80) NOT NULL,
    token_hash       CHAR(64) NOT NULL,
    permissao        VARCHAR(12) NOT NULL DEFAULT 'so_ver' COMMENT 'so_ver | ver_e_mudar',
    areas_limitadas  JSON NULL COMMENT 'limite por área: v2',
    criado_em        DATETIME NOT NULL,
    valido_ate       DATETIME NULL,
    revogado_em      DATETIME NULL,
    ultimo_uso_em    DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_token_api (token_hash),
    KEY ix_token_conta (conta_id),
    CONSTRAINT fk_token_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dica_vista (
    conta_id    BIGINT UNSIGNED NOT NULL,
    chave_dica  VARCHAR(100) NOT NULL,
    vista_em    DATETIME NOT NULL,
    PRIMARY KEY (conta_id, chave_dica),
    CONSTRAINT fk_dica_conta FOREIGN KEY (conta_id) REFERENCES conta (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
