-- Migración: persistir el checklist de reevaluación del instructor
CREATE TABLE IF NOT EXISTS session_retraining_results (
    session_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    instructor_name VARCHAR(160) NULL,
    evaluated_at DATE NULL,
    dictamen ENUM('aprobado', 'rechazado') NOT NULL,
    checklist JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_srr_session FOREIGN KEY (session_id) REFERENCES sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
