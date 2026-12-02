# Revisión: perfiles de evaluación del conductor

Revisión del backend PHP contra el pedido *"Perfiles evaluación MD.docx"* y del flujo
**ESP32 → POST /api/telemetry → TelemetryController → BD → panel**.
El firmware ESP32 **no se modificó** (solo se usó de referencia); el backend quedó compatible con lo que manda hoy.

## 1. Cumplimiento del pedido

| Requisito del documento | Estado | Dónde |
|---|---|---|
| Escala 0–55 y 4 perfiles por rango (55 / 44–54 / 36–43 / 11–35) | ✅ Configurable (rangos, riesgo, certificación, reentrenamiento) | Opciones → Perfiles de Conductor (`driver_profiles`) |
| Perfil generado automáticamente al completar el Scoring | ✅ | `ScoringModel::saveScoring` + recálculo si cambian los rangos |
| Pestaña "Perfil de conductor" con el informe detallado (11 aptitudes, calificación, desempeño, cierre, plan de acción) | ✅ Textos editables por perfil | `/sesion/{id}/perfil` |
| NO APROBADO → pestaña/tabla para que el instructor complete el reentrenamiento | ✅ Checklist ahora **configurable** (ítems, grupos, críticos) | Opciones → Checklist de reevaluación |
| Aprobar solo si todas las aptitudes CRÍTICAS satisfacen el estándar | ✅ Validado en el servidor con los críticos configurados | `ScoringController::saveRetraining` |
| Perfil "APROBADO – COMPETENCIA DEMOSTRADA CON REENTRENAMIENTO" | ✅ Texto configurable | Opciones → Reglas y umbrales |
| Variables del simulador (tiempo de respuesta, frenado, 4x4) | ⚠️ Parcial: el ESP32 solo mide reacción a estímulos y embrague. Ahora se usa para **sugerir** el puntaje de "Tiempo de reacción ante frenadas" (cortes 0,5 s / 0,75 s del informe, configurables) y se guarda tracción y embrague por modo. El resto de las aptitudes las puntúa el instructor. | `ScoringModel::suggestReaction` |

## 2. Errores encontrados y corregidos (PHP)

| Problema | Impacto | Corrección |
|---|---|---|
| `sessions.traction_mode` nunca se guardaba | Toda sesión quedaba "Indefinido" | `SessionModel::create` guarda el modo que manda el ESP32 |
| Se ignoraba `sesion.id` del ESP32 | Reenviar = sesión duplicada | Columna `device_session_id` única + política `ignorar`/`reemplazar` configurable |
| `embrague.por_modo` se descartaba | Se perdía el uso de 4x4 | Tabla `clutch_metrics_by_mode`, visible en la sesión |
| Faltaba `public_html/.htaccess` en la carpeta | `/api/telemetry`, `/login`, `/sesion/{id}/perfil` daban 404 | `.htaccess` con todas las rutas + paso del header Authorization |
| Instalación nueva solo con `schema.sql` | Lista de participantes, perfiles y scoring rompían | Docker aplica schema + todas las migraciones al crear la base (`docker-init.sh`) y `migrate_all.sh` para bases existentes |
| `update_traction_and_stimulus.sql` usaba `USE simulator_db` y no era idempotente | Fallaba o apuntaba a otra base | Reescrita idempotente |
| Re-correr migraciones pisaba nombres de perfiles e informes editados | Se perdía la configuración | Las migraciones solo completan lo vacío |
| Umbrales de reacción fijos en código (`getSettings` devolvía 300/450) | Lo que se guardaba en BD no se usaba | `SettingsModel` lee `system_settings` |
| Ranking usaba `p.age` (no existe) | `/ranking` devolvía error 500 | Usa `s.participant_age` y excluye participantes eliminados |
| DNI de relleno `(sin DNI)` aceptado | Todas las sesiones anónimas en un mismo "participante" | 422 si nombre o DNI son de relleno |
| ESP32 sin NTP manda fecha 1970 | Sesiones fuera de los filtros de fecha | Si el año es menor al configurado, se usa la hora del servidor |
| `TIMEOUT` no se aceptaba | (el firmware lo convierte a ERROR) | La API acepta `TIMEOUT` y lo muestra en amarillo |
| Participante eliminado que vuelve a rendir | Sesión nueva invisible | Se reactiva al recibir una sesión |
| Perfiles con rangos superpuestos o puntajes sin perfil | Un puntaje podía caer en 2 perfiles o en ninguno | Validación 409 de superposición + avisos de huecos |
| Formulario de reentrenamiento visible para "visualizador" y nota de permisos invertida | Confusión de permisos | Solo master/instructor ven el formulario |
| Reentrenamiento podía guardarse en perfiles que no lo requieren | Datos inconsistentes | 409 |
| Errores SQL devueltos al navegador en detalle de sesión | Filtración de información | Mensaje genérico, detalle al log |

## 3. Qué es configurable ahora (sin tocar código)

**Opciones → Reglas y umbrales** (`system_settings`, definiciones en `src/models/SettingsModel.php`):
- Rangos de reacción de estadísticas (rápida/lenta/timeout).
- Escala del Scoring: puntaje mínimo y máximo por aptitud.
- **Aptitudes del Scoring (ABM)**: nombre, descripción (ayuda que ve el instructor en el Scoring), orden y activa; se pueden agregar nuevas. No se borran, se desactivan. Arranca con las 11 del informe.
- Qué aptitud recibe la sugerencia de reacción que sale de la telemetría.
- Sugerencia desde telemetría: activar, estímulos que cuentan, cortes 5/4/3/2 en ms y % de error que resta un punto.
- Textos del estado de certificación al aprobar/rechazar el reentrenamiento.
- Ingesta: política de duplicados y año mínimo de fecha válida.

