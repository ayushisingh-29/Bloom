<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/streaks.php';
require_once __DIR__ . '/includes/focus.php';

$user = require_login();
$pdo = db();
$userId = (int) $user['id'];
$today = date('Y-m-d');

// ---- Overview numbers ----------------------------------------------------------
$counts = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'completed'), 0) AS done,
            COALESCE(SUM(status = 'pending'), 0) AS pending,
            COALESCE(SUM(status = 'pending' AND due_date < ?), 0) AS overdue
     FROM tasks WHERE user_id = ?"
);
$counts->execute([$today, $userId]);
$c = array_map('intval', $counts->fetch());

// ---- Today's tasks and progress ------------------------------------------------
$todayQuery = $pdo->prepare(
    "SELECT id, title, priority, status, due_time FROM tasks
     WHERE user_id = ? AND due_date = ?
     ORDER BY status = 'completed', due_time IS NULL, due_time, id LIMIT 30"
);
$todayQuery->execute([$userId, $today]);
$todayTasks = $todayQuery->fetchAll();

$dueToday = count($todayTasks);
$doneToday = count(array_filter($todayTasks, fn($t) => $t['status'] === 'completed'));
$percent = $dueToday > 0 ? (int) round($doneToday / $dueToday * 100) : 0;

if ($dueToday === 0) {
    $progressMessage = 'Nothing is due today. Add a task or enjoy the calm.';
} elseif ($percent === 0) {
    $progressMessage = 'A fresh start. One small task is enough to begin.';
} elseif ($percent < 50) {
    $progressMessage = 'You have started. Keep the momentum going.';
} elseif ($percent < 100) {
    $progressMessage = 'More than halfway there. Nicely done.';
} else {
    $progressMessage = 'Everything due today is done. Well grown.';
}

// ---- Upcoming and overdue --------------------------------------------------------
$upcomingQuery = $pdo->prepare(
    "SELECT title, due_date, priority FROM tasks
     WHERE user_id = ? AND status = 'pending' AND due_date IS NOT NULL AND due_date <> ?
     ORDER BY due_date, due_time IS NULL, due_time LIMIT 6"
);
$upcomingQuery->execute([$userId, $today]);
$upcoming = $upcomingQuery->fetchAll();

// ---- Habits ------------------------------------------------------------------------
$habitQuery = $pdo->prepare('SELECT id, name, icon, color FROM habits WHERE user_id = ? ORDER BY id');
$habitQuery->execute([$userId]);
$habits = $habitQuery->fetchAll();
$habitStats = habit_stats($pdo, $userId, array_column($habits, 'id'), $today);
$habitsDone = count(array_filter($habitStats, fn($s) => $s['today']));
$bestStreak = $habits ? max(array_column($habitStats, 'current')) : 0;

// ---- Focus -----------------------------------------------------------------------
$focus = focus_stats($pdo, $userId, $today);

// ---- Weekly chart: tasks completed on each of the last 7 days ---------------------
$weekStart = (new DateTime($today))->modify('-6 days')->format('Y-m-d');
$weekQuery = $pdo->prepare(
    "SELECT DATE(completed_at) AS day, COUNT(*) AS total FROM tasks
     WHERE user_id = ? AND status = 'completed' AND completed_at >= ?
     GROUP BY DATE(completed_at)"
);
$weekQuery->execute([$userId, $weekStart]);
$byDay = array_column($weekQuery->fetchAll(), 'total', 'day');

$chartLabels = [];
$chartValues = [];
for ($i = 6; $i >= 0; $i--) {
    $day = (new DateTime($today))->modify("-$i days");
    $chartLabels[] = $i === 0 ? 'Today' : $day->format('D');
    $chartValues[] = (int) ($byDay[$day->format('Y-m-d')] ?? 0);
}
$weekTotal = array_sum($chartValues);

// ---- Greeting and quote ------------------------------------------------------------
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$quotes = [
    'One small task is still a step forward.',
    'Water what you want to grow.',
    'Progress counts, even when it is quiet.',
    'Start where you are. Begin gently.',
    'Rest is part of growing too.',
    'Small steps, taken often, become a garden.',
    'Done is a beautiful word.',
];
$quote = $quotes[(int) date('z') % count($quotes)]; // changes daily

$circle = 2 * M_PI * 52;
$pageTitle = 'Dashboard';
$activePage = 'dashboard';
$extraCss = ['tasks.css', 'dashboard.css'];
require __DIR__ . '/includes/header.php';
?>
<section class="hero">
    <div>
        <h1><?= e($greeting) ?>, <?= e($user['username']) ?></h1>
        <p class="hero-date"><?= e(date('l, j F Y')) ?></p>
        <blockquote><?= e($quote) ?></blockquote>
    </div>
    <div class="hero-flower" aria-hidden="true"><i data-lucide="flower-2"></i></div>
</section>

<section class="stat-cards" aria-label="Overview">
    <a class="card stat" href="<?= url('tasks/') ?>"><strong><?= $c['total'] ?></strong><span>Total tasks</span></a>
    <a class="card stat" href="<?= url('tasks/?filter=completed') ?>"><strong><?= $c['done'] ?></strong><span>Completed</span></a>
    <a class="card stat" href="<?= url('tasks/?filter=pending') ?>"><strong><?= $c['pending'] ?></strong><span>Pending</span></a>
    <a class="card stat <?= $c['overdue'] > 0 ? 'alert' : '' ?>" href="<?= url('tasks/?filter=overdue') ?>"><strong><?= $c['overdue'] ?></strong><span>Overdue</span></a>
    <a class="card stat" href="<?= url('habits/') ?>"><strong><i data-lucide="flame"></i> <?= $bestStreak ?></strong><span>Habit streak (days)</span></a>
