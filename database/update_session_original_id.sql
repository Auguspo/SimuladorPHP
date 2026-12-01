-- Migración: agregar vínculo a sesión original para reentrenamientos
SET @dbname = DATABASE();
SET @tablename = "sessions";
SET @columnname = "original_session_id";

SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname
      AND TABLE_NAME = @tablename
      AND COLUMN_NAME = @columnname
  ) > 0,
  "SELECT 1",
  "ALTER TABLE sessions ADD COLUMN original_session_id BIGINT UNSIGNED NULL AFTER external_id"
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Índice para búsquedas rápidas
SET @indexName = "idx_sessions_original_session_id";
SET @indexExists = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = @dbname
    AND TABLE_NAME = @tablename
    AND INDEX_NAME = @indexName
);
SET @sqlIndex = IF(@indexExists > 0, "SELECT 1", CONCAT("CREATE INDEX ", @indexName, " ON sessions (original_session_id)"));
PREPARE stmtIndex FROM @sqlIndex;
EXECUTE stmtIndex;
DEALLOCATE PREPARE stmtIndex;
