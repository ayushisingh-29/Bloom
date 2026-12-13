<?php
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please log in again.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid request.']);
    exit;
}

$theme = $_POST['theme'] ?? '';
if (!in_array($theme, ['light', 'dark'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unknown theme.']);
    exit;
}

db()->prepare(
    'INSERT INTO user_settings (user_id, theme) VALUES (?, ?)
     ON DUPLICATE KEY UPDATE theme = VALUES(theme)'
)->execute([$user['id'], $theme]);

echo json_encode(['ok' => true]);