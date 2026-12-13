<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Only a POST request with a valid token can log out
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
    $_SESSION = [];
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => BASE_URL . '/']);
    session_destroy();
}

header('Location: ' . url('login.php'));
exit;