**Opciones → Perfiles de Conductor**: nombre, rango, riesgo, certificación, reentrenamiento, textos del informe y desempeño por aptitud.

**Opciones → Checklist de reevaluación**: ítems, grupos, descripción, crítico, orden, activo (no se borran, se desactivan).

Para sumar una regla nueva: agregarla a `SettingsModel::DEFINITIONS` (aparece sola en el formulario), insertarla en una migración y leerla con `(new SettingsModel())->get('clave')`.

## 4. Contrato de la API (lo que manda el firmware actual)

`POST /api/telemetry` con `Authorization: Bearer <API_TOKEN>`:

```json
{ "sesion": {
    "id": "6750A1B2C3D4",
    "fecha": "2026-12-01T10:30:00",
    "eventos": { "evento": [ { "numero": 1, "estimulo": "Freno (LED)", "resultado": "ACIERTO", "tiempo_ms": 420 } ] },
    "embrague": { "conteo": 12, "tiempo_total_s": 8.4, "por_modo": { "2H": { "conteo": 4, "tiempo_s": 2.1 } } },
    "conductor": { "nombre": "Juan Pérez", "dni": "30111222", "edad": 30, "peso": 80.5, "comentario": "", "modo_traccion": "4H" }
} }
```

Respuestas: `201` creada, `200` + `duplicate: true` si ya existía, `400` datos inválidos, `401` token, `422` sin nombre/DNI reales.
Opcionales aceptados para el futuro: `eventos.evento[].modo_traccion`, `resultado: "TIMEOUT"`, `fecha_sincronizada`.

## 5. Recomendaciones

### Firmware ESP32 (no se tocó; para cuando decidan cambiarlo)
1. **No compila**: a `src/task_botones_reaccion.cpp` le falta la llave de cierre de la función `TaskBotonesReaccion` (22 `{` y 21 `}`).
2. **El WebSocket nunca abre**: `scripts/minify_html.py` junta todo el JS en una línea y el primer comentario `//` (antes de `armarFilas`) anula el resto del script, incluido `conectar()`. Además corre con `AddPreAction("buildprog")`, que se ejecuta después de compilar, así que el firmware queda con el `html_content.h` de la build anterior (el actual no tiene el modo demo que sí está en `web/index.html`). Conviene conservar los saltos de línea dentro de `<script>` y generar el header al cargar el script `pre:`.
3. Usar `API_TOKEN` de `config.h` en vez de `"Bearer 123"` fijo, y cambiar el token (en `.env`/`docker-compose` y en el firmware).
4. Sacar la contraseña WiFi de `config.h` del repositorio (ya existe el portal de configuración por AP).
5. Mandar `TIMEOUT` tal cual (hoy se convierte a ERROR) y el modo de tracción por evento: la API ya los acepta.
6. Validar nombre y DNI en la web del ESP32 antes de "Subir" y mostrar el error que devuelve la API (hoy solo dice "Error").
7. En el handler del WebSocket, `String((char*)data)` lee fuera del buffer porque `data` no termina en `\0`.
8. `guardarSesionEnNVS()` escribe ~2,4 KB en flash en cada evento: desgaste de flash a largo plazo.
9. Si NTP no sincroniza, mandar `"fecha_sincronizada": false` (la API ya usa la hora del servidor en ese caso).

### Backend / producto
1. **Token por dispositivo** (tabla `devices` con token y nombre) en lugar de un token compartido; HTTPS obligatorio en Hostinger.
2. ✅ Hecho: Scoring variable. Los puntajes se guardan por aptitud en `session_scoring_items (session_id, criteria_id, valor)` (migración `update_scoring_items.sql`, que pasa los scorings existentes de las 11 columnas a filas). Las 11 columnas viejas se siguen llenando para las 11 aptitudes originales por compatibilidad; cuando no las use nada más (reportes externos, phpMyAdmin), se pueden borrar.
   - Cada sesión guarda con qué aptitudes se evaluó: si después agregan o desactivan una, los informes viejos siguen mostrando sus aptitudes y su "x / máximo" original.
   - Al renombrar una aptitud el nombre nuevo aparece también en informes viejos (es la misma aptitud). Si cambia el concepto, conviene desactivarla y crear otra.
   - Una aptitud nueva aparece en "Perfiles de Conductor" para cargarle el texto de desempeño por perfil; mientras no lo tenga, el informe muestra "—".
3. Si cambian la escala o la cantidad de aptitudes, ajustar los rangos de los perfiles (el sistema avisa los puntajes sin perfil). Conviene un botón "recalcular perfiles" para sesiones viejas; hoy se recalculan al abrir cada perfil.
4. Agregar token CSRF a los formularios de /opciones y a las llamadas fetch que modifican datos (hoy solo protege SameSite=Lax).
5. El minificador de `bootstrap.php` colapsa espacios dentro de `<textarea>` y `<pre>`: excluirlos.
6. Historial de auditoría (quién cambió scoring, perfiles o reglas y cuándo).
7. Exportar el informe del perfil a PDF con el formato del Word (hoy el export es el Scoring en .xls).
8. Fijar `*.sh` y `*.sql` con fin de línea LF (`.gitattributes` incluido): en Windows con `autocrlf` los scripts de Docker fallan.
9. Pasar la configuración de Docker a un `.env` (contraseñas y `API_TOKEN`) y quitar `version:` del `docker-compose.yml` (obsoleto).
10. Tests automáticos: `database/qa_ingest.php` cubre la API de ingesta; sumar PHPUnit para `ScoringModel` (escala, sugerencia, perfil) y correrlo en CI.
