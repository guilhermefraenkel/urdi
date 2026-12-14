-- Urdi · núcleo · Fase 4: nota, filas e rotinas.
-- 1. O dia (local) em que as notas da conta foram recalculadas pela última vez:
--    o comando agendado e o primeiro acesso do dia usam este campo para recalcular uma vez por dia.
-- 2. Índice para as rotinas de cada AC (lista do Orvalho e mudança de lugar).
ALTER TABLE conta ADD COLUMN notas_recalculadas_dia DATE NULL AFTER fuso_horario;

CREATE INDEX ix_rotina_item ON rotina (conta_id, item_id, numero);
