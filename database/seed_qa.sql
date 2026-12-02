-- =====================================================================
-- SEED DE QA - Simulador de Manejo Defensivo
-- Genera participantes y sesiones que cubren todos los casos del pedido
-- "Perfiles evaluación MD" y del flujo ESP32 -> API -> panel.
--
-- Todos los datos de QA usan DNI 'QA-xxxx' y external_id 'QA-...':
-- el script primero BORRA lo que haya de QA y lo vuelve a crear, así se
-- puede correr las veces que haga falta sin tocar datos reales.
--
-- Requiere haber corrido todas las migraciones (database/migrate_all.sh).
-- Uso (desde la carpeta php/):
--   docker compose exec db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /database/seed_qa.sql'
--
-- Usuarios de QA (contraseña qa12345): qa_instructor (instructor), qa_visor (visualizador)
-- ARCHIVO GENERADO: ver casos en database/QA_CASOS.md
-- =====================================================================
SET NAMES utf8mb4;
START TRANSACTION;

-- ---------- Limpieza de QA previa ----------
DELETE FROM sessions WHERE external_id LIKE 'QA-%'
   OR participant_id IN (SELECT id FROM participants WHERE dni LIKE 'QA-%');
DELETE FROM participants WHERE dni LIKE 'QA-%';
DELETE FROM users WHERE name IN ('qa_instructor', 'qa_visor');

INSERT INTO users (role, name, first_name, last_name, password_hash, is_active) VALUES
('instructor', 'qa_instructor', 'Instructor', 'QA', '$2y$10$pK/NPCYAfThQcHqoPV/RGuQ8pA83kOxO2hVfcQ/qVVlAEsO1Daff2', 1),
('visualizador', 'qa_visor', 'Visor', 'QA', '$2y$10$pK/NPCYAfThQcHqoPV/RGuQ8pA83kOxO2hVfcQ/qVVlAEsO1Daff2', 1);


