<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/journal.php';

$user = require_login();
$pdo = db();
$today = date('Y-m-d');
const PER_PAGE = 30;

// Read the choices from the address bar, allowing only valid values
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$moodFilter = isset(JOURNAL_MOODS[$_GET['mood'] ?? '']) ? $_GET['mood'] : '';
$dateInput = (string) ($_GET['date'] ?? '');
$dateCheck = DateTime::createFromFormat('!Y-m-d', $dateInput);
$dateFilter = ($dateCheck && $dateCheck->format('Y-m-d') === $dateInput) ? $dateInput : '';
$page = max(1, (int) ($_GET['page'] ?? 1));

$monthInput = (string) ($_GET['month'] ?? '');
$firstOfMonth = DateTime::createFromFormat('!Y-m', $monthInput);
if (!$firstOfMonth || $firstOfMonth->format('Y-m') !== $monthInput) {
    $firstOfMonth = (new DateTime('first day of this month'))->setTime(0, 0);
}
$monthKey = $firstOfMonth->format('Y-m');
$previousMonth = (clone $firstOfMonth)->modify('-1 month')->format('Y-m');
$nextMonth = (clone $firstOfMonth)->modify('+1 month')->format('Y-m');

// The entry list
$where = ['user_id = ?'];
$params = [$user['id']];
if ($q !== '') {
    $where[] = 'content LIKE ?';
    $params[] = '%' . addcslashes($q, '%_\\') . '%';
}
if ($moodFilter !== '') {
    $where[] = 'mood = ?';
    $params[] = $moodFilter;
}
if ($dateFilter !== '') {
    $where[] = 'entry_date = ?';
    $params[] = $dateFilter;
}
$offset = ($page - 1) * PER_PAGE;
$statement = $pdo->prepare(
    'SELECT id, entry_date, mood, content FROM journal_entries
     WHERE ' . implode(' AND ', $where) . ' ORDER BY entry_date DESC LIMIT ' . (PER_PAGE + 1) . ' OFFSET ' . $offset
);
$statement->execute($params);
$entries = $statement->fetchAll();
$hasMore = count($entries) > PER_PAGE;
$entries = array_slice($entries, 0, PER_PAGE);

// Today's entry (if any) and the moods for the calendar month
$todayQuery = $pdo->prepare('SELECT id, mood, content FROM journal_entries WHERE user_id = ? AND entry_date = ?');
$todayQuery->execute([$user['id'], $today]);
$todayEntry = $todayQuery->fetch();

$monthQuery = $pdo->prepare('SELECT entry_date, mood FROM journal_entries WHERE user_id = ? AND entry_date BETWEEN ? AND ?');
$monthQuery->execute([$user['id'], $firstOfMonth->format('Y-m-01'), $firstOfMonth->format('Y-m-t')]);
$moodByDate = array_column($monthQuery->fetchAll(), 'mood', 'entry_date');

// A link to this page with some choices changed
function journal_link(array $change): string
{
    $query = array_filter(
        array_merge(array_intersect_key($_GET, array_flip(['q', 'mood', 'date', 'month', 'page'])), $change),
        fn($value) => $value !== '' && $value !== null
    );
    return url('journal/') . ($query ? '?' . http_build_query($query) : '');
}

