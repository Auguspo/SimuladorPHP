<?php

namespace App\Models;

use PDO;

class SessionModel extends BaseModel
{
    /**
     * @param array $filters Filtros opcionales: 'scoring' => 'con'|'sin', 'riesgo' => nivel_riesgo,
     *                       'from' / 'to' => fechas YYYY-MM-DD (inclusive).
     */
    public function getLatest(int $page = 1, int $limit = 50, ?string $search = null, array $filters = []): array
    {
        if ($page < 1) {
            $page = 1;
        }
        if ($limit < 1) {
            $limit = 50;
        }
        if ($limit > 100) {
            $limit = 100;
        }

        $offset = ($page - 1) * $limit;

        $where = 'WHERE p.deleted = \'N\'';
        $params = [];

        if ($search !== null && $search !== '') {
            // Un placeholder distinto por columna: con prepares nativos reutilizar
            // el mismo nombre provoca errores en algunas versiones de PDO.
            $where .= ' AND (p.name LIKE :search_name OR p.dni LIKE :search_dni OR CAST(s.id AS CHAR) LIKE :search_id)';
            $params[':search_name'] = '%' . $search . '%';
            $params[':search_dni'] = '%' . $search . '%';
            $params[':search_id'] = '%' . $search . '%';
        }

        if (($filters['scoring'] ?? '') === 'sin') {
            $where .= ' AND ss.session_id IS NULL';
        } elseif (($filters['scoring'] ?? '') === 'con') {
            $where .= ' AND ss.session_id IS NOT NULL';
        }
        if (!empty($filters['riesgo'])) {
            $where .= ' AND ss.nivel_riesgo = :riesgo';
            $params[':riesgo'] = $filters['riesgo'];
        }
        if (!empty($filters['from'])) {
            $where .= ' AND s.tested_at >= :from_date';
            $params[':from_date'] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where .= ' AND s.tested_at <= :to_date';
            $params[':to_date'] = $filters['to'] . ' 23:59:59';
        }

        // Contar total
        $countSql = "SELECT COUNT(*) FROM sessions s JOIN participants p ON p.id = s.participant_id
            LEFT JOIN session_scorings ss ON s.id = ss.session_id {$where}";
        $countStmt = $this->pdo->prepare($countSql);
        foreach ($params as $key => $val) {
            $countStmt->bindValue($key, $val, PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        // Datos paginados
        $sql = "
            SELECT
                 s.id,
                 s.external_id,
                 s.tested_at,
                 s.participant_age,
                 s.participant_weight_kg,
                 s.participant_comment,
                 p.name AS participant_name,
                 p.dni AS participant_dni,
                 cm.count AS clutch_count,
                 cm.total_time_s AS clutch_total_time_s,
                 ss.totalScore AS instructor_score,
                 ss.perfil_asignado,
                 ss.nivel_riesgo,
                 ss.estado_certificacion,
                 ss.requiere_reentrenamiento,
                 (SELECT COUNT(*) FROM session_events se WHERE se.session_id = s.id) AS events_count,
                 (SELECT SUM(time_ms) FROM session_events se WHERE se.session_id = s.id) AS total_reaction_ms,
                 (SELECT COUNT(*) FROM session_scoring_items si WHERE si.session_id = s.id) AS scoring_items_count
            FROM sessions s
            JOIN participants p ON p.id = s.participant_id
            LEFT JOIN clutch_metrics cm ON cm.session_id = s.id
            LEFT JOIN session_scorings ss ON s.id = ss.session_id
            {$where}
            ORDER BY s.tested_at DESC, s.id DESC
            LIMIT :limit OFFSET :offset
        ";

        $statement = $this->pdo->prepare($sql);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        foreach ($params as $key => $val) {
            $statement->bindValue($key, $val, PDO::PARAM_STR);
        }
        $statement->execute();

        $sessions = [];
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $sessions[] = [
                'id' => (int) $row['id'],
                'external_id' => $row['external_id'],
                'tested_at' => $row['tested_at'],
                'participant_name' => $row['participant_name'],
                'participant_dni' => $row['participant_dni'],
                'participant_age' => $row['participant_age'] !== null ? (int) $row['participant_age'] : null,
                'participant_weight_kg' => $row['participant_weight_kg'] !== null ? (float) $row['participant_weight_kg'] : null,
                'participant_comment' => $row['participant_comment'],
                'instructor_score' => $row['instructor_score'] !== null ? (int) $row['instructor_score'] : null,
                'perfil_asignado' => $row['perfil_asignado'],
                'nivel_riesgo' => $row['nivel_riesgo'],
                'estado_certificacion' => $row['estado_certificacion'],
                'requiere_reentrenamiento' => !empty($row['requiere_reentrenamiento']),
                'clutch_count' => $row['clutch_count'] !== null ? (int) $row['clutch_count'] : null,
                'clutch_total_time_s' => $row['clutch_total_time_s'] !== null ? (float) $row['clutch_total_time_s'] : null,
                'events_count' => (int) $row['events_count'],
                'total_reaction_ms' => $row['total_reaction_ms'] !== null ? (int) $row['total_reaction_ms'] : 0,
                'scoring_items_count' => (int) $row['scoring_items_count'],
            ];
        }

        return [
            'data' => $sessions,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => max(1, (int) ceil($total / $limit)),
        ];
    }

    public function getByIdOrExternal(string $sessionId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT s.id, s.external_id, s.device_session_id, s.traction_mode, s.original_session_id, s.participant_id, s.tested_at, s.participant_age, s.participant_weight_kg, s.participant_comment,
                   ss.totalScore AS instructor_score,
                   p.name AS participant_name, p.dni AS participant_dni,
                   c.count AS clutch_count, c.total_time_s AS clutch_total_time_s
            FROM sessions s
            JOIN participants p ON s.participant_id = p.id
            LEFT JOIN session_scorings ss ON s.id = ss.session_id
            LEFT JOIN clutch_metrics c ON s.id = c.session_id
            WHERE s.id = :id OR s.external_id = :external_id
        ");
        
        $idInt = ctype_digit($sessionId) ? (int)$sessionId : 0;
        
        $stmt->execute([':id' => $idInt, ':external_id' => $sessionId]);
        $session = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$session) {
            return null;
        }

        return [
            'id' => (int) $session['id'],
            'external_id' => $session['external_id'],
            'device_session_id' => $session['device_session_id'] ?? null,
            'traction_mode' => $session['traction_mode'] ?? 'Indefinido',
            'original_session_id' => $session['original_session_id'] !== null ? (int) $session['original_session_id'] : null,
            'participant_id' => $session['participant_id'] !== null ? (int) $session['participant_id'] : null,
            'tested_at' => $session['tested_at'],
            'participant_name' => $session['participant_name'],
            'participant_dni' => $session['participant_dni'],
            'participant_age' => $session['participant_age'] !== null ? (int) $session['participant_age'] : null,
            'participant_weight_kg' => $session['participant_weight_kg'] !== null ? (float) $session['participant_weight_kg'] : null,
            'participant_comment' => $session['participant_comment'],
            'instructor_score' => $session['instructor_score'] !== null ? (int) $session['instructor_score'] : null,
            'clutch_count' => $session['clutch_count'] !== null ? (int) $session['clutch_count'] : null,
            'clutch_total_time_s' => $session['clutch_total_time_s'] !== null ? (float) $session['clutch_total_time_s'] : null,
        ];
    }

