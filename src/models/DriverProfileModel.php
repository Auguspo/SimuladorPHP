<?php

namespace App\Models;

use PDO;
use Throwable;

class DriverProfileModel extends BaseModel
{
    public function getAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT * FROM driver_profiles
             ORDER BY orden ASC, rango_min ASC'
        );
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $items = $this->getAllItemsGrouped();
        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'nombre' => $r['nombre'],
            'descripcion' => $r['descripcion'],
            'informe_intro' => $r['informe_intro'] ?? null,
            'informe_cierre' => $r['informe_cierre'] ?? null,
            'plan_accion' => $r['plan_accion'] ?? null,
            'rango_min' => (int) $r['rango_min'],
            'rango_max' => (int) $r['rango_max'],
            'nivel_riesgo' => $r['nivel_riesgo'],
            'estado_certificacion' => $r['estado_certificacion'],
            'requiere_reentrenamiento' => (bool) $r['requiere_reentrenamiento'],
            'orden' => (int) $r['orden'],
            'activo' => (bool) $r['activo'],
            'items' => $items[(int) $r['id']] ?? [],
        ], $rows);
    }

    /**
     * Criterios evaluados (los 11 del informe). Si la migración no corrió, devuelve [].
     */
    public function getCriteria(bool $onlyActive = true): array
    {
        try {
            $stmt = $this->pdo->query(
                'SELECT id, clave, nombre, descripcion, columna_scoring, orden, activo
                 FROM driver_criteria'
                . ($onlyActive ? ' WHERE activo = 1' : '') .
                ' ORDER BY orden ASC, id ASC'
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            // Base sin la columna "activo" (migración update_configurable_rules.sql pendiente)
            try {
                $stmt = $this->pdo->query('SELECT id, clave, nombre, columna_scoring, orden FROM driver_criteria ORDER BY orden ASC, id ASC');
                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e2) {
                return [];
            }
        }
    }

    /**
     * Guarda el ABM de aptitudes del Scoring (Opciones → Reglas y umbrales).
     * Las aptitudes no se borran: se desactivan, para no romper scorings viejos.
     * $rows: [['id' => 0|int, 'nombre' => ..., 'descripcion' => ..., 'orden' => int, 'activo' => bool], ...]
     * Devuelve errores (vacío si OK).
     */
    public function saveCriteria(array $rows): array
    {
        $clean = [];
        $errors = [];
        foreach ($rows as $i => $row) {
            $id = (int) ($row['id'] ?? 0);
            $nombre = trim((string) ($row['nombre'] ?? ''));
            if ($id === 0 && $nombre === '') {
                continue; // fila vacía para agregar
            }
            if ($nombre === '' || mb_strlen($nombre) > 160) {
                $errors[] = 'Aptitud ' . ($i + 1) . ': el nombre es obligatorio (máx. 160 caracteres)';
                continue;
            }
            $clean[] = [
                'id' => $id,
                'nombre' => $nombre,
                'descripcion' => trim((string) ($row['descripcion'] ?? '')),
                'orden' => max(0, (int) ($row['orden'] ?? 0)),
                'activo' => !empty($row['activo']) ? 1 : 0,
            ];
        }
        $seen = [];
        foreach ($clean as $r) {
            $key = mb_strtolower($this->ascii($r['nombre']));
            if (isset($seen[$key])) {
                $errors[] = 'La aptitud "' . $r['nombre'] . '" está repetida.';
            }
            $seen[$key] = true;
        }
        if (empty($errors) && count(array_filter($clean, fn($r) => $r['activo'])) === 0) {
            $errors[] = 'Tiene que quedar al menos una aptitud activa en el Scoring.';
        }
        if (!empty($errors)) {
            return $errors;
        }

        $update = $this->pdo->prepare('UPDATE driver_criteria SET nombre = :nombre, descripcion = :descripcion, orden = :orden, activo = :activo WHERE id = :id');
        $insert = $this->pdo->prepare('INSERT INTO driver_criteria (clave, nombre, descripcion, columna_scoring, orden, activo) VALUES (:clave, :nombre, :descripcion, NULL, :orden, :activo)');
        $exists = $this->pdo->prepare('SELECT COUNT(*) FROM driver_criteria WHERE clave = :clave');

        $this->pdo->beginTransaction();
        try {
            foreach ($clean as $row) {
                $params = [
                    ':nombre' => $row['nombre'],
                    ':descripcion' => $row['descripcion'] !== '' ? $row['descripcion'] : null,
                    ':orden' => $row['orden'],
                    ':activo' => $row['activo'],
                ];
                if ($row['id'] > 0) {
                    $update->execute($params + [':id' => $row['id']]);
                    continue;
                }
                // Clave estable generada a partir del nombre (única)
                $base = trim(substr(preg_replace('/[^a-z0-9]+/', '_', strtolower($this->ascii($row['nombre']))), 0, 50), '_') ?: 'aptitud';
                $clave = $base;
                for ($n = 2; ; $n++) {
                    $exists->execute([':clave' => $clave]);
                    if ((int) $exists->fetchColumn() === 0) {
                        break;
                    }
                    $clave = $base . '_' . $n;
                }
                $insert->execute($params + [':clave' => $clave]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            error_log($e->getMessage());
            return ['No se pudieron guardar las aptitudes.'];
        }
        return [];
    }

    private function ascii(string $s): string
    {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $s);
        return $t !== false ? $t : $s;
    }

    /**
     * Perfiles activos que se superponen con el rango dado (excluyendo $exceptId).
     */
    public function findOverlapping(int $min, int $max, int $exceptId = 0): array
    {
        $stmt = $this->pdo->prepare('SELECT id, nombre, rango_min, rango_max FROM driver_profiles
            WHERE activo = 1 AND id <> :id AND rango_min <= :max AND rango_max >= :min');
        $stmt->execute([':id' => $exceptId, ':min' => $min, ':max' => $max]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Puntajes totales posibles que no quedan cubiertos por ningún perfil activo.
     * Devuelve rangos [[desde, hasta], ...].
     */
    public function findGaps(int $totalMin, int $totalMax): array
    {
        $rows = $this->pdo->query('SELECT rango_min, rango_max FROM driver_profiles WHERE activo = 1')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $gaps = [];
        $start = null;
        for ($score = $totalMin; $score <= $totalMax; $score++) {
            $covered = false;
            foreach ($rows as $r) {
                if ($score >= (int) $r['rango_min'] && $score <= (int) $r['rango_max']) {
                    $covered = true;
                    break;
                }
            }
            if (!$covered && $start === null) {
                $start = $score;
            } elseif ($covered && $start !== null) {
                $gaps[] = [$start, $score - 1];
                $start = null;
            }
        }
        if ($start !== null) {
            $gaps[] = [$start, $totalMax];
        }
        return $gaps;
    }

    /**
     * Cortes de puntaje por criterio -> calificación.
     */
    public function getCalificaciones(): array
    {
        try {
            $stmt = $this->pdo->query(
                'SELECT id, puntaje_min, puntaje_max, nombre, nivel, orden
                 FROM driver_calificaciones
                 ORDER BY orden DESC, puntaje_min DESC'
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @return array<int, array<int, string>> profile_id => [criteria_id => desempeno]
     */
    private function getAllItemsGrouped(): array
    {
        try {
            $stmt = $this->pdo->query('SELECT profile_id, criteria_id, desempeno FROM driver_profile_items');
            $grouped = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $grouped[(int) $row['profile_id']][(int) $row['criteria_id']] = (string) $row['desempeno'];
            }
            return $grouped;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Arma el informe de una sesión: cada criterio con el puntaje real y su calificación.
     */
    public function getReport(int $profileId, array $scoring): array
    {
        $profile = $this->getById($profileId) ?? [];
        $criteria = $this->getCriteria();
        $calificaciones = $this->getCalificaciones();

        $items = [];
        try {
            $stmt = $this->pdo->prepare('SELECT criteria_id, desempeno FROM driver_profile_items WHERE profile_id = :id');
            $stmt->execute([':id' => $profileId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $items[(int) $row['criteria_id']] = (string) $row['desempeno'];
            }
        } catch (Throwable $e) {
            $items = [];
        }

        // Puntajes por aptitud de la sesión (session_scoring_items). Si la sesión
        // tiene ítems guardados se muestran exactamente esas aptitudes (aunque
        // hoy estén desactivadas); si no, las activas con las columnas viejas.
        $sessionItems = is_array($scoring['items'] ?? null) ? $scoring['items'] : [];
        if (!empty($sessionItems)) {
            $criteria = array_values(array_filter(
                $this->getCriteria(false),
                fn($c) => isset($sessionItems[(int) $c['id']])
            ));
        }

        $rows = [];
        foreach ($criteria as $c) {
            $score = !empty($sessionItems)
                ? (int) ($sessionItems[(int) $c['id']] ?? 0)
                : (int) ($scoring[$c['columna_scoring'] ?? ''] ?? 0);
            $calificacion = $this->findCalificacion($score, $calificaciones);
            $rows[] = [
                'criterio' => $c['nombre'],
                'puntaje' => $score,
                'calificacion' => $calificacion['nombre'] ?? null,
                'nivel' => $calificacion['nivel'] ?? 'neutral',
                'desempeno' => $items[(int) $c['id']] ?? '',
            ];
        }

        return [
            'intro' => $profile['informe_intro'] ?? '',
            'cierre' => $profile['informe_cierre'] ?? '',
            'plan' => $profile['plan_accion'] ?? '',
            'rows' => $rows,
        ];
    }

    private function findCalificacion(int $score, array $calificaciones): ?array
    {
        foreach ($calificaciones as $cal) {
            if ($score >= (int) $cal['puntaje_min'] && $score <= (int) $cal['puntaje_max']) {
                return $cal;
            }
        }
        return null;
    }

    /**
     * Guarda el desempeño de cada criterio para un perfil.
     *
     * @param array<int|string, string> $items criteria_id => desempeno
     */
    public function saveItems(int $profileId, array $items): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO driver_profile_items (profile_id, criteria_id, desempeno)
             VALUES (:profile_id, :criteria_id, :desempeno)
             ON DUPLICATE KEY UPDATE desempeno = VALUES(desempeno)'
        );
        foreach ($items as $criteriaId => $desempeno) {
            $criteriaId = (int) $criteriaId;
            if ($criteriaId <= 0) {
                continue;
            }
            $stmt->execute([
                ':profile_id' => $profileId,
                ':criteria_id' => $criteriaId,
                ':desempeno' => (string) $desempeno,
            ]);
        }
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM driver_profiles WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO driver_profiles (nombre, descripcion, informe_intro, informe_cierre, plan_accion, rango_min, rango_max, nivel_riesgo, estado_certificacion, requiere_reentrenamiento, orden, activo)
            VALUES (:nombre, :descripcion, :informe_intro, :informe_cierre, :plan_accion, :rango_min, :rango_max, :nivel_riesgo, :estado_certificacion, :requiere_reentrenamiento, :orden, :activo)
        ');
        $stmt->execute([
            ':nombre' => $data['nombre'],
            ':descripcion' => $data['descripcion'] ?? null,
            ':informe_intro' => $data['informe_intro'] ?? null,
            ':informe_cierre' => $data['informe_cierre'] ?? null,
            ':plan_accion' => $data['plan_accion'] ?? null,
            ':rango_min' => (int) $data['rango_min'],
            ':rango_max' => (int) $data['rango_max'],
            ':nivel_riesgo' => ($data['nivel_riesgo'] ?? '') !== '' ? $data['nivel_riesgo'] : null,
            ':estado_certificacion' => $data['estado_certificacion'] ?? null,
            ':requiere_reentrenamiento' => !empty($data['requiere_reentrenamiento']) ? 1 : 0,
            ':orden' => (int)($data['orden'] ?? 0),
            ':activo' => !empty($data['activo']) ? 1 : 0,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare('
            UPDATE driver_profiles SET
                nombre = :nombre,
                descripcion = :descripcion,
                informe_intro = :informe_intro,
                informe_cierre = :informe_cierre,
                plan_accion = :plan_accion,
                rango_min = :rango_min,
                rango_max = :rango_max,
                nivel_riesgo = :nivel_riesgo,
                estado_certificacion = :estado_certificacion,
                requiere_reentrenamiento = :requiere_reentrenamiento,
                orden = :orden,
                activo = :activo
            WHERE id = :id
        ');
        return (bool) $stmt->execute([
            ':id' => $id,
            ':nombre' => $data['nombre'],
            ':descripcion' => $data['descripcion'] ?? null,
            ':informe_intro' => $data['informe_intro'] ?? null,
            ':informe_cierre' => $data['informe_cierre'] ?? null,
            ':plan_accion' => $data['plan_accion'] ?? null,
            ':rango_min' => (int) $data['rango_min'],
            ':rango_max' => (int) $data['rango_max'],
            ':nivel_riesgo' => ($data['nivel_riesgo'] ?? '') !== '' ? $data['nivel_riesgo'] : null,
            ':estado_certificacion' => $data['estado_certificacion'] ?? null,
            ':requiere_reentrenamiento' => !empty($data['requiere_reentrenamiento']) ? 1 : 0,
            ':orden' => (int)($data['orden'] ?? 0),
            ':activo' => !empty($data['activo']) ? 1 : 0,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM driver_profiles WHERE id = :id');
        return (bool) $stmt->execute([':id' => $id]);
    }

    public function beginTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
        }
    }

    public function commit(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->commit();
        }
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * Devuelve el color asociado al nivel de riesgo para mostrar en cartel.
     */
    public static function riskColor(string $nivel): string
    {
        return match ($nivel) {
            'muy_bajo', 'bajo' => '#34d399',   // verde
            'medio'            => '#facc15',   // amarillo
            'alto'             => '#f87171',   // rojo
            default            => '#94a3b8',   // gris
        };
    }

    /**
     * Devuelve la etiqueta legible del nivel de riesgo.
     */
    public static function riskLabel(string $nivel): string
    {
        return match ($nivel) {
            'muy_bajo' => 'Muy Bajo',
            'bajo'     => 'Bajo',
            'medio'    => 'Medio',
            'alto'     => 'Alto',
            default    => '-',
        };
    }

    /**
     * Obtiene el perfil que corresponde a un puntaje dado, considerando solo perfiles activos.
     * Devuelve null si no hay coincidencia.
     */
    public function getProfileByScore(int $totalScore): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, nombre, descripcion, rango_min, rango_max, nivel_riesgo, estado_certificacion, requiere_reentrenamiento
            FROM driver_profiles
            WHERE activo = 1 AND rango_min <= ? AND rango_max >= ?
            ORDER BY rango_min DESC, orden ASC
            LIMIT 1
        ');
        $stmt->execute([$totalScore, $totalScore]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'perfil_asignado' => $row['nombre'],
            'descripcion' => $row['descripcion'],
            'nivel_riesgo' => $row['nivel_riesgo'],
            'estado_certificacion' => $row['estado_certificacion'],
            'requiere_reentrenamiento' => (bool) $row['requiere_reentrenamiento'],
        ];
    }
}
