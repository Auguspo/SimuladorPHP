<?php

namespace App\Controllers;

use App\Models\ScoringModel;
use App\Models\SessionModel;
use Throwable;

class ScoringController extends ApiController
{
    private const EDIT_ROLES = ['instructor', 'master', 'admin'];

    /** Aptitudes críticas que deben estar aprobadas para dar el reentrenamiento por aprobado. */
    private const CRITICAL_CHECKLIST = [
        'crit_cinturon' => 'Cinturón de seguridad',
        'crit_tiempo_reaccion' => 'Tiempo de reacción ante frenadas',
        'crit_distancia_seguimiento' => 'Distancia de seguimiento segura',
        'crit_senales_prioridad' => 'Respeto de señales de prioridad',
        'crit_conductas_temerarias' => 'Erradicación de conductas temerarias',
    ];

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
            $this->jsonResponse(200, ['ok' => true, 'scoring' => $scoring, 'profile' => $profile]);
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

        try {
            // El vínculo con una sesión original se gestiona solo en saveRetraining
            // (con validación de participante y fecha).
            $this->scoringModel->saveScoring($sessionId, $data);
            $profile = $this->scoringModel->computeProfile((int)($data['totalScore'] ?? 0));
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

        if ($this->scoringModel->getBySessionId($sessionId) === null) {
            $this->jsonResponse(409, ['ok' => false, 'error' => 'La sesión no tiene un scoring registrado.']);
        }

        // Para aprobar, todas las aptitudes críticas deben estar marcadas.
        if ($completed) {
            $checklist = is_array($data['checklist'] ?? null) ? $data['checklist'] : [];
            $missing = [];
            foreach (self::CRITICAL_CHECKLIST as $key => $label) {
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

        // Validar la sesión de reentrenamiento antes de vincularla.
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

            $retrainingSessionId = (int) $candidate['id'];
        }

        try {
            if (!$this->scoringModel->saveRetrainingResult($sessionId, $completed)) {
                $this->jsonResponse(409, ['ok' => false, 'error' => 'No se pudo actualizar el reentrenamiento']);
            }

            if ($retrainingSessionId !== null) {
                $this->scoringModel->linkRetrainingSession($retrainingSessionId, $sessionId);
            }

            $this->jsonResponse(200, ['ok' => true, 'message' => 'Resultado de reentrenamiento guardado']);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al guardar el reentrenamiento']);
        }
    }
}
