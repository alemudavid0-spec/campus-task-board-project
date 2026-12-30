<?php
require_once __DIR__ . '/../config/db.php';

$page_title = $page_title ?? 'Campus Task Board — Wachemo University';
$meta_description = $meta_description ?? 'Micro-Internship & Campus Task Board connects Wachemo University students with campus providers for short, real tasks that build verified portfolios.';
$current_user = current_user();
$current_role = $current_user['role'] ?? null;
$route = current_script_route();
$isWorkspace = $current_user !== null;
$body_class = $body_class ?? '';
$flashes = pull_flashes();
$year = date('Y');

$renderFlashes = static function (array $list): void {
    if (empty($list)) {
        return;
    }
    echo '<div class="flash-stack" aria-live="polite">';
    foreach ($list as $flash) {
        $type = in_array($flash['type'] ?? '', ['success', 'error', 'warning', 'info'], true) ? $flash['type'] : 'info';
        $role = in_array($type, ['error', 'warning'], true) ? 'alert' : 'status';
        $iconName = ['success' => 'check-circle', 'error' => 'alert', 'warning' => 'alert', 'info' => 'sparkles'][$type];
        echo '<div class="alert alert--' . e($type) . '" role="' . e($role) . '" data-auto-dismiss="8000">';
        echo '<span class="alert__icon">' . icon($iconName) . '</span>';
        echo '<p class="alert__text">' . e($flash['message'] ?? '') . '</p>';
        echo '<button type="button" class="alert__close" data-dismiss-alert aria-label="Dismiss message">' . icon('x') . '</button>';
        echo '</div>';
    }
    echo '</div>';
};
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= e($meta_description) ?>">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#F4F5F7">
    <title><?= e($page_title) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/favicon.svg')) ?>">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('ctb-theme');
                if (!saved) {
                    saved = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                }
                document.documentElement.setAttribute('data-theme', saved === 'dark' ? 'dark' : 'light');
            } catch (error) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>
    <link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
    <script src="<?= e(url('assets/site.js')) ?>" defer></script>
    <script src="<?= e(url('assets/app.js')) ?>" defer></script>
</head>
<body class="<?= $isWorkspace ? 'app-body' : 'public-body' ?> <?= e($body_class) ?>" data-route="<?= e($route) ?>">
<a class="skip-link" href="#main-content">Skip to main content</a>

