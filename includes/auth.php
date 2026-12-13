<?php
require_once __DIR__ . '/bootstrap.php';

// Returns the logged-in user (with their saved theme and accent), or null
function current_user(): ?array
{
    static $user = false;

    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $statement = db()->prepare(
                'SELECT u.id, u.username, u.email, COALESCE(s.theme, \'light\') AS theme,
                        COALESCE(s.accent_color, \'pink\') AS accent
                 FROM users u LEFT JOIN user_settings s ON s.user_id = u.id
                 WHERE u.id = ?'
            );
            $statement->execute([(int) $_SESSION['user_id']]);
            $user = $statement->fetch() ?: null;
        }
    }
    return $user;
}

// Put this at the top of every private page
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: ' . url('login.php'));
        exit;
    }
    return $user;
}

function log_in_user(int $userId): void
{
    session_regenerate_id(true); // new session ID stops session fixation
    $_SESSION['user_id'] = $userId;
}