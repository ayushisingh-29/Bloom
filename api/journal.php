<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/journal.php';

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

if ($action === 'save') {
    $mood = (string) ($_POST['mood'] ?? '');
    $content = trim((string) ($_POST['content'] ?? ''));

    if (!isset(JOURNAL_MOODS[$mood])) {
        reply(['ok' => false, 'error' => 'Choose how you feel today.'], 422);
    }
    if ($content === '' || mb_strlen($content) > 10000) {
        reply(['ok' => false, 'error' => 'Write between 1 and 10,000 characters.'], 422);
    }

    if ($id > 0) { // editing: the entry must belong to this user
        $check = $pdo->prepare('SELECT id FROM journal_entries WHERE id = ? AND user_id = ?');
        $check->execute([$id, $user['id']]);
        if (!$check->fetch()) {
            reply(['ok' => false, 'error' => 'Entry not found.'], 404);
        }
        $pdo->prepare('UPDATE journal_entries SET mood = ?, content = ? WHERE id = ? AND user_id = ?')
            ->execute([$mood, $content, $id, $user['id']]);
        reply(['ok' => true]);
    }

    // New entries are always for today, using the server's date
    try {
        $pdo->prepare('INSERT INTO journal_entries (user_id, entry_date, mood, content) VALUES (?, ?, ?, ?)')
            ->execute([$user['id'], date('Y-m-d'), $mood, $content]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? 0) === 1062) { // one entry per day
            reply(['ok' => false, 'error' => 'You already wrote today. Edit that entry instead.'], 422);
        }
        throw $error;
    }
    reply(['ok' => true]);
}

if ($action === 'delete') {
    $statement = $pdo->prepare('DELETE FROM journal_entries WHERE id = ? AND user_id = ?');
    $statement->execute([$id, $user['id']]);
    if ($statement->rowCount() === 0) {
        reply(['ok' => false, 'error' => 'Entry not found.'], 404);
    }
    reply(['ok' => true]);
}

reply(['ok' => false, 'error' => 'Unknown action.'], 400);