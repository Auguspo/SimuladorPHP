<?php

namespace App\Models;

use App\Models\DriverProfileModel;
use PDO;

class ScoringModel extends BaseModel
{
    private DriverProfileModel $profileModel;

    public function __construct()
    {
        $this->pdo = db();
        $this->profileModel = new DriverProfileModel();
    }
    public function getBySessionId(int $sessionId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM session_scorings WHERE session_id = :session_id');
        $stmt->execute([':session_id' => $sessionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $row ?: null;
    }

    public function saveScoring(int $sessionId, array $data, ?int $originalSessionId = null): void
    {
        $totalScore = (int)($data['totalScore'] ?? 0);
        $profile = $this->profileModel->getProfileByScore($totalScore);

        if ($profile === null) {
            $profile = [
                'perfil_asignado' => 'Sin perfil asignado',
                'nivel_riesgo' => null,
                'estado_certificacion' => null,
                'requiere_reentrenamiento' => false,
            ];
        }

        $sql = "INSERT INTO session_scorings (
            session_id, tiempoReaccionFrenadas, usoSistemaActivoPasivo, frenadoAceleracionProgresiva,
            respetoSenalesViales, usoSenalizacionLuminaria, tomaDecisionesSeguras, evitacionManiobrasPeligrosas,
            velocidadAdecuadaContexto, conduccionSuavePredecible, maniobrasEvasivasSeguras, evaluacionCorrectaSalidasRiesgo,
            totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento
        ) VALUES (
            :session_id, :v1, :v2, :v3, :v4, :v5, :v6, :v7, :v8, :v9, :v10, :v11, :total,
            :perfil, :nivel, :estado, :requiere
        ) ON DUPLICATE KEY UPDATE
            tiempoReaccionFrenadas = VALUES(tiempoReaccionFrenadas),
            usoSistemaActivoPasivo = VALUES(usoSistemaActivoPasivo),
            frenadoAceleracionProgresiva = VALUES(frenadoAceleracionProgresiva),
            respetoSenalesViales = VALUES(respetoSenalesViales),
            usoSenalizacionLuminaria = VALUES(usoSenalizacionLuminaria),
            tomaDecisionesSeguras = VALUES(tomaDecisionesSeguras),
            evitacionManiobrasPeligrosas = VALUES(evitacionManiobrasPeligrosas),
            velocidadAdecuadaContexto = VALUES(velocidadAdecuadaContexto),
            conduccionSuavePredecible = VALUES(conduccionSuavePredecible),
            maniobrasEvasivasSeguras = VALUES(maniobrasEvasivasSeguras),
            evaluacionCorrectaSalidasRiesgo = VALUES(evaluacionCorrectaSalidasRiesgo),
            totalScore = VALUES(totalScore),
            perfil_asignado = VALUES(perfil_asignado),
            nivel_riesgo = VALUES(nivel_riesgo),
            estado_certificacion = VALUES(estado_certificacion),
            requiere_reentrenamiento = VALUES(requiere_reentrenamiento)
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':session_id' => $sessionId,
            ':v1' => (int)($data['tiempoReaccionFrenadas'] ?? 0),
            ':v2' => (int)($data['usoSistemaActivoPasivo'] ?? 0),
            ':v3' => (int)($data['frenadoAceleracionProgresiva'] ?? 0),
            ':v4' => (int)($data['respetoSenalesViales'] ?? 0),
            ':v5' => (int)($data['usoSenalizacionLuminaria'] ?? 0),
            ':v6' => (int)($data['tomaDecisionesSeguras'] ?? 0),
            ':v7' => (int)($data['evitacionManiobrasPeligrosas'] ?? 0),
            ':v8' => (int)($data['velocidadAdecuadaContexto'] ?? 0),
            ':v9' => (int)($data['conduccionSuavePredecible'] ?? 0),
            ':v10' => (int)($data['maniobrasEvasivasSeguras'] ?? 0),
            ':v11' => (int)($data['evaluacionCorrectaSalidasRiesgo'] ?? 0),
            ':total' => $totalScore,
            ':perfil' => $profile['perfil_asignado'],
            ':nivel' => $profile['nivel_riesgo'],
            ':estado' => $profile['estado_certificacion'],
            ':requiere' => $profile['requiere_reentrenamiento'] ? 1 : 0,
        ]);

        // Vincular sesión de reentrenamiento con la sesión original
        if ($originalSessionId !== null) {
            $updateLink = $this->pdo->prepare('UPDATE sessions SET original_session_id = :original WHERE id = :id');
            $updateLink->execute([
                ':original' => $originalSessionId,
                ':id' => $sessionId,
            ]);
        }
    }

    /**
     * Actualiza únicamente la foto del perfil (rango/riesgo) sin tocar el
     * dictamen del reentrenamiento cuando $preserveCertification es true.
     */
    public function refreshProfileSnapshot(int $sessionId, array $profile, bool $preserveCertification = false): void
    {
        $sql = 'UPDATE session_scorings SET
                    perfil_asignado = :perfil,
                    nivel_riesgo = :nivel,
                    requiere_reentrenamiento = :requiere';
        if (!$preserveCertification) {
            $sql .= ', estado_certificacion = :estado';
        }
        $sql .= ' WHERE session_id = :session_id';

        $params = [
            ':perfil' => $profile['perfil_asignado'],
            ':nivel' => $profile['nivel_riesgo'],
            ':requiere' => !empty($profile['requiere_reentrenamiento']) ? 1 : 0,
            ':session_id' => $sessionId,
        ];
        if (!$preserveCertification) {
            $params[':estado'] = $profile['estado_certificacion'];
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }

    public function linkRetrainingSession(int $retrainingSessionId, int $originalSessionId): void
    {
        $stmt = $this->pdo->prepare('UPDATE sessions SET original_session_id = :original WHERE id = :id');
        $stmt->execute([
            ':original' => $originalSessionId,
            ':id' => $retrainingSessionId,
        ]);
    }

    public function computeProfile(int $totalScore): array
    {
        $profile = $this->profileModel->getProfileByScore($totalScore);
        if ($profile === null) {
            return [
                'perfil_asignado' => 'Sin perfil asignado',
                'nivel_riesgo' => null,
                'estado_certificacion' => null,
                'requiere_reentrenamiento' => false,
            ];
        }
        return $profile;
    }

    public function getProfileBySessionId(int $sessionId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento, reentrenamiento_completado, fecha_reentrenamiento, totalScore FROM session_scorings WHERE session_id = :session_id');
        $stmt->execute([':session_id' => $sessionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function saveRetrainingResult(int $sessionId, bool $completed): bool
    {
        $estado = $completed
            ? 'APROBADO - COMPETENCIA DEMOSTRADA CON REENTRENAMIENTO'
            : 'NO APROBADO - REENTRENAMIENTO OBLIGATORIO';

        $stmt = $this->pdo->prepare('UPDATE session_scorings SET
            reentrenamiento_completado = :completed,
            fecha_reentrenamiento = NOW(),
            estado_certificacion = :estado
            WHERE session_id = :session_id');
        return (bool) $stmt->execute([
            ':completed' => $completed ? 1 : 0,
            ':estado' => $estado,
            ':session_id' => $sessionId,
        ]);
    }
}
