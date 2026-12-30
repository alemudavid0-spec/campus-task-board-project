<?php
require_once __DIR__ . '/config/db.php';

$page_title = 'Micro-Internship & Campus Task Board | Wachemo University';
$isLoggedIn = is_logged_in();
$role = current_role();
$user = current_user();
$firstName = $user !== null ? first_name((string) $user['full_name']) : '';
$categories = category_options();

$taskStmt = $pdo->query(
    "SELECT t.task_id, t.title, t.description, t.category, t.reward_amount, t.deadline, t.created_at,
            u.full_name AS provider_name, u.organization_name AS provider_org, u.provider_type AS provider_type,
            (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.task_id) AS application_count
     FROM tasks t
     INNER JOIN users u ON u.user_id = t.provider_id
     WHERE t.status = 'open' AND t.is_archived = 0 AND t.deadline >= CURDATE()
     ORDER BY t.created_at DESC, t.task_id DESC"
);
$openTasks = $taskStmt->fetchAll();
$openCount = count($openTasks);

$openRewardTotal = 0.0;
$categoryCounts = array_fill_keys($categories, 0);
foreach ($openTasks as $taskRow) {
    $openRewardTotal += (float) $taskRow['reward_amount'];
    if (isset($categoryCounts[$taskRow['category']])) {
        $categoryCounts[$taskRow['category']]++;
    }
}

$approvedCount = (int) $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'approved'")->fetchColumn();
$studentCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND account_status = 'active'")->fetchColumn();
$providerCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'provider' AND account_status = 'active'")->fetchColumn();
$totalPaid = (float) $pdo->query(
    "SELECT COALESCE(SUM(t.reward_amount), 0)
     FROM applications a INNER JOIN tasks t ON t.task_id = a.task_id
     WHERE a.status = 'approved'"
)->fetchColumn();

require __DIR__ . '/includes/header.php';

if (!$isLoggedIn): ?><div class="container"><?php endif; ?>

<?php if (!$isLoggedIn): ?>
    <section class="hero" aria-labelledby="hero-title">
        <div class="hero-bento">
            <div class="hero-main">
                <div>
                    <p class="eyebrow"><?= icon('sparkles') ?> Micro-Internship &amp; Campus Task Board</p>
                    <h1 class="hero-title" id="hero-title">Turn campus tasks into <span class="text-accent">verified proof.</span></h1>
                    <p class="hero-lead">
                        Students pitch on short, real projects posted by Wachemo University offices, clubs, and Hossana
                        businesses. Complete the work, earn a provider review, and graduate with a portfolio that shows
                        what you can actually do.
                    </p>
                    <div class="hero-actions">
                        <a class="btn btn--primary btn--lg" href="#task-board"><?= icon('search') ?> Browse open tasks</a>
                        <a class="btn btn--hero btn--lg" href="<?= e(url('register.php')) ?>">Create an account</a>
                    </div>
                </div>
                <div class="hero-stats" aria-label="Board statistics">
                    <div class="hero-stat">
                        <strong><?= $openCount ?></strong>
                        <span>Open task<?= $openCount === 1 ? '' : 's' ?> right now</span>
                    </div>
                    <div class="hero-stat">
                        <strong><?= $studentCount ?></strong>
                        <span>Student<?= $studentCount === 1 ? '' : 's' ?> on the board</span>
                    </div>
                    <div class="hero-stat">
                        <strong><?= $approvedCount ?></strong>
                        <span>Verified completion<?= $approvedCount === 1 ? '' : 's' ?></span>
                    </div>
                </div>
            </div>

            <div class="hero-side">
                <div class="hero-coral">
                    <span class="hero-coral__label"><?= icon('wallet') ?> Paid in Ethiopian Birr</span>
                    <span class="hero-coral__value"><?= e(etb($totalPaid)) ?></span>
                    <span class="hero-coral__hint">Approved student rewards on the board so far</span>
                </div>
                <div class="hero-steps-card">
                    <h2>How it works <span class="badge">3 simple steps</span></h2>
                    <ol class="hero-steps">
                        <li class="hero-step">
                            <span class="hero-step__num" aria-hidden="true">01</span>
                            <span><strong>Find a task and pitch</strong>Check the ETB reward and deadline, then send a short pitch explaining why you fit.</span>
                        </li>
                        <li class="hero-step">
                            <span class="hero-step__num" aria-hidden="true">02</span>
                            <span><strong>Get accepted and deliver</strong>Once accepted, finish the work and submit your GitHub, Drive, or live demo link.</span>
                        </li>
                        <li class="hero-step">
                            <span class="hero-step__num" aria-hidden="true">03</span>
                            <span><strong>Earn a verified review</strong>Approved work with a 1–5 star review is added to your public student portfolio.</span>
                        </li>
                    </ol>
                </div>
            </div>
        </div>

        <div class="hero-tiles">
            <article class="mini-tile mini-tile--coral" style="--i: 0;">
                <span class="mini-tile__icon" aria-hidden="true"><?= icon('graduation') ?></span>
                <div><strong>For students</strong><span>Pitch, deliver, and collect verified reviews in ETB-paid tasks.</span></div>
            </article>
            <article class="mini-tile mini-tile--emerald" style="--i: 1;">
                <span class="mini-tile__icon" aria-hidden="true"><?= icon('briefcase') ?></span>
                <div><strong>For providers</strong><span>Departments, clubs, and Hossana businesses post tasks and approve work.</span></div>
            </article>
            <article class="mini-tile mini-tile--amber" style="--i: 2;">
                <span class="mini-tile__icon" aria-hidden="true"><?= icon('shield') ?></span>
                <div><strong>Protected history</strong><span>Tasks are archived, never deleted — student portfolios never lose proof.</span></div>
            </article>
        </div>
    </section>
