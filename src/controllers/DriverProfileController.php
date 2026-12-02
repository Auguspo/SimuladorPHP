<?php

namespace App\Controllers;

use App\Models\DriverProfileModel;
use App\Models\ScoringModel;
use Throwable;

class DriverProfileController extends ApiController
{
    private DriverProfileModel $profileModel;

    public function __construct()
    {
        $this->profileModel = new DriverProfileModel();
    }

    /**
     * Un perfil activo no puede superponerse con otro activo (si no, el mismo
     * puntaje podría caer en dos perfiles) y debe estar dentro de la escala.
     */
    private function assertRangeAllowed(int $min, int $max, bool $active, int $exceptId): void
    {
        $scale = (new ScoringModel())->getScale();
        if ($min < $scale['total_min'] || $max > $scale['total_max']) {
            $this->jsonResponse(400, ['ok' => false, 'error' => sprintf(
                'El rango debe estar dentro de la escala del Scoring (%d a %d).', $scale['total_min'], $scale['total_max']
            )]);
        }
        if (!$active) {
            return;
        }
        $overlap = $this->profileModel->findOverlapping($min, $max, $exceptId);
        if (!empty($overlap)) {
            $names = array_map(fn($p) => sprintf('%s (%d–%d)', $p['nombre'], $p['rango_min'], $p['rango_max']), $overlap);
            $this->jsonResponse(409, ['ok' => false, 'error' => 'El rango se superpone con: ' . implode(', ', $names)]);
        }
    }

