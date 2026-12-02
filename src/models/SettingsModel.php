<?php

namespace App\Models;

use PDO;
use Throwable;

/**
 * Configuración del sistema guardada en la tabla system_settings.
 *
 * Cada clave tiene una definición (tipo, rango, valor por defecto, etiqueta y
 * grupo). La pestaña "Reglas y umbrales" de /opciones se arma a partir de
 * estas definiciones, por lo que agregar una regla nueva es:
 *   1) sumarla a DEFINITIONS,
 *   2) (opcional) insertarla en una migración SQL con su valor inicial,
 *   3) leerla donde se use con SettingsModel::get().
 * Si la clave no está en la base, se usa el valor por defecto.
 */
class SettingsModel extends BaseModel
{
    public const DEFINITIONS = [
        // ---- Estadísticas de reacción (gráfico de rangos en /estadisticas) ----
        'fast_threshold_ms' => [
            'group' => 'Rangos de reacción (estadísticas)', 'type' => 'int', 'default' => 300, 'min' => 0, 'max' => 8000,
            'label' => 'Reacción rápida: menor a (ms)',
        ],
        'slow_threshold_ms' => [
            'group' => 'Rangos de reacción (estadísticas)', 'type' => 'int', 'default' => 450, 'min' => 0, 'max' => 8000,
            'label' => 'Reacción lenta: mayor a (ms)',
        ],
        'max_timeout_ms' => [
            'group' => 'Rangos de reacción (estadísticas)', 'type' => 'int', 'default' => 8000, 'min' => 1000, 'max' => 600000,
            'label' => 'Timeout del simulador (ms). Debe coincidir con TIMEOUT_RESPUESTA_MS del ESP32',
        ],

        // ---- Escala del Scoring ----
        'scoring_valor_min' => [
            'group' => 'Escala del Scoring', 'type' => 'int', 'default' => 1, 'min' => 0, 'max' => 10,
            'label' => 'Puntaje mínimo por aptitud',
        ],
        'scoring_valor_max' => [
            'group' => 'Escala del Scoring', 'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 10,
            'label' => 'Puntaje máximo por aptitud',
        ],

        // ---- Sugerencia automática desde la telemetría del ESP32 ----
        'sugerencia_reaccion_activa' => [
            'group' => 'Sugerencia desde telemetría', 'type' => 'bool', 'default' => 1,
            'label' => 'Sugerir el puntaje de "Tiempo de reacción ante frenadas" con los datos del simulador',
        ],
        'sugerencia_reaccion_criterio' => [
            'group' => 'Sugerencia desde telemetría', 'type' => 'criterio', 'default' => 'tiempo_reaccion',
            'label' => 'Aptitud del Scoring que recibe la sugerencia',
        ],
        'sugerencia_reaccion_estimulos' => [
            'group' => 'Sugerencia desde telemetría', 'type' => 'list', 'default' => 'Freno (LED),Freno (Bocina)',
            'label' => 'Estímulos que cuentan para la sugerencia (separados por coma)',
            'options' => ['Freno (LED)', 'Acelerador (LED)', 'Freno (Bocina)', 'Acelerador (Bocina)', 'Boton 1', 'Boton 2', 'Boton 3', 'Boton 4'],
        ],
        'sugerencia_reaccion_5_ms' => [
            'group' => 'Sugerencia desde telemetría', 'type' => 'int', 'default' => 500, 'min' => 0, 'max' => 8000,
            'label' => 'Promedio hasta (ms) para sugerir 5 — Excelente (< 0,5 s según el informe)',
        ],
        'sugerencia_reaccion_4_ms' => [
            'group' => 'Sugerencia desde telemetría', 'type' => 'int', 'default' => 750, 'min' => 0, 'max' => 8000,
            'label' => 'Promedio hasta (ms) para sugerir 4 — Competencia demostrada (< 0,75 s del checklist)',
        ],
        'sugerencia_reaccion_3_ms' => [
            'group' => 'Sugerencia desde telemetría', 'type' => 'int', 'default' => 1000, 'min' => 0, 'max' => 8000,
            'label' => 'Promedio hasta (ms) para sugerir 3 — Requiere refuerzo',
        ],
        'sugerencia_reaccion_2_ms' => [
            'group' => 'Sugerencia desde telemetría', 'type' => 'int', 'default' => 1500, 'min' => 0, 'max' => 8000,
            'label' => 'Promedio hasta (ms) para sugerir 2 — Deficiente (más lento sugiere 1)',
        ],
        'sugerencia_reaccion_max_error_pct' => [
            'group' => 'Sugerencia desde telemetría', 'type' => 'int', 'default' => 30, 'min' => 0, 'max' => 100,
            'label' => '% de ERROR/TIMEOUT a partir del cual se resta 1 punto a la sugerencia',
        ],

        // ---- Reentrenamiento ----
        'certificacion_reentrenamiento_aprobado' => [
            'group' => 'Reentrenamiento', 'type' => 'string', 'default' => 'APROBADO - COMPETENCIA DEMOSTRADA CON REENTRENAMIENTO',
            'label' => 'Estado de certificación cuando el checklist se aprueba',
        ],
        'certificacion_reentrenamiento_rechazado' => [
            'group' => 'Reentrenamiento', 'type' => 'string', 'default' => 'NO APROBADO - REENTRENAMIENTO OBLIGATORIO',
            'label' => 'Estado de certificación cuando el checklist se rechaza',
        ],

        // ---- Ingesta desde el ESP32 ----
        'ingest_politica_duplicados' => [
            'group' => 'Ingesta desde el ESP32', 'type' => 'enum', 'default' => 'ignorar',
            'options' => ['ignorar', 'reemplazar'],
            'label' => 'Si llega otra vez la misma sesión del ESP32: ignorar (no duplica) o reemplazar eventos y embrague',
        ],
        'ingest_anio_minimo' => [
            'group' => 'Ingesta desde el ESP32', 'type' => 'int', 'default' => 2024, 'min' => 1970, 'max' => 2100,
            'label' => 'Si la fecha de la sesión es anterior a este año (ESP32 sin hora NTP), se usa la hora del servidor',
        ],
    ];

