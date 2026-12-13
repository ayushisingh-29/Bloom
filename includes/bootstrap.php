<?php
// Loads everything a page needs and starts a secure session
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/csrf.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_name('bloom_session');
    session_set_cookie_params([
        'path'     => BASE_URL . '/',
        'httponly' => true,   // JavaScript cannot read the cookie
        'samesite' => 'Lax',
    ]);
    session_start();
}