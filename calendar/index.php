<?php
require_once __DIR__ . '/../includes/auth.php';

$user = require_login();
$pdo = db();
$today = new DateTime('today');
$todayKey = $today->format('Y-m-d');

$view = in_array($_GET['view'] ?? '', ['week', 'day'], true) ? $_GET['view'] : 'month';

// The selected date comes from the address bar (default: today)
$requested = (string) ($_GET['date'] ?? '');
$selected = DateTime::createFromFormat('!Y-m-d', $requested);
if (!$selected || $selected->format('Y-m-d') !== $requested) {
    $selected = clone $today;
}
$selectedKey = $selected->format('Y-m-d');

// Work out the date range, the title and the previous/next dates for each view
if ($view === 'month') {
    $first = (clone $selected)->modify('first day of this month');
    $last = (clone $selected)->modify('last day of this month');
    $rangeStart = (clone $first)->modify('monday this week');
    $rangeEnd = (clone $last)->modify('sunday this week');
    $previous = (clone $selected)->modify('first day of previous month');
    $next = (clone $selected)->modify('first day of next month');
    $title = $selected->format('F Y');
} elseif ($view === 'week') {
    $rangeStart = (clone $selected)->modify('monday this week');
    $rangeEnd = (clone $rangeStart)->modify('+6 days');
    $previous = (clone $selected)->modify('-7 days');
    $next = (clone $selected)->modify('+7 days');
    $title = $rangeStart->format('j M') . ' – ' . $rangeEnd->format('j M Y');
} else {
    $rangeStart = clone $selected;
    $rangeEnd = clone $selected;
    $previous = (clone $selected)->modify('-1 day');
    $next = (clone $selected)->modify('+1 day');
    $title = $selected->format('l, j F Y');
}

// Tasks that fall inside the visible range
$statement = $pdo->prepare(
    'SELECT t.id, t.title, t.due_date, t.due_time, t.priority, t.status, c.name AS category
     FROM tasks t LEFT JOIN task_categories c ON c.id = t.category_id
     WHERE t.user_id = ? AND t.due_date BETWEEN ? AND ?
     ORDER BY t.due_time IS NULL, t.due_time, t.id'
);
$statement->execute([$user['id'], $rangeStart->format('Y-m-d'), $rangeEnd->format('Y-m-d')]);

$byDate = [];
foreach ($statement->fetchAll() as $task) {
    $byDate[$task['due_date']][] = $task;
}
$dayTasks = $byDate[$selectedKey] ?? [];

// Upcoming deadlines and overdue count
$upcomingQuery = $pdo->prepare(
    "SELECT title, due_date, priority FROM tasks
     WHERE user_id = ? AND status = 'pending' AND due_date >= ?
     ORDER BY due_date, due_time IS NULL, due_time LIMIT 6"
);
$upcomingQuery->execute([$user['id'], $todayKey]);
$upcoming = $upcomingQuery->fetchAll();

$overdueQuery = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status = 'pending' AND due_date < ?");
$overdueQuery->execute([$user['id'], $todayKey]);
$overdueCount = (int) $overdueQuery->fetchColumn();

$categoryQuery = $pdo->prepare('SELECT id, name FROM task_categories WHERE user_id = ? ORDER BY id');
$categoryQuery->execute([$user['id']]);
$categories = $categoryQuery->fetchAll();

function calendar_link(DateTime|string $date, string $view): string
{
    $key = $date instanceof DateTime ? $date->format('Y-m-d') : $date;
    return url('calendar/') . '?view=' . $view . '&date=' . $key;
}

// One task row, used by the month panel, the week columns and the day schedule
function task_row(array $task, bool $showTime = true): void
{
    $done = $task['status'] === 'completed'; ?>
    <li class="day-task <?= $done ? 'done' : '' ?>" data-id="<?= (int) $task['id'] ?>">
        <input type="checkbox" class="task-check" <?= $done ? 'checked' : '' ?>
               aria-label="Complete: <?= e($task['title']) ?>">
        <div>
            <strong><?= e($task['title']) ?></strong>
            <div class="task-meta">
                <span class="chip priority-<?= e($task['priority']) ?>"><?= e(ucfirst($task['priority'])) ?></span>
                <?php if ($task['category']): ?><span class="chip"><?= e($task['category']) ?></span><?php endif; ?>
                <?php if ($showTime && $task['due_time']): ?>
                    <span class="muted"><?= e(date('g:i A', strtotime($task['due_time']))) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </li>
<?php }

