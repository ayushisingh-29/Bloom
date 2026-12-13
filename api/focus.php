<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rewards.php';
require_once __DIR__ . '/../includes/focus.php';

header('Content-Type: application/json');

function reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

$user = current_user();
if (!$user) {
    reply(['ok' => false, 'error' => 'Please log in again.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    reply(['ok' => false, 'error' => 'Invalid request.'], 403);
}

$pdo = db();
$userId = (int) $user['id'];
$action = $_POST['action'] ?? '';
$id = (int) ($_POST['id'] ?? 0);

if ($action === 'start') {
    $type = (string) ($_POST['type'] ?? '');
    if (!isset(FOCUS_MINUTES[$type])) {
        reply(['ok' => false, 'error' => 'Choose a session type.'], 422);
    }

    $existing = focus_state($pdo, $userId);
    if ($existing) {
        reply(['ok' => false, 'error' => 'A session is already active.', 'state' => $existing], 409);
    }

    $taskId = $type === 'focus' ? (int) ($_POST['task_id'] ?? 0) : 0;
    if ($taskId > 0) { // the task must belong to this user
        $check = $pdo->prepare('SELECT id FROM tasks WHERE id = ? AND user_id = ?');
        $check->execute([$taskId, $userId]);
        if (!$check->fetch()) {
            reply(['ok' => false, 'error' => 'Choose a valid task.'], 422);
        }
    }

    $pdo->prepare(
        'INSERT INTO focus_sessions (user_id, task_id, session_type, planned_minutes, started_at)
         VALUES (?, ?, ?, ?, NOW())'
    )->execute([$userId, $taskId > 0 ? $taskId : null, $type, FOCUS_MINUTES[$type]]);

    reply(['ok' => true, 'state' => focus_state($pdo, $userId)]);
}

if ($action === 'pause') {
    $statement = $pdo->prepare(
        "UPDATE focus_sessions SET status = 'paused', paused_at = NOW()
         WHERE id = ? AND user_id = ? AND status = 'running'"
    );
    $statement->execute([$id, $userId]);
    if ($statement->rowCount() === 0) {
        reply(['ok' => false, 'error' => 'This session is not running.', 'state' => focus_state($pdo, $userId)], 409);
    }
    reply(['ok' => true, 'state' => focus_state($pdo, $userId)]);
}

if ($action === 'resume') {
    $statement = $pdo->prepare(
        "UPDATE focus_sessions
         SET status = 'running', paused_seconds = paused_seconds + TIMESTAMPDIFF(SECOND, paused_at, NOW()), paused_at = NULL
         WHERE id = ? AND user_id = ? AND status = 'paused'"
    );
    $statement->execute([$id, $userId]);
    if ($statement->rowCount() === 0) {
        reply(['ok' => false, 'error' => 'This session is not paused.', 'state' => focus_state($pdo, $userId)], 409);
    }
    reply(['ok' => true, 'state' => focus_state($pdo, $userId)]);
}

if ($action === 'cancel') {
    $pdo->prepare(
        "UPDATE focus_sessions SET status = 'cancelled'
         WHERE id = ? AND user_id = ? AND status IN ('running', 'paused')"
    )->execute([$id, $userId]);
    reply(['ok' => true, 'state' => null]);
}

if ($action === 'complete') {
    $pdo->beginTransaction();

    // Lock the row so two tabs cannot complete the same session twice
    $statement = $pdo->prepare(
        "SELECT status, session_type, planned_minutes,
                TIMESTAMPDIFF(SECOND, started_at, NOW()) - CAST(paused_seconds AS SIGNED) AS elapsed
         FROM focus_sessions WHERE id = ? AND user_id = ? FOR UPDATE"
    );
    $statement->execute([$id, $userId]);
    $session = $statement->fetch();

    if (!$session) {
        $pdo->rollBack();
        reply(['ok' => false, 'error' => 'Session not found.'], 404);
    }
    if ($session['status'] === 'completed') { // already counted: no second reward
        $pdo->commit();
        reply(['ok' => true, 'points' => 0, 'stats' => focus_stats($pdo, $userId, date('Y-m-d'))]);
    }
    if ($session['status'] !== 'running') {
        $pdo->rollBack();
        reply(['ok' => false, 'error' => 'This session is not running.', 'state' => focus_state($pdo, $userId)], 409);
    }

    // The server decides whether the full time has really passed (2 seconds of leeway)
    $needed = (int) $session['planned_minutes'] * 60;
    $elapsed = (int) $session['elapsed'];
    if ($elapsed < $needed - 2) {
        $pdo->rollBack();
        reply(['ok' => false, 'error' => 'The timer has not finished yet.', 'remaining' => $needed - $elapsed], 409);
    }

    $pdo->prepare("UPDATE focus_sessions SET status = 'completed', completed_at = NOW() WHERE id = ? AND user_id = ?")
        ->execute([$id, $userId]);

    $points = 0;
    if ($session['session_type'] === 'focus') {
        $points = award_points($userId, 'focus', 'focus:' . $id);
    }
    $pdo->commit();

    reply(['ok' => true, 'points' => $points, 'stats' => focus_stats($pdo, $userId, date('Y-m-d'))]);
}

reply(['ok' => false, 'error' => 'Unknown action.'], 400);