-- ===== CASO 1: Conductor Defensivo Experto (55, máximo) =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 01 Experto Máximo', 'QA-0001', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-001-EXPERTO-55', NULL, @p, '2026-11-03 09:00:00', 35, 78.5, 'Conductor de referencia', '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 423, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ACIERTO', 288, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 266, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ACIERTO', 449, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 330, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 322, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 317, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 295, 0, '2H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 448, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 286, 0, '2H'),
(@s, 11, 'Freno (Bocina)', 'ACIERTO', 433, 0, '2H'),
(@s, 12, 'Acelerador (Bocina)', 'ACIERTO', 449, 0, '2H'),
(@s, 13, 'Boton 1', 'ACIERTO', 399, 0, '2H'),
(@s, 14, 'Boton 2', 'ACIERTO', 282, 0, '2H'),
(@s, 15, 'Boton 3', 'ACIERTO', 411, 0, '2H'),
(@s, 16, 'Boton 4', 'ACIERTO', 368, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 14, 9.2);
INSERT INTO clutch_metrics_by_mode (session_id, traction_mode, count, total_time_s) VALUES (@s, '2H', 14, 9.2);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 55,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 55 AND rango_max >= 55
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 2: Estándar / Preventivo en el borde superior (54) =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 02 Estándar 54', 'QA-0002', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-002-ESTANDAR-54', NULL, @p, '2026-11-04 10:00:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 466, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 497, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 561, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ACIERTO', 569, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 708, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 463, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 551, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 664, 0, '2H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 562, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 679, 0, '2H'),
(@s, 11, 'Freno (Bocina)', 'ACIERTO', 592, 0, '2H'),
(@s, 12, 'Acelerador (Bocina)', 'ACIERTO', 453, 0, '2H'),
(@s, 13, 'Boton 1', 'ACIERTO', 531, 0, '2H'),
(@s, 14, 'Boton 2', 'ACIERTO', 666, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 12, 8.0);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 4, 54,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 54 AND rango_max >= 54
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 3: Estándar en el borde inferior (44) =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 03 Estándar 44', 'QA-0003', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-003-ESTANDAR-44', NULL, @p, '2026-11-05 11:00:00', 35, 78.5, NULL, '4H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 624, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 529, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 560, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ERROR', 502, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 497, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 644, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 499, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 633, 0, '2H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 626, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 585, 0, '2H'),
(@s, 11, 'Freno (Bocina)', 'ACIERTO', 472, 0, '2H'),
(@s, 12, 'Acelerador (Bocina)', 'ACIERTO', 685, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 9, 7.1);
INSERT INTO clutch_metrics_by_mode (session_id, traction_mode, count, total_time_s) VALUES (@s, '4H', 9, 7.1);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 44,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 44 AND rango_max >= 44
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 4: Reactivo / Situacional en el borde superior (43) =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 04 Reactivo 43', 'QA-0004', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-004-REACTIVO-43', NULL, @p, '2026-11-06 12:00:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 974, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 893, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 740, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ERROR', 850, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 1021, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 1016, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 885, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 995, 0, '2H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 798, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 1060, 0, '2H'),
(@s, 11, 'Freno (Bocina)', 'ACIERTO', 735, 0, '2H'),
(@s, 12, 'Acelerador (Bocina)', 'TIMEOUT', 8000, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 11, 9.9);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 3, 43,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 43 AND rango_max >= 43
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 5: Reactivo en el borde inferior (36) =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 05 Reactivo 36', 'QA-0005', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-005-REACTIVO-36', NULL, @p, '2026-11-07 13:00:00', 35, 78.5, NULL, '4L');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 1038, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 1095, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 848, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ERROR', 819, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 751, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 894, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 842, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 932, 0, '2H'),
(@s, 9, 'Freno (LED)', 'TIMEOUT', 8000, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'TIMEOUT', 8000, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 15, 12.4);
INSERT INTO clutch_metrics_by_mode (session_id, traction_mode, count, total_time_s) VALUES (@s, '4L', 15, 12.4);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 4, 4, 4, 3, 3, 3, 3, 3, 3, 3, 3, 36,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 36 AND rango_max >= 36
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 6: Alto Riesgo en el borde (35), reentrenamiento PENDIENTE =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 06 Alto Riesgo Pendiente', 'QA-0006', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-006-RIESGO-35-PEND', NULL, @p, '2026-11-08 14:00:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 1166, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 1363, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 1214, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ERROR', 1273, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 1718, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 1699, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 1663, 0, '2H'),
(@s, 8, 'Boton 4', 'TIMEOUT', 8000, 0, '2H'),
(@s, 9, 'Freno (LED)', 'TIMEOUT', 8000, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'TIMEOUT', 8000, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 20, 18.0);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 4, 4, 3, 3, 3, 3, 3, 3, 3, 3, 3, 35,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 35 AND rango_max >= 35
    ORDER BY rango_min DESC, orden ASC LIMIT 1);
-- Sesión posterior del mismo conductor sin vincular: aparece como candidata a reentrenamiento
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-007-RIESGO-35-POST', NULL, @p, '2026-11-15 14:00:00', 35, 78.5, NULL, '2H');
SET @s2 = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s2, 1, 'Freno (LED)', 'ACIERTO', 537, 0, '2H'),
(@s2, 2, 'Acelerador (LED)', 'ERROR', 533, 0, '2H'),
(@s2, 3, 'Freno (Bocina)', 'ACIERTO', 686, 0, '2H'),
(@s2, 4, 'Acelerador (Bocina)', 'ACIERTO', 644, 0, '2H'),
(@s2, 5, 'Boton 1', 'ACIERTO', 588, 0, '2H'),
(@s2, 6, 'Boton 2', 'ACIERTO', 562, 0, '2H'),
(@s2, 7, 'Boton 3', 'ACIERTO', 616, 0, '2H'),
(@s2, 8, 'Boton 4', 'ACIERTO', 478, 0, '2H'),
(@s2, 9, 'Freno (LED)', 'ACIERTO', 567, 0, '2H'),
(@s2, 10, 'Acelerador (LED)', 'ACIERTO', 466, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s2, 12, 8.3);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s2, 5, 5, 5, 4, 4, 4, 4, 4, 4, 4, 4, 47,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 47 AND rango_max >= 47
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 7: Alto Riesgo mínimo (11), reentrenamiento RECHAZADO =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 07 Alto Riesgo Rechazado', 'QA-0007', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-008-RIESGO-11-RECH', NULL, @p, '2026-11-09 15:00:00', 35, 78.5, 'Frenadas tardías', '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 1824, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 1410, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 1274, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ERROR', 1216, 0, '2H'),
(@s, 5, 'Boton 1', 'TIMEOUT', 8000, 0, '2H'),
(@s, 6, 'Boton 2', 'TIMEOUT', 8000, 0, '2H'),
(@s, 7, 'Boton 3', 'TIMEOUT', 8000, 0, '2H'),
(@s, 8, 'Boton 4', 'TIMEOUT', 8000, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 25, 22.5);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 11,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 11 AND rango_max >= 11
    ORDER BY rango_min DESC, orden ASC LIMIT 1);
