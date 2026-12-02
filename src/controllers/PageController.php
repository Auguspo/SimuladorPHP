<?php

namespace App\Controllers;

use App\Models\DriverProfileModel;
use App\Models\RetrainingChecklistModel;
use App\Models\SettingsModel;
use App\Models\ScoringModel;
use App\Models\SessionModel;

class PageController
{
    private function render(string $viewPath, array $vars = []): void
    {
        extract($vars);
        require_once PROJECT_ROOT . '/src/views/' . $viewPath . '.html';
    }

    public function home(): void
    {
        $this->render('home');
    }

    public function estadisticas(): void
    {
        $this->render('estadisticas');
    }

    public function documentacion(): void
    {
        $this->render('documentacion');
    }

    public function participantes(): void
    {
        $this->render('participantes');
    }

    public function conductor(): void
    {
        $this->render('conductor');
    }

    public function sesion(int $sessionId = 0, string $ver = ''): void
    {
        if ($ver === 'perfil') {
            $this->perfil($sessionId);
            return;
        }

        $this->render('sesion', ['session_id' => $sessionId]);
    }

    public function ranking(): void
    {
        $this->render('ranking');
    }

    public function perfil(int $sessionId = 0): void
    {
        $scoring = null;
        $profile = null;
        $session = null;
        $originalSession = null;
        $retrainingCandidates = [];
        $report = null;
        $retrainingResult = null;
        $linkedRetraining = null;

        if ($sessionId > 0) {
            $sessionModel = new SessionModel();
            $session = $sessionModel->getByIdOrExternal((string) $sessionId);

            if ($session) {
                // A partir de acá siempre se usa el ID interno (la URL puede traer external_id).
                $realSessionId = (int) $session['id'];

                if (!empty($session['original_session_id'])) {
                    $originalSession = $sessionModel->getByIdOrExternal((string) $session['original_session_id']);
                }

                $scoringModel = new ScoringModel();
                $scoring = $scoringModel->getBySessionId($realSessionId);
                $retrainingResult = $scoringModel->getRetrainingResult($realSessionId);

                // Recalcular el perfil si los rangos configurables cambiaron.
                if ($scoring !== null && $scoring['totalScore'] !== null) {
                    $computed = $scoringModel->computeProfile((int) $scoring['totalScore']);
                    $retrainingCompleted = !empty($scoring['reentrenamiento_completado']);

                    $needsUpdate =
                        (string) ($scoring['perfil_asignado'] ?? '') !== (string) ($computed['perfil_asignado'] ?? '')
                        || (string) ($scoring['nivel_riesgo'] ?? '') !== (string) ($computed['nivel_riesgo'] ?? '')
                        || (int) ($scoring['requiere_reentrenamiento'] ?? 0) !== ($computed['requiere_reentrenamiento'] ? 1 : 0)
                        || (!$retrainingCompleted
                            && (string) ($scoring['estado_certificacion'] ?? '') !== (string) ($computed['estado_certificacion'] ?? ''));

                    if ($needsUpdate) {
                        // No pisar el dictamen del reentrenamiento ya guardado.
                        $scoringModel->refreshProfileSnapshot($realSessionId, $computed, $retrainingCompleted);
                        $scoring = $scoringModel->getBySessionId($realSessionId);
                    }

                    $profile = [
                        'id' => $computed['id'] ?? null,
                        'perfil_asignado' => $scoring['perfil_asignado'] ?? $computed['perfil_asignado'],
                        'nivel_riesgo' => $scoring['nivel_riesgo'] ?? $computed['nivel_riesgo'],
                        'estado_certificacion' => $scoring['estado_certificacion'] ?? $computed['estado_certificacion'],
                        'requiere_reentrenamiento' => !empty($scoring['requiere_reentrenamiento']),
                        'descripcion' => $computed['descripcion'] ?? null,
                    ];
                } else {
                    $profile = $scoringModel->getProfileBySessionId($realSessionId);
                }

                // Sesiones candidatas: mismo participante y fecha posterior.
                if (!empty($session['participant_id'])) {
                    $retrainingCandidates = $sessionModel->getRetrainingCandidates(
                        (int) $session['participant_id'],
                        $realSessionId,
                        (string) $session['tested_at']
                    );
                }

                // Si esta sesión es la original, enlazar la sesión de reentrenamiento ya vinculada.
                if (empty($session['original_session_id'])) {
                    $linkedRetraining = $sessionModel->getLinkedRetrainingSession($realSessionId);
                }
            }
        }

        if (!empty($profile['id']) && is_array($scoring)) {
            $report = (new DriverProfileModel())->getReport((int) $profile['id'], $scoring);
        }

        $checklistModel = new RetrainingChecklistModel();
        $critical = $checklistModel->getCritical();

        $this->render('perfil', [
            'session_id' => $session['id'] ?? $sessionId,
            'session' => $session,
            'originalSession' => $originalSession,
            'scoring' => $scoring,
            'profile' => $profile,
            'report' => $report,
            'retrainingResult' => $retrainingResult,
            'retrainingCandidates' => $retrainingCandidates,
            'linkedRetraining' => $linkedRetraining,
            'checklistGroups' => $checklistModel->getGrouped(),
            'checklistLabels' => $checklistModel->getLabels(),
            'criticalKeys' => array_keys($critical),
            'scale' => (new ScoringModel())->getScaleForSession((int) ($session['id'] ?? $sessionId)),
            'certAprobado' => (string) (new SettingsModel())->get('certificacion_reentrenamiento_aprobado'),
        ]);
    }
}
