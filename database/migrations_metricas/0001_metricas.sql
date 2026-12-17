-- Urdi · Métricas de produto (Modelo de dados -v5, seção 11). Banco à parte (METRICAS_DATABASE):
-- nenhuma tabela daqui se liga às do usuário, e nenhuma guarda texto da pessoa nem código de item.
-- A anonimização aos 90 dias, os agregados e o painel são do módulo de métricas.

CREATE TABLE pseudonimo (
    conta_id    BIGINT UNSIGNED NOT NULL,
    pseudonimo  CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'aleatório; não sai da conta nem do e-mail',
    PRIMARY KEY (conta_id),
    UNIQUE KEY uq_pseudonimo (pseudonimo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='acesso restrito: é a única ligação entre a conta e os eventos';

CREATE TABLE evento_recente (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pseudonimo    CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    evento        VARCHAR(60) NOT NULL COMMENT 'código neutro',
    propriedades  JSON NULL COMMENT 'só números, sim/não e códigos neutros',
    ocorrido_em   DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_evento_pseudonimo (pseudonimo, ocorrido_em),
    KEY ix_evento_data (ocorrido_em, evento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE erro_tecnico (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pseudonimo   CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    tipo         VARCHAR(190) NOT NULL COMMENT 'a classe do erro',
    detalhe      VARCHAR(255) NOT NULL COMMENT 'arquivo e linha; nunca a mensagem, que pode trazer dados da pessoa',
    ocorrido_em  DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_erro_data (ocorrido_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
