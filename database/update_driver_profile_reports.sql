-- Migración: informes de evaluación por perfil de conductor
-- Fuente de los textos y calificaciones: "Perfiles evaluación MD.docx"
SET NAMES utf8mb4;

SET @dbname = DATABASE();
SET @tablename = 'driver_profiles';

-- ---------------------------------------------------------------
-- 1. Columnas de informe en driver_profiles
-- ---------------------------------------------------------------
SET @columnname = 'informe_intro';
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @tablename AND COLUMN_NAME = @columnname) > 0,
  'SELECT 1',
  'ALTER TABLE driver_profiles ADD COLUMN informe_intro TEXT NULL AFTER descripcion'
));
PREPARE stmt FROM @preparedStatement; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @columnname = 'informe_cierre';
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @tablename AND COLUMN_NAME = @columnname) > 0,
  'SELECT 1',
  'ALTER TABLE driver_profiles ADD COLUMN informe_cierre TEXT NULL AFTER informe_intro'
));
PREPARE stmt FROM @preparedStatement; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @columnname = 'plan_accion';
SET @preparedStatement = (SELECT IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = @dbname AND TABLE_NAME = @tablename AND COLUMN_NAME = @columnname) > 0,
  'SELECT 1',
  'ALTER TABLE driver_profiles ADD COLUMN plan_accion TEXT NULL AFTER informe_cierre'
));
PREPARE stmt FROM @preparedStatement; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------
-- 2. Criterios evaluados (11) y su columna real de scoring
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS driver_criteria (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(60) NOT NULL,
    nombre VARCHAR(160) NOT NULL,
    columna_scoring VARCHAR(60) NOT NULL,
    orden INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_driver_criteria_clave (clave),
    UNIQUE KEY uq_driver_criteria_columna (columna_scoring)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO driver_criteria (clave, nombre, columna_scoring, orden) VALUES
('tiempo_reaccion', 'Tiempo de reacción ante frenadas', 'tiempoReaccionFrenadas', 1),
('sistemas_activos_pasivos', 'Uso de sistemas activos y pasivos', 'usoSistemaActivoPasivo', 2),
('frenado_aceleracion', 'Frenado y aceleración progresiva', 'frenadoAceleracionProgresiva', 3),
('senales_viales', 'Respeto de señales viales', 'respetoSenalesViales', 4),
('senalizacion_luminaria', 'Uso de señalización luminaria', 'usoSenalizacionLuminaria', 5),
('toma_decisiones', 'Toma de decisiones seguras', 'tomaDecisionesSeguras', 6),
('evitacion_maniobras', 'Evitación de maniobras peligrosas o temerarias', 'evitacionManiobrasPeligrosas', 7),
('velocidad_contexto', 'Velocidad adecuada al contexto', 'velocidadAdecuadaContexto', 8),
('conduccion_suave', 'Conducción suave y predecible', 'conduccionSuavePredecible', 9),
('maniobras_evasivas', 'Maniobras evasivas seguras', 'maniobrasEvasivasSeguras', 10),
('salidas_riesgo', 'Evaluación correcta de salidas de riesgo', 'evaluacionCorrectaSalidasRiesgo', 11)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    columna_scoring = VALUES(columna_scoring),
    orden = VALUES(orden);

-- ---------------------------------------------------------------
-- 3. Cortes de puntaje por criterio -> calificación (1 a 5)
--    Etiquetas tomadas del Word.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS driver_calificaciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    puntaje_min TINYINT UNSIGNED NOT NULL,
    puntaje_max TINYINT UNSIGNED NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    nivel VARCHAR(10) NOT NULL DEFAULT 'neutral',
    orden INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY uq_driver_calificaciones_rango (puntaje_min, puntaje_max)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO driver_calificaciones (puntaje_min, puntaje_max, nombre, nivel, orden) VALUES
(5, 5, 'Excelente', 'ok', 5),
(4, 4, 'Competencia Demostrada', 'ok', 4),
(3, 3, 'Requiere Refuerzo', 'warn', 3),
(2, 2, 'Deficiente', 'bad', 2),
(1, 1, 'Crítico (No Aprobado)', 'bad', 1)
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    nivel = VALUES(nivel),
    orden = VALUES(orden);

-- ---------------------------------------------------------------
-- 4. Desempeño por perfil y criterio
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS driver_profile_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    profile_id INT UNSIGNED NOT NULL,
    criteria_id INT UNSIGNED NOT NULL,
    desempeno TEXT NULL,
    UNIQUE KEY uq_driver_profile_items (profile_id, criteria_id),
    CONSTRAINT fk_dpi_profile FOREIGN KEY (profile_id) REFERENCES driver_profiles (id) ON DELETE CASCADE,
    CONSTRAINT fk_dpi_criteria FOREIGN KEY (criteria_id) REFERENCES driver_criteria (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------
-- 5. Textos de informe por perfil (intro, cierre, plan de acción)
-- ---------------------------------------------------------------
UPDATE driver_profiles SET
    informe_intro = 'El conductor ha completado la formación práctica y teórica de conducción defensiva, alcanzando la máxima calificación disponible (Aprobado Excelente). Demuestra un compromiso absoluto con la seguridad vial, una notable capacidad de anticipación y un dominio técnico impecable del vehículo en todo tipo de escenarios. Su estilo de manejo no solo protege su propia integridad, sino que contribuye activamente a la fluidez y seguridad del entorno vial.',
    informe_cierre = 'El evaluado exhibe hábitos maduros de conductor proactivo y defensivo. Su desempeño es un estándar de referencia dentro de la organización. Está plenamente capacitado para operar vehículos corporativos bajo las directrices de máxima seguridad vial.',
    plan_accion = NULL
WHERE rango_min = 55 AND rango_max = 55
  AND (informe_intro IS NULL OR informe_intro = '');  -- no pisar textos editados

UPDATE driver_profiles SET
    informe_intro = 'El conductor ha completado satisfactoriamente el programa práctico y teórico de conducción defensiva, alcanzando el criterio de Aprobado Competencia Demostrada. El evaluado evidencia los conocimientos técnicos, la destreza y los hábitos preventivos necesarios para operar el vehículo de manera segura y responsable. Cumple de manera sólida con los estándares exigidos por la organización, garantizando un manejo enfocado en la prevención de riesgos y colisiones.',
    informe_cierre = 'El participante reúne las competencias requeridas para la operación segura de la flota vehicular, demostrando una conducta preventiva y un nivel de desempeño apto bajo el estándar de Aprobado Competencia Demostrada.',
    plan_accion = NULL
WHERE rango_min = 44 AND rango_max = 54
  AND (informe_intro IS NULL OR informe_intro = '');  -- no pisar textos editados

UPDATE driver_profiles SET
    informe_intro = 'El conductor ha completado la instancia de evaluación práctica y teórica en conducción defensiva con la puntuación mínima de la formación. Bajo el criterio de Refuerzo y Reevaluación, se determina que el evaluado no ha alcanzado los estándares mínimos de seguridad exigidos por la organización. Si bien opera los comandos básicos del vehículo, presenta inconsistencias críticas en la anticipación de riesgos, la toma de decisiones y el cumplimiento normativo. Es obligatorio que realice un proceso de tutoría enfocado y una nueva evaluación antes de habilitar su acceso a la flota corporativa.',
    informe_cierre = NULL,
    plan_accion = 'Capacitación Teórica de Refuerzo: Recapacitación teórica con foco en distancia de seguimiento, lectura del entorno vial y normativa de tránsito o en puntos anterior mencionados desaprobados.\nPráctica Guiada en Simulación: Simulaciones prácticas dedicadas a la dosificación de frenado, uso correcto de ABS y técnicas de escape seguro.\nPlazo de Reevaluación: Se agenda una nueva auditoría de conducción para un plazo estimado durante la misma jornada de Capacitación focalizándose en prioridad de esta persona a posterior de haber pasado los demás participantes.'
WHERE rango_min = 36 AND rango_max = 43
  AND (informe_intro IS NULL OR informe_intro = '');  -- no pisar textos editados

UPDATE driver_profiles SET
    informe_intro = 'El conductor NO ha completado la instancia de evaluación práctica y teórica en conducción defensiva. Esta bajo el criterio de No Aprueba - Reentrenamiento Obligatorio, se determina que el evaluado presenta eficiencias severas y conductas de alto riesgo que pueden atentar directamente contra la seguridad vial, la integridad de los pasajeros y los activos de la organización. Al no alcanzar los estándares mínimos indispensables, se aconseja suspender de manera inmediata su autorización para operar cualquier vehículo de la flota corporativa. Es de carácter mandatorio que el conductor complete un programa integral de reentrenamiento antes de ser considerado para una nueva evaluación.',
    informe_cierre = NULL,
    plan_accion = 'Reprogramación de jornada teórico/práctica completa: Se deberá reprogramar la formación y el participante deberá completarla a jornada completa reforzando en puntos no concretados durante la formación.\nCurso Teórico de Conducción Defensiva: el participante deberá completar la formación de forma asincrónica con reevaluación TEÓRICA enfocadas en normativa, física del vehículo y percepción del riesgo.\nPráctica Guiada Intensiva: en simulador con instructor asignado, enfocado en control de emergencias y dosificación de pedales reforzando todos los puntos desaprobados en la formación anterior.'
WHERE rango_min = 11 AND rango_max = 35
  AND (informe_intro IS NULL OR informe_intro = '');  -- no pisar textos editados

-- ---------------------------------------------------------------
-- 6. Desempeño de cada criterio por perfil (seed desde el Word)
-- ---------------------------------------------------------------
CREATE TEMPORARY TABLE tmp_profile_items (
    rango_min INT UNSIGNED NOT NULL,
    rango_max INT UNSIGNED NOT NULL,
    clave VARCHAR(60) NOT NULL,
    desempeno TEXT NOT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Perfil 1: Conductor Defensivo Experto (55)
INSERT INTO tmp_profile_items (rango_min, rango_max, clave, desempeno) VALUES
(55, 55, 'tiempo_reaccion', 'Registra tiempos de respuesta física marcadamente inferiores al promedio general, situándose de manera consistente por debajo de los 0.5 segundos. Muestra un escaneo visual de largo alcance que le permite percibir las luces de freno de los vehículos de adelante antes de que se genere una situación crítica.'),
(55, 55, 'sistemas_activos_pasivos', 'Integra de forma natural la ergonomía y los elementos de seguridad del vehículo. Ajusta de manera perfecta la posición del asiento, cámara visual y espejos antes de iniciar la marcha. Exige el uso del cinturón de seguridad (seguridad pasiva) y entiende cómo operan los sistemas de asistencia electrónica como el ABS y el control de estabilidad (seguridad activa), dosificando la presión de frenado sin perder el control lineal del coche.'),
(55, 55, 'frenado_aceleracion', 'Ejecuta transiciones sumamente suaves entre los pedales. Evita aceleraciones bruscas en la simulación y realiza frenadas milimétricas y progresivas, reduciendo el desgaste de los componentes mecánicos y eliminando el riesgo de sufrir colisiones por alcance trasero.'),
(55, 55, 'senales_viales', 'Cumplimiento estricto y riguroso de toda la normativa de tránsito vigente. Muestra especial atención a las prioridades de paso, señales de pare, semáforos e indicaciones reglamentarias y preventivas, sin registrar una sola omisión durante todo el recorrido evaluado.'),
(55, 55, 'senalizacion_luminaria', 'Utiliza las luces de giro de manera anticipada (como mínimo 30 metros antes de cambiar de carril o girar). Aplica las balizas correctamente para advertir detenciones o peligros inminentes y gestiona el uso de luces altas y bajas sin encandilar a terceros, facilitando la lectura de sus maniobras.'),
(55, 55, 'toma_decisiones', 'Demuestra un criterio analítico sobresaliente bajo presión. Sabe cuándo ceder el paso para mantener la seguridad general del tráfico y evalúa el entorno de manera tridimensional antes de insertarse en una vía rápida o realizar un sobrepaso.'),
(55, 55, 'evitacion_maniobras', 'Su conducta al volante es la antítesis de la conducción agresiva. Mantiene en todo momento la calma y la cortesía, evitando cambios bruscos de carril, encierros o maniobras temerarias (respeta estrictamente la distancia de seguimiento recomendada).'),
(55, 55, 'velocidad_contexto', 'Modula la velocidad no solo en función de los límites legales, sino adaptándose de forma proactiva al estado del camino durante la simulación, la velocidad de control vehicular ideal y las condiciones climáticas o de visibilidad, garantizando que el vehículo pueda detenerse de manera segura ante un imprevisto.'),
(55, 55, 'conduccion_suave', 'El flujo de conducción es completamente armónico. Sus movimientos con el volante son firmes pero sutiles, lo que permitiría a los demás actores viales comprender sus intenciones de forma clara, eliminando el factor sorpresa.'),
(55, 55, 'maniobras_evasivas', 'Durante las simulaciones de imprevistos en pista, el conductor aplicó las técnicas correctas frente a pérdidas de adherencia o bloqueos simulados. Responde direccionando el vehículo suavemente hacia zonas de escape seguras.'),
(55, 55, 'salidas_riesgo', 'Posee un agudo sentido predictivo. Identifica rutas de escape laterales (banquinas transitables, carriles adyacentes libres) mientras circula, lo que le asegura un plan de salida inmediato en caso de que el tránsito delantero se detenga a cero de forma repentina.');

-- Perfil 2: Conductor Estándar / Preventivo (44-54)
INSERT INTO tmp_profile_items (rango_min, rango_max, clave, desempeno) VALUES
(44, 54, 'tiempo_reaccion', 'Mantiene un nivel de atención continuo en el camino que le permite registrar un tiempo de percepción y reacción adecuado ante la activación de las luces de freno del tránsito circundante. Inicia la respuesta física dentro de los parámetros estándar de seguridad, manteniendo la distancia de seguimiento idónea.'),
(44, 54, 'sistemas_activos_pasivos', 'Verifica y utiliza correctamente los elementos de seguridad pasiva, asegurando la postura adecuada al volante y el uso obligatorio del cinturón de seguridad. Asimismo, demuestra comprender el funcionamiento de los sistemas activos del vehículo (como el frenado ABS), respondiendo de forma correcta durante la activación de estos mecanismos sin perder el control.'),
(44, 54, 'frenado_aceleracion', 'Opera los pedales con suavidad y control normativo. Realiza reducciones de velocidad graduales y arranques medidos, lo que evita maniobras bruscas, minimiza el riesgo de impactos por alcance trasero y resguarda los componentes mecánicos del vehículo.'),
(44, 54, 'senales_viales', 'Demuestra un conocimiento y acatamiento claro de la Ley de Tránsito y la cartelería vial. Cumple de forma regular con las prioridades de paso, señales preventivas y reglamentarias dispuestas en la vía pública durante la simulación.'),
(44, 54, 'senalizacion_luminaria', 'Utiliza adecuadamente las luces indicadoras de giro con la antelación necesaria antes de efectuar maniobras de giro o cambios de carril. Aplica de manera oportuna las balizas y las luces bajas obligatorias conforme a la normativa vigente.'),
(44, 54, 'toma_decisiones', 'En las simulaciones de conducción toma elecciones acertadas y preventivas en intersecciones, rotondas e incorporaciones a vías rápidas. Prioriza la seguridad sobre la prisa y cede el paso de forma cortés cuando el flujo del tránsito lo requiere para evitar conflictos viales.'),
(44, 54, 'evitacion_maniobras', 'Conduce con un perfil preventivo y libre de agresividad. Respeta las zonas de conducción, evita los cambios intempestivos de carril y no realiza encierros ni comportamientos que podrían forzar la respuesta de otros conductores.'),
(44, 54, 'velocidad_contexto', 'En la simulación ajusta correctamente la velocidad de marcha respetando los límites legales establecidos y adaptándose con criterio a las condiciones de la infraestructura vial, el tráfico o las variables del entorno.'),
(44, 54, 'conduccion_suave', 'Sus intenciones y movimientos en la simulación son claros y podrán alertar a los demás conductores. Evita los volantazos o frenadas sorpresivas mediante el chequeo frecuente de los espejos retrovisores y la confirmación de puntos ciegos.'),
(44, 54, 'maniobras_evasivas', 'En las pruebas ante imprevistos simulados, reacciona aplicando las técnicas básicas de control, manteniendo firme el volante y dosificando el freno para redirigir el vehículo hacia una zona despejada.'),
(44, 54, 'salidas_riesgo', 'Identifica de forma proactiva el entorno inmediato y reconoce rutas de escape utilizables (carriles libres adyacentes o banquinas seguras) para reaccionar ante una detención imprevista o un peligro frontal en la calzada.');

-- Perfil 3: Conductor Reactivo / Situacional (36-43)
INSERT INTO tmp_profile_items (rango_min, rango_max, clave, desempeno) VALUES
(36, 43, 'tiempo_reaccion', 'Se observaron demoras en la percepción del peligro. El conductor inicia la respuesta física de frenado tarde, aproximándose peligrosamente a los obstáculos, lo que anula el margen seguro ante detenciones imprevistas.'),
(36, 43, 'sistemas_activos_pasivos', 'Inició la marcha sin constatar que tuviera colocado el cinturón de seguridad (seguridad pasiva). Adicionalmente, demostró falta de familiaridad con los sistemas activos, aplicando presión intermitente e incorrecta ante una frenada de emergencia simulada con ABS.'),
(36, 43, 'frenado_aceleracion', 'Registra un manejo discontinuo con frenadas bruscas e innecesarias por falta de anticipación vial. Las aceleraciones son repentinas, lo que eleva el estrés mecánico del vehículo y compromete la estabilidad del vehículo en la simulación.'),
(36, 43, 'senales_viales', 'Incumplimiento de señales reglamentarias prioritarias. No realizó la detención total ante una señal de "PARE" y demostró dudas sobre la prioridad de paso.'),
(36, 43, 'senalizacion_luminaria', 'Omisión reiterada del uso de las luces de giro para anticipar sobrepasos o cambios de carril. Las balizas de emergencia se activaron de forma tardía al detenerse en la calzada.'),
(36, 43, 'toma_decisiones', 'Evidencia vacilación en momentos de congestión o incorporaciones a vías rápidas. Forzó el paso en situaciones donde la conducción defensiva exige ceder el derecho a avanzar para mitigar riesgos.'),
(36, 43, 'evitacion_maniobras', 'Tendencia a mantener una distancia de seguimiento extremadamente corta con el vehículo precedente (violando de manera constante la distancia mínima recomendada). Realizó un cambio de carril sorpresivo sin la debida verificación de los espejos.'),
(36, 43, 'velocidad_contexto', 'Aunque no superó los límites máximos legales, mantuvo velocidades excesivas en zonas residenciales y ante curvas con visibilidad reducida, ignorando el estado del pavimento y el flujo peatonal.'),
(36, 43, 'conduccion_suave', 'El estilo de manejo resulta errático y podría generar sorpresa en los demás actores viales. La falta de chequeo periódico de los espejos retrovisores (cada 5 a 8 segundos) echa de menos la fluidez necesaria.'),
(36, 43, 'maniobras_evasivas', 'Ante una pérdida simulada de adherencia, el evaluado reaccionó con un movimiento brusco del volante (volantazo) e intentó bloquear las ruedas de forma incorrecta, incrementando el riesgo de despiste de la unidad.'),
(36, 43, 'salidas_riesgo', 'Circula fijando la mirada únicamente en el paragolpes del coche delantero. Carece de una lectura panorámica del entorno, lo que le impide identificar de forma proactiva carriles libres o banquinas utilizables como rutas de escape en emergencias.');

-- Perfil 4: Conductor de Alto Riesgo / Agresivo (11-35)
INSERT INTO tmp_profile_items (rango_min, rango_max, clave, desempeno) VALUES
(11, 35, 'tiempo_reaccion', 'Registra tiempos de reacción extremadamente lentos ante la detención ante objetos precedentes. La falta de atención focalizada provoca frenadas de pánico tardías, quedando a escasos centímetros de provocar colisiones por alcance.'),
(11, 35, 'sistemas_activos_pasivos', 'Omisión total de los protocolos de seguridad. Inició la marcha sin ajustar espejos retrovisores y sin verificar que se esté usando el cinturón de seguridad. Ante frenadas de emergencia, demostró desconocimiento del sistema ABS, soltando el pedal de freno al sentir la vibración del sistema, anulando su efectividad.'),
(11, 35, 'frenado_aceleracion', 'Conducción brusca y ruda. Opera los pedales de forma binaria (todo o nada), provocando constantes sacudidas por aceleraciones violentas y detenciones intempestivas que comprometen la estabilidad del vehículo y aumentan críticamente el desgaste mecánico.'),
(11, 35, 'senales_viales', 'Violación explícita y reiterada de las normas de tránsito. El conductor ignoró por completo una señalización vial durante la simulación.'),
(11, 35, 'senalizacion_luminaria', 'Omisión sistemática de las luces de giro para señalizar maniobras. Realiza cambios de carril sorpresivos sin previo aviso luminoso, pudiendo generar situaciones de alto riesgo para los vehículos colindantes.'),
(11, 35, 'toma_decisiones', 'Patrón de toma de decisiones sumamente erráticas y temerarias. No reconoció vías rápidas de escape y puede forzar a otros conductores a frenar para evitar un impacto.'),
(11, 35, 'evitacion_maniobras', 'Conducción agresiva activa. Mantiene un hostigamiento constante al vehículo (no respeta la distancia de seguridad elemental) y realizó conducción en lugares no indicados durante la simulación.'),
(11, 35, 'velocidad_contexto', 'Exceso de velocidad reiterado durante las simulaciones. No adecua la marcha a las imperfecciones de la calzada o al tipo de terreno, pierde el control del espacio de frenado y del vehículo.'),
(11, 35, 'conduccion_suave', 'El estilo de manejo es completamente impredecible y caótico. No utiliza los espejos retrovisores ni controla los puntos ciegos, puede obligar al entorno vial a esquivarlo o mantenerse alerta ante sus movimientos repentinos.'),
(11, 35, 'maniobras_evasivas', 'Ante una pérdida simulada de control, el evaluado reaccionó con un "volantazo" violento en dirección contraria al derrape e intentó bloquear las ruedas de forma errónea, lo que en una situación real hubiese provocado el vuelco o despiste de la unidad.'),
(11, 35, 'salidas_riesgo', 'Incapacidad de lectura tridimensional del entorno. Ante un bloqueo total simulado al frente, el conductor direccionó el vehículo hacia un obstáculo fijo en lugar de elegir la banquina despejada como ruta de escape.');

INSERT INTO driver_profile_items (profile_id, criteria_id, desempeno)
SELECT p.id, c.id, t.desempeno
FROM tmp_profile_items t
JOIN driver_profiles p ON p.rango_min = t.rango_min AND p.rango_max = t.rango_max
JOIN driver_criteria c ON c.clave = t.clave
-- Solo completa textos vacíos: no pisa lo editado desde /opciones.
ON DUPLICATE KEY UPDATE desempeno = IF(driver_profile_items.desempeno IS NULL OR driver_profile_items.desempeno = '', VALUES(desempeno), driver_profile_items.desempeno);

DROP TEMPORARY TABLE tmp_profile_items;

-- ---------------------------------------------------------------
-- 7. Eliminar el perfil 0–10: el puntaje mínimo real es 11
--    (11 aptitudes × 1 punto). Un total menor no es un perfil válido.
-- ---------------------------------------------------------------
DELETE FROM driver_profiles
WHERE rango_min = 0 AND rango_max = 10
  AND nombre LIKE 'sin%puntaje%';
