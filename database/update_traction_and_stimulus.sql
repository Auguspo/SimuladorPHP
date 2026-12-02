-- Migración: modo de tracción en sessions + estímulos válidos.
-- Reescrita idempotente: antes tenía "USE simulator_db" (nombre de base
-- incorrecto) y un ADD COLUMN que fallaba si la columna ya existía.
SET @dbname = DATABASE();

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'sessions' AND COLUMN_NAME = 'traction_mode') > 0,
  'SELECT 1',
  "ALTER TABLE sessions ADD COLUMN traction_mode ENUM('2H', '4H', '4L', 'Indefinido') NOT NULL DEFAULT 'Indefinido' AFTER participant_comment"
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'session_events' AND COLUMN_NAME = 'traction_mode') > 0,
  'SELECT 1',
  "ALTER TABLE session_events ADD COLUMN traction_mode ENUM('2H', '4H', '4L', 'Indefinido') NOT NULL DEFAULT 'Indefinido' AFTER is_deleted"
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE session_events
MODIFY COLUMN stimulus ENUM('Freno (LED)', 'Acelerador (LED)', 'Freno (Bocina)', 'Acelerador (Bocina)', 'Boton 1', 'Boton 2', 'Boton 3', 'Boton 4', '-') NOT NULL;
