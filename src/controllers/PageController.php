<?php

namespace App\Controllers;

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
            $this->perfil();
            return;
        }

        $this->render('sesion', ['session_id' => $sessionId]);
    }

    public function ranking(): void
    {
        $this->render('ranking');
    }

    public function perfil(): void
    {
        $sessionId = isset($_GET['session_id']) ? (int)$_GET['session_id'] : 0;
        $scoring = null;
        $profile = null;
        $session = null;
        $originalSession = null;
        $retrainingCandidates = [];

        if ($sessionId > 0) {
            $sessionModel = new SessionModel();
            $session = $sessionModel->getByIdOrExternal((string)$sessionId);

            if ($session && !empty($session['original_session_id'])) {
                $originalSession = $sessionModel->getByIdOrExternal((string)$session['original_session_id']);
            }

            $scoringModel = new ScoringModel();
            $scoring = $scoringModel->getBySessionId($sessionId);

            // Recalcular perfil automáticamente si hay puntaje de scoring guardado
            if ($scoring && !empty($scoring['totalScore'])) {
                $computed = $scoringModel->computeProfile((int)$scoring['totalScore']);
                $needsUpdate = false;

                if (
                    empty($scoring['perfil_asignado']) ||
                    $scoring['perfil_asignado'] !== $computed['perfil_asignado'] ||
                    $scoring['nivel_riesgo'] !== $computed['nivel_riesgo'] ||
                    $scoring['estado_certificacion'] !== $computed['estado_certificacion'] ||
                    ($scoring['requiere_reentrenamiento'] ?? 0) !== ($computed['requiere_reentrenamiento'] ? 1 : 0)
                ) {
                    $needsUpdate = true;
                }

                if ($needsUpdate) {
                    $scoringModel->saveScoring($sessionId, [
                        'tiempoReaccionFrenadas' => $scoring['tiempoReaccionFrenadas'] ?? 0,
                        'usoSistemaActivoPasivo' => $scoring['usoSistemaActivoPasivo'] ?? 0,
                        'frenadoAceleracionProgresiva' => $scoring['frenadoAceleracionProgresiva'] ?? 0,
                        'respetoSenalesViales' => $scoring['respetoSenalesViales'] ?? 0,
                        'usoSenalizacionLuminaria' => $scoring['usoSenalizacionLuminaria'] ?? 0,
                        'tomaDecisionesSeguras' => $scoring['tomaDecisionesSeguras'] ?? 0,
                        'evitacionManiobrasPeligrosas' => $scoring['evitacionManiobrasPeligrosas'] ?? 0,
                        'velocidadAdecuadaContexto' => $scoring['velocidadAdecuadaContexto'] ?? 0,
                        'conduccionSuavePredecible' => $scoring['conduccionSuavePredecible'] ?? 0,
                        'maniobrasEvasivasSeguras' => $scoring['maniobrasEvasivasSeguras'] ?? 0,
                        'evaluacionCorrectaSalidasRiesgo' => $scoring['evaluacionCorrectaSalidasRiesgo'] ?? 0,
                        'totalScore' => (int)$scoring['totalScore'],
                    ]);
                    $profile = $computed;
                } else {
                    $storedProfile = $scoringModel->getProfileBySessionId($sessionId);
                    $profile = [
                        'perfil_asignado' => $scoring['perfil_asignado'],
                        'nivel_riesgo' => $scoring['nivel_riesgo'],
                        'estado_certificacion' => $scoring['estado_certificacion'],
                        'requiere_reentrenamiento' => !empty($scoring['requiere_reentrenamiento']),
                        'descripcion' => $storedProfile['descripcion'] ?? null,
                    ];
                }
            } else {
                $profile = $scoringModel->getProfileBySessionId($sessionId);
            }

            // Obtener sesiones candidatas de reentrenamiento (mismo participante, fecha posterior)
            if ($session && !empty($session['participant_id'])) {
                $retrainingCandidates = $sessionModel->getRetrainingCandidates(
                    $session['participant_id'],
                    $sessionId,
                    $session['tested_at']
                );
            }
        }

        $this->render('perfil', [
            'session_id' => $sessionId,
            'session' => $session,
            'originalSession' => $originalSession,
            'scoring' => $scoring,
            'profile' => $profile,
            'retrainingCandidates' => $retrainingCandidates,
        ]);
    }
}
