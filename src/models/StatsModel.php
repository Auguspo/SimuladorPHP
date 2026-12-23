<?php

namespace App\Models;

use PDO;

class StatsModel extends BaseModel
{
    private const ACTIVE_PARTICIPANTS = "s.participant_id IN (SELECT id FROM participants WHERE deleted = 'N')";

    /** Umbrales configurables (/opciones → Reglas y umbrales). Antes estaban fijos acá. */
    public function getSettings(): array
    {
        $all = (new SettingsModel())->all();
        return [
            'fast_threshold_ms' => (int) $all['fast_threshold_ms'],
            'slow_threshold_ms' => (int) $all['slow_threshold_ms'],
            'max_timeout_ms' => (int) $all['max_timeout_ms'],
        ];
    }

    private function buildWhereClause(?int $participantId, ?string $fromDate, ?string $toDate, string $deletedFilter, array &$params): string
    {
        // Los conductores eliminados no cuentan en las estadísticas.
        $whereConditions = [self::ACTIVE_PARTICIPANTS];

        if ($participantId !== null) {
            $whereConditions[] = 's.participant_id = :participant_id';
            $params[':participant_id'] = $participantId;
        }
        if ($fromDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
            $whereConditions[] = 's.tested_at >= :from_date';
            $params[':from_date'] = $fromDate . ' 00:00:00';
        }
        if ($toDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
            $whereConditions[] = 's.tested_at <= :to_date';
            $params[':to_date'] = $toDate . ' 23:59:59';
        }
        if ($deletedFilter === 'N') {
            $whereConditions[] = 'se.is_deleted = 0';
        } elseif ($deletedFilter === 'Y') {
            $whereConditions[] = 'se.is_deleted = 1';
        }

        return 'WHERE ' . implode(' AND ', $whereConditions);
    }

    /**
     * Resultado del programa: nivel de riesgo de cada conductor según su último scoring
     * dentro del filtro, y el scoring promedio en % del máximo de cada sesión.
     */
    private function getRiskSummary(?int $participantId, ?string $fromDate, ?string $toDate): array
    {
        $conditions = [self::ACTIVE_PARTICIPANTS];
        $params = [];
        if ($participantId !== null) {
            $conditions[] = 's.participant_id = :participant_id';
            $params[':participant_id'] = $participantId;
        }
        if ($fromDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
            $conditions[] = 's.tested_at >= :from_date';
            $params[':from_date'] = $fromDate . ' 00:00:00';
        }
        if ($toDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
            $conditions[] = 's.tested_at <= :to_date';
            $params[':to_date'] = $toDate . ' 23:59:59';
        }
        $where = 'AND ' . implode(' AND ', $conditions);

        $scoringModel = new ScoringModel();
        $scale = $scoringModel->getScale();
        $sql = "SELECT s.id, s.participant_id, s.tested_at, ss.totalScore, ss.nivel_riesgo,
                       (SELECT COUNT(*) FROM session_scoring_items si WHERE si.session_id = s.id) AS items
                  FROM sessions s
                  JOIN session_scorings ss ON ss.session_id = s.id
                 WHERE ss.totalScore IS NOT NULL {$where}
                 ORDER BY s.tested_at DESC, s.id DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $levels = ['muy_bajo' => 0, 'bajo' => 0, 'medio' => 0, 'alto' => 0];
        $seen = [];
        $pctSum = 0.0;
        $scored = 0;
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $max = (int) $row['items'] > 0 ? $scale['valor_max'] * (int) $row['items'] : $scale['total_max'];
            if ($max > 0) {
                $pctSum += (float) $row['totalScore'] / $max * 100;
                $scored++;
            }
            // Cada conductor cuenta una vez, con su scoring más reciente
            if (!isset($seen[$row['participant_id']])) {
                $seen[$row['participant_id']] = true;
                // Scorings anteriores a los perfiles: el nivel sale del puntaje, sin guardarlo.
                $level = $row['nivel_riesgo'] ?? $scoringModel->computeProfile((int) $row['totalScore'])['nivel_riesgo'];
                if ($level !== null && isset($levels[$level])) {
                    $levels[$level]++;
                }
            }
        }

