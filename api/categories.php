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

if (($_POST['action'] ?? '') === 'add') {
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 40) {
        reply(['ok' => false, 'error' => 'Category name must be 1 to 40 characters.'], 422);
    }
    try {
        db()->prepare('INSERT INTO task_categories (user_id, name) VALUES (?, ?)')
            ->execute([$user['id'], $name]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? 0) === 1062) {
            reply(['ok' => false, 'error' => 'You already have this category.'], 422);
        }
        throw $error;
    }
    reply(['ok' => true]);
}

reply(['ok' => false, 'error' => 'Unknown action.'], 400);