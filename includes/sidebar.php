<?php
// [key, label, icon, path]. A null path means "not built yet".
$menu = [
    ['dashboard', 'Dashboard', 'house', 'dashboard.php'],
    ['tasks', 'Tasks', 'list-checks', 'tasks/'],
    ['calendar', 'Calendar', 'calendar-days', 'calendar/'],
    ['habits', 'Habits', 'repeat', 'habits/'],
    ['focus', 'Focus room', 'timer', 'focus/'],
    ['garden', 'Garden', 'flower-2', 'garden/'],
    ['journal', 'Journal', 'book-heart', 'journal/'],
    ['analytics', 'Analytics', 'chart-column', 'analytics/'],
    ['settings', 'Settings', 'settings', 'settings/'],
];
?>
<aside class="sidebar">
    <a class="brand" href="<?= url('dashboard.php') ?>">
        <i data-lucide="flower"></i> Bloom
    </a>
    <nav>
        <?php foreach ($menu as [$key, $label, $icon, $path]): ?>
            <?php if ($path): ?>
                <a class="nav-link <?= $activePage === $key ? 'active' : '' ?>" href="<?= url($path) ?>">
                    <i data-lucide="<?= e($icon) ?>"></i> <?= e($label) ?>
                </a>
            <?php else: ?>
                <span class="nav-link soon">
                    <i data-lucide="<?= e($icon) ?>"></i> <?= e($label) ?> <small>Soon</small>
                </span>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <p class="tagline">Small steps.<br>Beautiful growth.</p>
</aside>