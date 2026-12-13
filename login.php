<?php
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    header('Location: ' . url('dashboard.php'));
    exit;
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_valid()) {
        $errors[] = 'Your form expired. Please try again.';
    } else {
        $statement = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $statement->execute([$email]);
        $found = $statement->fetch();

        // Always run one password check, so timing does not reveal if the email exists
        $hash = $found['password_hash'] ?? password_hash('bloom-placeholder', PASSWORD_DEFAULT);
        $passwordOk = password_verify($password, $hash);

        if ($found && $passwordOk) {
            log_in_user((int) $found['id']);
            header('Location: ' . url('dashboard.php'));
            exit;
        }
        $errors[] = 'Incorrect email or password.';
    }
}

$success = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in - Bloom</title>
    <script>
        try { document.documentElement.dataset.theme = localStorage.getItem('bloom-theme') || 'light'; } catch (e) {}
    </script>
    <link rel="stylesheet" href="<?= url('assets/css/fonts.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
    <link rel="stylesheet" href="<?= url('assets/css/auth.css') ?>">
</head>
<body class="auth">
<main class="card auth-card">
    <h1>Welcome back</h1>
    <p class="muted">Small steps. Beautiful growth.</p>

    <?php if ($success): ?>
        <p class="message success" role="status"><?= e($success) ?></p>
    <?php endif; ?>
    <?php foreach ($errors as $message): ?>
        <p class="message error" role="alert"><?= e($message) ?></p>
    <?php endforeach; ?>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label>Email
            <input type="email" name="email" value="<?= e($email) ?>" required maxlength="190">
        </label>
        <label>Password
            <input type="password" name="password" required maxlength="72">
        </label>
        <label class="check"><input type="checkbox" id="showPassword"> Show password</label>
        <button class="button" type="submit">Log in</button>
    </form>
    <p class="auth-link muted">New here? <a href="<?= url('register.php') ?>">Create an account</a></p>
</main>
<script src="<?= url('assets/js/auth.js') ?>"></script>
</body>
</html>