<?php if ($isWorkspace): ?>
    <?php
    $navItems = workspace_nav($pdo, $current_user);
    $navGroups = [];
    foreach ($navItems as $item) {
        $navGroups[$item['group']][] = $item;
    }
    $unreadCount = unread_notifications_count($pdo, (int) $current_user['user_id']);
    $firstName = first_name((string) $current_user['full_name']);
    $roleLabel = role_label($current_role);
    $accountStatus = (string) ($current_user['account_status'] ?? 'active');
    $roleHome = role_home($current_role);
    $roleIcon = $current_role === 'admin' ? 'shield' : ($current_role === 'provider' ? 'briefcase' : 'graduation');
    $avatarTone = $current_role === 'admin' ? 'avatar--dark' : ($current_role === 'provider' ? 'avatar--emerald' : 'avatar--coral');
    $profileMeta = $roleLabel;
    if ($current_role === 'provider' && !empty($current_user['organization_name'])) {
        $profileMeta .= ' · ' . $current_user['organization_name'];
    } elseif ($current_role === 'admin') {
        $profileMeta .= ' · Wachemo University';
    }
    $topbarTitle = $topbar_title ?? ($page_kicker ?? $roleLabel . ' workspace');
    ?>
    <div class="app-shell" data-app-shell>
        <aside class="rail" aria-label="Quick actions">
            <a class="rail__brand" href="<?= e(url('index.php')) ?>" aria-label="Campus Task Board home" data-tip="Campus Board"><?= icon('zap') ?></a>

            <button class="rail__btn rail__sidebar-toggle" type="button" data-sidebar-toggle aria-controls="workspace-sidebar" aria-expanded="true" data-tip="Collapse sidebar" aria-label="Collapse sidebar" title="Collapse sidebar"><?= icon('panel-left') ?></button>

            <div class="rail__group" role="group" aria-label="Shortcuts">
                <a class="rail__btn<?= in_array($route, ['student/dashboard.php', 'provider/dashboard.php', 'admin/dashboard.php'], true) ? ' is-active' : '' ?>" href="<?= e($roleHome) ?>" data-tip="Dashboard" aria-label="Dashboard"><?= icon('grid') ?></a>
                <a class="rail__btn" href="<?= e(url('index.php')) ?>#task-board" data-tip="Browse tasks" aria-label="Browse tasks"><?= icon('search') ?></a>
                <?php if ($current_role === 'provider' && is_provider_active()): ?>
                    <a class="rail__btn" href="<?= e(url('post_task.php')) ?>" data-tip="Post a task" aria-label="Post a task"><?= icon('plus') ?></a>
                <?php endif; ?>
                <a class="rail__btn<?= $route === 'notifications.php' ? ' is-active' : '' ?>" href="<?= e(url('notifications.php')) ?>" data-tip="Notifications" aria-label="Notifications<?= $unreadCount > 0 ? ' (' . $unreadCount . ' unread)' : '' ?>">
                    <?= icon('bell') ?>
                    <?php if ($unreadCount > 0): ?><span class="rail__dot" aria-hidden="true"></span><?php endif; ?>
                </a>
            </div>

            <div class="rail__group rail__group--end">
                <button class="rail__btn" type="button" data-theme-toggle data-tip="Toggle theme" aria-label="Toggle light or dark theme">
                    <span class="theme-icon theme-icon--sun"><?= icon('sun') ?></span>
                    <span class="theme-icon theme-icon--moon"><?= icon('moon') ?></span>
                </button>
                <a class="rail__btn rail__btn--danger" href="<?= e(url('logout.php')) ?>" data-tip="Log out" aria-label="Log out"><?= icon('logout') ?></a>
            </div>
        </aside>

        <aside class="sidebar" id="workspace-sidebar" aria-label="Workspace navigation">
            <div class="sidebar__head">
                <a class="brand" href="<?= e(url('index.php')) ?>">
                    <span class="brand__mark" aria-hidden="true"><?= icon('zap') ?></span>
                    <span class="brand__text">
                        <strong>Campus Board</strong>
                        <small>Wachemo University</small>
                    </span>
                </a>
            </div>

            <nav class="side-nav" aria-label="Main navigation">
                <?php foreach ($navGroups as $groupLabel => $groupItems): ?>
                    <div class="side-nav__group">
                        <p class="side-nav__label"><?= e($groupLabel) ?></p>
                        <ul class="side-nav__list">
                            <?php foreach ($groupItems as $item): ?>
                                <li>
                                    <a class="side-link<?= $item['active'] ? ' is-active' : '' ?>" href="<?= e($item['href']) ?>"<?= $item['active'] ? ' aria-current="page"' : '' ?>>
                                        <span class="side-link__icon"><?= icon($item['icon']) ?></span>
                                        <span class="side-link__label"><?= e($item['label']) ?></span>
                                        <?php if ((int) $item['badge'] > 0): ?>
                                            <span class="side-link__badge" aria-label="<?= (int) $item['badge'] ?> pending"><?= (int) $item['badge'] > 99 ? '99+' : (int) $item['badge'] ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar__foot">
                <?php if ($current_role === 'provider' && $accountStatus === 'pending'): ?>
                    <div class="sidebar__notice">
                        <?= icon('clock') ?>
                        <span>Awaiting admin approval</span>
                    </div>
                <?php endif; ?>
                <div class="sidebar-user">
                    <span class="avatar avatar--sm <?= e($avatarTone) ?>" aria-hidden="true"><?= e(initials((string) $current_user['full_name'])) ?></span>
                    <span class="sidebar-user__text">
                        <strong><?= e($current_user['full_name']) ?></strong>
                        <small><?= e($roleLabel) ?></small>
                    </span>
                    <a class="icon-btn icon-btn--sm" href="<?= e(url('profile.php')) ?>" aria-label="Profile settings" title="Profile settings"><?= icon('settings') ?></a>
                </div>
            </div>
        </aside>

        <button class="sidebar-scrim" type="button" data-sidebar-close aria-label="Close navigation" tabindex="-1"></button>

        <div class="app-main">
            <header class="topbar">
                <div class="topbar__left">
                    <button class="icon-btn topbar__sidebar-toggle" type="button" data-sidebar-toggle aria-controls="workspace-sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar"><?= icon('panel-left') ?></button>
                    <button class="icon-btn topbar__menu" type="button" data-mobile-nav aria-label="Open navigation" aria-controls="workspace-sidebar"><?= icon('menu') ?></button>
                    <div class="topbar__heading">
                        <span class="topbar__kicker"><?= e($roleLabel) ?> workspace</span>
                        <strong class="topbar__title"><?= e($topbarTitle) ?></strong>
                    </div>
                </div>

                <form class="topbar-search" action="<?= e(url('index.php')) ?>#task-board" method="get" role="search">
                    <label class="sr-only" for="global-search">Search open tasks</label>
                    <?= icon('search') ?>
                    <input type="search" id="global-search" name="q" placeholder="Search tasks, skills, providers..." autocomplete="off" maxlength="80">
                </form>

                <div class="topbar__actions">
                    <a class="icon-btn topbar__bell" href="<?= e(url('notifications.php')) ?>" aria-label="Notifications<?= $unreadCount > 0 ? ' (' . $unreadCount . ' unread)' : '' ?>" title="Notifications">
                        <?= icon('bell') ?>
                        <?php if ($unreadCount > 0): ?><span class="icon-btn__dot" aria-hidden="true"><?= $unreadCount > 9 ? '9+' : $unreadCount ?></span><?php endif; ?>
                    </a>

                    <div class="dropdown" data-dropdown>
                        <button class="profile-pill" type="button" data-dropdown-toggle aria-expanded="false" aria-haspopup="true">
                            <span class="avatar avatar--sm <?= e($avatarTone) ?>" aria-hidden="true"><?= e(initials((string) $current_user['full_name'])) ?></span>
                            <span class="profile-pill__text">
                                <strong><?= e($current_user['full_name']) ?></strong>
                                <small><?= e($roleLabel) ?></small>
                            </span>
                            <?= icon('chevron-down', 'profile-pill__chev') ?>
                        </button>
                        <div class="dropdown__menu" data-dropdown-menu hidden>
                            <div class="dropdown__head">
                                <strong><?= e($current_user['full_name']) ?></strong>
                                <small><?= e($current_user['email']) ?></small>
                            </div>
                            <a class="dropdown__item" href="<?= e($roleHome) ?>"><?= icon('grid') ?> Dashboard</a>
                            <a class="dropdown__item" href="<?= e(url('profile.php')) ?>"><?= icon('settings') ?> Profile &amp; settings</a>
                            <a class="dropdown__item" href="<?= e(url('notifications.php')) ?>"><?= icon('bell') ?> Notifications<?php if ($unreadCount > 0): ?><span class="dropdown__badge"><?= (int) $unreadCount ?></span><?php endif; ?></a>
                            <div class="dropdown__sep"></div>
                            <a class="dropdown__item dropdown__item--danger" href="<?= e(url('logout.php')) ?>"><?= icon('logout') ?> Log out</a>
                        </div>
                    </div>
                </div>
            </header>

            <main id="main-content" class="app-content" tabindex="-1">
                <?php $renderFlashes($flashes); ?>