    private static ?array $cache = null;

    /** Todas las claves con su valor efectivo (base de datos o defecto). */
    public function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $stored = [];
        try {
            $stmt = $this->pdo->query('SELECT setting_key, setting_value FROM system_settings');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $stored[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            error_log('SettingsModel: ' . $e->getMessage());
        }

        $values = [];
        foreach (self::DEFINITIONS as $key => $def) {
            $values[$key] = $this->cast($def, $stored[$key] ?? $def['default']);
        }
        return self::$cache = $values;
    }

    public function get(string $key)
    {
        $all = $this->all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }
        return null;
    }

    /** Lista de valores para claves de tipo 'list'. */
    public function getList(string $key): array
    {
        $raw = (string) ($this->get($key) ?? '');
        return array_values(array_filter(array_map('trim', explode(',', $raw)), fn($v) => $v !== ''));
    }

    /**
     * Valida y guarda un conjunto de valores. Devuelve la lista de errores
     * (vacía si se guardó todo).
     */
    public function saveMany(array $input): array
    {
        $errors = [];
        $clean = [];

        foreach (self::DEFINITIONS as $key => $def) {
            // Solo se actualizan las claves enviadas (los checkbox del formulario
            // van precedidos de un hidden con valor 0).
            if (!array_key_exists($key, $input)) {
                continue;
            }
            if ($def['type'] === 'bool') {
                $clean[$key] = !empty($input[$key]) ? '1' : '0';
                continue;
            }
            $raw = is_array($input[$key])
                ? implode(',', array_filter(array_map('trim', $input[$key]), fn($v) => $v !== ''))
                : trim((string) $input[$key]);
            $error = $this->validate($def, $raw);
            if ($error !== null) {
                $errors[] = $def['label'] . ': ' . $error;
                continue;
            }
            $clean[$key] = $raw;
        }

        // Reglas cruzadas
        $merged = array_merge($this->all(), array_map(fn($v) => $v, $clean));
        if ((int) $merged['fast_threshold_ms'] >= (int) $merged['slow_threshold_ms']) {
            $errors[] = 'La reacción rápida debe ser menor que la reacción lenta.';
        }
        if ((int) $merged['scoring_valor_min'] >= (int) $merged['scoring_valor_max']) {
            $errors[] = 'El puntaje mínimo por aptitud debe ser menor que el máximo.';
        }
        $b5 = (int) $merged['sugerencia_reaccion_5_ms'];
        $b4 = (int) $merged['sugerencia_reaccion_4_ms'];
        $b3 = (int) $merged['sugerencia_reaccion_3_ms'];
        $b2 = (int) $merged['sugerencia_reaccion_2_ms'];
        if (!($b5 < $b4 && $b4 < $b3 && $b3 < $b2)) {
            $errors[] = 'Los cortes de la sugerencia de reacción deben ser crecientes (5 < 4 < 3 < 2).';
        }

        if (!empty($errors)) {
            return $errors;
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO system_settings (setting_key, setting_value) VALUES (:key, :val)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        foreach ($clean as $key => $value) {
            $stmt->execute([':key' => $key, ':val' => $value]);
        }
        self::$cache = null;
        return [];
    }

    /** Definiciones agrupadas con su valor actual, para armar el formulario. */
    public function grouped(): array
    {
        $values = $this->all();
        $groups = [];
        foreach (self::DEFINITIONS as $key => $def) {
            $def['key'] = $key;
            $def['value'] = $values[$key];
            if ($def['type'] === 'criterio') {
                $def['options'] = $this->criteriaOptions();
            }
            $groups[$def['group']][] = $def;
        }
        return $groups;
    }

    /** @return array<string,string> clave => nombre de las aptitudes activas */
    private function criteriaOptions(): array
    {
        try {
            $rows = $this->pdo->query('SELECT clave, nombre FROM driver_criteria WHERE activo = 1 ORDER BY orden, id')->fetchAll(PDO::FETCH_ASSOC);
            return array_column($rows, 'nombre', 'clave');
        } catch (Throwable $e) {
            return [];
        }
    }

    private function cast(array $def, $value)
    {
        switch ($def['type']) {
            case 'int':
                return (int) $value;
            case 'bool':
                return (bool) (int) $value;
            default:
                return (string) $value;
        }
    }

    private function validate(array $def, string $raw): ?string
    {
        switch ($def['type']) {
            case 'int':
                if (filter_var($raw, FILTER_VALIDATE_INT) === false) {
                    return 'debe ser un número entero';
                }
                $v = (int) $raw;
                if ((isset($def['min']) && $v < $def['min']) || (isset($def['max']) && $v > $def['max'])) {
                    return "debe estar entre {$def['min']} y {$def['max']}";
                }
                return null;
            case 'criterio':
                return array_key_exists($raw, $this->criteriaOptions()) ? null : 'aptitud inexistente o inactiva';
            case 'enum':
                return in_array($raw, $def['options'], true) ? null : 'valor no permitido';
            case 'list':
                foreach (array_filter(array_map('trim', explode(',', $raw))) as $item) {
                    if (!in_array($item, $def['options'], true)) {
                        return "\"$item\" no es un valor válido";
                    }
                }
                return null;
            default:
                if ($raw === '' || mb_strlen($raw) > 255) {
                    return 'no puede estar vacío ni superar 255 caracteres';
                }
                return null;
        }
    }
}
