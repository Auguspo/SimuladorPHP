<?php

namespace App\Controllers;

use App\Models\SessionModel;
use App\Models\EventModel;
use App\Models\ClutchModel;
use App\Models\ScoringModel;
use Throwable;

class SessionController extends ApiController
{
    private const EDIT_ROLES = ['instructor', 'master', 'admin'];

    private SessionModel $sessionModel;
    private EventModel $eventModel;

    public function __construct()
    {
        $this->sessionModel = new SessionModel();
        $this->eventModel = new EventModel();
    }

    public function getLatest(): void
    {
        $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 50;
        $search = isset($_GET['search']) ? trim((string) $_GET['search']) : null;
        if ($search === '') {
            $search = null;
        }

        // Filtros opcionales del listado (se validan acá para no pasar valores libres al SQL)
        $filters = [];
        $scoring = (string) ($_GET['scoring'] ?? '');
        if (in_array($scoring, ['con', 'sin'], true)) {
            $filters['scoring'] = $scoring;
        }
        $riesgo = (string) ($_GET['riesgo'] ?? '');
        if (in_array($riesgo, ['muy_bajo', 'bajo', 'medio', 'alto'], true)) {
            $filters['riesgo'] = $riesgo;
        }
        foreach (['from', 'to'] as $key) {
            $date = (string) ($_GET[$key] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
                $filters[$key] = $date;
            }
        }

        try {
            $result = $this->sessionModel->getLatest($page, $limit, $search, $filters);
            $this->jsonResponse(200, [
                'ok' => true,
                'sessions' => $this->withScoreMax($result['data']),
                'total' => $result['total'],
                'page' => $result['page'],
                'limit' => $result['limit'],
                'totalPages' => $result['totalPages'],
            ]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error al obtener las sesiones']);
        }
    }

    public function getDetail(?string $sessionId, string $deletedFilter = 'N'): void
    {
        if ($sessionId === null || $sessionId === '') {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'ID de sesión es requerido']);
        }

        try {
            $session = $this->sessionModel->getByIdOrExternal($sessionId);
            if (!$session) {
                $this->jsonResponse(404, ['ok' => false, 'error' => 'Sesion no encontrada']);
            }

            $events = $this->eventModel->getBySession($session['id'], $deletedFilter);
            $session['events'] = $events;
            $session['clutch_by_mode'] = (new ClutchModel())->getByModeForSession((int) $session['id']);
            $session['score_max'] = (new ScoringModel())->getScaleForSession((int) $session['id'])['total_max'];

            $this->jsonResponse(200, ['ok' => true, 'session' => $session]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error interno al obtener la sesión']);
        }
    }

    /**
     * Agrega 'score_max' a cada sesión: puntaje máximo por aptitud × aptitudes con las que
     * se puntuó esa sesión (o las vigentes si todavía no tiene scoring). Reemplaza el "/ 55" fijo.
     */
    private function withScoreMax(array $sessions): array
    {
        $scale = (new ScoringModel())->getScale();
        foreach ($sessions as &$session) {
            $items = (int) ($session['scoring_items_count'] ?? 0);
            $session['score_max'] = $items > 0 ? $scale['valor_max'] * $items : $scale['total_max'];
        }
        unset($session);
        return $sessions;
    }

    public function getByParticipant(?string $participantId): void
    {
        if ($participantId === null || !ctype_digit($participantId)) {
            $this->jsonResponse(400, ['ok' => false, 'error' => 'ID invalido']);
        }

        try {
            $sessions = $this->sessionModel->getByParticipant((int) $participantId);
            
            // Extract participant name from first session if available (or empty)
            $participantName = 'Participante';
            if (count($sessions) > 0 && isset($sessions[0]['participant_name'])) {
                $participantName = $sessions[0]['participant_name'];
            }
            
            $this->jsonResponse(200, ['ok' => true, 'participant_name' => $participantName, 'sessions' => $this->withScoreMax($sessions)]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Error interno al obtener la sesión']);
        }
    }

    public function updateSession(): void
    {
        $this->requireMethod('POST');
        $this->requireRole(self::EDIT_ROLES);
        try {
            $data = json_decode(file_get_contents('php://input'), true);
            $id = $data['id'] ?? null;
            if (!$id) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'Missing ID']);
            }

            $age = $data['participant_age'] ?? null;
            if ($age === '') $age = null;
            $weight = $data['participant_weight_kg'] ?? null;
            if ($weight === '') $weight = null;
            $comment = $data['participant_comment'] ?? null;
            $score = $data['instructor_score'] ?? null;
            if ($score === '') $score = null;

            $this->sessionModel->update((int)$id, $age !== null ? (int)$age : null, $weight !== null ? (float)$weight : null, $comment, $score !== null ? (int)$score : null);

            $this->jsonResponse(200, ['ok' => true]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Internal error']);
        }
    }

    public function updateEventTraction(): void
    {
        $this->requireMethod('POST');
        $this->requireRole(self::EDIT_ROLES);
        try {
            $data = json_decode(file_get_contents('php://input'), true);
            if (!isset($data['event_id']) || !isset($data['traction_mode'])) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'Missing data']);
            }

            if (!in_array($data['traction_mode'], ['2H', '4H', '4L', 'Indefinido'], true)) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'Modo de tracción inválido']);
            }
            $this->eventModel->updateTraction((int)$data['event_id'], $data['traction_mode']);
            $this->jsonResponse(200, ['ok' => true]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Internal error']);
        }
    }

    public function toggleEventDeletion(): void
    {
        $this->requireMethod('POST');
        $this->requireRole(self::EDIT_ROLES);
        try {
            $data = json_decode(file_get_contents('php://input'), true);
            if (!isset($data['event_id']) || !isset($data['is_deleted'])) {
                $this->jsonResponse(400, ['ok' => false, 'error' => 'Invalid data']);
            }

            $this->eventModel->toggleDeletion((int)$data['event_id'], (bool)$data['is_deleted']);
            $this->jsonResponse(200, ['ok' => true]);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->jsonResponse(500, ['ok' => false, 'error' => 'Internal Server Error']);
        }
    }
}