// The upcoming deadlines card, shown in the month and day views
ob_start(); ?>
<section class="card">
    <h2>Upcoming deadlines</h2>
    <?php if ($overdueCount > 0): ?>
        <p><a class="chip overdue" href="<?= url('tasks/?filter=overdue') ?>"><?= $overdueCount ?> overdue</a></p>
    <?php endif; ?>
    <?php if (!$upcoming): ?>
        <p class="muted">No upcoming deadlines.</p>
    <?php endif; ?>
    <ul class="upcoming">
        <?php foreach ($upcoming as $task): ?>
            <li>
                <span class="dot dot-<?= e($task['priority']) ?>"></span>
                <a href="<?= e(calendar_link($task['due_date'], 'day')) ?>"><?= e($task['title']) ?></a>
                <small class="muted"><?= e(date('j M', strtotime($task['due_date']))) ?></small>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php $upcomingCard = ob_get_clean();

$pageTitle = 'Calendar';
$activePage = 'calendar';
$extraCss = ['tasks.css', 'calendar.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-title">
    <h1><?= e($title) ?></h1>
    <div class="title-actions">
        <a class="icon-button" href="<?= e(calendar_link($previous, $view)) ?>" aria-label="Previous"><i data-lucide="chevron-left"></i></a>
        <a class="button ghost" href="<?= e(calendar_link($today, $view)) ?>">Today</a>
        <a class="icon-button" href="<?= e(calendar_link($next, $view)) ?>" aria-label="Next"><i data-lucide="chevron-right"></i></a>
    </div>
</div>

<nav class="view-tabs" aria-label="Calendar view">
    <?php foreach (['month' => 'Month', 'week' => 'Week', 'day' => 'Day'] as $key => $label): ?>
        <a class="filter-chip <?= $view === $key ? 'active' : '' ?>"
           href="<?= e(calendar_link($selected, $key)) ?>"><?= $label ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($view === 'month'): ?>
<div class="calendar-layout">
    <section class="card calendar-card">
        <div class="calendar-grid weekdays" aria-hidden="true">
            <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $name): ?>
                <span><?= $name ?></span>
            <?php endforeach; ?>
        </div>
        <div class="calendar-grid">
            <?php for ($day = clone $rangeStart; $day <= $rangeEnd; $day->modify('+1 day')): ?>
                <?php
                $key = $day->format('Y-m-d');
                $list = $byDate[$key] ?? [];
                $classes = ['day'];
                if ($day->format('m') !== $selected->format('m')) $classes[] = 'other-month';
                if ($key === $todayKey) $classes[] = 'today';
                if ($key === $selectedKey) $classes[] = 'selected';
                $label = $day->format('j F') . ', ' . count($list) . ' ' . (count($list) === 1 ? 'task' : 'tasks');
                ?>
                <a class="<?= implode(' ', $classes) ?>" href="<?= e(calendar_link($key, 'month')) ?>" aria-label="<?= e($label) ?>">
                    <span class="day-number"><?= $day->format('j') ?></span>
                    <span class="dots">
                        <?php foreach (array_slice($list, 0, 4) as $task): ?>
                            <span class="dot dot-<?= e($task['priority']) ?> <?= $task['status'] === 'completed' ? 'dot-done' : '' ?>"></span>
                        <?php endforeach; ?>
                        <?php if (count($list) > 4): ?>
                            <small>+<?= count($list) - 4 ?></small>
                        <?php endif; ?>
                    </span>
                </a>
            <?php endfor; ?>
        </div>
        <p class="legend muted">
            <span class="dot dot-high"></span> High
            <span class="dot dot-medium"></span> Medium
            <span class="dot dot-low"></span> Low
            <span class="dot dot-low dot-done"></span> Completed
        </p>
    </section>

    <aside class="calendar-side">
        <section class="card">
            <div class="day-heading">
                <h2><?= e($selected->format('l, j F')) ?></h2>
                <button type="button" class="button" data-add-date="<?= e($selectedKey) ?>"
                        data-add-label="<?= e($selected->format('l, j F')) ?>"><i data-lucide="plus"></i> Add task</button>
            </div>
            <?php if (!$dayTasks): ?>
                <div class="empty"><i data-lucide="sprout"></i><p>Nothing planned for this day.</p></div>
            <?php endif; ?>
            <ul class="day-tasks">
                <?php foreach ($dayTasks as $task) task_row($task); ?>
            </ul>
        </section>
        <?= $upcomingCard ?>
    </aside>