        return [
            'levels' => $levels,
            'drivers_scored' => count($seen),
            'sessions_scored' => $scored,
            'avg_score_pct' => $scored > 0 ? round($pctSum / $scored, 1) : null,
        ];
    }

    public function getStats(?int $participantId, ?string $fromDate, ?string $toDate, string $deletedFilter): array
    {
        $params = [];
        $whereClause = $this->buildWhereClause($participantId, $fromDate, $toDate, $deletedFilter, $params);

        $settings = $this->getSettings();
        $fastThreshold = $settings['fast_threshold_ms'];
        $slowThreshold = $settings['slow_threshold_ms'];

        // Un tiempo de 0 ms significa que no hubo respuesta medida: no entra en promedios,
        // récords ni rangos de velocidad, pero el evento sí cuenta para la precisión.

        // KPIs
        $stmtSessions = $this->pdo->prepare("SELECT COUNT(DISTINCT s.id) FROM sessions s JOIN session_events se ON se.session_id = s.id {$whereClause}");
        $stmtSessions->execute($params);
        $totalSessions = (int)$stmtSessions->fetchColumn();

        $stmtParticipants = $this->pdo->prepare("SELECT COUNT(DISTINCT s.participant_id) FROM sessions s JOIN session_events se ON se.session_id = s.id {$whereClause}");
        $stmtParticipants->execute($params);
        $totalParticipants = (int)$stmtParticipants->fetchColumn();

        $sqlEvents = "SELECT 
                COUNT(*) AS total_events,
                SUM(CASE WHEN se.result = 'ACIERTO' THEN 1 ELSE 0 END) AS total_aciertos,
                AVG(NULLIF(se.time_ms, 0)) AS avg_reaction_ms,
                MIN(NULLIF(se.time_ms, 0)) AS min_reaction_ms
             FROM session_events se
             JOIN sessions s ON s.id = se.session_id
             {$whereClause}";
        $stmtEvents = $this->pdo->prepare($sqlEvents);
        $stmtEvents->execute($params);
        $eventsStats = $stmtEvents->fetch(PDO::FETCH_ASSOC) ?: [];

        $sqlClutch = "SELECT 
                AVG(t.clutch_count) AS avg_clutch_count,
                AVG(t.clutch_time_s) AS avg_clutch_time_s
             FROM (
                SELECT DISTINCT cm.session_id, cm.count AS clutch_count, cm.total_time_s AS clutch_time_s
                FROM clutch_metrics cm
                JOIN sessions s ON s.id = cm.session_id
                JOIN session_events se ON se.session_id = s.id
                {$whereClause}
             ) t";
        $stmtClutch = $this->pdo->prepare($sqlClutch);
        $stmtClutch->execute($params);
        $clutchStats = $stmtClutch->fetch(PDO::FETCH_ASSOC) ?: [];

        // Stimulus Breakdown
        $sqlStimulus = "SELECT 
                se.stimulus,
                COUNT(*) AS count,
                SUM(CASE WHEN se.result = 'ACIERTO' THEN 1 ELSE 0 END) AS aciertos,
                AVG(NULLIF(se.time_ms, 0)) AS avg_ms,
                MIN(NULLIF(se.time_ms, 0)) AS min_ms
             FROM session_events se
             JOIN sessions s ON s.id = se.session_id
             {$whereClause}
             GROUP BY se.stimulus
             ORDER BY count DESC";
        $stmtStimulus = $this->pdo->prepare($sqlStimulus);
        $stmtStimulus->execute($params);
        $stimulusBreakdown = $stmtStimulus->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Leaderboard
        $sqlDrivers = "SELECT 
                p.id, p.name, p.dni,
                COUNT(DISTINCT s.id) AS sessions_count,
                AVG(NULLIF(se.time_ms, 0)) AS avg_reaction_ms,
                MIN(NULLIF(se.time_ms, 0)) AS best_reaction_ms,
                SUM(CASE WHEN se.result = 'ACIERTO' THEN 1 ELSE 0 END) * 100.0 / COUNT(se.id) AS accuracy_pct
             FROM participants p
             JOIN sessions s ON s.participant_id = p.id
             JOIN session_events se ON se.session_id = s.id
             {$whereClause}
             GROUP BY p.id, p.name, p.dni
             ORDER BY avg_reaction_ms ASC";
        $stmtDrivers = $this->pdo->prepare($sqlDrivers);
        $stmtDrivers->execute($params);
        $driverLeaderboard = $stmtDrivers->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Ordenar por tiempo efectivo = promedio ÷ precisión: así alguien rápido pero con
        // muchos errores no queda primero (400 ms con 100 % = 400; 350 ms con 50 % = 700).
        foreach ($driverLeaderboard as &$driver) {
            $acc = (float) $driver['accuracy_pct'];
            $driver['effective_ms'] = $acc > 0 && $driver['avg_reaction_ms'] !== null ? round((float) $driver['avg_reaction_ms'] / ($acc / 100), 1) : null;
        }
        unset($driver);
        usort($driverLeaderboard, function ($a, $b) {
            if ($a['effective_ms'] === null) return $b['effective_ms'] === null ? 0 : 1;
            if ($b['effective_ms'] === null) return -1;
            return $a['effective_ms'] <=> $b['effective_ms'];
        });

        // Evolución por mes (últimos 12 meses con datos)
        $sqlMonthly = "SELECT
                DATE_FORMAT(s.tested_at, '%Y-%m') AS month,
                COUNT(DISTINCT s.id) AS sessions,
                AVG(NULLIF(se.time_ms, 0)) AS avg_reaction_ms,
                SUM(CASE WHEN se.result = 'ACIERTO' THEN 1 ELSE 0 END) * 100.0 / COUNT(se.id) AS accuracy_pct
             FROM session_events se
             JOIN sessions s ON s.id = se.session_id
             {$whereClause}
             GROUP BY month
             ORDER BY month DESC
             LIMIT 12";
        $stmtMonthly = $this->pdo->prepare($sqlMonthly);
        $stmtMonthly->execute($params);
        $monthly = array_reverse($stmtMonthly->fetchAll(PDO::FETCH_ASSOC) ?: []);

        // Ranges
        $sqlRanges = "SELECT
                SUM(CASE WHEN se.time_ms > 0 AND se.time_ms < {$fastThreshold} THEN 1 ELSE 0 END) AS fast_count,
                SUM(CASE WHEN se.time_ms >= {$fastThreshold} AND se.time_ms <= {$slowThreshold} THEN 1 ELSE 0 END) AS normal_count,
                SUM(CASE WHEN se.time_ms > {$slowThreshold} THEN 1 ELSE 0 END) AS slow_count
             FROM session_events se
             JOIN sessions s ON s.id = se.session_id
             {$whereClause}";
        $stmtRanges = $this->pdo->prepare($sqlRanges);
        $stmtRanges->execute($params);
        $speedRanges = $stmtRanges->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalEvts = (int)($eventsStats['total_events'] ?? 0);
        $totalAciertos = (int)($eventsStats['total_aciertos'] ?? 0);

        return [
            'thresholds' => $settings,
            'kpis' => [
                'total_sessions' => $totalSessions,
                'total_participants' => $totalParticipants,
                'total_events' => $totalEvts,
                'accuracy_rate' => $totalEvts > 0 ? round(($totalAciertos / $totalEvts) * 100, 1) : 0,
                'avg_reaction_ms' => round((float)($eventsStats['avg_reaction_ms'] ?? 0), 1),
                'min_reaction_ms' => (int)($eventsStats['min_reaction_ms'] ?? 0),
                'avg_clutch_count' => round((float)($clutchStats['avg_clutch_count'] ?? 0), 1),
                'avg_clutch_time_s' => round((float)($clutchStats['avg_clutch_time_s'] ?? 0), 2)
            ],
            'stimulus_breakdown' => $stimulusBreakdown,
            'driver_leaderboard' => $driverLeaderboard,
            'monthly' => array_map(fn($m) => [
                'month' => $m['month'],
                'sessions' => (int) $m['sessions'],
                'avg_reaction_ms' => round((float) $m['avg_reaction_ms'], 1),
                'accuracy_pct' => round((float) $m['accuracy_pct'], 1),
            ], $monthly),
            'risk' => $this->getRiskSummary($participantId, $fromDate, $toDate),
            'speed_ranges' => [
                'fast' => (int)($speedRanges['fast_count'] ?? 0),
                'normal' => (int)($speedRanges['normal_count'] ?? 0),
                'slow' => (int)($speedRanges['slow_count'] ?? 0)
            ]
        ];
    }
}
