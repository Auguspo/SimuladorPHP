-- Migración: tabla de perfiles de conductor customizables
CREATE TABLE IF NOT EXISTS driver_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    descripcion TEXT NULL,
    rango_min INT UNSIGNED NOT NULL DEFAULT 0,
    rango_max INT UNSIGNED NOT NULL DEFAULT 55,
    nivel_riesgo VARCHAR(50) NULL,
    estado_certificacion VARCHAR(100) NULL,
    requiere_reentrenamiento BOOLEAN NOT NULL DEFAULT FALSE,
    orden INT UNSIGNED NOT NULL DEFAULT 0,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_driver_profiles_rango (rango_min, rango_max)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insertar perfiles por defecto si no existen
INSERT INTO driver_profiles (nombre, descripcion, rango_min, rango_max, nivel_riesgo, estado_certificacion, requiere_reentrenamiento, orden) VALUES
('Conductor Defensivo Experto', 'Conducta ejemplar, máxima anticipación y dominio técnico.', 55, 55, 'muy_bajo', 'APROBADO EXCELENTE', 0, 1),
('Conductor Estándar / Preventivo', 'Cumple con los estándares de seguridad exigidos.', 44, 54, 'bajo', 'APROBADO COMPETENCIA DEMOSTRADA', 0, 2),
('Conductor Reactivo / Situacional', 'Requiere refuerzo y reevaluación.', 36, 43, 'medio', 'REQUIERE REFUERZO Y REEVALUACIÓN', 0, 3),
('Conductor de Alto Riesgo / Agresivo', 'No aprobado. Requiere reentrenamiento obligatorio.', 11, 35, 'alto', 'NO APROBADO - REENTRENAMIENTO OBLIGATORIO', 1, 4),
('Sin puntaje mínimo', 'Puntaje 0-10 o sin evaluación válida.', 0, 10, 'alto', 'NO APROBADO - REENTRENAMIENTO OBLIGATORIO', 1, 0)
-- No pisar perfiles ya editados desde /opciones si se vuelve a correr.
ON DUPLICATE KEY UPDATE id = id;
