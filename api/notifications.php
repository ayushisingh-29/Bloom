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

if ($action === 'read') {
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')
        ->execute([(int) ($_POST['id'] ?? 0), $user['id']]);
    reply(['ok' => true]);
}

if ($action === 'read_all') {
    $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')
        ->execute([$user['id']]);
    reply(['ok' => true]);
}

reply(['ok' => false, 'error' => 'Unknown action.'], 400);