<?php
require_once __DIR__ . '/../includes/auth.php';

$user = require_login();
$pdo = db();
$today = date('Y-m-d');

// Read the choices from the address bar, allowing only known values
$filters = [
    'all' => 'All', 'today' => 'Today', 'upcoming' => 'Upcoming', 'pending' => 'Pending',
    'completed' => 'Completed', 'overdue' => 'Overdue', 'high' => 'High priority',
];
$sorts = [
    'due' => ["Due date", "t.status = 'completed', t.due_date IS NULL, t.due_date, t.due_time, t.id"],
    'priority' => ["Priority", "t.status = 'completed', FIELD(t.priority, 'high', 'medium', 'low'), t.due_date IS NULL, t.due_date, t.id"],
    'newest' => ["Newest first", "t.id DESC"],
    'title' => ["Title A to Z", "t.title, t.id"],
    'manual' => ["My order", "t.status = 'completed', t.sort_order, t.id"],
];

$filter = isset($filters[$_GET['filter'] ?? '']) ? $_GET['filter'] : 'all';
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'due';
$search = trim((string) ($_GET['q'] ?? ''));
$categoryFilter = (int) ($_GET['category'] ?? 0);

// Build the query piece by piece (values are always bound, never pasted in)
$where = ['t.user_id = ?'];
$params = [$user['id']];

switch ($filter) {
    case 'today':     $where[] = 't.due_date = ?'; $params[] = $today; break;
    case 'upcoming':  $where[] = "t.status = 'pending' AND t.due_date > ?"; $params[] = $today; break;
    case 'pending':   $where[] = "t.status = 'pending'"; break;
    case 'completed': $where[] = "t.status = 'completed'"; break;
    case 'overdue':   $where[] = "t.status = 'pending' AND t.due_date < ?"; $params[] = $today; break;
    case 'high':      $where[] = "t.priority = 'high'"; break;
}
if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $where[] = '(t.title LIKE ? OR t.description LIKE ?)';
    array_push($params, $like, $like);
}
if ($categoryFilter > 0) {
    $where[] = 't.category_id = ?';
    $params[] = $categoryFilter;
}

$statement = $pdo->prepare(
    'SELECT t.id, t.title, t.description, t.due_date, t.due_time, t.priority, t.status,
            t.recurrence, t.category_id, c.name AS category
     FROM tasks t LEFT JOIN task_categories c ON c.id = t.category_id
     WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $sorts[$sort][1]
);
$statement->execute($params);
$tasks = $statement->fetchAll();

// Load the subtasks of the tasks on this page, grouped by task
$subtasksByTask = [];
if ($tasks) {
    $ids = array_column($tasks, 'id');
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $subQuery = $pdo->prepare(
        "SELECT id, task_id, title, is_done FROM subtasks WHERE task_id IN ($marks) ORDER BY sort_order, id"
    );
    $subQuery->execute($ids);
    foreach ($subQuery->fetchAll() as $sub) {
        $subtasksByTask[$sub['task_id']][] = $sub;
    }
}

$categoryQuery = $pdo->prepare('SELECT id, name FROM task_categories WHERE user_id = ? ORDER BY id');
$categoryQuery->execute([$user['id']]);
$categories = $categoryQuery->fetchAll();

// A link to the same page with one choice changed
function task_link(array $change): string
{
    $query = array_filter(
        array_merge(array_intersect_key($_GET, array_flip(['filter', 'sort', 'q', 'category'])), $change),
        fn($value) => $value !== '' && $value !== null
    );
    return url('tasks/') . ($query ? '?' . http_build_query($query) : '');
}

