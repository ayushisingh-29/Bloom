<?php
require_once __DIR__ . '/includes/bootstrap.php';

$errors = [];
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm'] ?? '');

    if (!csrf_valid()) {
        $errors[] = 'Your form expired. Please try again.';
    }
    if (mb_strlen($username) < 2 || mb_strlen($username) > 50) {
        $errors[] = 'Name must be 2 to 50 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 8 || strlen($password) > 72) {
        $errors[] = 'Password must be 8 to 72 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction(); // save everything, or nothing

            $pdo->prepare('INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)')
                ->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();

            $pdo->prepare('INSERT INTO user_settings (user_id) VALUES (?)')
                ->execute([$userId]);

            $category = $pdo->prepare('INSERT INTO task_categories (user_id, name) VALUES (?, ?)');
            foreach (['Study', 'Work', 'Personal', 'Health', 'Shopping', 'Other'] as $name) {
                $category->execute([$userId, $name]);
            }

            $pdo->commit();
            $_SESSION['flash'] = 'Account created. Please log in.';
            header('Location: ' . url('login.php'));
            exit;
        } catch (PDOException $error) {
            $pdo->rollBack();
            if (($error->errorInfo[1] ?? 0) !== 1062) { // 1062 = duplicate value
                throw $error;
            }
            $errors[] = 'An account with this email already exists.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create account - Bloom</title>
    <script>
        try { document.documentElement.dataset.theme = localStorage.getItem('bloom-theme') || 'light'; } catch (e) {}
    </script>
    <link rel="stylesheet" href="<?= url('assets/css/fonts.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/auth.css') ?>">
</head>
<body class="auth">
<main class="card auth-card">
    <h1>Join Bloom</h1>
    <p class="muted">Small steps. Beautiful growth.</p>

    <?php foreach ($errors as $message): ?>
        <p class="message error" role="alert"><?= e($message) ?></p>
    <?php endforeach; ?>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label>Name
            <input type="text" name="username" value="<?= e($username) ?>" required maxlength="50">
        </label>
        <label>Email
            <input type="email" name="email" value="<?= e($email) ?>" required maxlength="190">
        </label>
        <label>Password (at least 8 characters)
            <input type="password" name="password" required minlength="8" maxlength="72">
        </label>
        <label>Confirm password
            <input type="password" name="confirm" required minlength="8" maxlength="72">
        </label>
        <label class="check"><input type="checkbox" id="showPassword"> Show password</label>
        <button class="button" type="submit">Create account</button>
    </form>
    <p class="auth-link muted">Already have an account? <a href="<?= url('login.php') ?>">Log in</a></p>
</main>
<script src="<?= url('assets/js/auth.js') ?>"></script>
</body>
</html>