<?php

namespace App\Models;

use PDO;

class ClutchModel extends BaseModel
{
    public function create(int $sessionId, int $count, float $totalTimeS): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO clutch_metrics (session_id, count, total_time_s)
             VALUES (:session_id, :count, :total_time_s)'
        );
        $statement->execute([
            ':session_id' => $sessionId,
            ':count' => $count,
            ':total_time_s' => $totalTimeS,
        ]);
    }

    public function createByMode(int $sessionId, string $mode, int $count, float $totalTimeS): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO clutch_metrics_by_mode (session_id, traction_mode, count, total_time_s)
             VALUES (:session_id, :mode, :count, :total)
             ON DUPLICATE KEY UPDATE count = VALUES(count), total_time_s = VALUES(total_time_s)'
        );
        $stmt->execute([':session_id' => $sessionId, ':mode' => $mode, ':count' => $count, ':total' => $totalTimeS]);
    }

    public function deleteBySession(int $sessionId): void
    {
        $this->pdo->prepare('DELETE FROM clutch_metrics WHERE session_id = :id')->execute([':id' => $sessionId]);
        $this->pdo->prepare('DELETE FROM clutch_metrics_by_mode WHERE session_id = :id')->execute([':id' => $sessionId]);
    }

    /** @return array<string, array{count:int,total_time_s:float}> */
    public function getByModeForSession(int $sessionId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT traction_mode, count, total_time_s FROM clutch_metrics_by_mode WHERE session_id = :id ORDER BY FIELD(traction_mode, \'2H\', \'4H\', \'4L\', \'Indefinido\')');
            $stmt->execute([':id' => $sessionId]);
            $out = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $out[$row['traction_mode']] = ['count' => (int) $row['count'], 'total_time_s' => (float) $row['total_time_s']];
            }
            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function getBySession(int $sessionId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT count, total_time_s FROM clutch_metrics WHERE session_id = :id');
        $stmt->execute([':id' => $sessionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) return null;

        return [
            'count' => (int) $row['count'],
            'total_time_s' => (float) $row['total_time_s']
        ];
    }
}
