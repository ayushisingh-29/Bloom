<?php
// Length of each session type, in minutes (decided here, never by the browser)
const FOCUS_MINUTES = ['focus' => 25, 'short_break' => 5, 'long_break' => 15];

// The session that is running or paused right now, with its remaining seconds
function focus_state(PDO $pdo, int $userId): ?array
{
    $statement = $pdo->prepare(
        "SELECT f.id, f.session_type, f.planned_minutes, f.status, t.title AS task,
                CAST(f.planned_minutes AS SIGNED) * 60
                - (TIMESTAMPDIFF(SECOND, f.started_at, IF(f.status = 'paused', f.paused_at, NOW()))
                   - CAST(f.paused_seconds AS SIGNED)) AS remaining
         FROM focus_sessions f LEFT JOIN tasks t ON t.id = f.task_id
         WHERE f.user_id = ? AND f.status IN ('running', 'paused')
         ORDER BY f.id DESC LIMIT 1"
    );
    $statement->execute([$userId]);
    $row = $statement->fetch();
    if (!$row) {
        return null;
    }
    return [
        'id'        => (int) $row['id'],
        'type'      => $row['session_type'],
        'minutes'   => (int) $row['planned_minutes'],
        'status'    => $row['status'],
        'remaining' => max(0, (int) $row['remaining']),
        'task'      => $row['task'],
    ];
}

// Completed focus sessions: count and minutes, for today and for all time
function focus_stats(PDO $pdo, int $userId, string $today): array
{
    $statement = $pdo->prepare(
        "SELECT
            COALESCE(SUM(DATE(completed_at) = ?), 0) AS sessions_today,
            COALESCE(SUM(IF(DATE(completed_at) = ?, planned_minutes, 0)), 0) AS minutes_today,
            COALESCE(SUM(planned_minutes), 0) AS minutes_total
         FROM focus_sessions
         WHERE user_id = ? AND session_type = 'focus' AND status = 'completed'"
    );
    $statement->execute([$today, $today, $userId]);
    $row = $statement->fetch();

    return [
        'sessions_today' => (int) $row['sessions_today'],
        'minutes_today'  => (int) $row['minutes_today'],
        'minutes_total'  => (int) $row['minutes_total'],
    ];
}