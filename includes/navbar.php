<header class="navbar">
    <div class="navbar-left">
        <button type="button" class="icon-button menu-button" id="menuButton"
                aria-label="Open menu" aria-expanded="false">
            <i data-lucide="menu"></i>
        </button>
        <span class="muted"><?= date('l, j F Y') ?></span>
    </div>
    <div class="navbar-right">
        <span class="user-name"><?= e($user['username']) ?></span>
        <a class="icon-button bell" href="<?= url('notifications/') ?>"
           aria-label="Notifications<?= $unread > 0 ? ', ' . $unread . ' unread' : '' ?>">
            <i data-lucide="bell"></i>
            <?php if ($unread > 0): ?><span class="bell-count"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
        </a>
        <button type="button" class="icon-button" id="themeToggle" aria-label="Switch light or dark theme">
            <i data-lucide="sun-moon"></i>
        </button>
        <form method="post" action="<?= url('logout.php') ?>">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="icon-button" aria-label="Log out">
                <i data-lucide="log-out"></i>
            </button>
        </form>
    </div>
</header>