$isFiltered = $q !== '' || $moodFilter !== '' || $dateFilter !== '';
$pageTitle = 'Journal';
$activePage = 'journal';
$extraCss = ['tasks.css', 'journal.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-title">
    <h1>Journal</h1>
    <?php if ($todayEntry): ?>
        <button type="button" class="button journal-write" data-id="<?= (int) $todayEntry['id'] ?>"
                data-mood="<?= e($todayEntry['mood']) ?>" data-content="<?= e($todayEntry['content']) ?>"
                data-label="Today, <?= e(date('j F')) ?>"><i data-lucide="pencil"></i> Edit today's entry</button>
    <?php else: ?>
        <button type="button" class="button journal-write" data-id="" data-mood="" data-content=""
                data-label="Today, <?= e(date('j F')) ?>"><i data-lucide="plus"></i> Write today's entry</button>
    <?php endif; ?>
</div>

<div class="journal-layout">
    <section class="card mood-calendar">
        <div class="mood-calendar-head">
            <a class="icon-button" href="<?= e(journal_link(['month' => $previousMonth])) ?>" aria-label="Previous month"><i data-lucide="chevron-left"></i></a>
            <h2><?= e($firstOfMonth->format('F Y')) ?></h2>
            <a class="icon-button" href="<?= e(journal_link(['month' => $nextMonth])) ?>" aria-label="Next month"><i data-lucide="chevron-right"></i></a>
        </div>
        <div class="jgrid jweekdays" aria-hidden="true">
            <?php foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $letter): ?><span><?= $letter ?></span><?php endforeach; ?>
        </div>
        <div class="jgrid">
            <?php for ($i = 0; $i < (int) $firstOfMonth->format('N') - 1; $i++): ?><span></span><?php endfor; ?>
            <?php for ($d = 1; $d <= (int) $firstOfMonth->format('t'); $d++): ?>
                <?php
                $key = $monthKey . '-' . sprintf('%02d', $d);
                $mood = $moodByDate[$key] ?? null;
                $classes = 'jday' . ($mood ? ' mood-' . $mood : '') . ($key === $today ? ' now' : '');
                ?>
                <?php if ($mood): ?>
                    <a class="<?= $classes ?>" href="<?= e(journal_link(['date' => $key, 'page' => null])) ?>"
                       title="<?= e(JOURNAL_MOODS[$mood][0]) ?>" aria-label="<?= $d ?> <?= e($firstOfMonth->format('F')) ?>: <?= e(JOURNAL_MOODS[$mood][0]) ?>"><?= $d ?></a>
                <?php else: ?>
                    <span class="<?= $classes ?>"><?= $d ?></span>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
        <ul class="mood-legend">
            <?php foreach (JOURNAL_MOODS as $key => [$label]): ?>
                <li><span class="swatch-dot mood-<?= e($key) ?>"></span> <?= e($label) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>

    <div class="journal-main">
        <form class="toolbar" method="get" action="<?= url('journal/') ?>">
            <input type="hidden" name="month" value="<?= e($monthKey) ?>">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search your entries" maxlength="100" aria-label="Search entries">
            <select name="mood" aria-label="Filter by mood">
                <option value="">Any mood</option>
                <?php foreach (JOURNAL_MOODS as $key => [$label]): ?>
                    <option value="<?= e($key) ?>" <?= $moodFilter === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date" value="<?= e($dateFilter) ?>" aria-label="Entries from one date">
            <button type="submit" class="button">Search</button>
            <?php if ($isFiltered): ?>
                <a class="button ghost" href="<?= e(url('journal/') . '?month=' . $monthKey) ?>">Clear</a>
            <?php endif; ?>
        </form>

        <?php if (!$entries): ?>
            <div class="card empty">
                <i data-lucide="<?= $isFiltered ? 'search-x' : 'book-heart' ?>"></i>
                <p><?= $isFiltered ? 'No entries match your search.' : 'No entries yet. Write a few lines about your day.' ?></p>
            </div>
        <?php endif; ?>

        <div class="entry-list" id="entryList">
        <?php foreach ($entries as $entry): ?>
            <?php [$moodLabel, $moodIcon] = JOURNAL_MOODS[$entry['mood']]; ?>
            <?php $label = date('l, j F Y', strtotime($entry['entry_date'])); ?>
            <article class="card entry" data-id="<?= (int) $entry['id'] ?>" data-mood="<?= e($entry['mood']) ?>"
                     data-content="<?= e($entry['content']) ?>" data-label="<?= e($label) ?>">
                <div class="entry-head">
                    <h3><?= e($label) ?></h3>
                    <span class="chip mood-<?= e($entry['mood']) ?>"><i data-lucide="<?= e($moodIcon) ?>"></i> <?= e($moodLabel) ?></span>
                    <div class="task-actions">
                        <button type="button" class="icon-button entry-edit" aria-label="Edit entry from <?= e($label) ?>"><i data-lucide="pencil"></i></button>
                        <button type="button" class="icon-button entry-delete" aria-label="Delete entry from <?= e($label) ?>"><i data-lucide="trash-2"></i></button>
                    </div>
                </div>
                <p class="entry-text"><?= e($entry['content']) ?></p>
            </article>
        <?php endforeach; ?>
        </div>

        <?php if ($page > 1 || $hasMore): ?>
            <nav class="pager">
                <?php if ($page > 1): ?><a class="button ghost" href="<?= e(journal_link(['page' => $page - 1 > 1 ? $page - 1 : null])) ?>">Newer entries</a><?php endif; ?>
                <?php if ($hasMore): ?><a class="button ghost" href="<?= e(journal_link(['page' => $page + 1])) ?>">Older entries</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
</div>

<dialog id="entryDialog">
    <form id="entryForm" class="form-grid">
        <h2 id="entryDialogTitle">New entry</h2>
        <input type="hidden" name="id" value="">
        <fieldset class="mood-picker">
            <legend>How are you feeling?</legend>
            <?php foreach (JOURNAL_MOODS as $key => [$label, $icon]): ?>
                <label class="mood-option">
                    <input type="radio" name="mood" value="<?= e($key) ?>" required>
                    <span class="mood-card mood-<?= e($key) ?>"><i data-lucide="<?= e($icon) ?>"></i> <?= e($label) ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <label>Your reflection
            <textarea name="content" rows="8" required maxlength="10000" placeholder="What happened today? What are you grateful for?"></textarea>
        </label>
        <div class="form-actions">
            <button type="button" class="button ghost" data-close>Cancel</button>
            <button type="submit" class="button">Save entry</button>
        </div>
    </form>
</dialog>

<dialog id="deleteDialog">
    <div class="form-grid">
        <h2>Delete this entry?</h2>
        <p class="muted">This cannot be undone.</p>
        <div class="form-actions">
            <button type="button" class="button ghost" data-close>Keep it</button>
            <button type="button" class="button danger" id="confirmDelete">Delete</button>
        </div>
    </div>
</dialog>

<script src="<?= url('assets/js/api.js') ?>"></script>
<script src="<?= url('assets/js/journal.js') ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>