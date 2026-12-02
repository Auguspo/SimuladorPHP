-- Migración: reglas configurables + flujo ESP32 -> API completo
-- Idempotente: se puede correr varias veces sin romper datos ni pisar
-- la configuración que el instructor ya haya cambiado desde /opciones.
SET NAMES utf8mb4;
SET @dbname = DATABASE();

-- ---------------------------------------------------------------
-- 1. Valores iniciales de system_settings (solo si no existen)
--    Las definiciones y validaciones viven en src/models/SettingsModel.php
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS system_settings (
    setting_key VARCHAR(50) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO system_settings (setting_key, setting_value) VALUES
('fast_threshold_ms', '300'),
('slow_threshold_ms', '450'),
('max_timeout_ms', '8000'),
('scoring_valor_min', '1'),
('scoring_valor_max', '5'),
('sugerencia_reaccion_activa', '1'),
('sugerencia_reaccion_estimulos', 'Freno (LED),Freno (Bocina)'),
('sugerencia_reaccion_5_ms', '500'),
('sugerencia_reaccion_4_ms', '750'),
('sugerencia_reaccion_3_ms', '1000'),
('sugerencia_reaccion_2_ms', '1500'),
('sugerencia_reaccion_max_error_pct', '30'),
('certificacion_reentrenamiento_aprobado', 'APROBADO - COMPETENCIA DEMOSTRADA CON REENTRENAMIENTO'),
('certificacion_reentrenamiento_rechazado', 'NO APROBADO - REENTRENAMIENTO OBLIGATORIO'),
('ingest_politica_duplicados', 'ignorar'),
('ingest_anio_minimo', '2024');

-- ---------------------------------------------------------------
-- 2. session_events.result acepta TIMEOUT (antes el ESP32 lo convertía a ERROR)
-- ---------------------------------------------------------------
SET @sql = (SELECT IF(
  (SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'session_events' AND COLUMN_NAME = 'result') LIKE '%TIMEOUT%',
  'SELECT 1',
  "ALTER TABLE session_events MODIFY COLUMN result ENUM('ACIERTO', 'ERROR', 'TIMEOUT') NOT NULL"
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------
-- 3. sessions.device_session_id: id que genera el ESP32 (sesion.id).
--    Con índice único, reenviar la misma sesión ya no crea un duplicado.
-- ---------------------------------------------------------------
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'sessions' AND COLUMN_NAME = 'device_session_id') > 0,
  'SELECT 1',
  'ALTER TABLE sessions ADD COLUMN device_session_id VARCHAR(32) NULL AFTER external_id'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'sessions' AND INDEX_NAME = 'uq_sessions_device_session_id') > 0,
  'SELECT 1',
  'CREATE UNIQUE INDEX uq_sessions_device_session_id ON sessions (device_session_id)'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- sessions.traction_mode (instalaciones viejas sin update_traction_and_stimulus.sql)
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'sessions' AND COLUMN_NAME = 'traction_mode') > 0,
  'SELECT 1',
  "ALTER TABLE sessions ADD COLUMN traction_mode ENUM('2H', '4H', '4L', 'Indefinido') NOT NULL DEFAULT 'Indefinido' AFTER participant_comment"
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------
-- 4. Embrague por modo de tracción (embrague.por_modo del ESP32)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS clutch_metrics_by_mode (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT UNSIGNED NOT NULL,
    traction_mode ENUM('2H', '4H', '4L', 'Indefinido') NOT NULL,
    count INT UNSIGNED NOT NULL DEFAULT 0,
    total_time_s DECIMAL(8,3) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_cmbm_session_mode (session_id, traction_mode),
    CONSTRAINT fk_cmbm_session FOREIGN KEY (session_id) REFERENCES sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- 5. Criterios del Scoring: se pueden desactivar sin tocar código
-- ---------------------------------------------------------------
SET @sql = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = 'driver_criteria' AND COLUMN_NAME = 'activo') > 0,
  'SELECT 1',
  'ALTER TABLE driver_criteria ADD COLUMN activo BOOLEAN NOT NULL DEFAULT TRUE AFTER orden'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------
