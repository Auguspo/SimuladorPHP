-- Migración: convertir nivel_riesgo a ENUM con colores
SET @dbname = DATABASE();
SET @tablename = "driver_profiles";
SET @columnname = "nivel_riesgo";

-- Cambiar columna nivel_riesgo a ENUM
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = @dbname
      AND TABLE_NAME = @tablename
      AND COLUMN_NAME = @columnname
      AND COLUMN_TYPE LIKE '%enum%'
  ) > 0,
  "SELECT 1",
  "ALTER TABLE driver_profiles MODIFY COLUMN nivel_riesgo ENUM('muy_bajo','bajo','medio','alto') NULL"
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- Actualizar perfiles existentes con valores de enum según su nivel_riesgo actual
UPDATE driver_profiles SET nivel_riesgo = 'muy_bajo' WHERE nivel_riesgo IS NULL OR nivel_riesgo = '' OR nivel_riesgo LIKE '%Muy%';
UPDATE driver_profiles SET nivel_riesgo = 'bajo' WHERE nivel_riesgo LIKE '%Bajo%' AND nivel_riesgo NOT LIKE '%Muy%';
UPDATE driver_profiles SET nivel_riesgo = 'medio' WHERE nivel_riesgo LIKE '%Medio%';
UPDATE driver_profiles SET nivel_riesgo = 'alto' WHERE nivel_riesgo LIKE '%Alto%';
