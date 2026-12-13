<?php
require_once __DIR__ . '/../includes/auth.php';

const ACCENTS = ['pink' => 'Pink', 'lavender' => 'Lavender', 'green' => 'Green', 'blue' => 'Blue'];

$user = require_login();
$pdo = db();
$errors = ['profile' => [], 'password' => [], 'prefs' => []];
$username = $user['username'];
$email = $user['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!csrf_valid()) {
        $errors['profile'][] = 'Your form expired. Please try again.';
    } elseif ($action === 'profile') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $email    = strtolower(trim((string) ($_POST['email'] ?? '')));

        if (mb_strlen($username) < 2 || mb_strlen($username) > 50) {
            $errors['profile'][] = 'Name must be 2 to 50 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors['profile'][] = 'Enter a valid email address.';
        }
        if (!$errors['profile']) {
            try {
                $pdo->prepare('UPDATE users SET username = ?, email = ? WHERE id = ?')
                    ->execute([$username, $email, $user['id']]);
                $_SESSION['flash'] = 'Profile saved.';
                header('Location: ' . url('settings/'));
                exit;
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? 0) !== 1062) {
                    throw $error;
                }
                $errors['profile'][] = 'Another account already uses this email.';
            }
        }
    } elseif ($action === 'password') {
        $current = (string) ($_POST['current'] ?? '');
        $new     = (string) ($_POST['new'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');

        $statement = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $statement->execute([$user['id']]);

        if (!password_verify($current, (string) $statement->fetchColumn())) {
            $errors['password'][] = 'Your current password is incorrect.';
        }
        if (strlen($new) < 8 || strlen($new) > 72) {
            $errors['password'][] = 'New password must be 8 to 72 characters.';
        }
        if ($new !== $confirm) {
            $errors['password'][] = 'New passwords do not match.';
        }
        if (!$errors['password']) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            $_SESSION['flash'] = 'Password changed.';
            header('Location: ' . url('settings/'));
            exit;
        }
    } elseif ($action === 'preferences') {
        $accent = (string) ($_POST['accent'] ?? '');
        if (!isset(ACCENTS[$accent])) {
            $errors['prefs'][] = 'Choose one of the accent colours.';
        } else {
            // An unticked box is simply missing from the form, so isset() tells us the choice
            $pdo->prepare(
                'INSERT INTO user_settings (user_id, accent_color, notify_tasks, notify_habits, notify_rewards)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE accent_color = VALUES(accent_color), notify_tasks = VALUES(notify_tasks),
                                         notify_habits = VALUES(notify_habits), notify_rewards = VALUES(notify_rewards)'
            )->execute([
                $user['id'], $accent,
                isset($_POST['notify_tasks']) ? 1 : 0,
                isset($_POST['notify_habits']) ? 1 : 0,
                isset($_POST['notify_rewards']) ? 1 : 0,
            ]);
            $_SESSION['flash'] = 'Preferences saved.';
            header('Location: ' . url('settings/'));
            exit;
        }
    }
}

$prefsQuery = $pdo->prepare('SELECT accent_color, notify_tasks, notify_habits, notify_rewards FROM user_settings WHERE user_id = ?');
$prefsQuery->execute([$user['id']]);
$prefs = $prefsQuery->fetch() ?: ['accent_color' => 'pink', 'notify_tasks' => 1, 'notify_habits' => 1, 'notify_rewards' => 1];

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$pageTitle = 'Settings';
$activePage = 'settings';
$extraCss = ['auth.css', 'settings.css'];
require __DIR__ . '/../includes/header.php';
?>
<h1>Settings</h1>
<?php if ($flash): ?>
    <p class="message success" role="status"><?= e($flash) ?></p>
<?php endif; ?>

<div class="settings-grid">
    <section class="card">
        <h2>Profile</h2>
        <?php foreach ($errors['profile'] as $message): ?>
            <p class="message error" role="alert"><?= e($message) ?></p>
        <?php endforeach; ?>
        <form method="post" class="stack">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="profile">
            <label>Name
                <input type="text" name="username" value="<?= e($username) ?>" required maxlength="50">
            </label>
            <label>Email
                <input type="email" name="email" value="<?= e($email) ?>" required maxlength="190">
            </label>
            <button class="button" type="submit">Save profile</button>
        </form>
    </section>

    <section class="card">
        <h2>Change password</h2>
        <?php foreach ($errors['password'] as $message): ?>
            <p class="message error" role="alert"><?= e($message) ?></p>
        <?php endforeach; ?>
        <form method="post" class="stack">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="password">
            <label>Current password
                <input type="password" name="current" required maxlength="72">
            </label>
            <label>New password (at least 8 characters)
                <input type="password" name="new" required minlength="8" maxlength="72">
            </label>
            <label>Confirm new password
                <input type="password" name="confirm" required minlength="8" maxlength="72">
            </label>
            <label class="check"><input type="checkbox" id="showPassword"> Show passwords</label>
            <button class="button" type="submit">Change password</button>
        </form>
    </section>

    <section class="card">
        <h2>Appearance</h2>
        <p class="muted">Light or dark, saved to your account.</p>
        <div class="theme-choice">
            <button type="button" class="button" data-set-theme="light">Light</button>
            <button type="button" class="button" data-set-theme="dark">Dark</button>
        </div>
    </section>

    <section class="card">
        <h2>Accent colour and notifications</h2>
        <?php foreach ($errors['prefs'] as $message): ?>
            <p class="message error" role="alert"><?= e($message) ?></p>
        <?php endforeach; ?>
        <form method="post" class="stack">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="preferences">

            <fieldset class="accent-picker">
                <legend>Accent colour</legend>
                <?php foreach (ACCENTS as $key => $label): ?>
                    <label class="accent-option">
                        <input type="radio" name="accent" value="<?= e($key) ?>" <?= $prefs['accent_color'] === $key ? 'checked' : '' ?>>
                        <span class="accent-swatch accent-<?= e($key) ?>"></span>
                        <span><?= e($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>

            <fieldset class="switches">
                <legend>Tell me about</legend>
                <label class="check"><input type="checkbox" name="notify_tasks" <?= $prefs['notify_tasks'] ? 'checked' : '' ?>> Task deadlines and overdue tasks</label>
                <label class="check"><input type="checkbox" name="notify_habits" <?= $prefs['notify_habits'] ? 'checked' : '' ?>> Habit reminders</label>
                <label class="check"><input type="checkbox" name="notify_rewards" <?= $prefs['notify_rewards'] ? 'checked' : '' ?>> Focus sessions and garden unlocks</label>
            </fieldset>
            <p class="muted">Notifications appear inside Bloom only. Turning one off stops new ones. It doesn't remove the ones you already have.</p>
            <button class="button" type="submit">Save preferences</button>
        </form>
    </section>
</div>
<script src="<?= url('assets/js/auth.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>