    /** Avisos de puntajes que no caen en ningún perfil activo. */
    private function coverageWarnings(): array
    {
        try {
            $scale = (new ScoringModel())->getScale();
            return array_map(
                fn($g) => $g[0] === $g[1]
                    ? "El puntaje {$g[0]} no tiene perfil asignado"
                    : "Los puntajes {$g[0]}–{$g[1]} no tienen perfil asignado",
                $this->profileModel->findGaps($scale['total_min'], $scale['total_max'])
            );
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getAll(): void
    {
        try {
            $profiles = $this->profileModel->getAll();
            $this->jsonResponse(200, [
                'ok' => true,
                'profiles' => $profiles,
                'criteria' => $this->profileModel->getCriteria(),
                'calificaciones' => $this->profileModel->getCalificaciones(),
                'warnings' => $this->coverageWarnings(),
            ]);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al obtener perfiles']);
        }
    }

    /**
     * Acepta JSON o formulario urlencoded (el frontend usa urlencoded).
     */
    private function readInput(): array
    {
        $raw = file_get_contents('php://input');
        $json = json_decode($raw, true);
        if (is_array($json)) {
            return $json;
        }
        return $_POST ?: [];
    }

    public function create(): void
    {
        $this->requireMethod('POST');
        $this->requireRole(['master', 'instructor', 'admin']);
        try {
            $data = $this->readInput();
            if (!$data) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'Datos inválidos']);
            }

            $errors = [];
            if (empty(trim($data['nombre'] ?? ''))) {
                $errors[] = 'El nombre es obligatorio';
            }
            if (!isset($data['rango_min']) || !ctype_digit((string) $data['rango_min'])) {
                $errors[] = 'Rango mínimo inválido';
            }
            if (!isset($data['rango_max']) || !ctype_digit((string) $data['rango_max'])) {
                $errors[] = 'Rango máximo inválido';
            }
            if (empty($errors) && (int)$data['rango_min'] > (int)$data['rango_max']) {
                $errors[] = 'El rango mínimo no puede ser mayor al máximo';
            }
            $validNiveles = ['muy_bajo', 'bajo', 'medio', 'alto'];
            if (!empty($data['nivel_riesgo'] ?? '') && !in_array($data['nivel_riesgo'], $validNiveles, true)) {
                $errors[] = 'Nivel de riesgo inválido (muy_bajo, bajo, medio, alto)';
            }
            if (!empty($errors)) {
                $this->jsonResponse(400, ['ok' => false, 'error' => implode('. ', $errors)]);
            }
            $this->assertRangeAllowed((int) $data['rango_min'], (int) $data['rango_max'], !empty($data['activo']), 0);

            $this->profileModel->beginTransaction();
            try {
                $id = $this->profileModel->create([
                    'nombre' => trim($data['nombre']),
                    'descripcion' => $data['descripcion'] ?? '',
                    'informe_intro' => $data['informe_intro'] ?? '',
                    'informe_cierre' => $data['informe_cierre'] ?? '',
                    'plan_accion' => $data['plan_accion'] ?? '',
                    'rango_min' => (int) $data['rango_min'],
                    'rango_max' => (int) $data['rango_max'],
                    'nivel_riesgo' => $data['nivel_riesgo'] ?? '',
                    'estado_certificacion' => $data['estado_certificacion'] ?? '',
                    'requiere_reentrenamiento' => !empty($data['requiere_reentrenamiento']),
                    'orden' => $data['orden'] ?? 0,
                    'activo' => !empty($data['activo']),
                ]);
                $this->profileModel->saveItems($id, is_array($data['items'] ?? null) ? $data['items'] : []);
                $this->profileModel->commit();
            } catch (Throwable $e) {
                $this->profileModel->rollBack();
                throw $e;
            }

            $this->jsonResponse(201, ['ok' => true, 'id' => $id, 'message' => 'Perfil creado', 'warnings' => $this->coverageWarnings()]);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al crear perfil']);
        }
    }

    public function update(int $id): void
    {
        $this->requireMethod('POST');
        $this->requireRole(['master', 'instructor', 'admin']);
        try {
            $data = $this->readInput();
            if (!$data) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'Datos inválidos']);
            }

            $existing = $this->profileModel->getById($id);
            if (!$existing) {
                $this->jsonResponse(404, ['ok' => false, 'error' => 'Perfil no encontrado']);
            }

            $errors = [];
            if (empty(trim($data['nombre'] ?? ''))) {
                $errors[] = 'El nombre es obligatorio';
            }
            if (!isset($data['rango_min']) || !ctype_digit((string) $data['rango_min'])) {
                $errors[] = 'Rango mínimo inválido';
            }
            if (!isset($data['rango_max']) || !ctype_digit((string) $data['rango_max'])) {
                $errors[] = 'Rango máximo inválido';
            }
            if (empty($errors) && (int)$data['rango_min'] > (int)$data['rango_max']) {
                $errors[] = 'El rango mínimo no puede ser mayor al máximo';
            }
            $validNiveles = ['muy_bajo', 'bajo', 'medio', 'alto'];
            if (!empty($data['nivel_riesgo'] ?? '') && !in_array($data['nivel_riesgo'], $validNiveles, true)) {
                $errors[] = 'Nivel de riesgo inválido (muy_bajo, bajo, medio, alto)';
            }
            if (!empty($errors)) {
                $this->jsonResponse(400, ['ok' => false, 'error' => implode('. ', $errors)]);
            }
            $this->assertRangeAllowed((int) $data['rango_min'], (int) $data['rango_max'], !empty($data['activo']), $id);

            $this->profileModel->beginTransaction();
            try {
                $ok = $this->profileModel->update($id, [
                    'nombre' => trim($data['nombre']),
                    'descripcion' => $data['descripcion'] ?? '',
                    'informe_intro' => $data['informe_intro'] ?? '',
                    'informe_cierre' => $data['informe_cierre'] ?? '',
                    'plan_accion' => $data['plan_accion'] ?? '',
                    'rango_min' => (int) $data['rango_min'],
                    'rango_max' => (int) $data['rango_max'],
                    'nivel_riesgo' => $data['nivel_riesgo'] ?? '',
                    'estado_certificacion' => $data['estado_certificacion'] ?? '',
                    'requiere_reentrenamiento' => !empty($data['requiere_reentrenamiento']),
                    'orden' => $data['orden'] ?? 0,
                    'activo' => !empty($data['activo']),
                ]);
                if (!$ok) {
                    throw new \RuntimeException('No se pudo actualizar el perfil');
                }
                $this->profileModel->saveItems($id, is_array($data['items'] ?? null) ? $data['items'] : []);
                $this->profileModel->commit();
            } catch (Throwable $e) {
                $this->profileModel->rollBack();
                throw $e;
            }

            $this->jsonResponse(200, ['ok' => true, 'message' => 'Perfil actualizado', 'warnings' => $this->coverageWarnings()]);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al actualizar perfil']);
        }
    }

    public function delete(int $id): void
    {
        // Acepta POST con _method=DELETE o DELETE real (lo resuelve api/driver_profiles.php).
        $this->requireRole(['master', 'instructor', 'admin']);
        try {
            $existing = $this->profileModel->getById($id);
            if (!$existing) {
                $this->jsonResponse(404, ['ok' => false, 'error' => 'Perfil no encontrado']);
            }

            $ok = $this->profileModel->delete($id);
            if (!$ok) {
                $this->jsonResponse(500, ['ok' => false, 'error' => 'No se pudo eliminar el perfil']);
            }

            $this->jsonResponse(200, ['ok' => true, 'message' => 'Perfil eliminado', 'warnings' => $this->coverageWarnings()]);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al eliminar perfil']);
        }
    }
}
