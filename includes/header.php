<?php
require_once __DIR__ . '/notifications.php';

// Create any notifications that are due, then count the unread ones for the bell
maybe_generate_notifications(db(), (int) $user['id']);
$unread = unread_count(db(), (int) $user['id']);
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= e($user['theme']) ?>" data-accent="<?= e($user['accent']) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf" content="<?= e(csrf_token()) ?>">
    <meta name="base-url" content="<?= e(BASE_URL) ?>">
    <title><?= e($pageTitle) ?> - Bloom</title>
    <link rel="stylesheet" href="<?= url('assets/css/fonts.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <?php foreach ($extraCss ?? [] as $file): ?>
        <link rel="stylesheet" href="<?= url('assets/css/' . $file) ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= url('assets/css/responsive.css') ?>">
</head>
<body>
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="backdrop" id="backdrop"></div>
<div class="page">
<?php require __DIR__ . '/navbar.php'; ?>
<main class="content">