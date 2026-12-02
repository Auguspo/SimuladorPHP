# Seed de QA: casos de sesiones

Archivo: `database/seed_qa.sql`. Borra y vuelve a crear solo los datos de QA (DNI `QA-xxxx`, sesiones `QA-...`), así que se puede correr las veces que haga falta sin tocar datos reales.

## Cómo correrlo (Docker, desde la carpeta `php/`)

```bash
# 1. Base nueva: schema + todas las migraciones se aplican solas al crear el volumen
docker compose down -v        # SOLO si querés empezar de cero (borra la base local)
docker compose up -d --build

# 1b. Base existente: aplicar migraciones (idempotentes, no pisan lo configurado)
docker compose exec db sh /database/migrate_all.sh

# 2. Cargar el seed de QA
docker compose exec db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" < /database/seed_qa.sql'

# 3. Probar la ingesta como si fuera el ESP32 (13 casos, imprime OK/FAIL)
docker compose exec web php /database/qa_ingest.php
```

Funciona igual en PowerShell (las comillas simples van dentro del contenedor). Si `docker compose` falla por `version` obsoleto es solo un aviso.

Usuarios de QA (contraseña `qa12345`): `qa_instructor` (puede editar) y `qa_visor` (solo lectura).

## Casos

| # | Participante | Qué verificar |
|---|---|---|
| 1 | QA 01 Experto Máximo | 55 → Conductor Defensivo Experto, riesgo Muy Bajo, APROBADO EXCELENTE, sin reentrenamiento. Sugerencia de reacción = 5. |
| 2 | QA 02 Estándar 54 | 54 → Estándar / Preventivo (borde superior; 55 ya es Experto). |
| 3 | QA 03 Estándar 44 | 44 → Estándar / Preventivo (borde inferior). |
| 4 | QA 04 Reactivo 43 | 43 → Reactivo / Situacional, riesgo Medio, REQUIERE REFUERZO Y REEVALUACIÓN. Muestra Plan de Acción. No pide checklist (el perfil no requiere reentrenamiento). |
| 5 | QA 05 Reactivo 36 | 36 → Reactivo (borde inferior; 35 ya es Alto Riesgo). |
| 6 | QA 06 Alto Riesgo Pendiente | 35 → Alto Riesgo / Agresivo, NO APROBADO. En /sesion/{id}/perfil aparece el CHECKLIST DE REEVALUACIÓN para completar y la sesión del 15/11 como candidata a vincular. |
| 7 | QA 07 Alto Riesgo Rechazado | 11 (mínimo) → Alto Riesgo. Checklist guardado como RECHAZADO (faltan críticas): el perfil muestra "Último resultado: RECHAZADO" y deja volver a evaluar. |
| 8 | QA 08 Alto Riesgo Aprobado | 20 → Alto Riesgo con reentrenamiento APROBADO: estado "APROBADO - COMPETENCIA DEMOSTRADA CON REENTRENAMIENTO", checklist con ✅/❌ y enlace a la sesión de reentrenamiento (46, Estándar) que a su vez enlaza a la original. |
| 9 | QA 09 Sin Scoring | Sin scoring: lista muestra "Sin perfil". Al abrir Scoring aparece la sugerencia de reacción precargada. Eventos TIMEOUT en amarillo y tracción por evento 2H/4H/4L; embrague por modo. device_session_id=QA0000000009 para probar reenvío (ver qa_ingest.sh). |
| 10 | QA 10 Sin Eventos | Sesión vacía: 0 eventos, sin edad/peso, sin sugerencia de reacción (no hay estímulos). |
| 11 | QA 11 Eventos Borrados | 2 eventos TIMEOUT marcados como borrados: filtro N/Y/ALL en la sesión y en estadísticas; la sugerencia ignora los borrados. |
| 12 | QA 12 Historial | 3 sesiones 28 → 40 → 50: /participantes/{id} muestra la evolución; la lista de participantes toma el último perfil (Estándar). |
| 13 | QA 13 Eliminado | deleted=Y: no aparece en Inicio ni en Ranking. Si el ESP32 vuelve a mandar una sesión con su DNI, se reactiva. |
| 14 | QA 14 Sin Sesiones | Aparece en Participantes con 0 sesiones y sin perfil. |
| 15 | QA 15 Reenvío ESP32 | device_session_id=QA0000000015. Con qa_ingest.sh: reenviar la misma sesión devuelve duplicate=true y no crea otra fila. |

## Casos de ingesta (`qa_ingest.php`)

| # | Caso | Esperado |
|---|---|---|
| 1 | Sesión nueva con `sesion.id` | 201 `created` |
| 2 | Reenvío de la misma sesión | 200 `duplicate: true`, no crea otra fila |
| 3 | Token incorrecto | 401 |
| 4 | Sin header Authorization | 401 |
| 5 | JSON roto | 400 |
| 6 | DNI `(sin DNI)` (relleno de la web del ESP32) | 422 |
| 7 | Estímulo desconocido | 400 |
| 8 | Resultado `TIMEOUT` y tracción por evento | 201 |
| 9 | Fecha 1970 (ESP32 sin NTP) | 201 con `date_adjusted: true` (usa hora del servidor) |
| 10 | Sin `sesion.id` (firmware viejo) | 201 |
| 11 | Sesión sin eventos | 201, `events_count: 0` |
| 12 | Eventos con número repetido | 400 |
| 13 | Conductor eliminado vuelve a enviar | 201 y se reactiva |

## Pruebas manuales sugeridas en el panel

1. **Scoring con sugerencia**: abrir la sesión de *QA 09 Sin Scoring* → Scoring. Aparece la sugerencia de "Tiempo de reacción" precargada. Guardar con todo en 3 (33) → perfil Alto Riesgo.
2. **Checklist**: en `/sesion/{id}/perfil` de *QA 06* intentar aprobar sin las críticas (debe rechazar), después aprobar con todas y vincular la sesión del 15/11.
3. **Rangos**: en Opciones → Perfiles intentar un rango que se superponga (409) o desactivar un perfil (aviso de puntajes sin perfil).
4. **Reglas**: en Opciones → Reglas y umbrales cambiar los cortes de la sugerencia, desactivar una aptitud y ver que el Scoring y el total cambian.
5. **Scoring variable**: en Opciones → Reglas y umbrales → "Aptitudes del Scoring" completar la última fila (ej. "Uso del cinturón de seguridad") y guardar. Esperado: aviso "los puntajes 56–60 no tienen perfil"; el Scoring pide 12 aptitudes y el total es /60; la sesión QA 09 puntuada queda con 12 filas en el informe; las sesiones viejas siguen mostrando /55 y sus 11 aptitudes. Desactivarla: el Scoring vuelve a 11 y /55, la sesión de 12 sigue mostrando sus 12. Ajustar el rango de "Experto" a 56–60 si se deja activa.
6. **Validaciones del ABM**: nombre repetido o vacío y desactivar todas devuelven error y no guardan nada.
5. **Checklist configurable**: en Opciones → Checklist de reevaluación agregar un ítem crítico y verificar que el perfil de *QA 07* lo pide.
