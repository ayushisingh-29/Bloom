<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rewards.php';
require_once __DIR__ . '/../includes/streaks.php';

header('Content-Type: application/json');

function reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Checks the habit form and returns clean values (or stops with an error)
function read_habit_form(): array
{
    $name  = trim((string) ($_POST['name'] ?? ''));
    $icon  = (string) ($_POST['icon'] ?? '');
    $color = (string) ($_POST['color'] ?? '');

    if ($name === '' || mb_strlen($name) > 80) {
        reply(['ok' => false, 'error' => 'Habit name must be 1 to 80 characters.'], 422);
    }
    if (!in_array($icon, HABIT_ICONS, true)) {
        reply(['ok' => false, 'error' => 'Choose an icon.'], 422);
    }
    if (!in_array($color, HABIT_COLORS, true)) {
        reply(['ok' => false, 'error' => 'Choose a colour.'], 422);
    }
    return [$name, $icon, $color];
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
    [$name, $icon, $color] = read_habit_form();

    $count = $pdo->prepare('SELECT COUNT(*) FROM habits WHERE user_id = ?');
    $count->execute([$user['id']]);
    if ((int) $count->fetchColumn() >= 30) {
        reply(['ok' => false, 'error' => 'You can have up to 30 habits.'], 422);
    }

    $pdo->prepare('INSERT INTO habits (user_id, name, icon, color) VALUES (?, ?, ?, ?)')
        ->execute([$user['id'], $name, $icon, $color]);
    reply(['ok' => true]);
}

// Every other action works on one habit, which must belong to this user
$owned = $pdo->prepare('SELECT id FROM habits WHERE id = ? AND user_id = ?');
$owned->execute([$id, $user['id']]);
if (!$owned->fetch()) {
    reply(['ok' => false, 'error' => 'Habit not found.'], 404);
}

if ($action === 'edit') {
    [$name, $icon, $color] = read_habit_form();
    $pdo->prepare('UPDATE habits SET name = ?, icon = ?, color = ? WHERE id = ? AND user_id = ?')
        ->execute([$name, $icon, $color, $id, $user['id']]);
    reply(['ok' => true]);
}

if ($action === 'complete') {
    $today = date('Y-m-d'); // always the server's date, never the browser's

    // The UNIQUE (habit_id, completed_on) rule blocks a second record for the same day
    $insert = $pdo->prepare('INSERT IGNORE INTO habit_completions (habit_id, user_id, completed_on) VALUES (?, ?, ?)');
    $insert->execute([$id, $user['id'], $today]);

    $points = 0;
    if ($insert->rowCount() === 1) {
        $points = award_points((int) $user['id'], 'habit', 'habit:' . $id . ':' . $today);
    }
    reply(['ok' => true, 'points' => $points]);
}

if ($action === 'undo') {
    $pdo->prepare('DELETE FROM habit_completions WHERE habit_id = ? AND user_id = ? AND completed_on = ?')
        ->execute([$id, $user['id'], date('Y-m-d')]);
    reply(['ok' => true]);
}

if ($action === 'delete') {
    $pdo->prepare('DELETE FROM habits WHERE id = ? AND user_id = ?')->execute([$id, $user['id']]);
    reply(['ok' => true]);
}

reply(['ok' => false, 'error' => 'Unknown action.'], 400);