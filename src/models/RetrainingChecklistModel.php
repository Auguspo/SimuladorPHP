<?php

namespace App\Models;

use PDO;
use Throwable;

/**
 * Ítems del "Checklist de reevaluación de manejo defensivo" (pestaña del
 * perfil de alto riesgo). Se configuran en /opciones → Checklist de reevaluación.
 *
 * Los ítems no se borran: se desactivan, para que los checklists ya guardados
 * (JSON en session_retraining_results) sigan mostrando su etiqueta.
 */
class RetrainingChecklistModel extends BaseModel
{
    /** Valores de respaldo si la migración todavía no corrió. */
    private const FALLBACK = [
        ['clave' => 'crit_seguridad_pasiva', 'grupo' => '1. Planificación, Entorno y Seguridad Pasiva', 'nombre' => 'Ajuste ergonómico inicial', 'critico' => 0],
        ['clave' => 'crit_cinturon', 'grupo' => '1. Planificación, Entorno y Seguridad Pasiva', 'nombre' => 'Cinturón de seguridad', 'critico' => 1],
        ['clave' => 'crit_entorno', 'grupo' => '1. Planificación, Entorno y Seguridad Pasiva', 'nombre' => 'Monitoreo predictivo del entorno', 'critico' => 0],
        ['clave' => 'crit_tiempo_reaccion', 'grupo' => '2. Tiempos de Reacción y Gestión del Espacio', 'nombre' => 'Tiempo de reacción ante frenadas', 'critico' => 1],
        ['clave' => 'crit_distancia_seguimiento', 'grupo' => '2. Tiempos de Reacción y Gestión del Espacio', 'nombre' => 'Distancia de seguimiento segura', 'critico' => 1],
        ['clave' => 'crit_conduccion_predecible', 'grupo' => '2. Tiempos de Reacción y Gestión del Espacio', 'nombre' => 'Conducción predecible', 'critico' => 0],
        ['clave' => 'crit_pedales_progresivo', 'grupo' => '3. Control Técnico del Vehículo y Fluidos', 'nombre' => 'Control de pedales progresivo', 'critico' => 0],
        ['clave' => 'crit_abs', 'grupo' => '3. Control Técnico del Vehículo y Fluidos', 'nombre' => 'Uso correcto de asistencia activa (ABS)', 'critico' => 0],
        ['clave' => 'crit_estabilidad', 'grupo' => '3. Control Técnico del Vehículo y Fluidos', 'nombre' => 'Estabilidad de trayectoria', 'critico' => 0],
        ['clave' => 'crit_senales_prioridad', 'grupo' => '4. Cumplimiento Normativo y Conducta Vial', 'nombre' => 'Respeto de señales de prioridad', 'critico' => 1],
        ['clave' => 'crit_velocidad_contextual', 'grupo' => '4. Cumplimiento Normativo y Conducta Vial', 'nombre' => 'Gestión de velocidad contextual', 'critico' => 0],
        ['clave' => 'crit_conductas_temerarias', 'grupo' => '4. Cumplimiento Normativo y Conducta Vial', 'nombre' => 'Erradicación de conductas temerarias', 'critico' => 1],
        ['clave' => 'crit_senalizacion_luminaria', 'grupo' => '4. Cumplimiento Normativo y Conducta Vial', 'nombre' => 'Uso anticipado de señalización luminaria', 'critico' => 0],
        ['clave' => 'crit_control_imprevistos', 'grupo' => '5. Maniobras Evasivas y Rutas de Escape', 'nombre' => 'Control de imprevistos', 'critico' => 0],
        ['clave' => 'crit_salidas_riesgo', 'grupo' => '5. Maniobras Evasivas y Rutas de Escape', 'nombre' => 'Identificación de salidas de riesgo', 'critico' => 0],
    ];

    public function getAll(bool $onlyActive = true): array
    {
        try {
            $sql = 'SELECT id, clave, grupo, nombre, descripcion, critico, orden, activo
                    FROM retraining_checklist_items';
            if ($onlyActive) {
                $sql .= ' WHERE activo = 1';
            }
            $sql .= ' ORDER BY orden ASC, id ASC';
            $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
            return array_map(fn($r) => [
                'id' => (int) $r['id'],
                'clave' => $r['clave'],
                'grupo' => $r['grupo'],
                'nombre' => $r['nombre'],
                'descripcion' => $r['descripcion'],
                'critico' => (bool) $r['critico'],
                'orden' => (int) $r['orden'],
                'activo' => (bool) $r['activo'],
            ], $rows);
        } catch (Throwable $e) {
            $i = 0;
            return array_map(function ($r) use (&$i) {
                $i++;
                return $r + ['id' => 0, 'descripcion' => '', 'orden' => $i, 'activo' => true, 'critico' => (bool) $r['critico']];
            }, self::FALLBACK);
        }
    }

    /** @return array<string, array> grupo => ítems */
    public function getGrouped(): array
    {
        $groups = [];
        foreach ($this->getAll(true) as $item) {
            $groups[$item['grupo']][] = $item;
        }
        return $groups;
    }

    /** @return array<string, string> clave => nombre (incluye inactivos, para historial). */
    public function getLabels(): array
    {
        $labels = [];
        foreach ($this->getAll(false) as $item) {
            $labels[$item['clave']] = $item['nombre'];
        }
        return $labels;
    }

