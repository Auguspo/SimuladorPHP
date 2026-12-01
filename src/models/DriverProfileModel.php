<?php

namespace App\Models;

use PDO;
use Throwable;

class DriverProfileModel extends BaseModel
{
    public function getAll(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, nombre, descripcion, rango_min, rango_max, nivel_riesgo, estado_certificacion,
                    requiere_reentrenamiento, orden, activo
             FROM driver_profiles
             ORDER BY orden ASC, rango_min ASC'
        );
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'nombre' => $r['nombre'],
            'descripcion' => $r['descripcion'],
            'rango_min' => (int) $r['rango_min'],
            'rango_max' => (int) $r['rango_max'],
            'nivel_riesgo' => $r['nivel_riesgo'],
            'estado_certificacion' => $r['estado_certificacion'],
            'requiere_reentrenamiento' => (bool) $r['requiere_reentrenamiento'],
            'orden' => (int) $r['orden'],
            'activo' => (bool) $r['activo'],
        ], $rows);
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
            INSERT INTO driver_profiles (nombre, descripcion, rango_min, rango_max, nivel_riesgo, estado_certificacion, requiere_reentrenamiento, orden, activo)
            VALUES (:nombre, :descripcion, :rango_min, :rango_max, :nivel_riesgo, :estado_certificacion, :requiere_reentrenamiento, :orden, :activo)
        ');
        $stmt->execute([
            ':nombre' => $data['nombre'],
            ':descripcion' => $data['descripcion'] ?? null,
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
