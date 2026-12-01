<?php

namespace App\Controllers;

use App\Models\DriverProfileModel;
use Throwable;

class DriverProfileController extends ApiController
{
    private DriverProfileModel $profileModel;

    public function __construct()
    {
        $this->profileModel = new DriverProfileModel();
    }

    public function getAll(): void
    {
        try {
            $profiles = $this->profileModel->getAll();
            $this->jsonResponse(200, ['ok' => true, 'profiles' => $profiles]);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al obtener perfiles']);
        }
    }

    public function create(): void
    {
        $this->requireMethod('POST');
        $this->requireRole(['master', 'instructor', 'admin']);
        try {
            $data = json_decode(file_get_contents('php://input'), true);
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

            $id = $this->profileModel->create([
                'nombre' => trim($data['nombre']),
                'descripcion' => $data['descripcion'] ?? '',
                'rango_min' => (int) $data['rango_min'],
                'rango_max' => (int) $data['rango_max'],
                'nivel_riesgo' => $data['nivel_riesgo'] ?? '',
                'estado_certificacion' => $data['estado_certificacion'] ?? '',
                'requiere_reentrenamiento' => !empty($data['requiere_reentrenamiento']),
                'orden' => $data['orden'] ?? 0,
                'activo' => !empty($data['activo']),
            ]);

            $this->jsonResponse(201, ['ok' => true, 'id' => $id, 'message' => 'Perfil creado']);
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
            $data = json_decode(file_get_contents('php://input'), true);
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

            $ok = $this->profileModel->update($id, [
                'nombre' => trim($data['nombre']),
                'descripcion' => $data['descripcion'] ?? '',
                'rango_min' => (int) $data['rango_min'],
                'rango_max' => (int) $data['rango_max'],
                'nivel_riesgo' => $data['nivel_riesgo'] ?? '',
                'estado_certificacion' => $data['estado_certificacion'] ?? '',
                'requiere_reentrenamiento' => !empty($data['requiere_reentrenamiento']),
                'orden' => $data['orden'] ?? 0,
                'activo' => !empty($data['activo']),
            ]);

            if (!$ok) {
                $this->jsonResponse(500, ['ok' => false, 'error' => 'No se pudo actualizar el perfil']);
            }

            $this->jsonResponse(200, ['ok' => true, 'message' => 'Perfil actualizado']);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al actualizar perfil']);
        }
    }

    public function delete(int $id): void
    {
        $this->requireMethod('POST');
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

            $this->jsonResponse(200, ['ok' => true, 'message' => 'Perfil eliminado']);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al eliminar perfil']);
        }
    }
}