$isFiltered = $filter !== 'all' || $search !== '' || $categoryFilter > 0;
$canDrag = $sort === 'manual' && !$isFiltered && count($tasks) > 1;
$pageTitle = 'Tasks';
$activePage = 'tasks';
$extraCss = ['tasks.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-title">
    <h1>Tasks</h1>
    <div class="title-actions">
        <button type="button" class="button ghost" id="addCategory"><i data-lucide="tag"></i> New category</button>
        <button type="button" class="button" id="addTask"><i data-lucide="plus"></i> Add task</button>
    </div>
</div>

<nav class="filter-chips" aria-label="Task filters">
    <?php foreach ($filters as $key => $label): ?>
        <a class="filter-chip <?= $filter === $key ? 'active' : '' ?>"
           href="<?= e(task_link(['filter' => $key === 'all' ? '' : $key])) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<form class="toolbar" method="get" action="<?= url('tasks/') ?>">
    <input type="hidden" name="filter" value="<?= e($filter) ?>">
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search tasks" maxlength="100" aria-label="Search tasks">
    <select name="category" aria-label="Filter by category">
        <option value="">All categories</option>
        <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['id'] ?>" <?= $categoryFilter === (int) $category['id'] ? 'selected' : '' ?>>
                <?= e($category['name']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <select name="sort" aria-label="Sort tasks">
        <?php foreach ($sorts as $key => [$label]): ?>
            <option value="<?= e($key) ?>" <?= $sort === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="button">Search</button>
    <?php if ($isFiltered): ?>
        <a class="button ghost" href="<?= url('tasks/') ?>">Clear</a>
    <?php endif; ?>
</form>

<?php if ($sort === 'manual' && $isFiltered): ?>
    <p class="muted order-hint">Clear your filters or search to drag tasks into a new order.</p>
<?php elseif ($canDrag): ?>
    <p class="muted order-hint">Drag the handle on a task to change its place.</p>
<?php endif; ?>

<?php if (!$tasks): ?>
    <div class="card empty">
        <i data-lucide="<?= $isFiltered ? 'search-x' : 'sprout' ?>"></i>
        <p><?= $isFiltered ? 'No tasks match these choices. Try clearing the filters.' : 'No tasks yet. Add your first one and start growing.' ?></p>
    </div>
<?php endif; ?>

<div class="task-list" id="taskList" data-sortable="<?= $canDrag ? '1' : '0' ?>">
<?php foreach ($tasks as $task): ?>
    <?php
    $done = $task['status'] === 'completed';
    $subs = $subtasksByTask[$task['id']] ?? [];
    $subsDone = count(array_filter($subs, fn($sub) => $sub['is_done']));
    ?>
    <article class="task-card <?= $done ? 'done' : '' ?>" data-id="<?= (int) $task['id'] ?>"
             data-title="<?= e($task['title']) ?>"
             data-description="<?= e((string) $task['description']) ?>"
             data-due-date="<?= e((string) $task['due_date']) ?>"
             data-due-time="<?= e($task['due_time'] ? substr($task['due_time'], 0, 5) : '') ?>"
             data-priority="<?= e($task['priority']) ?>"
             data-recurrence="<?= e($task['recurrence']) ?>"
             data-category="<?= (int) $task['category_id'] ?>">
        <?php if ($canDrag): ?>
            <span class="drag-handle" aria-label="Drag to reorder" title="Drag to reorder">
                <i data-lucide="grip-vertical"></i>
            </span>
        <?php endif; ?>
        <input type="checkbox" class="task-check" <?= $done ? 'checked' : '' ?>
               aria-label="Complete: <?= e($task['title']) ?>">
        <div class="task-main">
            <h3><?= e($task['title']) ?></h3>
            <?php if ($task['description']): ?>
                <p class="muted"><?= e($task['description']) ?></p>
            <?php endif; ?>
            <div class="task-meta">
                <span class="chip priority-<?= e($task['priority']) ?>"><?= e(ucfirst($task['priority'])) ?></span>
                <?php if ($task['category']): ?>
                    <span class="chip"><?= e($task['category']) ?></span>
                <?php endif; ?>
                <?php if ($task['recurrence'] !== 'none'): ?>
                    <span class="chip repeat"><i data-lucide="repeat"></i> <?= $task['recurrence'] === 'daily' ? 'Daily' : 'Weekly' ?></span>
                <?php endif; ?>
                <?php if ($task['due_date']): ?>
                    <span class="muted">
                        Due <?= e(date('j M', strtotime($task['due_date']))) ?>
                        <?= $task['due_time'] ? e(date('g:i A', strtotime($task['due_time']))) : '' ?>
                    </span>
                    <?php if (!$done && $task['due_date'] < $today): ?>
                        <span class="chip overdue">Overdue</span>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <details class="subtasks">
                <summary>Subtasks <span class="subtask-count"><?= $subsDone ?>/<?= count($subs) ?></span></summary>
                <ul class="subtask-items">
                    <?php foreach ($subs as $sub): ?>
                        <li class="subtask <?= $sub['is_done'] ? 'done' : '' ?>" data-id="<?= (int) $sub['id'] ?>">
                            <input type="checkbox" class="subtask-check" <?= $sub['is_done'] ? 'checked' : '' ?>
                                   aria-label="Complete subtask: <?= e($sub['title']) ?>">
                            <span><?= e($sub['title']) ?></span>
                            <button type="button" class="subtask-delete"
                                    aria-label="Delete subtask: <?= e($sub['title']) ?>">&times;</button>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <form class="subtask-form">
                    <input type="text" name="title" maxlength="150" placeholder="Add a subtask" aria-label="New subtask">
                    <button type="submit" class="button ghost">Add</button>
                </form>
            </details>
        </div>
        <div class="task-actions">
            <button type="button" class="icon-button task-edit" aria-label="Edit: <?= e($task['title']) ?>">
                <i data-lucide="pencil"></i>
            </button>
            <button type="button" class="icon-button task-delete" aria-label="Delete: <?= e($task['title']) ?>">
                <i data-lucide="trash-2"></i>
            </button>
        </div>
    </article>
<?php endforeach; ?>
</div>

<dialog id="addDialog">
    <form id="addForm" class="form-grid">
        <h2 id="taskDialogTitle">New task</h2>
        <input type="hidden" name="id" value="">
        <label>Title
            <input type="text" name="title" required maxlength="150">
        </label>
        <label>Description (optional)
            <textarea name="description" rows="3" maxlength="2000"></textarea>
        </label>
        <div class="form-row">
            <label>Due date
                <input type="date" name="due_date">
            </label>
            <label>Due time
                <input type="time" name="due_time">
            </label>
        </div>
        <div class="form-row">
            <label>Priority
                <select name="priority">
                    <option value="low">Low</option>
                    <option value="medium" selected>Medium</option>
                    <option value="high">High</option>
                </select>
            </label>
            <label>Category
                <select name="category_id">
                    <option value="">None</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <label>Repeat (needs a due date)
            <select name="recurrence">
                <option value="none" selected>Does not repeat</option>
                <option value="daily">Every day</option>
                <option value="weekly">Every week</option>
            </select>
        </label>
        <div class="form-actions">
            <button type="button" class="button ghost" data-close>Cancel</button>
            <button type="submit" class="button">Save task</button>
        </div>
    </form>
</dialog>

<dialog id="categoryDialog">
    <form id="categoryForm" class="form-grid">
        <h2>New category</h2>
        <label>Name
            <input type="text" name="name" required maxlength="40">
        </label>
        <div class="form-actions">
            <button type="button" class="button ghost" data-close>Cancel</button>
            <button type="submit" class="button">Create category</button>
        </div>
    </form>
</dialog>

<dialog id="deleteDialog">
    <div class="form-grid">
        <h2>Delete this task?</h2>
        <p class="muted">This cannot be undone. Points you already earned stay.</p>
        <div class="form-actions">
            <button type="button" class="button ghost" data-close>Keep it</button>
            <button type="button" class="button danger" id="confirmDelete">Delete</button>
        </div>
    </div>
</dialog>

<script src="<?= url('assets/js/api.js') ?>"></script>
<script src="<?= url('assets/js/tasks.js') ?>"></script>
<script src="<?= url('assets/js/subtasks.js') ?>"></script>
<script src="<?= url('assets/vendor/Sortable.min.js') ?>"></script>
<script src="<?= url('assets/js/task-order.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>