<?php else: ?>
    <header class="public-header" data-public-header>
        <div class="container public-header__inner">
            <a class="brand" href="<?= e(url('index.php')) ?>">
                <span class="brand__mark" aria-hidden="true"><?= icon('zap') ?></span>
                <span class="brand__text">
                    <strong>Campus Board</strong>
                    <small>Wachemo University</small>
                </span>
            </a>

            <button class="icon-btn public-header__toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="public-nav" aria-label="Open navigation menu"><?= icon('menu') ?></button>

            <nav class="public-nav" id="public-nav" aria-label="Primary navigation">
                <a href="<?= e(url('index.php')) ?>#task-board">Browse tasks</a>
                <a href="<?= e(url('index.php')) ?>#how-it-works">How it works</a>
                <a href="<?= e(url('index.php')) ?>#for-providers">For providers</a>
                <button class="icon-btn" type="button" data-theme-toggle aria-label="Toggle light or dark theme" title="Toggle theme">
                    <span class="theme-icon theme-icon--sun"><?= icon('sun') ?></span>
                    <span class="theme-icon theme-icon--moon"><?= icon('moon') ?></span>
                </button>
                <span class="public-nav__divider" aria-hidden="true"></span>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('login.php')) ?>">Log in</a>
                <a class="btn btn--primary btn--sm" href="<?= e(url('register.php')) ?>">Join the board</a>
            </nav>
        </div>
    </header>

    <main id="main-content" class="public-main" tabindex="-1">
        <div class="container"><?php $renderFlashes($flashes); ?></div>
<?php endif; ?>
