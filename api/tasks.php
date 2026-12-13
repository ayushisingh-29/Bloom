<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rewards.php';

header('Content-Type: application/json');

function reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function valid_date(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function valid_time(string $value): bool
{
    $time = DateTime::createFromFormat('H:i', $value);
    return $time && $time->format('H:i') === $value;
}

// Checks the task form and returns clean values (or stops with an error)
function read_task_form(PDO $pdo, int $userId): array
{
    $title       = trim((string) ($_POST['title'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $dueDate     = trim((string) ($_POST['due_date'] ?? ''));
    $dueTime     = trim((string) ($_POST['due_time'] ?? ''));
    $priority    = (string) ($_POST['priority'] ?? 'medium');
    $recurrence  = (string) ($_POST['recurrence'] ?? 'none');
    $categoryId  = (int) ($_POST['category_id'] ?? 0);

    if ($title === '' || mb_strlen($title) > 150) {
        reply(['ok' => false, 'error' => 'Title must be 1 to 150 characters.'], 422);
    }
    if (mb_strlen($description) > 2000) {
        reply(['ok' => false, 'error' => 'Description is too long.'], 422);
    }
    if ($dueDate !== '' && !valid_date($dueDate)) {
        reply(['ok' => false, 'error' => 'Choose a valid due date.'], 422);
    }
    if ($dueTime !== '' && !valid_time($dueTime)) {
        reply(['ok' => false, 'error' => 'Choose a valid due time.'], 422);
    }
    if ($dueTime !== '' && $dueDate === '') {
        reply(['ok' => false, 'error' => 'Add a due date to set a time.'], 422);
    }
    if (!in_array($priority, ['low', 'medium', 'high'], true)) {
        reply(['ok' => false, 'error' => 'Choose a priority.'], 422);
    }
    if (!in_array($recurrence, ['none', 'daily', 'weekly'], true)) {
        reply(['ok' => false, 'error' => 'Choose how often it repeats.'], 422);
    }
    if ($recurrence !== 'none' && $dueDate === '') {
        reply(['ok' => false, 'error' => 'Repeating tasks need a due date.'], 422);
    }
    if ($categoryId > 0) { // the category must belong to this user
        $check = $pdo->prepare('SELECT id FROM task_categories WHERE id = ? AND user_id = ?');
        $check->execute([$categoryId, $userId]);
        if (!$check->fetch()) {
            reply(['ok' => false, 'error' => 'Choose a valid category.'], 422);
        }
    }

    return [
        'category_id' => $categoryId > 0 ? $categoryId : null,
        'title'       => $title,
        'description' => $description !== '' ? $description : null,
        'due_date'    => $dueDate !== '' ? $dueDate : null,
        'due_time'    => $dueTime !== '' ? $dueTime : null,
        'priority'    => $priority,
        'recurrence'  => $recurrence,
    ];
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
    $f = read_task_form($pdo, (int) $user['id']);
    // All repeats of one task share a series ID
    $series = $f['recurrence'] !== 'none' ? bin2hex(random_bytes(16)) : null;

    $pdo->prepare(
        'INSERT INTO tasks (user_id, category_id, title, description, due_date, due_time,
                            priority, recurrence, series_id, occurrence_date)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $user['id'], $f['category_id'], $f['title'], $f['description'], $f['due_date'],
        $f['due_time'], $f['priority'], $f['recurrence'], $series, $series ? $f['due_date'] : null,
    ]);
    reply(['ok' => true]);
}

if ($action === 'edit') {
    $f = read_task_form($pdo, (int) $user['id']);

    $existing = $pdo->prepare('SELECT series_id FROM tasks WHERE id = ? AND user_id = ?');
    $existing->execute([$id, $user['id']]);
    $row = $existing->fetch();
    if (!$row) {
        reply(['ok' => false, 'error' => 'Task not found.'], 404);
    }

    if ($f['recurrence'] === 'none') {
        $series = null;
    } else {
        $series = $row['series_id'] ?: bin2hex(random_bytes(16));
    }

    try {
        $pdo->prepare(
            'UPDATE tasks SET category_id = ?, title = ?, description = ?, due_date = ?, due_time = ?,
                              priority = ?, recurrence = ?, series_id = ?, occurrence_date = ?
             WHERE id = ? AND user_id = ?'
        )->execute([
            $f['category_id'], $f['title'], $f['description'], $f['due_date'], $f['due_time'],
            $f['priority'], $f['recurrence'], $series, $series ? $f['due_date'] : null,
            $id, $user['id'],
        ]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? 0) === 1062) {
            reply(['ok' => false, 'error' => 'This repeating task already has an entry on that date.'], 422);
        }
        throw $error;
    }
    reply(['ok' => true]);
}

if ($action === 'toggle') {
    $statement = $pdo->prepare(
        'SELECT status, recurrence, series_id, occurrence_date, due_date, due_time, title, description,
                priority, category_id, sort_order, next_generated
         FROM tasks WHERE id = ? AND user_id = ?'
    );
    $statement->execute([$id, $user['id']]);
    $task = $statement->fetch();
    if (!$task) {
        reply(['ok' => false, 'error' => 'Task not found.'], 404);
    }

    if ($task['status'] === 'completed') {
        $pdo->prepare("UPDATE tasks SET status = 'pending', completed_at = NULL WHERE id = ? AND user_id = ?")
            ->execute([$id, $user['id']]);
        reply(['ok' => true, 'status' => 'pending', 'points' => 0, 'next' => null]);
    }

    $pdo->beginTransaction();
    $pdo->prepare("UPDATE tasks SET status = 'completed', completed_at = NOW() WHERE id = ? AND user_id = ?")
        ->execute([$id, $user['id']]);
    $points = award_points((int) $user['id'], 'task', 'task:' . $id);

    $nextDate = null;
    $base = $task['occurrence_date'] ?: $task['due_date'];

    if ($task['recurrence'] !== 'none' && $task['series_id'] && $base) {
        // Claim the right to create the next one. Only one request can win this.
        $claim = $pdo->prepare(
            'UPDATE tasks SET next_generated = 1 WHERE id = ? AND user_id = ? AND next_generated = 0'
        );
        $claim->execute([$id, $user['id']]);

        if ($claim->rowCount() === 1) {
            // Next date: one step after the old date, skipping any dates already in the past
            $step = new DateInterval($task['recurrence'] === 'daily' ? 'P1D' : 'P7D');
            $next = (new DateTime($base))->add($step);
            $today = new DateTime('today');
            while ($next < $today) {
                $next->add($step);
            }
            $nextString = $next->format('Y-m-d');

            $insert = $pdo->prepare(
                'INSERT IGNORE INTO tasks (user_id, category_id, title, description, due_date, due_time,
                                           priority, sort_order, recurrence, series_id, occurrence_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $user['id'], $task['category_id'], $task['title'], $task['description'], $nextString,
                $task['due_time'], $task['priority'], $task['sort_order'], $task['recurrence'],
                $task['series_id'], $nextString,
            ]);

            if ($insert->rowCount() === 1) {
                $newId = (int) $pdo->lastInsertId();
                $pdo->prepare(
                    'INSERT INTO subtasks (task_id, title, sort_order)
                     SELECT ?, title, sort_order FROM subtasks WHERE task_id = ?'
                )->execute([$newId, $id]);
                $nextDate = $next->format('j M');
            }
        }
    }
    $pdo->commit();

    reply(['ok' => true, 'status' => 'completed', 'points' => $points, 'next' => $nextDate]);
}

if ($action === 'delete') {
    $statement = $pdo->prepare('DELETE FROM tasks WHERE id = ? AND user_id = ?');
    $statement->execute([$id, $user['id']]);
    if ($statement->rowCount() === 0) {
        reply(['ok' => false, 'error' => 'Task not found.'], 404);
    }
    reply(['ok' => true]);
}

reply(['ok' => false, 'error' => 'Unknown action.'], 400);