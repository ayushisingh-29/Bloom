<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/streaks.php';

$user = require_login();
$pdo = db();
$today = date('Y-m-d');

$statement = $pdo->prepare('SELECT id, name, icon, color, created_at FROM habits WHERE user_id = ? ORDER BY id');
$statement->execute([$user['id']]);
$habits = $statement->fetchAll();

$ids = array_column($habits, 'id');
$stats = habit_stats($pdo, (int) $user['id'], $ids, $today);
$recent = habit_recent_dates($pdo, (int) $user['id'], $ids, $today);

$doneToday = count(array_filter($stats, fn($s) => $s['today']));
$percentToday = $habits ? (int) round($doneToday / count($habits) * 100) : 0;

// The week runs Monday to Sunday. The heatmap covers this week and the 3 before it.
$weekStart = (new DateTime($today))->modify('monday this week');
$gridStart = (clone $weekStart)->modify('-21 days');
$weekLetters = ['M', 'T', 'W', 'T', 'F', 'S', 'S'];

function days_text(int $n): string
{
    return $n . ' day' . ($n === 1 ? '' : 's');
}

$pageTitle = 'Habits';
$activePage = 'habits';
$extraCss = ['tasks.css', 'habits.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-title">
    <h1>Habits</h1>
    <button type="button" class="button" id="addHabit"><i data-lucide="plus"></i> Add habit</button>
</div>

<?php if ($habits): ?>
<section class="card today-summary">
    <p><strong><?= $doneToday ?> of <?= count($habits) ?></strong> done today</p>
    <div class="bar" role="progressbar" aria-valuenow="<?= $percentToday ?>" aria-valuemin="0" aria-valuemax="100">
        <span style="width: <?= $percentToday ?>%"></span>
    </div>
</section>
<?php else: ?>
<div class="card empty">
    <i data-lucide="sprout"></i>
    <p>No habits yet. Start with something small, like a glass of water or ten pages.</p>
</div>
<?php endif; ?>

<div class="habit-grid" id="habitGrid">
<?php foreach ($habits as $habit): ?>
    <?php
    $s = $stats[$habit['id']];
    $dates = $recent[$habit['id']] ?? [];

    // This week, day by day
    $weekDone = 0;
    $week = [];
    for ($i = 0; $i < 7; $i++) {
        $day = (clone $weekStart)->modify("+$i days");
        $key = $day->format('Y-m-d');
        $done = isset($dates[$key]);
        $weekDone += $done ? 1 : 0;
        $week[] = ['key' => $key, 'done' => $done, 'future' => $key > $today, 'today' => $key === $today, 'letter' => $weekLetters[$i]];
    }

    // Last 30 days (or fewer, for a habit created recently)
    $createdOn = substr($habit['created_at'], 0, 10);
    $span = max(1, min(30, (new DateTime($createdOn))->diff(new DateTime($today))->days + 1));
    $inWindow = 0;
    for ($i = 0; $i < $span; $i++) {
        $key = (new DateTime($today))->modify("-$i days")->format('Y-m-d');
        $inWindow += isset($dates[$key]) ? 1 : 0;
    }
    $percent = min(100, (int) round($inWindow / $span * 100));

    // Badges earned from the best streak, and the next goal
    $earned = [];
    $nextGoal = null;
    foreach (HABIT_BADGES as $needed => $badge) {
        if ($s['best'] >= $needed) {
            $earned[] = $badge;
        } elseif ($nextGoal === null) {
            $nextGoal = [$needed, $badge[0]];
        }
    }
    ?>
    <article class="card habit-card" data-id="<?= (int) $habit['id'] ?>"
             data-name="<?= e($habit['name']) ?>" data-icon="<?= e($habit['icon']) ?>"
             data-color="<?= e($habit['color']) ?>">
        <div class="habit-top">
            <span class="habit-icon habit-<?= e($habit['color']) ?>"><i data-lucide="<?= e($habit['icon']) ?>"></i></span>
            <h2><?= e($habit['name']) ?></h2>
            <div class="task-actions">
                <button type="button" class="icon-button habit-edit" aria-label="Edit: <?= e($habit['name']) ?>">
                    <i data-lucide="pencil"></i>
                </button>
                <button type="button" class="icon-button habit-delete" aria-label="Delete: <?= e($habit['name']) ?>">
                    <i data-lucide="trash-2"></i>
                </button>
            </div>
        </div>

        <dl class="streaks">
            <div><dt>Current streak</dt><dd><i data-lucide="flame"></i> <?= e(days_text($s['current'])) ?></dd></div>
            <div><dt>Best streak</dt><dd><?= e(days_text($s['best'])) ?></dd></div>
        </dl>

        <div>
            <p class="stat-line"><span>This week</span> <strong><?= $weekDone ?>/7</strong></p>
            <div class="week-strip">
                <?php foreach ($week as $d): ?>
                    <span class="week-dot habit-<?= e($habit['color']) ?>
                        <?= $d['done'] ? 'on' : '' ?> <?= $d['future'] ? 'future' : '' ?> <?= $d['today'] ? 'now' : '' ?>"
                          title="<?= e(date('D j M', strtotime($d['key']))) ?>: <?= $d['done'] ? 'done' : ($d['future'] ? 'coming up' : 'not done') ?>">
                        <?= $d['letter'] ?>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>

        <div>
            <p class="stat-line">
                <span>Last <?= $span === 30 ? '30 days' : days_text($span) ?></span> <strong><?= $percent ?>%</strong>
            </p>
            <div class="bar thin" role="progressbar" aria-valuenow="<?= $percent ?>" aria-valuemin="0" aria-valuemax="100">
                <span style="width: <?= $percent ?>%"></span>
            </div>
        </div>

        <div>
            <p class="stat-line"><span>Last 4 weeks</span></p>
            <div class="heatmap" role="img" aria-label="Completion history for the last four weeks">
                <?php for ($i = 0; $i < 28; $i++): ?>
                    <?php
                    $day = (clone $gridStart)->modify("+$i days");
                    $key = $day->format('Y-m-d');
                    $done = isset($dates[$key]);
                    ?>
                    <span class="hm habit-<?= e($habit['color']) ?>
                        <?= $done ? 'on' : '' ?> <?= $key > $today ? 'future' : '' ?> <?= $key === $today ? 'now' : '' ?>"
                          title="<?= e($day->format('D j M')) ?>"></span>
                <?php endfor; ?>
            </div>
        </div>

        <div class="badges">
            <?php foreach ($earned as [$name, $icon]): ?>
                <span class="chip badge"><i data-lucide="<?= e($icon) ?>"></i> <?= e($name) ?></span>
            <?php endforeach; ?>
            <?php if ($nextGoal): ?>
                <small class="muted"><?= $earned ? 'Next' : 'First' ?> badge: <?= e($nextGoal[1]) ?> at <?= e(days_text($nextGoal[0])) ?></small>
            <?php endif; ?>
        </div>

        <?php if ($s['today']): ?>
            <button type="button" class="button ghost habit-undo"><i data-lucide="undo-2"></i> Done today. Undo</button>
        <?php else: ?>
            <button type="button" class="button habit-done"><i data-lucide="check"></i> Mark done</button>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
</div>

<dialog id="habitDialog">
    <form id="habitForm" class="form-grid">
        <h2 id="habitDialogTitle">New habit</h2>
        <input type="hidden" name="id" value="">
        <label>Name
            <input type="text" name="name" required maxlength="80" placeholder="Read 10 pages">
        </label>
        <fieldset class="picker">
            <legend>Icon</legend>
            <?php foreach (HABIT_ICONS as $i => $icon): ?>
                <label class="pick" title="<?= e($icon) ?>">
                    <input type="radio" name="icon" value="<?= e($icon) ?>" <?= $i === 0 ? 'checked' : '' ?>>
                    <span><i data-lucide="<?= e($icon) ?>"></i></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <fieldset class="picker">
            <legend>Colour</legend>
            <?php foreach (HABIT_COLORS as $i => $color): ?>
                <label class="pick" title="<?= e($color) ?>">
                    <input type="radio" name="color" value="<?= e($color) ?>" <?= $i === 0 ? 'checked' : '' ?>>
                    <span class="swatch habit-<?= e($color) ?>"></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <div class="form-actions">
            <button type="button" class="button ghost" data-close>Cancel</button>
            <button type="submit" class="button">Save habit</button>
        </div>
    </form>
</dialog>

<dialog id="deleteDialog">
    <div class="form-grid">
        <h2>Delete this habit?</h2>
        <p class="muted">Its history and streaks will be removed. Points you already earned stay.</p>
        <div class="form-actions">
            <button type="button" class="button ghost" data-close>Keep it</button>
            <button type="button" class="button danger" id="confirmDelete">Delete</button>
        </div>
    </div>
</dialog>

<script src="<?= url('assets/js/api.js') ?>"></script>
<script src="<?= url('assets/js/habits.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>