<?php else: ?>
    <?php
    $quickActions = [];
    if ($role === 'student') {
        $quickActions[] = ['href' => '#task-board', 'label' => 'Browse open tasks', 'class' => 'btn--primary', 'icon' => 'search'];
        $quickActions[] = ['href' => url('student/dashboard.php#applications'), 'label' => 'My pitches', 'class' => 'btn--hero', 'icon' => 'file-text'];
        $quickActions[] = ['href' => url('portfolio.php'), 'label' => 'My portfolio', 'class' => 'btn--ghost', 'icon' => 'award'];
        $jumpLinks = [
            ['href' => url('student/dashboard.php'), 'label' => 'Student dashboard', 'icon' => 'grid'],
            ['href' => url('student/dashboard.php#applications'), 'label' => 'My pitches & tasks', 'icon' => 'file-text'],
            ['href' => url('portfolio.php'), 'label' => 'Public portfolio', 'icon' => 'award'],
        ];
        $greetingNote = 'Pick a project, send a pitch, and turn finished work into verified portfolio proof.';
    } elseif ($role === 'provider') {
        if (is_provider_active()) {
            $quickActions[] = ['href' => url('post_task.php'), 'label' => 'Post a new task', 'class' => 'btn--primary', 'icon' => 'plus'];
            $quickActions[] = ['href' => url('provider/dashboard.php#tasks'), 'label' => 'Manage my tasks', 'class' => 'btn--hero', 'icon' => 'briefcase'];
        } else {
            $quickActions[] = ['href' => url('provider/dashboard.php'), 'label' => 'View approval status', 'class' => 'btn--primary', 'icon' => 'clock'];
        }
        $quickActions[] = ['href' => '#task-board', 'label' => 'Browse the board', 'class' => 'btn--ghost', 'icon' => 'search'];
        $jumpLinks = [
            ['href' => url('provider/dashboard.php'), 'label' => 'Provider dashboard', 'icon' => 'grid'],
            ['href' => url('provider/dashboard.php#tasks'), 'label' => 'My posted tasks', 'icon' => 'briefcase'],
            ['href' => url('notifications.php'), 'label' => 'Notifications', 'icon' => 'bell'],
        ];
        $greetingNote = is_provider_active()
            ? 'Review new pitches, accept the best fit, and approve submitted work with feedback.'
            : 'Your provider account is waiting for admin approval. You can browse tasks and complete your profile meanwhile.';
    } else {
        $quickActions[] = ['href' => url('admin/dashboard.php'), 'label' => 'Moderation overview', 'class' => 'btn--primary', 'icon' => 'shield'];
        $quickActions[] = ['href' => url('admin/users.php'), 'label' => 'Manage users', 'class' => 'btn--hero', 'icon' => 'users'];
        $quickActions[] = ['href' => url('admin/disputes.php'), 'label' => 'Disputes', 'class' => 'btn--ghost', 'icon' => 'scale'];
        $jumpLinks = [
            ['href' => url('admin/dashboard.php'), 'label' => 'Admin dashboard', 'icon' => 'grid'],
            ['href' => url('admin/users.php'), 'label' => 'Users & providers', 'icon' => 'users'],
            ['href' => url('admin/tasks.php'), 'label' => 'Moderate tasks', 'icon' => 'briefcase'],
        ];
        $greetingNote = 'Keep providers verified, tasks healthy, and student work protected across the campus board.';
    }
    ?>
    <section class="hero" aria-labelledby="hero-title">
        <div class="hero-bento">
            <div class="hero-main">
                <div>
                    <p class="eyebrow"><?= icon('sparkles') ?> <?= e(role_label($role)) ?> workspace &middot; Wachemo University</p>
                    <h1 class="hero-title" id="hero-title">Welcome back, <?= e($firstName) ?>.</h1>
                    <p class="hero-lead"><strong style="color:#fff;"><?= $openCount ?>+ Tasks Available Today.</strong> <?= e($greetingNote) ?></p>
                    <div class="hero-actions">
                        <?php foreach ($quickActions as $action): ?>
                            <a class="btn <?= e($action['class']) ?> btn--lg" href="<?= e($action['href']) ?>"><?= icon($action['icon']) ?> <?= e($action['label']) ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="hero-stats" aria-label="Board statistics">
                    <div class="hero-stat">
                        <strong><?= $openCount ?></strong>
                        <span>Open task<?= $openCount === 1 ? '' : 's' ?> today</span>
                    </div>
                    <div class="hero-stat">
                        <strong><?= e(etb($openRewardTotal)) ?></strong>
                        <span>ETB in open rewards</span>
                    </div>
                    <div class="hero-stat">
                        <strong><?= $approvedCount ?></strong>
                        <span>Verified completion<?= $approvedCount === 1 ? '' : 's' ?></span>
                    </div>
                </div>
            </div>

            <div class="hero-side">
                <div class="hero-coral">
                    <span class="hero-coral__label"><?= icon('zap') ?> Tasks available today</span>
                    <span class="hero-coral__value"><?= $openCount ?>+</span>
                    <span class="hero-coral__hint"><?= $openCount === 1 ? 'One open task is waiting for a strong pitch' : 'Open tasks are waiting for a strong pitch' ?> &middot; <?= $providerCount ?> active provider<?= $providerCount === 1 ? '' : 's' ?></span>
                </div>
                <div class="hero-steps-card">
                    <h2>Jump back in <span class="badge">Shortcuts</span></h2>
                    <ul class="side-nav__list">
                        <?php foreach ($jumpLinks as $link): ?>
                            <li>
                                <a class="side-link" href="<?= e($link['href']) ?>">
                                    <span class="side-link__icon"><?= icon($link['icon']) ?></span>
                                    <span class="side-link__label"><?= e($link['label']) ?></span>
                                    <?= icon('chevron-right') ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </section>