</section>

<div class="dash-grid">
    <section class="card">
        <h2>Today's tasks</h2>
        <form class="quick-add" id="quickAdd">
            <input type="text" name="title" required maxlength="150" placeholder="Add a task for today" aria-label="New task for today">
            <select name="priority" aria-label="Priority">
                <option value="low">Low</option>
                <option value="medium" selected>Medium</option>
                <option value="high">High</option>
            </select>
            <button type="submit" class="button">Add</button>
        </form>
        <?php if (!$todayTasks): ?>
            <div class="empty"><i data-lucide="sprout"></i><p>Nothing due today.</p></div>
        <?php endif; ?>
        <ul class="plain-list" id="todayList">
            <?php foreach ($todayTasks as $task): ?>
                <?php $done = $task['status'] === 'completed'; ?>
                <li class="row-task <?= $done ? 'done' : '' ?>" data-id="<?= (int) $task['id'] ?>">
                    <input type="checkbox" class="task-check" <?= $done ? 'checked' : '' ?>
                           aria-label="Complete: <?= e($task['title']) ?>">
                    <span class="row-title"><?= e($task['title']) ?></span>
                    <?php if ($task['due_time']): ?>
                        <small class="muted"><?= e(date('g:i A', strtotime($task['due_time']))) ?></small>
                    <?php endif; ?>
                    <span class="chip priority-<?= e($task['priority']) ?>"><?= e(ucfirst($task['priority'])) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card progress-card">
        <h2>Daily progress</h2>
        <div class="ring-small">
            <svg viewBox="0 0 120 120" aria-hidden="true">
                <circle class="ring-track" cx="60" cy="60" r="52"></circle>
                <circle class="ring-progress" cx="60" cy="60" r="52"
                        style="stroke-dasharray: <?= round($circle, 2) ?>; stroke-dashoffset: <?= round($circle * (1 - $percent / 100), 2) ?>"></circle>
            </svg>
            <div class="ring-label" role="img" aria-label="<?= $percent ?> percent of today's tasks done">
                <strong><?= $percent ?>%</strong>
                <small class="muted"><?= $doneToday ?> of <?= $dueToday ?></small>
            </div>
        </div>
        <p><?= e($progressMessage) ?></p>
    </section>

    <section class="card">
        <h2>Upcoming and overdue</h2>
        <?php if (!$upcoming): ?>
            <div class="empty"><i data-lucide="calendar-check"></i><p>No other deadlines. You are clear.</p></div>
        <?php endif; ?>
        <ul class="plain-list">
            <?php foreach ($upcoming as $task): ?>
                <?php $late = $task['due_date'] < $today; ?>
                <li class="row-task">
                    <span class="dot dot-<?= e($task['priority']) ?>"></span>
                    <span class="row-title"><?= e($task['title']) ?></span>
                    <?php if ($late): ?><span class="chip overdue">Overdue</span><?php endif; ?>
                    <small class="muted"><?= e(date('j M', strtotime($task['due_date']))) ?></small>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="card">
        <h2>Habits today</h2>
        <?php if (!$habits): ?>
            <div class="empty"><i data-lucide="sprout"></i><p>No habits yet. <a class="text-link" href="<?= url('habits/') ?>">Add one</a>.</p></div>
        <?php else: ?>
            <p class="muted"><?= $habitsDone ?> done, <?= count($habits) - $habitsDone ?> to go</p>
            <ul class="plain-list">
                <?php foreach ($habits as $habit): ?>
                    <?php $isDone = $habitStats[$habit['id']]['today']; ?>
                    <li class="row-task">
                        <span class="habit-mini habit-<?= e($habit['color']) ?>"><i data-lucide="<?= e($habit['icon']) ?>"></i></span>
                        <span class="row-title"><?= e($habit['name']) ?></span>
                        <span class="chip <?= $isDone ? 'priority-low' : '' ?>"><?= $isDone ? 'Done' : 'Pending' ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p><a class="text-link" href="<?= url('habits/') ?>">Open habits</a></p>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Focus today</h2>
        <div class="focus-mini">
            <div><strong><?= $focus['sessions_today'] ?></strong><span class="muted">Sessions</span></div>
            <div><strong><?= $focus['minutes_today'] ?></strong><span class="muted">Minutes</span></div>
        </div>
        <p><a class="text-link" href="<?= url('focus/') ?>">Open the focus room</a></p>
    </section>

    <section class="card">
        <h2>Weekly productivity</h2>
        <p class="muted"><?= $weekTotal ?> task<?= $weekTotal === 1 ? '' : 's' ?> completed in the last 7 days</p>
        <?php if ($weekTotal === 0): ?>
            <div class="empty"><i data-lucide="bar-chart-3"></i><p>Complete a task and your week will start to fill in.</p></div>
        <?php else: ?>
            <div class="chart-box"><canvas id="weekChart" aria-label="Tasks completed per day"
                 data-labels="<?= e(json_encode($chartLabels)) ?>" data-values="<?= e(json_encode($chartValues)) ?>"></canvas></div>
        <?php endif; ?>
    </section>
</div>

<script src="<?= url('assets/js/api.js') ?>"></script>
<script src="<?= url('assets/vendor/chart.umd.js') ?>"></script>
<script src="<?= url('assets/js/dashboard.js') ?>"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>