</div>

<?php elseif ($view === 'week'): ?>
<div class="week-grid">
    <?php for ($day = clone $rangeStart; $day <= $rangeEnd; $day->modify('+1 day')): ?>
        <?php $key = $day->format('Y-m-d'); $list = $byDate[$key] ?? []; ?>
        <section class="card week-day <?= $key === $todayKey ? 'today' : '' ?>">
            <div class="week-day-head">
                <a href="<?= e(calendar_link($key, 'day')) ?>">
                    <strong><?= e($day->format('D')) ?></strong>
                    <span class="week-date"><?= e($day->format('j M')) ?></span>
                </a>
                <button type="button" class="icon-button" data-add-date="<?= e($key) ?>"
                        data-add-label="<?= e($day->format('l, j F')) ?>"
                        aria-label="Add task on <?= e($day->format('j F')) ?>"><i data-lucide="plus"></i></button>
            </div>
            <?php if (!$list): ?>
                <p class="muted week-empty">Free day</p>
            <?php endif; ?>
            <ul class="day-tasks">
                <?php foreach ($list as $task) task_row($task); ?>
            </ul>
        </section>
    <?php endfor; ?>
</div>

<?php else: ?>
<?php
// Split the day into tasks without a time, and tasks grouped by hour
$anytime = [];
$byHour = [];
foreach ($dayTasks as $task) {
    if ($task['due_time']) {
        $byHour[(int) substr($task['due_time'], 0, 2)][] = $task;
    } else {
        $anytime[] = $task;
    }
}
ksort($byHour);
?>
<div class="calendar-layout">
    <section class="card schedule">
        <div class="day-heading">
            <h2>Schedule</h2>
            <button type="button" class="button" data-add-date="<?= e($selectedKey) ?>"
                    data-add-label="<?= e($selected->format('l, j F')) ?>"><i data-lucide="plus"></i> Add task</button>
        </div>
        <?php if (!$dayTasks): ?>
            <div class="empty"><i data-lucide="sprout"></i><p>Nothing planned for this day.</p></div>
        <?php endif; ?>

        <?php if ($anytime): ?>
            <div class="slot">
                <h3 class="slot-label">Anytime</h3>
                <ul class="day-tasks"><?php foreach ($anytime as $task) task_row($task, false); ?></ul>
            </div>
        <?php endif; ?>

        <?php foreach ($byHour as $hour => $list): ?>
            <div class="slot">
                <h3 class="slot-label"><?= e(date('g A', strtotime(sprintf('%02d:00', $hour)))) ?></h3>
                <ul class="day-tasks"><?php foreach ($list as $task) task_row($task); ?></ul>
            </div>
        <?php endforeach; ?>
    </section>
    <aside class="calendar-side"><?= $upcomingCard ?></aside>
</div>
<?php endif; ?>

<dialog id="addDialog">
    <form id="calendarForm" class="form-grid">
        <h2 id="calendarDialogTitle">New task</h2>
        <input type="hidden" name="due_date" value="<?= e($selectedKey) ?>">
        <label>Title
            <input type="text" name="title" required maxlength="150">
        </label>
        <label>Description (optional)
            <textarea name="description" rows="2" maxlength="2000"></textarea>
        </label>
        <div class="form-row">
            <label>Due time
                <input type="time" name="due_time">
            </label>
            <label>Priority
                <select name="priority">
                    <option value="low">Low</option>
                    <option value="medium" selected>Medium</option>
                    <option value="high">High</option>
                </select>
            </label>
        </div>
        <label>Category
            <select name="category_id">
                <option value="">None</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="form-actions">
            <button type="button" class="button ghost" data-close>Cancel</button>
            <button type="submit" class="button">Save task</button>
        </div>
    </form>
</dialog>

<script src="<?= url('assets/js/api.js') ?>"></script>
<script src="<?= url('assets/js/calendar.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>