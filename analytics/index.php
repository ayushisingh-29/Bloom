<?php
require_once __DIR__ . '/../includes/auth.php';

$user = require_login();
$pdo = db();
$userId = (int) $user['id'];
$today = date('Y-m-d');
$now = new DateTime($today);

$monthStart = (clone $now)->modify('first day of this month');
$monthEnd = (clone $now)->modify('last day of this month');

// ---- Which period? --------------------------------------------------------------
$range = in_array($_GET['range'] ?? '', ['week', 'month', 'all'], true) ? $_GET['range'] : 'week';
$filtered = $range !== 'all';
$monthly = $range === 'all'; // all time is grouped by month

if ($range === 'week') {
    $lo = (clone $now)->modify('monday this week');
    $hi = (clone $lo)->modify('+6 days');
    $periodLabel = $lo->format('j M') . ' to ' . $hi->format('j M Y');
} elseif ($range === 'month') {
    $lo = clone $monthStart;
    $hi = clone $monthEnd;
    $periodLabel = $now->format('F Y');
} else {
    $earliest = $pdo->prepare(
        "SELECT LEAST(
            COALESCE((SELECT MIN(DATE(created_at)) FROM tasks WHERE user_id = ?), '9999-12-31'),
            COALESCE((SELECT MIN(completed_on) FROM habit_completions WHERE user_id = ?), '9999-12-31'),
            COALESCE((SELECT MIN(DATE(completed_at)) FROM focus_sessions WHERE user_id = ? AND status = 'completed'), '9999-12-31'))"
    );
    $earliest->execute([$userId, $userId, $userId]);
    $first = (string) $earliest->fetchColumn();
    if ($first === '' || $first > $today) {
        $first = $today;
    }
    $lo = (new DateTime($first))->modify('first day of this month');
    $cap = (clone $monthStart)->modify('-23 months'); // charts show at most 24 months
    if ($lo < $cap) {
        $lo = $cap;
    }
    $hi = clone $now;
    $periodLabel = 'All time';
}
$loKey = $lo->format('Y-m-d');
$hiKey = $hi->format('Y-m-d');

// "AND DATE(column) BETWEEN lo AND hi", or nothing for all time
$cond = fn(string $col) => $filtered ? [" AND DATE($col) BETWEEN ? AND ?", [$loKey, $hiKey]] : ['', []];
$bucket = fn(string $col) => $monthly ? "DATE_FORMAT($col, '%Y-%m')" : "DATE($col)";

function bucket_totals(PDO $pdo, string $sql, array $params): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return array_column($statement->fetchAll(), 'total', 'bucket');
}

// ---- A. Task analytics (tasks created in the period) ------------------------------
[$c, $p] = $cond('created_at');
$statement = $pdo->prepare(
    "SELECT COUNT(*) AS created,
            COALESCE(SUM(status = 'completed'), 0) AS done,
            COALESCE(SUM(status = 'pending'), 0) AS pending,
            COALESCE(SUM(status = 'pending' AND due_date < ?), 0) AS overdue
     FROM tasks WHERE user_id = ?$c"
);
$statement->execute([$today, $userId, ...$p]);
$t = array_map('intval', $statement->fetch());
$completionRate = $t['created'] > 0 ? (int) round($t['done'] / $t['created'] * 100) : 0;

// ---- B. Charts: one value per day (or per month for all time) ---------------------
$keys = [];
$labels = [];
if ($monthly) {
    for ($d = clone $lo; $d <= $hi; $d->modify('first day of next month')) {
        $keys[] = $d->format('Y-m');
        $labels[] = $d->format('M y');
    }
} else {
    for ($d = clone $lo; $d <= $hi; $d->modify('+1 day')) {
        $keys[] = $d->format('Y-m-d');
        $labels[] = $range === 'week' ? $d->format('D') : $d->format('j');
    }
}

