<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';

$user = require_login();
$pdo = db();

$statement = $pdo->prepare(
    'SELECT id, type, title, message, link, is_read, created_at FROM notifications
     WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100'
);
$statement->execute([$user['id']]);
$notes = $statement->fetchAll();
$unreadTotal = count(array_filter($notes, fn($n) => !$n['is_read']));

$icons = ['overdue' => 'alarm-clock', 'due' => 'calendar-clock', 'habit' => 'repeat',
          'focus' => 'timer', 'reward' => 'flower-2'];

$pageTitle = 'Notifications';
$activePage = 'notifications';
$extraCss = ['tasks.css', 'notifications.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-title">
    <h1>Notifications</h1>
    <?php if ($unreadTotal > 0): ?>
        <button type="button" class="button ghost" id="markAll"><i data-lucide="check-check"></i> Mark all as read</button>
    <?php endif; ?>
</div>
<p class="muted">These appear inside Bloom only. Nothing is sent to your browser or phone.</p>

<?php if (!$notes): ?>
    <div class="card empty">
        <i data-lucide="bell"></i>
        <p>No notifications yet. Deadlines, reminders and new garden items will show up here.</p>
    </div>
<?php endif; ?>

<div class="note-list" id="noteList">
<?php foreach ($notes as $n): ?>
    <article class="card note <?= $n['is_read'] ? '' : 'unread' ?>" data-id="<?= (int) $n['id'] ?>">
        <span class="note-icon note-<?= e($n['type']) ?>"><i data-lucide="<?= e($icons[$n['type']] ?? 'bell') ?>"></i></span>
        <div class="note-body">
            <strong><?= e($n['title']) ?></strong>
            <p><?= e($n['message']) ?></p>
            <small class="muted"><?= e(time_ago($n['created_at'])) ?></small>
        </div>
        <div class="note-actions">
            <?php if ($n['link']): ?>
                <a class="button ghost" href="<?= e(url($n['link'])) ?>">Open</a>
            <?php endif; ?>
            <?php if (!$n['is_read']): ?>
                <button type="button" class="button ghost mark-read">Mark read</button>
            <?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>
</div>

<script src="<?= url('assets/js/api.js') ?>"></script>
<script src="<?= url('assets/js/notifications.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>