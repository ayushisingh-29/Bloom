<?php
function add_notification(PDO $pdo, int $userId, string $type, string $title, string $message,
                          ?string $link, string $key, ?string $createdAt = null): void
{
    $message = mb_substr($message, 0, 250);
    if ($createdAt === null) {
        $pdo->prepare(
            'INSERT IGNORE INTO notifications (user_id, type, title, message, link, dedupe_key)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$userId, $type, $title, $message, $link, $key]);
    } else {
        $pdo->prepare(
            'INSERT IGNORE INTO notifications (user_id, type, title, message, link, dedupe_key, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$userId, $type, $title, $message, $link, $key, $createdAt]);
    }
}

// Creates any notifications that are due. The UNIQUE (user_id, dedupe_key) rule stops repeats.
function generate_notifications(PDO $pdo, int $userId): void
{
    $setting = $pdo->prepare('SELECT notify_tasks, notify_habits, notify_rewards FROM user_settings WHERE user_id = ?');
    $setting->execute([$userId]);
    $prefs = $setting->fetch() ?: ['notify_tasks' => 1, 'notify_habits' => 1, 'notify_rewards' => 1];

    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    if ((int) $prefs['notify_tasks'] === 1) {
        $overdue = $pdo->prepare(
            "SELECT id, title, due_date FROM tasks
             WHERE user_id = ? AND status = 'pending' AND due_date < ? ORDER BY due_date DESC LIMIT 20"
        );
        $overdue->execute([$userId, $today]);
        foreach ($overdue->fetchAll() as $task) {
            add_notification($pdo, $userId, 'overdue', 'Task overdue',
                $task['title'] . ' was due ' . date('j M', strtotime($task['due_date'])) . '.',
                'tasks/?filter=overdue', 'overdue:' . $task['id']);
        }

        $soon = $pdo->prepare(
            "SELECT id, title, due_date FROM tasks
             WHERE user_id = ? AND status = 'pending' AND due_date BETWEEN ? AND ? ORDER BY due_date LIMIT 20"
        );
        $soon->execute([$userId, $today, $tomorrow]);
        foreach ($soon->fetchAll() as $task) {
            add_notification($pdo, $userId, 'due', $task['due_date'] === $today ? 'Due today' : 'Due tomorrow',
                $task['title'], 'calendar/?view=day&date=' . $task['due_date'],
                'due:' . $task['id'] . ':' . $task['due_date']);
        }
    }

    if ((int) $prefs['notify_habits'] === 1 && (int) date('G') >= 18) {
        $left = $pdo->prepare(
            'SELECT COUNT(*) FROM habits h WHERE h.user_id = ? AND NOT EXISTS
             (SELECT 1 FROM habit_completions c WHERE c.habit_id = h.id AND c.completed_on = ?)'
        );
        $left->execute([$userId, $today]);
        $count = (int) $left->fetchColumn();
        if ($count > 0) {
            add_notification($pdo, $userId, 'habit', 'Habits still to do',
                $count . ($count === 1 ? ' habit is' : ' habits are') . ' waiting for today.',
                'habits/', 'habit:' . $today);
        }
    }

    if ((int) $prefs['notify_rewards'] === 1) { // focus completions count as rewards
        $focus = $pdo->prepare(
            "SELECT id, planned_minutes, completed_at FROM focus_sessions
             WHERE user_id = ? AND session_type = 'focus' AND status = 'completed' AND completed_at >= ?
             ORDER BY id DESC LIMIT 10"
        );
        $focus->execute([$userId, date('Y-m-d H:i:s', strtotime('-1 day'))]);
        foreach ($focus->fetchAll() as $session) {
            add_notification($pdo, $userId, 'focus', 'Focus session complete',
                $session['planned_minutes'] . ' minutes of focus finished.', 'focus/',
                'focus:' . $session['id'], $session['completed_at']);
        }
    }
}

// Runs the checks at most once every 30 seconds per login session
function maybe_generate_notifications(PDO $pdo, int $userId): void
{
    if (time() - (int) ($_SESSION['notify_checked'] ?? 0) < 30) {
        return;
    }
    $_SESSION['notify_checked'] = time();
    generate_notifications($pdo, $userId);
}

function unread_count(PDO $pdo, int $userId): int
{
    $statement = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $statement->execute([$userId]);
    return (int) $statement->fetchColumn();
}

function time_ago(string $datetime): string
{
    $seconds = time() - strtotime($datetime);
    if ($seconds < 60) return 'Just now';
    if ($seconds < 3600) return intdiv($seconds, 60) . ' min ago';
    if ($seconds < 86400) {
        $hours = intdiv($seconds, 3600);
        return $hours . ' hour' . ($hours === 1 ? '' : 's') . ' ago';
    }
    return date('j M, g:i A', strtotime($datetime));
}