[$c, $p] = $cond('completed_at');
$tasksBy = bucket_totals($pdo,
    "SELECT {$bucket('completed_at')} AS bucket, COUNT(*) AS total FROM tasks
     WHERE user_id = ? AND status = 'completed'$c GROUP BY bucket", [$userId, ...$p]);

[$c, $p] = $cond('completed_at');
$focusBy = bucket_totals($pdo,
    "SELECT {$bucket('completed_at')} AS bucket, SUM(planned_minutes) AS total FROM focus_sessions
     WHERE user_id = ? AND session_type = 'focus' AND status = 'completed'$c GROUP BY bucket", [$userId, ...$p]);

[$c, $p] = $cond('completed_on');
$habitsBy = bucket_totals($pdo,
    "SELECT {$bucket('completed_on')} AS bucket, COUNT(*) AS total FROM habit_completions
     WHERE user_id = ?$c GROUP BY bucket", [$userId, ...$p]);

$tasksSeries = array_map(fn($k) => (int) ($tasksBy[$k] ?? 0), $keys);
$habitSeries = array_map(fn($k) => (int) ($habitsBy[$k] ?? 0), $keys);
$focusSeries = array_map(fn($k) => (int) ($focusBy[$k] ?? 0), $keys);

// ---- Habit progress: check-ins divided by the days the habit has existed in the period
$habitQuery = $pdo->prepare('SELECT id, name, DATE(created_at) AS created FROM habits WHERE user_id = ? ORDER BY id');
$habitQuery->execute([$userId]);
$habits = $habitQuery->fetchAll();

[$c, $p] = $cond('completed_on');
$countQuery = $pdo->prepare("SELECT habit_id, COUNT(*) AS total FROM habit_completions WHERE user_id = ?$c GROUP BY habit_id");
$countQuery->execute([$userId, ...$p]);
$habitCounts = array_column($countQuery->fetchAll(), 'total', 'habit_id');

$habitNames = [];
$habitPercents = [];
foreach ($habits as $habit) {
    $created = new DateTime($habit['created']);
    $spanStart = ($filtered && $lo > $created) ? $lo : $created;
    $days = $spanStart > $now ? 1 : $spanStart->diff($now)->days + 1;
    $habitNames[] = $habit['name'];
    $habitPercents[] = min(100, (int) round(((int) ($habitCounts[$habit['id']] ?? 0)) / $days * 100));
}

// ---- C. This month's highlights (always the current month) ------------------------
$mLo = $monthStart->format('Y-m-d');
$mHi = $monthEnd->format('Y-m-d');

$statement = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status = 'completed' AND DATE(completed_at) BETWEEN ? AND ?");
$statement->execute([$userId, $mLo, $mHi]);
$monthTasks = (int) $statement->fetchColumn();

$statement = $pdo->prepare("SELECT COALESCE(SUM(planned_minutes), 0) FROM focus_sessions
    WHERE user_id = ? AND session_type = 'focus' AND status = 'completed' AND DATE(completed_at) BETWEEN ? AND ?");
$statement->execute([$userId, $mLo, $mHi]);
$monthFocusHours = round(((int) $statement->fetchColumn()) / 60, 1);

$statement = $pdo->prepare("SELECT DATE(completed_at) AS day, COUNT(*) AS total FROM tasks
    WHERE user_id = ? AND status = 'completed' AND DATE(completed_at) BETWEEN ? AND ?
    GROUP BY day ORDER BY total DESC, day LIMIT 1");
$statement->execute([$userId, $mLo, $mHi]);
$bestDay = $statement->fetch();

$statement = $pdo->prepare("SELECT h.name, COUNT(*) AS total FROM habit_completions c JOIN habits h ON h.id = c.habit_id
    WHERE c.user_id = ? AND c.completed_on BETWEEN ? AND ? GROUP BY h.id, h.name ORDER BY total DESC, h.name LIMIT 1");
$statement->execute([$userId, $mLo, $mHi]);
$topHabit = $statement->fetch();

// ---- What goes to the charts ------------------------------------------------------
$config = [
    'labels'        => $labels,
    'tasks'         => $tasksSeries,
    'habits'        => $habitSeries,
    'focus'         => $focusSeries,
    'donut'         => [$t['done'], max(0, $t['pending'] - $t['overdue']), $t['overdue']],
    'habitNames'    => $habitNames,
    'habitPercents' => $habitPercents,
    'monthly'       => $monthly,
];
$hasActivity = array_sum($tasksSeries) + array_sum($habitSeries) > 0;
$hasFocus = array_sum($focusSeries) > 0;
$hasTasks = $t['created'] > 0;

$ranges = ['week' => 'This week', 'month' => 'This month', 'all' => 'All time'];
$pageTitle = 'Analytics';
$activePage = 'analytics';
$extraCss = ['tasks.css', 'dashboard.css', 'analytics.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-title">
    <div>
        <h1>Analytics</h1>
        <p class="muted"><?= e($periodLabel) ?></p>
    </div>
</div>

<nav class="filter-chips" aria-label="Time period">
    <?php foreach ($ranges as $key => $label): ?>
        <a class="filter-chip <?= $range === $key ? 'active' : '' ?>" href="<?= e(url('analytics/') . '?range=' . $key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<section class="stat-cards" aria-label="Task analytics">
    <div class="card stat"><strong><?= $t['created'] ?></strong><span>Tasks created</span></div>
    <div class="card stat"><strong><?= $t['done'] ?></strong><span>Completed</span></div>
    <div class="card stat"><strong><?= $t['pending'] ?></strong><span>Pending</span></div>
    <div class="card stat <?= $t['overdue'] > 0 ? 'alert' : '' ?>"><strong><?= $t['overdue'] ?></strong><span>Overdue</span></div>
    <div class="card stat"><strong><?= $completionRate ?>%</strong><span>Completion rate</span></div>
</section>
<p class="muted note">The cards count tasks created in this period. Overdue tasks are also counted as pending. The charts show what you did on each day.</p>

<div class="dash-grid" id="analyticsRoot" data-config="<?= e(json_encode($config)) ?>">
    <section class="card wide">
        <h2>Tasks and habits <?= $monthly ? 'each month' : 'each day' ?></h2>
        <?php if ($hasActivity): ?>
            <div class="chart-box"><canvas id="activityChart" aria-label="Tasks completed and habit check-ins"></canvas></div>
        <?php else: ?>
            <div class="empty"><i data-lucide="bar-chart-3"></i><p>No completed tasks or habit check-ins in this period yet.</p></div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Task completion</h2>
        <?php if ($hasTasks): ?>
            <div class="chart-box"><canvas id="donutChart" aria-label="Completed, pending and overdue tasks"></canvas></div>
        <?php else: ?>
            <div class="empty"><i data-lucide="pie-chart"></i><p>No tasks were created in this period.</p></div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Focus time</h2>
        <?php if ($hasFocus): ?>
            <div class="chart-box"><canvas id="focusChart" aria-label="Focus minutes"></canvas></div>
        <?php else: ?>
            <div class="empty"><i data-lucide="timer"></i><p>No completed focus sessions in this period.</p></div>
        <?php endif; ?>
    </section>

    <section class="card wide">
        <h2>Habit progress</h2>
        <?php if ($habits): ?>
            <div class="chart-box" style="height: <?= max(140, count($habits) * 44 + 40) ?>px"><canvas id="habitChart" aria-label="Habit completion percentage"></canvas></div>
        <?php else: ?>
            <div class="empty"><i data-lucide="sprout"></i><p>No habits yet. <a class="text-link" href="<?= url('habits/') ?>">Add one</a> to track it here.</p></div>
        <?php endif; ?>
    </section>

    <section class="card wide">
        <h2>Highlights for <?= e($now->format('F')) ?></h2>
        <dl class="highlights">
            <div><dt>Tasks completed</dt><dd><?= $monthTasks ?></dd></div>
            <div><dt>Focus hours</dt><dd><?= $monthFocusHours ?></dd></div>
            <div><dt>Most productive day</dt>
                <dd><?= $bestDay ? e(date('l, j F', strtotime($bestDay['day']))) . ' (' . (int) $bestDay['total'] . ')' : 'Not yet' ?></dd></div>
            <div><dt>Most completed habit</dt>
                <dd><?= $topHabit ? e($topHabit['name']) . ' (' . (int) $topHabit['total'] . ' days)' : 'Not yet' ?></dd></div>
        </dl>
    </section>
</div>

<script src="<?= url('assets/vendor/chart.umd.js') ?>"></script>
<script src="<?= url('assets/js/charts.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>