<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/focus.php';

$user = require_login();
$pdo = db();

$taskQuery = $pdo->prepare(
    "SELECT id, title FROM tasks WHERE user_id = ? AND status = 'pending'
     ORDER BY due_date IS NULL, due_date, id LIMIT 100"
);
$taskQuery->execute([$user['id']]);
$tasks = $taskQuery->fetchAll();

$config = [
    'minutes' => FOCUS_MINUTES,
    'state'   => focus_state($pdo, (int) $user['id']),
    'stats'   => focus_stats($pdo, (int) $user['id'], date('Y-m-d')),
];

$pageTitle = 'Focus room';
$activePage = 'focus';
$extraCss = ['focus.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-title">
    <h1>Focus room</h1>
</div>

<div class="focus-room" id="focusRoot" data-config="<?= e(json_encode($config)) ?>">
    <div class="mode-tabs" role="group" aria-label="Session type">
        <button type="button" class="mode-tab active" data-mode="focus">Focus 25</button>
        <button type="button" class="mode-tab" data-mode="short_break">Short break 5</button>
        <button type="button" class="mode-tab" data-mode="long_break">Long break 15</button>
    </div>

    <section class="card focus-card">
        <div class="ring">
            <svg viewBox="0 0 200 200" aria-hidden="true">
                <circle class="ring-track" cx="100" cy="100" r="90"></circle>
                <circle class="ring-progress" id="ringProgress" cx="100" cy="100" r="90"></circle>
            </svg>
            <div class="ring-text">
                <span class="time" id="timeText" role="timer">25:00</span>
                <span class="muted" id="modeLabel">Focus</span>
            </div>
        </div>

        <label class="task-field" id="taskField">Focus on
            <select id="taskSelect">
                <option value="">No specific task</option>
                <?php foreach ($tasks as $task): ?>
                    <option value="<?= (int) $task['id'] ?>"><?= e($task['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <p class="muted current-task" id="currentTask" hidden></p>

        <div class="controls">
            <button type="button" class="button" id="startBtn"><i data-lucide="play"></i> Start</button>
            <button type="button" class="button" id="pauseBtn" hidden><i data-lucide="pause"></i> Pause</button>
            <button type="button" class="button" id="resumeBtn" hidden><i data-lucide="play"></i> Resume</button>
            <button type="button" class="button ghost" id="resetBtn" hidden><i data-lucide="rotate-ccw"></i> Reset</button>
        </div>

        <div class="sound-row">
            <label class="check"><input type="checkbox" id="soundBox" checked> Play a sound when time is up</label>
            <button type="button" class="button ghost" id="testSound"><i data-lucide="volume-2"></i> Test sound</button>
        </div>
        <p class="muted sound-status" id="soundStatus" role="status"></p>
    </section>

    <section class="card focus-stats">
        <div><strong id="statSessions">0</strong><span class="muted">Focus sessions today</span></div>
        <div><strong id="statToday">0</strong><span class="muted">Focus minutes today</span></div>
        <div><strong id="statTotal">0</strong><span class="muted">Focus minutes, all time</span></div>
    </section>
</div>

<script src="<?= url('assets/js/api.js') ?>"></script>
<script src="<?= url('assets/js/timer.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>