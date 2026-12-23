<?php

namespace App\Models;

use App\Models\DriverProfileModel;
use App\Models\SettingsModel;
use PDO;
use Throwable;

class ScoringModel extends BaseModel
{
    private DriverProfileModel $profileModel;
    private SettingsModel $settings;

    /** Columnas fijas de session_scorings (una por aptitud del informe). */
    public const SCORE_COLUMNS = [
        'tiempoReaccionFrenadas', 'usoSistemaActivoPasivo', 'frenadoAceleracionProgresiva',
        'respetoSenalesViales', 'usoSenalizacionLuminaria', 'tomaDecisionesSeguras',
        'evitacionManiobrasPeligrosas', 'velocidadAdecuadaContexto', 'conduccionSuavePredecible',
        'maniobrasEvasivasSeguras', 'evaluacionCorrectaSalidasRiesgo',
    ];

    public function __construct()
    {
        $this->pdo = db();
        $this->profileModel = new DriverProfileModel();
        $this->settings = new SettingsModel();
    }

    /**
     * Escala vigente: puntaje por aptitud (configurable) × cantidad de aptitudes activas.
     * Con la configuración del informe: 1–5 × 11 = 11–55.
     */
    public function getScale(): array
    {
        $criteria = $this->profileModel->getCriteria();
        $count = count($criteria) ?: count(self::SCORE_COLUMNS);
        $min = (int) $this->settings->get('scoring_valor_min');
        $max = (int) $this->settings->get('scoring_valor_max');
        return [
            'valor_min' => $min,
            'valor_max' => $max,
            'criterios' => $count,
            'total_min' => $min * $count,
            'total_max' => $max * $count,
        ];
    }

    /**
     * Escala con la que se puntuó una sesión: si ya tiene puntajes por aptitud,
     * el máximo sale de la cantidad de aptitudes evaluadas en ese momento (así
     * agregar o desactivar aptitudes no cambia el "x / máximo" de sesiones viejas).
     */
    public function getScaleForSession(int $sessionId): array
    {
        $scale = $this->getScale();
        try {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM session_scoring_items WHERE session_id = :id');
            $stmt->execute([':id' => $sessionId]);
            $count = (int) $stmt->fetchColumn();
        } catch (Throwable $e) {
            $count = 0;
        }
        if ($count > 0) {
            $scale['criterios'] = $count;
            $scale['total_min'] = $scale['valor_min'] * $count;
            $scale['total_max'] = $scale['valor_max'] * $count;
        }
        return $scale;
    }

