<?php
require_once __DIR__ . '/../includes/auth.php';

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
$action = $_POST['action'] ?? '';
$id = (int) ($_POST['id'] ?? 0);

if ($action === 'add') {
    $taskId = (int) ($_POST['task_id'] ?? 0);
    $title = trim((string) ($_POST['title'] ?? ''));

    if ($title === '' || mb_strlen($title) > 150) {
        reply(['ok' => false, 'error' => 'Subtask must be 1 to 150 characters.'], 422);
    }

    // The task must belong to this user
    $check = $pdo->prepare('SELECT id FROM tasks WHERE id = ? AND user_id = ?');
    $check->execute([$taskId, $user['id']]);
    if (!$check->fetch()) {
        reply(['ok' => false, 'error' => 'Task not found.'], 404);
    }

    $count = $pdo->prepare('SELECT COUNT(*) FROM subtasks WHERE task_id = ?');
    $count->execute([$taskId]);
    if ((int) $count->fetchColumn() >= 30) {
        reply(['ok' => false, 'error' => 'A task can have up to 30 subtasks.'], 422);
    }

    $pdo->prepare('INSERT INTO subtasks (task_id, title, sort_order) VALUES (?, ?, ?)')
        ->execute([$taskId, $title, (int) $count->fetchColumn() + 1]);
    reply(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
}

if ($action === 'toggle') {
    $pdo->prepare(
        'UPDATE subtasks s JOIN tasks t ON t.id = s.task_id
         SET s.is_done = 1 - s.is_done
         WHERE s.id = ? AND t.user_id = ?'
    )->execute([$id, $user['id']]);

    $statement = $pdo->prepare(
        'SELECT s.is_done FROM subtasks s JOIN tasks t ON t.id = s.task_id
         WHERE s.id = ? AND t.user_id = ?'
    );
    $statement->execute([$id, $user['id']]);
    $row = $statement->fetch();
    if (!$row) {
        reply(['ok' => false, 'error' => 'Subtask not found.'], 404);
    }
    reply(['ok' => true, 'done' => (bool) $row['is_done']]);
}

if ($action === 'delete') {
    $statement = $pdo->prepare(
        'DELETE s FROM subtasks s JOIN tasks t ON t.id = s.task_id
         WHERE s.id = ? AND t.user_id = ?'
    );
    $statement->execute([$id, $user['id']]);
    if ($statement->rowCount() === 0) {
        reply(['ok' => false, 'error' => 'Subtask not found.'], 404);
    }
    reply(['ok' => true]);
}

reply(['ok' => false, 'error' => 'Unknown action.'], 400);