UPDATE session_scorings SET reentrenamiento_completado = 0, fecha_reentrenamiento = '2026-11-10 10:00:00',
    estado_certificacion = (SELECT setting_value FROM system_settings WHERE setting_key = 'certificacion_reentrenamiento_rechazado')
WHERE session_id = @s;
INSERT INTO session_retraining_results (session_id, instructor_name, evaluated_at, dictamen, checklist)
VALUES (@s, 'Instructor QA', '2026-11-10', 'rechazado', '{"crit_seguridad_pasiva": true, "crit_cinturon": false, "crit_entorno": true, "crit_tiempo_reaccion": true, "crit_distancia_seguimiento": false, "crit_conduccion_predecible": true, "crit_pedales_progresivo": true, "crit_abs": false, "crit_estabilidad": true, "crit_senales_prioridad": true, "crit_velocidad_contextual": true, "crit_conductas_temerarias": true, "crit_senalizacion_luminaria": true, "crit_control_imprevistos": true, "crit_salidas_riesgo": true}');

-- ===== CASO 8: Alto Riesgo con reentrenamiento APROBADO y sesión vinculada =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 08 Alto Riesgo Aprobado', 'QA-0008', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-009-RIESGO-20-APROB', NULL, @p, '2026-11-10 09:30:00', 35, 78.5, NULL, '2H');
SET @orig = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@orig, 1, 'Freno (LED)', 'ACIERTO', 1217, 0, '2H'),
(@orig, 2, 'Acelerador (LED)', 'ERROR', 1511, 0, '2H'),
(@orig, 3, 'Freno (Bocina)', 'ACIERTO', 1405, 0, '2H'),
(@orig, 4, 'Acelerador (Bocina)', 'ERROR', 1469, 0, '2H'),
(@orig, 5, 'Boton 1', 'ACIERTO', 1146, 0, '2H'),
(@orig, 6, 'Boton 2', 'ERROR', 1142, 0, '2H'),
(@orig, 7, 'Boton 3', 'ACIERTO', 1252, 0, '2H'),
(@orig, 8, 'Boton 4', 'ACIERTO', 1762, 0, '2H'),
(@orig, 9, 'Freno (LED)', 'TIMEOUT', 8000, 0, '2H'),
(@orig, 10, 'Acelerador (LED)', 'TIMEOUT', 8000, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@orig, 19, 15.0);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @orig, 2, 2, 2, 2, 2, 2, 2, 2, 2, 1, 1, 20,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 20 AND rango_max >= 20
    ORDER BY rango_min DESC, orden ASC LIMIT 1);
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-010-REENTRENAMIENTO-46', NULL, @p, '2026-11-12 09:30:00', 35, 78.5, NULL, '2H');
SET @re = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@re, 1, 'Freno (LED)', 'ACIERTO', 584, 0, '2H'),
(@re, 2, 'Acelerador (LED)', 'ERROR', 654, 0, '2H'),
(@re, 3, 'Freno (Bocina)', 'ACIERTO', 635, 0, '2H'),
(@re, 4, 'Acelerador (Bocina)', 'ACIERTO', 562, 0, '2H'),
(@re, 5, 'Boton 1', 'ACIERTO', 520, 0, '2H'),
(@re, 6, 'Boton 2', 'ACIERTO', 710, 0, '2H'),
(@re, 7, 'Boton 3', 'ACIERTO', 702, 0, '2H'),
(@re, 8, 'Boton 4', 'ACIERTO', 496, 0, '2H'),
(@re, 9, 'Freno (LED)', 'ACIERTO', 474, 0, '2H'),
(@re, 10, 'Acelerador (LED)', 'ACIERTO', 506, 0, '2H'),
(@re, 11, 'Freno (Bocina)', 'ACIERTO', 528, 0, '2H'),
(@re, 12, 'Acelerador (Bocina)', 'ACIERTO', 531, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@re, 10, 7.0);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @re, 5, 5, 4, 4, 4, 4, 4, 4, 4, 4, 4, 46,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 46 AND rango_max >= 46
    ORDER BY rango_min DESC, orden ASC LIMIT 1);