    /**
     * Sugerencia del puntaje de "Tiempo de reacción ante frenadas" a partir de
     * los eventos que mandó el ESP32 (no borrados). Los cortes son configurables
     * en /opciones → Reglas y umbrales. Devuelve null si no aplica.
     */
    public function suggestReaction(int $sessionId): ?array
    {
        if (!$this->settings->get('sugerencia_reaccion_activa')) {
            return null;
        }
        $stimuli = $this->settings->getList('sugerencia_reaccion_estimulos');
        if (empty($stimuli)) {
            return null;
        }
        $criterio = (string) $this->settings->get('sugerencia_reaccion_criterio');
        if (!in_array($criterio, array_column($this->profileModel->getCriteria(), 'clave'), true)) {
            return null; // la aptitud configurada no existe o está desactivada
        }

        $placeholders = implode(',', array_fill(0, count($stimuli), '?'));
        $stmt = $this->pdo->prepare("SELECT
                COUNT(*) AS total,
                SUM(result = 'ACIERTO') AS aciertos,
                AVG(CASE WHEN result = 'ACIERTO' THEN time_ms END) AS avg_ms
            FROM session_events
            WHERE session_id = ? AND is_deleted = 0 AND stimulus IN ($placeholders)");
        $stmt->execute(array_merge([$sessionId], $stimuli));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $total = (int) ($row['total'] ?? 0);
        if ($total === 0) {
            return null;
        }
        $aciertos = (int) $row['aciertos'];
        $errorPct = round((($total - $aciertos) / $total) * 100, 1);
        $avg = $row['avg_ms'] !== null ? (float) $row['avg_ms'] : null;

        $min = (int) $this->settings->get('scoring_valor_min');
        $max = (int) $this->settings->get('scoring_valor_max');

        if ($avg === null) {
            $value = $min; // ningún acierto
        } elseif ($avg <= (int) $this->settings->get('sugerencia_reaccion_5_ms')) {
            $value = 5;
        } elseif ($avg <= (int) $this->settings->get('sugerencia_reaccion_4_ms')) {
            $value = 4;
        } elseif ($avg <= (int) $this->settings->get('sugerencia_reaccion_3_ms')) {
            $value = 3;
        } elseif ($avg <= (int) $this->settings->get('sugerencia_reaccion_2_ms')) {
            $value = 2;
        } else {
            $value = 1;
        }
        if ($errorPct >= (int) $this->settings->get('sugerencia_reaccion_max_error_pct')) {
            $value--;
        }
        $value = max($min, min($max, $value));

        return [
            'criterio' => $criterio,
            'valor' => $value,
            'promedio_ms' => $avg !== null ? (int) round($avg) : null,
            'eventos' => $total,
            'aciertos' => $aciertos,
            'error_pct' => $errorPct,
            'estimulos' => $stimuli,
        ];
    }
    /**
     * Scoring de la sesión. Además de las columnas de session_scorings devuelve:
     *   items  => [criteria_id => valor]
     *   values => [clave => valor]   (lo que usa el formulario de Scoring)
     */
    public function getBySessionId(int $sessionId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM session_scorings WHERE session_id = :session_id');
        $stmt->execute([':session_id' => $sessionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $row['items'] = [];
        $row['values'] = [];
        try {
            $items = $this->pdo->prepare('SELECT i.criteria_id, i.valor, c.clave
                FROM session_scoring_items i JOIN driver_criteria c ON c.id = i.criteria_id
                WHERE i.session_id = :id');
            $items->execute([':id' => $sessionId]);
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $it) {
                $row['items'][(int) $it['criteria_id']] = (int) $it['valor'];
                $row['values'][$it['clave']] = (int) $it['valor'];
            }
        } catch (Throwable $e) {
            // migración update_scoring_items.sql pendiente: se usan las columnas
        }
        if (empty($row['values'])) {
            foreach ($this->profileModel->getCriteria(false) as $c) {
                if (!empty($c['columna_scoring']) && isset($row[$c['columna_scoring']])) {
                    $row['values'][$c['clave']] = (int) $row[$c['columna_scoring']];
                }
            }
        }
        return $row;
    }

    /**
     * Valida los puntajes recibidos contra las aptitudes ACTIVAS y la escala.
     * Acepta las claves por `clave` (formulario nuevo) o por la columna vieja
     * (compatibilidad). Devuelve null si falta alguna o está fuera de escala.
     *
     * @return array{total:int, items:array<int,int>, legacy:array<string,int>}|null
     */
    public function normalizeScores(array $data): ?array
    {
        $criteria = $this->profileModel->getCriteria();
        if (empty($criteria)) {
            return null;
        }
        $scale = $this->getScale();
        $values = is_array($data['values'] ?? null) ? $data['values'] : $data;

        $total = 0;
        $items = [];
        $legacy = array_fill_keys(self::SCORE_COLUMNS, 0);
        foreach ($criteria as $c) {
            $raw = $values[$c['clave']] ?? (!empty($c['columna_scoring']) ? ($values[$c['columna_scoring']] ?? null) : null);
            $value = filter_var($raw, FILTER_VALIDATE_INT);
            if ($value === false || $value < $scale['valor_min'] || $value > $scale['valor_max']) {
                return null;
            }
            $items[(int) $c['id']] = $value;
            if (!empty($c['columna_scoring']) && in_array($c['columna_scoring'], self::SCORE_COLUMNS, true)) {
                $legacy[$c['columna_scoring']] = $value;
            }
            $total += $value;
        }
        return ['total' => $total, 'items' => $items, 'legacy' => $legacy];
    }

    /** Compatibilidad: total validado o null. */
    public function computeTotalFromData(array $data): ?int
    {
        $n = $this->normalizeScores($data);
        return $n['total'] ?? null;
    }

    public function saveScoring(int $sessionId, array $data, ?int $originalSessionId = null): void
    {
        $normalized = $this->normalizeScores($data);
        if ($normalized === null) {
            throw new \InvalidArgumentException('Puntajes inválidos');
        }
        $totalScore = $normalized['total'];
        $profile = $this->computeProfile($totalScore);

        $cols = self::SCORE_COLUMNS;
        $placeholders = array_map(fn($c) => ':' . $c, $cols);
        $updates = array_map(fn($c) => "$c = VALUES($c)", $cols);
        $sql = 'INSERT INTO session_scorings (session_id, ' . implode(', ', $cols) . ',
                totalScore, perfil_asignado, nivel_riesgo, estado_certificacion, requiere_reentrenamiento)
            VALUES (:session_id, ' . implode(', ', $placeholders) . ', :total, :perfil, :nivel, :estado, :requiere)
            ON DUPLICATE KEY UPDATE ' . implode(', ', $updates) . ',
                totalScore = VALUES(totalScore), perfil_asignado = VALUES(perfil_asignado),
                nivel_riesgo = VALUES(nivel_riesgo),
                estado_certificacion = IF(reentrenamiento_completado = 1, estado_certificacion, VALUES(estado_certificacion)),
                requiere_reentrenamiento = IF(reentrenamiento_completado = 1, requiere_reentrenamiento, VALUES(requiere_reentrenamiento))';
        // Si el reentrenamiento ya se aprobó, corregir el scoring no debe borrar ese
        // resultado: se mantienen el estado de certificación y el flag de reentrenamiento.

        $params = [':session_id' => $sessionId];
        foreach ($cols as $c) {
            $params[':' . $c] = $normalized['legacy'][$c];
        }
        $params += [
            ':total' => $totalScore,
            ':perfil' => $profile['perfil_asignado'],
            ':nivel' => $profile['nivel_riesgo'],
            ':estado' => $profile['estado_certificacion'],
            ':requiere' => !empty($profile['requiere_reentrenamiento']) ? 1 : 0,
        ];

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->pdo->prepare($sql)->execute($params);

            // Puntaje por aptitud: se reemplaza el set completo de la sesión.
            $this->pdo->prepare('DELETE FROM session_scoring_items WHERE session_id = :id')->execute([':id' => $sessionId]);
            $ins = $this->pdo->prepare('INSERT INTO session_scoring_items (session_id, criteria_id, valor) VALUES (:s, :c, :v)');
            foreach ($normalized['items'] as $criteriaId => $valor) {
                $ins->execute([':s' => $sessionId, ':c' => $criteriaId, ':v' => $valor]);
            }

            if ($originalSessionId !== null) {
                $this->linkRetrainingSession($sessionId, $originalSessionId);
            }
            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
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

    /**
     * Deja $retrainingSessionId como única sesión de reentrenamiento de la original:
     * desvincula la que hubiera antes. Con null solo desvincula.
     */
    public function replaceRetrainingLink(int $originalSessionId, ?int $retrainingSessionId): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE sessions SET original_session_id = NULL WHERE original_session_id = :original');
            $stmt->execute([':original' => $originalSessionId]);
            if ($retrainingSessionId !== null) {
                $this->linkRetrainingSession($retrainingSessionId, $originalSessionId);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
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

    public function saveRetrainingResult(int $sessionId, bool $completed, array $meta = []): bool
    {
        $estado = $completed
            ? (string) $this->settings->get('certificacion_reentrenamiento_aprobado')
            : (string) $this->settings->get('certificacion_reentrenamiento_rechazado');

        $instructorName = trim((string) ($meta['instructor_name'] ?? ''));
        $evaluatedAt = trim((string) ($meta['evaluated_at'] ?? ''));
        $dictamen = $completed ? 'aprobado' : 'rechazado';
        $checklist = is_array($meta['checklist'] ?? null) ? $meta['checklist'] : [];

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE session_scorings SET
                reentrenamiento_completado = :completed,
                fecha_reentrenamiento = NOW(),
                estado_certificacion = :estado
                WHERE session_id = :session_id');
            $ok = (bool) $stmt->execute([
                ':completed' => $completed ? 1 : 0,
                ':estado' => $estado,
                ':session_id' => $sessionId,
            ]);

            if ($ok) {
                $upsert = $this->pdo->prepare('
                    INSERT INTO session_retraining_results
                        (session_id, instructor_name, evaluated_at, dictamen, checklist)
                    VALUES (:session_id, :instructor_name, :evaluated_at, :dictamen, :checklist)
                    ON DUPLICATE KEY UPDATE
                        instructor_name = VALUES(instructor_name),
                        evaluated_at = VALUES(evaluated_at),
                        dictamen = VALUES(dictamen),
                        checklist = VALUES(checklist)
                ');
                $upsert->execute([
                    ':session_id' => $sessionId,
                    ':instructor_name' => $instructorName !== '' ? $instructorName : null,
                    ':evaluated_at' => $evaluatedAt !== '' ? $evaluatedAt : null,
                    ':dictamen' => $dictamen,
                    ':checklist' => json_encode($checklist, JSON_UNESCAPED_UNICODE),
                ]);
            }

            $this->pdo->commit();
            return $ok;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Devuelve el checklist de reevaluación guardado, o null si no existe / no está migrado.
     */
    public function getRetrainingResult(int $sessionId): ?array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT instructor_name, evaluated_at, dictamen, checklist, created_at, updated_at
                 FROM session_retraining_results
                 WHERE session_id = :session_id'
            );
            $stmt->execute([':session_id' => $sessionId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            $row['checklist'] = json_decode((string) $row['checklist'], true) ?: [];
            return $row;
        } catch (Throwable $e) {
            return null;
        }
    }
}