    /** @return array<string, string> clave => nombre de los ítems críticos activos. */
    public function getCritical(): array
    {
        $critical = [];
        foreach ($this->getAll(true) as $item) {
            if ($item['critico']) {
                $critical[$item['clave']] = $item['nombre'];
            }
        }
        return $critical;
    }

    /**
     * Guarda la lista completa enviada desde /opciones.
     * $rows: [ ['id' => 0|int, 'clave' => ..., 'grupo' => ..., 'nombre' => ..., 'descripcion' => ..., 'critico' => bool, 'orden' => int, 'activo' => bool], ... ]
     * Devuelve errores (vacío si todo OK).
     */
    public function saveAll(array $rows): array
    {
        $errors = [];
        $clean = [];
        $claves = [];

        // Grupos elegidos del selector: un grupo nuevo escrito con otra variante
        // (mayúsculas, tildes, espacios) se unifica con el que ya existe.
        $groupMap = [];
        foreach ($rows as $row) {
            $g = (string) ($row['grupo'] ?? '');
            if ($g === '' || $g === '__nuevo__') {
                continue;
            }
            $g = preg_replace('/\s+/u', ' ', trim($g)) ?? $g;
            $key = $this->groupKey($g);
            if (!isset($groupMap[$key])) {
                $groupMap[$key] = mb_substr($g, 0, 120);
            }
        }

        foreach ($rows as $i => $row) {
            $nombre = trim((string) ($row['nombre'] ?? ''));
            $id = (int) ($row['id'] ?? 0);
            if ($id === 0 && $nombre === '') {
                continue; // fila vacía para "agregar"
            }
            $clave = trim((string) ($row['clave'] ?? ''));
            if ($clave === '') {
                $clave = 'crit_' . trim(substr(preg_replace('/[^a-z0-9]+/', '_', strtolower($this->ascii($nombre))), 0, 50), '_');
            }
            if (!preg_match('/^[a-z0-9_]{3,60}$/', $clave)) {
                $errors[] = "Fila " . ($i + 1) . ": la clave solo admite minúsculas, números y _";
                continue;
            }
            if ($nombre === '') {
                $errors[] = "Fila " . ($i + 1) . ": el nombre es obligatorio";
                continue;
            }
            if (isset($claves[$clave])) {
                $errors[] = "La clave \"$clave\" está repetida";
                continue;
            }
            $claves[$clave] = true;
            $grupo = (string) ($row['grupo'] ?? '');
            if ($grupo === '__nuevo__') {
                $grupo = (string) ($row['grupo_nuevo'] ?? '');
            }
            $grupo = mb_substr(preg_replace('/\s+/u', ' ', trim($grupo)) ?: 'General', 0, 120);
            $groupKey = $this->groupKey($grupo);
            if (isset($groupMap[$groupKey])) {
                $grupo = $groupMap[$groupKey];
            } else {
                $groupMap[$groupKey] = $grupo;
            }
            $clean[] = [
                'id' => $id,
                'clave' => $clave,
                'grupo' => $grupo,
                'nombre' => mb_substr($nombre, 0, 160),
                'descripcion' => trim((string) ($row['descripcion'] ?? '')),
                'critico' => !empty($row['critico']) ? 1 : 0,
                'orden' => (int) ($row['orden'] ?? 0),
                'activo' => !empty($row['activo']) ? 1 : 0,
            ];
        }

        if (!empty($errors)) {
            return $errors;
        }

        $update = $this->pdo->prepare('UPDATE retraining_checklist_items
            SET clave = :clave, grupo = :grupo, nombre = :nombre, descripcion = :descripcion,
                critico = :critico, orden = :orden, activo = :activo
            WHERE id = :id');
        $insert = $this->pdo->prepare('INSERT INTO retraining_checklist_items
            (clave, grupo, nombre, descripcion, critico, orden, activo)
            VALUES (:clave, :grupo, :nombre, :descripcion, :critico, :orden, :activo)
            ON DUPLICATE KEY UPDATE grupo = VALUES(grupo), nombre = VALUES(nombre),
                descripcion = VALUES(descripcion), critico = VALUES(critico),
                orden = VALUES(orden), activo = VALUES(activo)');

        $this->pdo->beginTransaction();
        try {
            foreach ($clean as $row) {
                $params = [
                    ':clave' => $row['clave'], ':grupo' => $row['grupo'], ':nombre' => $row['nombre'],
                    ':descripcion' => $row['descripcion'] !== '' ? $row['descripcion'] : null,
                    ':critico' => $row['critico'], ':orden' => $row['orden'], ':activo' => $row['activo'],
                ];
                if ($row['id'] > 0) {
                    $update->execute($params + [':id' => $row['id']]);
                } else {
                    $insert->execute($params);
                }
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            error_log($e->getMessage());
            return ['No se pudo guardar el checklist (¿clave duplicada?).'];
        }
        return [];
    }

    /** Clave de comparación de grupos: sin tildes, minúsculas y espacios colapsados. */
    private function groupKey(string $grupo): string
    {
        $s = preg_replace('/\s+/u', ' ', trim($grupo)) ?? '';
        if (class_exists('Normalizer')) {
            $n = \Normalizer::normalize($s, \Normalizer::FORM_D);
            if ($n !== false) {
                $s = preg_replace('/\p{Mn}+/u', '', $n) ?? $s;
            }
        } else {
            $s = $this->ascii($s);
        }
        return mb_strtolower($s);
    }

    private function ascii(string $s): string
    {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $s);
        return $t !== false ? $t : $s;
    }
}
