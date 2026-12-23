<?php

namespace App\Controllers;

use App\Models\DriverProfileModel;
use App\Models\RetrainingChecklistModel;
use App\Models\ScoringModel;
use App\Models\SessionModel;
use Throwable;

class ScoringController extends ApiController
{
    private const EDIT_ROLES = ['instructor', 'master', 'admin'];

    private ScoringModel $scoringModel;
    private SessionModel $sessionModel;

    public function __construct()
    {
        $this->scoringModel = new ScoringModel();
        $this->sessionModel = new SessionModel();
    }

    public function handleRequest(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $this->getScoring();
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->saveScoring();
        } else {
            $this->jsonResponse(405, ['ok' => false, 'error' => 'Method not allowed']);
        }
    }

    private function getScoring(): void
    {
        $sessionId = isset($_GET['session_id']) ? (int)$_GET['session_id'] : 0;
        if ($sessionId <= 0) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'Invalid session ID']);
        }

        try {
            $scoring = $this->scoringModel->getBySessionId($sessionId);
            $profile = $this->scoringModel->getProfileBySessionId($sessionId);
            // Aptitudes activas configuradas; el formulario usa la clave como nombre del campo.
            $criteria = array_map(fn($c) => [
                'id' => $c['clave'],
                'label' => $c['nombre'],
                'descripcion' => $c['descripcion'] ?? null,
                'orden' => (int) $c['orden'],
            ], (new DriverProfileModel())->getCriteria());
            $this->jsonResponse(200, [
                'ok' => true,
                'scoring' => $scoring !== null ? ($scoring['values'] + ['totalScore' => (int) $scoring['totalScore']]) : null,
                'profile' => $profile,
                'criteria' => $criteria,
                'scale' => $this->scoringModel->getScale(),
                'suggestion' => $this->scoringModel->suggestReaction($sessionId),
            ]);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Internal Server Error']);
        }
    }

    private function saveScoring(): void
    {
        $this->requireRole(self::EDIT_ROLES);

        $input = file_get_contents('php://input');
        $data = json_decode($input, true);

        if (!$data || empty($data['session_id'])) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'Datos inválidos']);
        }

        $session = $this->sessionModel->getByIdOrExternal((string) (int) $data['session_id']);
        if (!$session) {
            $this->jsonResponse(404, ['ok' => false, 'error' => 'Sesión no encontrada']);
        }

        $sessionId = (int) $session['id'];

        $totalScore = $this->scoringModel->computeTotalFromData($data);
        if ($totalScore === null) {
            $scale = $this->scoringModel->getScale();
            $this->jsonResponse(422, [
                'ok' => false,
                'error' => sprintf(
                    'Cada una de las %d aptitudes debe puntuarse entre %d y %d (total %d a %d).',
                    $scale['criterios'], $scale['valor_min'], $scale['valor_max'], $scale['total_min'], $scale['total_max']
                ),
            ]);
        }
        $data['totalScore'] = $totalScore;

        try {
            // El vínculo con una sesión original se gestiona solo en saveRetraining
            // (con validación de participante y fecha).
            $this->scoringModel->saveScoring($sessionId, $data);
            $profile = $this->scoringModel->computeProfile($totalScore);
            $this->jsonResponse(200, ['ok' => true, 'message' => 'Scoring saved successfully', 'profile' => $profile]);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Internal Server Error']);
        }
    }

    public function saveRetraining(): void
    {
        $this->requireRole(self::EDIT_ROLES);

        $input = file_get_contents('php://input');
        $data = json_decode($input, true);

        if (!$data || empty($data['session_id'])) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'Datos inválidos']);
        }

        $session = $this->sessionModel->getByIdOrExternal((string) (int) $data['session_id']);
        if (!$session) {
            $this->jsonResponse(404, ['ok' => false, 'error' => 'Sesión no encontrada']);
        }

        $sessionId = (int) $session['id'];
        $completed = !empty($data['completed']);
        $retrainingSessionId = !empty($data['retraining_session_id']) ? (int) $data['retraining_session_id'] : null;

        // Solo cambiar la sesión vinculada, sin tocar el dictamen ni el checklist.
        if (!empty($data['link_only'])) {
            $this->saveRetrainingLink($session, $retrainingSessionId);
        }

        $instructorName = trim((string) ($data['instructor_name'] ?? ''));
        $evaluatedAt = trim((string) ($data['evaluated_at'] ?? ''));
        $checklist = is_array($data['checklist'] ?? null) ? $data['checklist'] : [];

        if ($instructorName === '') {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'El instructor evaluador es obligatorio']);
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $evaluatedAt);
        if (!$date || $date->format('Y-m-d') !== $evaluatedAt) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'La fecha de reevaluación es inválida']);
        }

        $currentScoring = $this->scoringModel->getBySessionId($sessionId);
        if ($currentScoring === null) {
            $this->jsonResponse(409, ['ok' => false, 'error' => 'La sesión no tiene un scoring registrado.']);
        }
        if (empty($currentScoring['requiere_reentrenamiento'])) {
            $this->jsonResponse(409, ['ok' => false, 'error' => 'El perfil de esta sesión no requiere reentrenamiento.']);
        }

        // Solo se guardan claves conocidas del checklist configurado, como booleanos.
        $knownKeys = array_keys((new RetrainingChecklistModel())->getLabels());
        $checklist = array_map(fn($v) => !empty($v), array_intersect_key($checklist, array_flip($knownKeys)));

        // Para aprobar, todas las aptitudes críticas deben estar marcadas.
        if ($completed) {
            $missing = [];
            foreach ((new RetrainingChecklistModel())->getCritical() as $key => $label) {
                if (empty($checklist[$key])) {
                    $missing[] = $label;
                }
            }
            if (!empty($missing)) {
                $this->jsonResponse(400, [
                    'ok' => false,
                    'error' => 'Faltan aptitudes críticas: ' . implode(', ', $missing),
                ]);
            }
        }

        $retrainingSessionId = $this->validateRetrainingSession($session, $retrainingSessionId);

        try {
            if (!$this->scoringModel->saveRetrainingResult($sessionId, $completed, [
                'instructor_name' => $instructorName,
                'evaluated_at' => $evaluatedAt,
                'checklist' => $checklist,
            ])) {
                $this->jsonResponse(409, ['ok' => false, 'error' => 'No se pudo actualizar el reentrenamiento']);
            }

            if (array_key_exists('retraining_session_id', $data)) {
                $this->scoringModel->replaceRetrainingLink($sessionId, $retrainingSessionId);
            }

            $this->jsonResponse(200, ['ok' => true, 'message' => 'Resultado de reentrenamiento guardado']);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al guardar el reentrenamiento']);
        }
    }

    /** Cambia (o quita, con null) la sesión vinculada de una sesión original. Siempre responde y termina. */
    private function saveRetrainingLink(array $session, ?int $retrainingSessionId): void
    {
        $sessionId = (int) $session['id'];
        $scoring = $this->scoringModel->getBySessionId($sessionId);
        if ($scoring === null || (empty($scoring['requiere_reentrenamiento']) && empty($scoring['reentrenamiento_completado']))) {
            $this->jsonResponse(409, ['ok' => false, 'error' => 'Esta sesión no tiene un reentrenamiento para vincular.']);
        }

        $retrainingSessionId = $this->validateRetrainingSession($session, $retrainingSessionId);

        try {
            $this->scoringModel->replaceRetrainingLink($sessionId, $retrainingSessionId);
            $this->jsonResponse(200, ['ok' => true, 'message' => 'Vínculo de reentrenamiento guardado']);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al guardar el vínculo']);
        }
    }

    /** Valida la sesión de reentrenamiento y devuelve su ID interno (null si no se eligió ninguna). */
    private function validateRetrainingSession(array $session, ?int $retrainingSessionId): ?int
    {
        $sessionId = (int) $session['id'];

        if ($retrainingSessionId !== null) {
            if ($retrainingSessionId === $sessionId) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'Una sesión no puede ser reentrenamiento de sí misma']);
            }

            $candidate = $this->sessionModel->getByIdOrExternal((string) $retrainingSessionId);
            if (!$candidate) {
                $this->jsonResponse(404, ['ok' => false, 'error' => 'La sesión de reentrenamiento no existe']);
            }

            if (
                empty($session['participant_id'])
                || (int) $candidate['participant_id'] !== (int) $session['participant_id']
            ) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'La sesión de reentrenamiento no pertenece al mismo conductor']);
            }

            if (strtotime((string) $candidate['tested_at']) <= strtotime((string) $session['tested_at'])) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'La sesión de reentrenamiento debe ser posterior a la sesión original']);
            }

            if (
                !empty($candidate['original_session_id'])
                && (int) $candidate['original_session_id'] !== $sessionId
            ) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'La sesión ya está vinculada a otra sesión original']);
            }

            return (int) $candidate['id'];
        }

        return null;
    }
}