<?php endif; ?>

<section class="section" id="task-board" aria-labelledby="board-title">
    <div class="section-head">
        <div>
            <p class="eyebrow">Open opportunities</p>
            <h2 id="board-title">Open campus tasks</h2>
            <p>Search by keyword or filter by category. Every task listed here is open for student pitches and shows its reward in Ethiopian Birr.</p>
        </div>
        <?php if ($role === 'provider' && is_provider_active()): ?>
            <a class="btn btn--primary" href="<?= e(url('post_task.php')) ?>"><?= icon('plus') ?> Post a task</a>
        <?php endif; ?>
    </div>

    <div class="toolbar" role="search" aria-label="Search and filter open tasks">
        <div class="toolbar__row">
            <div class="search-pill">
                <label class="sr-only" for="task-search">Search tasks by title or keyword</label>
                <?= icon('search') ?>
                <input type="search" id="task-search" name="q" placeholder="Search by title, skill, or provider..." autocomplete="off" maxlength="80" aria-controls="task-grid">
            </div>
            <p class="toolbar__count" id="task-result-count" aria-live="polite">Showing <?= $openCount ?> of <?= $openCount ?> task<?= $openCount === 1 ? '' : 's' ?></p>
        </div>
        <div class="toolbar__row">
            <div class="filter-group" role="group" aria-label="Filter tasks by category">
                <button type="button" class="filter-btn is-active" data-filter="All" aria-pressed="true">All <span class="filter-btn__count"><?= $openCount ?></span></button>
                <?php foreach ($categories as $category): ?>
                    <button type="button" class="filter-btn" data-filter="<?= e($category) ?>" aria-pressed="false"><?= e($category) ?> <span class="filter-btn__count"><?= $categoryCounts[$category] ?? 0 ?></span></button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if (empty($openTasks)): ?>
        <div class="empty-state">
            <div class="empty-state__icon" aria-hidden="true"><?= icon('inbox') ?></div>
            <h3>No open tasks right now</h3>
            <p>New campus tasks appear here as soon as a provider publishes them. Check back soon or set up your account so you are ready to pitch.</p>
            <div class="empty-state__actions">
                <?php if ($role === 'provider' && is_provider_active()): ?>
                    <a class="btn btn--primary" href="<?= e(url('post_task.php')) ?>">Post the first task</a>
                <?php elseif ($role === 'student'): ?>
                    <a class="btn btn--primary" href="<?= e(url('student/dashboard.php')) ?>">Go to my dashboard</a>
                <?php elseif ($role === null): ?>
                    <a class="btn btn--primary" href="<?= e(url('register.php')) ?>">Create an account</a>
                    <a class="btn btn--secondary" href="<?= e(url('login.php')) ?>">Log in</a>
                <?php else: ?>
                    <a class="btn btn--primary" href="<?= e(role_home($role)) ?>">Go to my dashboard</a>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="task-grid" id="task-grid">
            <?php foreach ($openTasks as $index => $task): ?>
                <?php
                $taskId = (int) $task['task_id'];
                $providerLabel = (string) (($task['provider_org'] ?? '') !== '' ? $task['provider_org'] : $task['provider_name']);
                $rewardLabel = etb($task['reward_amount']);
                $searchBlob = $task['title'] . ' ' . $task['description'] . ' ' . $task['provider_name'] . ' ' . $providerLabel . ' '
                    . $task['category'] . ' ' . $rewardLabel . ' ' . $task['reward_amount'] . ' ' . ($task['provider_type'] ?? '');
                $searchBlob = lower_text((string) preg_replace('/\s+/', ' ', $searchBlob));
                ?>
                <article class="task-card" data-task-card data-category="<?= e($task['category']) ?>" data-search="<?= e($searchBlob) ?>" style="--i: <?= min((int) $index, 8) ?>;">
                    <div class="task-card__top">
                        <span class="badge badge--cat-<?= e(category_slug($task['category'])) ?>"><?= e($task['category']) ?></span>
                        <span class="etb-pill"><?= icon('wallet') ?> <?= e($rewardLabel) ?></span>
                    </div>

                    <h3 class="task-card__title">
                        <a href="<?= e(url('task.php?task_id=' . $taskId)) ?>"><?= e($task['title']) ?></a>
                    </h3>
                    <p class="task-card__desc"><?= e($task['description']) ?></p>

                    <div class="task-card__meta">
                        <div class="task-card__meta-row">
                            <span class="avatar avatar--xs avatar--amber" aria-hidden="true"><?= e(initials((string) $task['provider_name'])) ?></span>
                            <span>Posted by <span class="provider-name"><?= e($providerLabel) ?></span></span>
                        </div>
                        <div class="task-card__meta-row">
                            <?= icon('clock') ?>
                            <span>Deadline <strong><?= e(format_date($task['deadline'])) ?></strong> &middot; <?= (int) $task['application_count'] ?> application<?= (int) $task['application_count'] === 1 ? '' : 's' ?></span>
                        </div>
                    </div>

                    <div class="task-card__footer">
                        <span class="deadline-tag<?= deadline_tag_class((string) $task['deadline']) ?>"><?= icon('clock') ?> <?= e(days_left_label((string) $task['deadline'])) ?></span>
                        <a class="text-link" href="<?= e(url('task.php?task_id=' . $taskId)) ?>" aria-label="View details for <?= e($task['title']) ?>">
                            View details <?= icon('arrow-right') ?>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="empty-state" id="filter-empty" hidden>
            <div class="empty-state__icon" aria-hidden="true"><?= icon('search') ?></div>
            <h3>No tasks match your filters</h3>
            <p>Try a different keyword or choose another category to see more open tasks.</p>
            <div class="empty-state__actions">
                <button type="button" class="btn btn--primary" data-clear-filters>Clear search &amp; filters</button>
            </div>
        </div>
    <?php endif; ?>
