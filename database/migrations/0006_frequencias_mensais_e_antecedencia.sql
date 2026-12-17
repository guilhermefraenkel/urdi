-- Urdi · v1.1 (AR006-PRJ014): frequências fixas mensais e antecedência por rotina.
-- 1. Antecedência em dias, só nos tipos "antes do dia X" (semanal 1 a 7, mensal 1 a 28); nula nos outros.
-- 2. As rotinas "semanalmente antes do dia X" que já existem ficam com 7 dias, como na v1.
ALTER TABLE rotina ADD COLUMN frequencia_antecedencia_dias TINYINT UNSIGNED NULL AFTER frequencia_parametro;

UPDATE rotina SET frequencia_antecedencia_dias = 7 WHERE frequencia_tipo = 'semanal_antes_do_dia';