-- 6. Checklist de reevaluación configurable (antes estaba fijo en
--    perfil.html, en el JS y en ScoringController)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS retraining_checklist_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(60) NOT NULL,
    grupo VARCHAR(120) NOT NULL,
    nombre VARCHAR(160) NOT NULL,
    descripcion TEXT NULL,
    critico BOOLEAN NOT NULL DEFAULT FALSE,
    orden INT UNSIGNED NOT NULL DEFAULT 0,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_retraining_checklist_clave (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Textos del Word "Perfiles evaluación MD" (CHECKLIST DE REEVALUACIÓN).
-- INSERT IGNORE: no pisa ítems ya editados.
INSERT IGNORE INTO retraining_checklist_items (clave, grupo, nombre, descripcion, critico, orden) VALUES
('crit_seguridad_pasiva', '1. Planificación, Entorno y Seguridad Pasiva', 'Ajuste ergonómico inicial',
 'Ajuste correcto de asiento, apoyacabezas y los tres espejos retrovisores antes de encender el motor.', 0, 1),
('crit_cinturon', '1. Planificación, Entorno y Seguridad Pasiva', 'Verificación obligatoria de seguridad pasiva (cinturón)',
 'Comprobación visual y verbal de que todos los ocupantes tienen el cinturón de seguridad abrochado antes de iniciar la marcha.', 1, 2),
('crit_entorno', '1. Planificación, Entorno y Seguridad Pasiva', 'Monitoreo predictivo del entorno',
 'Demuestra una lectura visual de largo alcance, anticipando el comportamiento del tránsito de 2 a 3 vehículos adelante.', 0, 3),
('crit_tiempo_reaccion', '2. Tiempos de Reacción y Gestión del Espacio', 'Tiempo de reacción ante frenadas',
 'Respuesta física menor a 0.75 segundos desde la activación de la luz de freno del vehículo precedente.', 1, 4),
('crit_distancia_seguimiento', '2. Tiempos de Reacción y Gestión del Espacio', 'Distancia de seguimiento segura',
 'Aplicación estricta de la regla de los 3 segundos en condiciones óptimas y ampliación proactiva ante tráfico denso.', 1, 5),
('crit_conduccion_predecible', '2. Tiempos de Reacción y Gestión del Espacio', 'Conducción predecible',
 'Evita maniobras, giros o detenciones sorpresivas mediante el chequeo constante de espejos retrovisores cada 5 a 8 segundos.', 0, 6),
('crit_pedales_progresivo', '3. Control Técnico del Vehículo y Fluidos', 'Control de pedales progresivo',
 'Aceleración suave y dosificación milimétrica del freno, eliminando sacudidas o desaceleraciones bruscas.', 0, 7),
('crit_abs', '3. Control Técnico del Vehículo y Fluidos', 'Uso correcto de asistencia activa (ABS)',
 'Demuestra conocimiento práctico del sistema ABS en frenadas de emergencia, manteniendo la presión constante en el pedal sin soltarlo ante la vibración.', 0, 8),
('crit_estabilidad', '3. Control Técnico del Vehículo y Fluidos', 'Estabilidad de trayectoria',
 'Mantiene el control lineal y la estabilidad del vehículo durante la deceleración forzada.', 0, 9),
('crit_senales_prioridad', '4. Cumplimiento Normativo y Conducta Vial', 'Respeto absoluto de señales de prioridad',
 'Detención total obligatoria ante señales de "PARE" y respeto de pasos peatonales e intersecciones.', 1, 10),
('crit_velocidad_contextual', '4. Cumplimiento Normativo y Conducta Vial', 'Gestión de velocidad contextual',
 'Adapta la velocidad por debajo de los límites legales en zonas residenciales, escolares o curvas con visibilidad reducida.', 0, 11),
('crit_conductas_temerarias', '4. Cumplimiento Normativo y Conducta Vial', 'Erradicación de conductas temerarias',
 'Cero incidencias de hostigamiento / tailgating, adelantamientos indebidos por la derecha o cambios de carril intempestivos.', 1, 12),
('crit_senalizacion_luminaria', '4. Cumplimiento Normativo y Conducta Vial', 'Uso anticipado de señalización luminaria',
 'Activación de luces de giro con un mínimo de 30 metros de antelación y uso correcto de balizas en detenciones.', 0, 13),
('crit_control_imprevistos', '5. Maniobras Evasivas y Rutas de Escape', 'Control de imprevistos',
 'Reacción técnica ante pérdida simulada de adherencia o derrape, evitando volantazos bruscos y direccionando el vehículo con suavidad.', 0, 14),
('crit_salidas_riesgo', '5. Maniobras Evasivas y Rutas de Escape', 'Identificación de salidas de riesgo',
 'Demuestra la localización proactiva de zonas de escape utilizables como banquinas o carriles libres mientras circula.', 0, 15);
