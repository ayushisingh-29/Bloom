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

// The browser sends task IDs in their new order, like "12,7,9"
$parts = explode(',', (string) ($_POST['ids'] ?? ''));
$ids = [];
foreach ($parts as $part) {
    if (!ctype_digit($part) || $part === '0') {
        reply(['ok' => false, 'error' => 'Invalid order.'], 422);
    }
    $ids[] = (int) $part;
}
if (!$ids || count($ids) > 500 || count($ids) !== count(array_unique($ids))) {
    reply(['ok' => false, 'error' => 'Invalid order.'], 422);
}

$pdo = db();

// Every task must belong to this user
$marks = implode(',', array_fill(0, count($ids), '?'));
$check = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND id IN ($marks)");
$check->execute([$user['id'], ...$ids]);
if ((int) $check->fetchColumn() !== count($ids)) {
    reply(['ok' => false, 'error' => 'Task not found.'], 404);
}

$pdo->beginTransaction();
$update = $pdo->prepare('UPDATE tasks SET sort_order = ? WHERE id = ? AND user_id = ?');
foreach ($ids as $position => $taskId) {
    $update->execute([$position + 1, $taskId, $user['id']]);
}
$pdo->commit();

reply(['ok' => true]);