</section>

<section class="section" id="how-it-works" aria-labelledby="how-title">
    <div class="section-head">
        <div>
            <p class="eyebrow">Built for campus</p>
            <h2 id="how-title">Small tasks. Real experience.</h2>
            <p>Campus Task Board keeps the process simple for students and for the offices, clubs, and businesses that post the work.</p>
        </div>
    </div>

    <div class="steps-grid">
        <article class="step-card">
            <span class="step-card__num" aria-hidden="true">01</span>
            <div>
                <h3>Discover and pitch</h3>
                <p>Open tasks show the ETB reward, category, provider, and deadline up front. Apply with a focused pitch that explains why you are a good fit.</p>
            </div>
        </article>
        <article class="step-card">
            <span class="step-card__num" aria-hidden="true">02</span>
            <div>
                <h3>Do the work and submit</h3>
                <p>When a provider accepts your pitch, the task moves to in progress. Submit a GitHub, Google Drive, or live demo link once the work is done.</p>
            </div>
        </article>
        <article class="step-card">
            <span class="step-card__num" aria-hidden="true">03</span>
            <div>
                <h3>Get reviewed and verified</h3>
                <p>Providers approve submitted work with a 1–5 star rating and written feedback. Approved tasks appear on your public portfolio page.</p>
            </div>
        </article>
    </div>

    <div class="cta-band" id="for-providers">
        <div class="cta-band__text">
            <h2>Have a task that a student can help with?</h2>
            <p>Post a short project with a clear deliverable and reward in ETB. Review applicants, accept the best pitch, and approve the finished work with feedback — all in one workspace.</p>
        </div>
        <div class="cta-band__actions">
            <?php if ($role === 'provider' && is_provider_active()): ?>
                <a class="btn btn--amber" href="<?= e(url('post_task.php')) ?>"><?= icon('plus') ?> Post a task</a>
                <a class="btn btn--hero" href="<?= e(url('provider/dashboard.php')) ?>">Provider dashboard</a>
            <?php elseif ($role === 'student'): ?>
                <a class="btn btn--amber" href="<?= e(url('student/dashboard.php')) ?>">Go to my dashboard</a>
                <a class="btn btn--hero" href="<?= e(url('portfolio.php')) ?>">View my portfolio</a>
            <?php elseif ($role === 'provider'): ?>
                <a class="btn btn--amber" href="<?= e(url('provider/dashboard.php')) ?>">View approval status</a>
                <a class="btn btn--hero" href="<?= e(url('profile.php')) ?>">Complete profile</a>
            <?php elseif ($role === 'admin'): ?>
                <a class="btn btn--amber" href="<?= e(url('admin/dashboard.php')) ?>">Open admin panel</a>
                <a class="btn btn--hero" href="<?= e(url('admin/users.php?role=provider&status=pending')) ?>">Review pending providers</a>
            <?php else: ?>
                <a class="btn btn--amber" href="<?= e(url('register.php')) ?>">Join as a provider</a>
                <a class="btn btn--hero" href="<?= e(url('login.php')) ?>">Log in</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if (!$isLoggedIn): ?></div><?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