UPDATE sessions SET original_session_id = @orig WHERE id = @re;
UPDATE session_scorings SET reentrenamiento_completado = 1, fecha_reentrenamiento = '2026-11-12 11:00:00',
    estado_certificacion = (SELECT setting_value FROM system_settings WHERE setting_key = 'certificacion_reentrenamiento_aprobado')
WHERE session_id = @orig;
INSERT INTO session_retraining_results (session_id, instructor_name, evaluated_at, dictamen, checklist)
VALUES (@orig, 'Instructor QA', '2026-11-12', 'aprobado', '{"crit_seguridad_pasiva": true, "crit_cinturon": true, "crit_entorno": false, "crit_tiempo_reaccion": true, "crit_distancia_seguimiento": true, "crit_conduccion_predecible": true, "crit_pedales_progresivo": true, "crit_abs": true, "crit_estabilidad": true, "crit_senales_prioridad": true, "crit_velocidad_contextual": true, "crit_conductas_temerarias": true, "crit_senalizacion_luminaria": true, "crit_control_imprevistos": true, "crit_salidas_riesgo": true}');

-- ===== CASO 9: Sesión SIN scoring (pendiente del instructor), con TIMEOUT y tracción mixta =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 09 Sin Scoring', 'QA-0009', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-011-SIN-SCORING', 'QA0000000009', @p, '2026-11-20 16:00:00', 35, 78.5, NULL, '4L');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 1048, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 1005, 0, '4H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 732, 0, '4L'),
(@s, 4, 'Acelerador (Bocina)', 'ERROR', 895, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 1005, 0, '4H'),
(@s, 6, 'Boton 2', 'ACIERTO', 939, 0, '4L'),
(@s, 7, 'Boton 3', 'ACIERTO', 970, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 828, 0, '4H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 983, 0, '4L'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 705, 0, '2H'),
(@s, 11, 'Freno (Bocina)', 'ACIERTO', 1048, 0, '4H'),
(@s, 12, 'Acelerador (Bocina)', 'TIMEOUT', 8000, 0, '4L'),
(@s, 13, 'Boton 1', 'TIMEOUT', 8000, 0, '2H'),
(@s, 14, 'Boton 2', 'TIMEOUT', 8000, 0, '4H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 18, 14.6);
INSERT INTO clutch_metrics_by_mode (session_id, traction_mode, count, total_time_s) VALUES (@s, '2H', 6, 4.0), (@s, '4H', 5, 4.1), (@s, '4L', 7, 6.5);

-- ===== CASO 10: Sesión sin eventos (solo embrague) =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 10 Sin Eventos', 'QA-0010', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-012-SIN-EVENTOS', NULL, @p, '2026-11-21 08:00:00', NULL, NULL, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 0, 0);

-- ===== CASO 11: Eventos borrados por el instructor =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 11 Eventos Borrados', 'QA-0011', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-013-EVENTOS-BORRADOS', NULL, @p, '2026-11-22 17:00:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 586, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 507, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 600, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ERROR', 530, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 682, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 451, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 584, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 706, 0, '2H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 541, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 709, 0, '2H'),
(@s, 11, 'Freno (Bocina)', 'TIMEOUT', 8000, 1, '2H'),
(@s, 12, 'Acelerador (Bocina)', 'TIMEOUT', 8000, 1, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 8, 5.5);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 5, 5, 5, 5, 4, 4, 4, 4, 4, 4, 4, 48,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 48 AND rango_max >= 48
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 12: Historial de un mismo conductor (evolución) =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 12 Historial', 'QA-0012', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-014-HIST-28', NULL, @p, '2026-10-01 10:00:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 1861, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 1519, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 1623, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ACIERTO', 1203, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 1156, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 1382, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 1780, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 1165, 0, '2H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 1552, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 1797, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 10, 7.0);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 3, 3, 3, 3, 3, 3, 2, 2, 2, 2, 2, 28,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 28 AND rango_max >= 28
    ORDER BY rango_min DESC, orden ASC LIMIT 1);
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-015-HIST-40', NULL, @p, '2026-10-15 10:00:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 971, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 1006, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 865, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ACIERTO', 950, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 709, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 757, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 885, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 857, 0, '2H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 822, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 729, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 11, 8.0);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 4, 4, 4, 4, 4, 4, 4, 3, 3, 3, 3, 40,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 40 AND rango_max >= 40
    ORDER BY rango_min DESC, orden ASC LIMIT 1);
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-016-HIST-50', NULL, @p, '2026-11-01 10:00:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 573, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ERROR', 493, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 698, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ACIERTO', 485, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 514, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 515, 0, '2H'),
(@s, 7, 'Boton 3', 'ACIERTO', 693, 0, '2H'),
(@s, 8, 'Boton 4', 'ACIERTO', 534, 0, '2H'),
(@s, 9, 'Freno (LED)', 'ACIERTO', 585, 0, '2H'),
(@s, 10, 'Acelerador (LED)', 'ACIERTO', 720, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 12, 9.0);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 5, 5, 5, 5, 5, 5, 4, 4, 4, 4, 4, 50,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 50 AND rango_max >= 50
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 13: Participante eliminado (soft delete) =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 13 Eliminado', 'QA-0013', 'Y');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-017-ELIMINADO', NULL, @p, '2026-11-02 10:00:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 666, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ACIERTO', 558, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 552, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ACIERTO', 609, 0, '2H'),
(@s, 5, 'Boton 1', 'ACIERTO', 654, 0, '2H'),
(@s, 6, 'Boton 2', 'ACIERTO', 641, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 5, 3.0);
INSERT INTO session_scorings (session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva, respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas, velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo, totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
SELECT @s, 5, 4, 4, 4, 4, 4, 4, 4, 4, 4, 4, 45,
       COALESCE(dp.nombre, 'Sin perfil asignado'), dp.nivel_riesgo, dp.estado_certificacion, COALESCE(dp.requiere_reentrenamiento, 0)
FROM (SELECT 1) x
LEFT JOIN driver_profiles dp ON dp.id = (
    SELECT id FROM driver_profiles WHERE activo = 1 AND rango_min <= 45 AND rango_max >= 45
    ORDER BY rango_min DESC, orden ASC LIMIT 1);

-- ===== CASO 14: Participante sin sesiones =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 14 Sin Sesiones', 'QA-0014', 'N');
SET @p = LAST_INSERT_ID();

-- ===== CASO 15: Sesión del ESP32 para probar duplicados (política 'ignorar'/'reemplazar') =====

INSERT INTO participants (name, dni, deleted) VALUES ('QA 15 Reenvío ESP32', 'QA-0015', 'N');
SET @p = LAST_INSERT_ID();
INSERT INTO sessions (external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode)
VALUES ('QA-018-ESP32-REENVIO', 'QA0000000015', @p, '2026-11-25 18:30:00', 35, 78.5, NULL, '2H');
SET @s = LAST_INSERT_ID();
INSERT INTO session_events (session_id, event_number, stimulus, result, time_ms, is_deleted, traction_mode) VALUES
(@s, 1, 'Freno (LED)', 'ACIERTO', 674, 0, '2H'),
(@s, 2, 'Acelerador (LED)', 'ACIERTO', 714, 0, '2H'),
(@s, 3, 'Freno (Bocina)', 'ACIERTO', 681, 0, '2H'),
(@s, 4, 'Acelerador (Bocina)', 'ACIERTO', 511, 0, '2H');
INSERT INTO clutch_metrics (session_id, count, total_time_s) VALUES (@s, 3, 2.0);
INSERT INTO clutch_metrics_by_mode (session_id, traction_mode, count, total_time_s) VALUES (@s, '2H', 3, 2.0);

-- ===== Puntajes por aptitud (session_scoring_items) de los scorings QA =====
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
JOIN sessions s ON s.id = ss.session_id
WHERE s.external_id LIKE 'QA-%' AND NOT EXISTS (SELECT 1 FROM session_scoring_items x WHERE x.session_id = ss.session_id)
HAVING valor IS NOT NULL AND valor > 0;

COMMIT;

SELECT p.name AS participante, s.id AS sesion, s.tested_at, ss.totalScore, ss.perfil_asignado, ss.estado_certificacion
FROM sessions s JOIN participants p ON p.id = s.participant_id
LEFT JOIN session_scorings ss ON ss.session_id = s.id
WHERE s.external_id LIKE 'QA-%' ORDER BY p.name, s.tested_at;
