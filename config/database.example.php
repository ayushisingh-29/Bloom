<?php
require_once __DIR__ . '/config.php';

// Default XAMPP login (suitable for your own computer only)
const DB_HOST = '127.0.0.1';
const DB_PORT = '3306';
const DB_NAME = 'bloom_db';
const DB_USER = 'root';
const DB_PASS = '';

// Returns one shared database connection
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT
             . ';dbname=' . DB_NAME . ';charset=utf8mb4';

        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Make the database use the same time zone as PHP
        $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
    }

    return $pdo;
}