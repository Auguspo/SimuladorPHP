-- Migración: Scoring variable (una fila por aptitud evaluada).
-- Antes cada aptitud era una columna fija de session_scorings; ahora las
-- aptitudes se administran en Opciones → Reglas y umbrales (driver_criteria)
-- y los puntajes se guardan en session_scoring_items.
-- Las 11 columnas viejas se siguen completando para las 11 aptitudes del
-- informe (compatibilidad), pero la fuente de verdad es session_scoring_items.
-- Idempotente.
SET NAMES utf8mb4;
SET @dbname = DATABASE();

-- 1. columna_scoring pasa a ser opcional (las aptitudes nuevas no tienen columna)
SET @sql = (SELECT IF(
  (SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'driver_criteria' AND COLUMN_NAME = 'columna_scoring') = 'YES',
  'SELECT 1',
  'ALTER TABLE driver_criteria MODIFY COLUMN columna_scoring VARCHAR(60) NULL'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Descripción opcional de la aptitud (ayuda para el instructor en el Scoring)
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'driver_criteria' AND COLUMN_NAME = 'descripcion') > 0,
  'SELECT 1',
  'ALTER TABLE driver_criteria ADD COLUMN descripcion TEXT NULL AFTER nombre'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Puntaje por aptitud
CREATE TABLE IF NOT EXISTS session_scoring_items (
    session_id BIGINT UNSIGNED NOT NULL,
    criteria_id INT UNSIGNED NOT NULL,
    valor TINYINT NOT NULL,
    PRIMARY KEY (session_id, criteria_id),
    KEY idx_ssi_criteria (criteria_id),
    CONSTRAINT fk_ssi_session FOREIGN KEY (session_id) REFERENCES sessions (id) ON DELETE CASCADE,
    CONSTRAINT fk_ssi_criteria FOREIGN KEY (criteria_id) REFERENCES driver_criteria (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Pasar los scorings existentes (11 columnas) a filas. No pisa lo ya migrado.
INSERT IGNORE INTO session_scoring_items (session_id, criteria_id, valor)
SELECT ss.session_id, c.id,
       CASE c.columna_scoring
           WHEN 'tiempoReaccionFrenadas' THEN ss.tiempoReaccionFrenadas
           WHEN 'usoSistemaActivoPasivo' THEN ss.usoSistemaActivoPasivo
           WHEN 'frenadoAceleracionProgresiva' THEN ss.frenadoAceleracionProgresiva
           WHEN 'respetoSenalesViales' THEN ss.respetoSenalesViales
           WHEN 'usoSenalizacionLuminaria' THEN ss.usoSenalizacionLuminaria
           WHEN 'tomaDecisionesSeguras' THEN ss.tomaDecisionesSeguras
           WHEN 'evitacionManiobrasPeligrosas' THEN ss.evitacionManiobrasPeligrosas
           WHEN 'velocidadAdecuadaContexto' THEN ss.velocidadAdecuadaContexto
           WHEN 'conduccionSuavePredecible' THEN ss.conduccionSuavePredecible
           WHEN 'maniobrasEvasivasSeguras' THEN ss.maniobrasEvasivasSeguras
           WHEN 'evaluacionCorrectaSalidasRiesgo' THEN ss.evaluacionCorrectaSalidasRiesgo
       END AS valor
FROM session_scorings ss
JOIN driver_criteria c ON c.columna_scoring IS NOT NULL
WHERE NOT EXISTS (SELECT 1 FROM session_scoring_items x WHERE x.session_id = ss.session_id)
HAVING valor IS NOT NULL AND valor > 0;

-- 4. Setting: qué aptitud recibe la sugerencia de reacción de la telemetría
INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
('sugerencia_reaccion_criterio', 'tiempo_reaccion');
