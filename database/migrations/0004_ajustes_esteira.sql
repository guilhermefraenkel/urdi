-- Urdi · núcleo · ajustes da Fase 3.
-- 1. Peso da área: o padrão é 1 (normal), como na regra 1 do prompt e nas áreas sugeridas.
-- 2. Índices para o histórico do item (Muninn) e para a busca por nome.
ALTER TABLE area ALTER COLUMN peso SET DEFAULT 1;

CREATE INDEX ix_auditoria_conta_em ON auditoria (conta_id, em);
CREATE INDEX ix_item_nome ON item (conta_id, nome);
