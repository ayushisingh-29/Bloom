<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/garden.php';

$user = require_login();
$pdo = db();
$userId = (int) $user['id'];

garden_sync($pdo, $userId); // unlock anything already earned

$points = garden_points($pdo, $userId);
$level = garden_level($points);

$statement = $pdo->prepare(
    'SELECT g.code, g.name, g.item_type, g.unlock_points, u.unlocked_at
     FROM garden_items g LEFT JOIN user_garden_items u ON u.item_id = g.id AND u.user_id = ?
     ORDER BY g.unlock_points'
);
$statement->execute([$userId]);
$items = $statement->fetchAll();

$unlocked = array_values(array_filter($items, fn($item) => $item['unlocked_at'] !== null));
$locked = array_values(array_filter($items, fn($item) => $item['unlocked_at'] === null));
$next = $locked[0] ?? null;

$sourceQuery = $pdo->prepare('SELECT source_type, SUM(points) AS total FROM reward_transactions WHERE user_id = ? GROUP BY source_type');
$sourceQuery->execute([$userId]);
$sources = array_column($sourceQuery->fetchAll(), 'total', 'source_type');

$pageTitle = 'Garden';
$activePage = 'garden';
$extraCss = ['garden.css'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-title">
    <h1>Your garden</h1>
</div>

<section class="card garden-summary">
    <div class="level-badge" aria-label="Level <?= $level['level'] ?>">
        <small>Level</small>
        <strong><?= $level['level'] ?></strong>
    </div>
    <div class="summary-main">
        <p><strong><?= $points ?></strong> points in total</p>
        <div class="bar" role="progressbar" aria-valuenow="<?= $level['into'] ?>" aria-valuemin="0" aria-valuemax="100">
            <span style="width: <?= $level['into'] ?>%"></span>
        </div>
        <p class="muted"><?= GARDEN_POINTS_PER_LEVEL - $level['into'] ?> points to level <?= $level['level'] + 1 ?></p>
        <?php if ($next): ?>
            <p class="muted">Next in your garden: <strong><?= e($next['name']) ?></strong>
                at <?= (int) $next['unlock_points'] ?> points (<?= (int) $next['unlock_points'] - $points ?> to go)</p>
        <?php else: ?>
            <p class="muted">You have unlocked everything. Your flowers keep growing.</p>
        <?php endif; ?>
    </div>
    <ul class="sources muted">
        <li>Tasks <strong><?= (int) ($sources['task'] ?? 0) ?></strong></li>
        <li>Habits <strong><?= (int) ($sources['habit'] ?? 0) ?></strong></li>
        <li>Focus <strong><?= (int) ($sources['focus'] ?? 0) ?></strong></li>
    </ul>
</section>

<section class="garden-scene" aria-label="Your garden">
    <?php foreach ($unlocked as $item): ?>
        <?php
        $isFlower = $item['item_type'] === 'flower';
        $stage = $isFlower ? growth_stage($points, (int) $item['unlock_points']) : 3;
        $caption = $isFlower ? GROWTH_STAGES[$stage] : 'Decoration';
        ?>
        <figure class="plot">
            <?= item_svg($item['code'], $item['item_type'], $stage, $item['name'] . ($isFlower ? ', ' . strtolower($caption) : '')) ?>
            <figcaption><strong><?= e($item['name']) ?></strong><span><?= e($caption) ?></span></figcaption>
        </figure>
    <?php endforeach; ?>
</section>

<?php if ($locked): ?>
<section class="card">
    <h2>Still to unlock</h2>
    <ul class="locked-list">
        <?php foreach ($locked as $item): ?>
            <li>
                <i data-lucide="lock"></i>
                <span><?= e($item['name']) ?> <small class="muted">(<?= $item['item_type'] === 'flower' ? 'flower' : 'decoration' ?>)</small></span>
                <small class="muted"><?= (int) $item['unlock_points'] ?> points</small>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<p class="muted">Earn points by completing tasks (+10), habits (+5) and focus sessions (+15).</p>
<?php require __DIR__ . '/../includes/footer.php'; ?>