    public function create(string $externalId, int $participantId, string $testedAt, ?int $age, ?float $weight, ?string $comment, string $tractionMode = 'Indefinido', ?string $deviceSessionId = null): int
    {
        // Antes traction_mode no se guardaba y toda sesión quedaba en 'Indefinido'.
        $statement = $this->pdo->prepare(
            'INSERT INTO sessions (
                 external_id, device_session_id, participant_id, tested_at, participant_age, participant_weight_kg, participant_comment, traction_mode
             ) VALUES (
                 :external_id, :device_session_id, :participant_id, :tested_at, :participant_age, :participant_weight_kg, :participant_comment, :traction_mode
             )'
        );
        $statement->execute([
            ':external_id' => $externalId,
            ':device_session_id' => $deviceSessionId,
            ':participant_id' => $participantId,
            ':tested_at' => $testedAt,
            ':participant_age' => $age,
            ':participant_weight_kg' => $weight,
            ':participant_comment' => $comment,
            ':traction_mode' => $tractionMode,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Sesión ya cargada con el mismo id del ESP32 (o null). */
    public function findByDeviceSessionId(string $deviceSessionId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT s.id, s.external_id, s.participant_id, s.tested_at, p.dni AS participant_dni,
                       (SELECT COUNT(*) FROM session_events se WHERE se.session_id = s.id) AS events_count
                FROM sessions s JOIN participants p ON p.id = s.participant_id
                WHERE s.device_session_id = :device_id';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':device_id' => $deviceSessionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Política "reemplazar": actualiza los datos que vienen del ESP32 sin tocar el scoring. */
    public function replaceFromDevice(int $id, int $participantId, string $testedAt, ?int $age, ?float $weight, ?string $comment, string $tractionMode): void
    {
        $stmt = $this->pdo->prepare('UPDATE sessions SET participant_id = :pid, tested_at = :tested_at,
                participant_age = :age, participant_weight_kg = :weight, participant_comment = :comment,
                traction_mode = :traction
            WHERE id = :id');
        $stmt->execute([
            ':pid' => $participantId, ':tested_at' => $testedAt, ':age' => $age, ':weight' => $weight,
            ':comment' => $comment, ':traction' => $tractionMode, ':id' => $id,
        ]);
    }

    public function update(int $id, ?int $age, ?float $weight, ?string $comment, ?int $instructorScore = null): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE sessions 
            SET participant_age = :age,
                participant_weight_kg = :weight,
                participant_comment = :comment
            WHERE id = :id
        ");
        $stmt->execute([
            ':id' => $id,
            ':age' => $age,
            ':weight' => $weight,
            ':comment' => $comment
        ]);
    }

    public function getByParticipant(int $participantId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT s.id, s.external_id, s.tested_at, p.name AS participant_name,
                   p.dni AS participant_dni, s.participant_age,
                   ss.totalScore AS instructor_score,
                   ss.perfil_asignado,
                   ss.nivel_riesgo,
                   ss.estado_certificacion,
                   ss.requiere_reentrenamiento,
                   (SELECT COUNT(*) FROM session_events se WHERE se.session_id = s.id AND se.is_deleted = 0) AS events_count,
                   (SELECT COUNT(*) FROM session_events se WHERE se.session_id = s.id AND se.is_deleted = 0 AND se.result = 'ACIERTO') AS aciertos_count,
                   (SELECT COUNT(*) FROM session_scoring_items si WHERE si.session_id = s.id) AS scoring_items_count
            FROM sessions s
            JOIN participants p ON p.id = s.participant_id
            LEFT JOIN session_scorings ss ON s.id = ss.session_id
            WHERE s.participant_id = :pid
            ORDER BY s.tested_at DESC
        ");
        $stmt->execute([':pid' => $participantId]);
        
        $sessions = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $sessions[] = [
                'id' => (int) $row['id'],
                'external_id' => $row['external_id'],
                'tested_at' => $row['tested_at'],
                'participant_name' => $row['participant_name'],
                'participant_dni' => $row['participant_dni'],
                'participant_age' => $row['participant_age'] !== null ? (int) $row['participant_age'] : null,
                'instructor_score' => $row['instructor_score'] !== null ? (int) $row['instructor_score'] : null,
                'perfil_asignado' => $row['perfil_asignado'],
                'nivel_riesgo' => $row['nivel_riesgo'],
                'estado_certificacion' => $row['estado_certificacion'],
                'requiere_reentrenamiento' => !empty($row['requiere_reentrenamiento']),
                'events_count' => (int) $row['events_count'],
                'aciertos_count' => (int) $row['aciertos_count'],
                'scoring_items_count' => (int) $row['scoring_items_count'],
            ];
        }
        return $sessions;
    }

    public function getOriginalSession(int $sessionId): ?array
    {
        $session = $this->getByIdOrExternal((string) $sessionId);
        if (!$session || empty($session['original_session_id'])) {
            return null;
        }

        return $this->getByIdOrExternal((string) $session['original_session_id']);
    }

    /**
     * Sesión de reentrenamiento vinculada a una sesión original (la más reciente).
     */
    public function getLinkedRetrainingSession(int $originalSessionId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT s.id, s.external_id, s.tested_at, ss.totalScore, ss.perfil_asignado
            FROM sessions s
            LEFT JOIN session_scorings ss ON ss.session_id = s.id
            WHERE s.original_session_id = :original
            ORDER BY s.tested_at DESC, s.id DESC
            LIMIT 1
        ');
        $stmt->execute([':original' => $originalSessionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getRetrainingCandidates(int $participantId, int $excludeSessionId, string $testedAt): array
    {
        $stmt = $this->pdo->prepare("
            SELECT s.id, s.external_id, s.tested_at, s.original_session_id,
                   ss.totalScore, ss.perfil_asignado, ss.nivel_riesgo, ss.estado_certificacion,
                   ss.requiere_reentrenamiento, ss.reentrenamiento_completado
            FROM sessions s
            LEFT JOIN session_scorings ss ON s.id = ss.session_id
            WHERE s.participant_id = :pid
              AND s.id != :sid
              AND s.tested_at > :tested_at
              -- Solo sesiones libres o ya vinculadas a esta misma sesión original.
              AND (s.original_session_id IS NULL OR s.original_session_id = :sid_link)
            ORDER BY s.tested_at ASC
        ");
        $stmt->execute([
            ':pid' => $participantId,
            ':sid' => $excludeSessionId,
            ':tested_at' => $testedAt,
            ':sid_link' => $excludeSessionId,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'external_id' => $r['external_id'],
            'tested_at' => $r['tested_at'],
            'original_session_id' => $r['original_session_id'] !== null ? (int) $r['original_session_id'] : null,
            'totalScore' => $r['totalScore'] !== null ? (int) $r['totalScore'] : null,
            'perfil_asignado' => $r['perfil_asignado'],
            'nivel_riesgo' => $r['nivel_riesgo'],
            'estado_certificacion' => $r['estado_certificacion'],
            'requiere_reentrenamiento' => !empty($r['requiere_reentrenamiento']),
            'reentrenamiento_completado' => !empty($r['reentrenamiento_completado']),
        ], $rows);
    }
}
