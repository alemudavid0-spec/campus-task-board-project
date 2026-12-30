<?php
require_once __DIR__ . '/../config/db.php';
require_role('admin', 'admin/dashboard.php');
require_once __DIR__ . '/_common.php';

$adminId = (int) current_user_id();
$dashboardUrl = url('admin/dashboard.php');

/* --------------------------------------------------------------------------
 * Quick moderation actions (approve / suspend a provider)
 * ----------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to($dashboardUrl);
    }

    $action = (string) ($_POST['action'] ?? '');
    $returnTo = safe_redirect_target($_POST['return_to'] ?? '', 'admin/dashboard.php');

    if (in_array($action, ['approve_provider', 'suspend_user'], true)) {
        $targetId = positive_int_param($_POST['user_id'] ?? null);
        [$type, $message] = admin_apply_user_action($pdo, $action, $targetId, $adminId);
        flash($type, $message);
        redirect_to($returnTo);
    }

    flash('error', 'That action was not recognised.');
    redirect_to($dashboardUrl);
}

/* --------------------------------------------------------------------------
 * Platform statistics
 * ----------------------------------------------------------------------- */
$userCounts = ['student' => [], 'provider' => [], 'admin' => []];
foreach ($pdo->query('SELECT role, account_status, COUNT(*) AS total FROM users GROUP BY role, account_status')->fetchAll() as $row) {
    $userCounts[$row['role']][$row['account_status']] = (int) $row['total'];
}
$sumStatus = static fn(array $counts): int => array_sum($counts);

$totalStudents = $sumStatus($userCounts['student']);
$activeStudents = $userCounts['student']['active'] ?? 0;
$suspendedStudents = $userCounts['student']['suspended'] ?? 0;

$totalProviders = $sumStatus($userCounts['provider']);
$activeProviders = $userCounts['provider']['active'] ?? 0;
$pendingProviders = $userCounts['provider']['pending'] ?? 0;
$suspendedProviders = $userCounts['provider']['suspended'] ?? 0;

$taskStatusCounts = ['open' => 0, 'in_progress' => 0, 'completed' => 0, 'closed' => 0];
$archivedTasks = 0;
$categoryCounts = array_fill_keys(category_options(), 0);
foreach ($pdo->query('SELECT status, is_archived, category, COUNT(*) AS total FROM tasks GROUP BY status, is_archived, category')->fetchAll() as $row) {
    $count = (int) $row['total'];
    if (isset($categoryCounts[$row['category']])) {
        $categoryCounts[$row['category']] += $count;
    }
    if ((int) $row['is_archived'] === 1) {
        $archivedTasks += $count;
        continue;
    }
    if (isset($taskStatusCounts[$row['status']])) {
        $taskStatusCounts[$row['status']] += $count;
    }
}
$totalTasks = array_sum($taskStatusCounts) + $archivedTasks;
$openTasks = $taskStatusCounts['open'];
$completedTasks = $taskStatusCounts['completed'];

$etbTransacted = (float) $pdo->query(
    "SELECT COALESCE(SUM(t.reward_amount), 0)
     FROM applications a INNER JOIN tasks t ON t.task_id = a.task_id
     WHERE a.status = 'approved'"
)->fetchColumn();
$approvedCount = (int) $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'approved'")->fetchColumn();
$pendingPitches = (int) $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'pending'")->fetchColumn();
$submittedWork = (int) $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'submitted'")->fetchColumn();
$totalPitches = (int) $pdo->query('SELECT COUNT(*) FROM applications')->fetchColumn();
$openDisputes = (int) $pdo->query("SELECT COUNT(*) FROM disputes WHERE status = 'open'")->fetchColumn();
$resolvedDisputes = (int) $pdo->query("SELECT COUNT(*) FROM disputes WHERE status <> 'open'")->fetchColumn();

$providerApprovalRate = $totalProviders > 0 ? round(($activeProviders / $totalProviders) * 100) : 0;
$completionRate = ($openTasks + $taskStatusCounts['in_progress'] + $completedTasks + $taskStatusCounts['closed']) > 0
    ? round(($completedTasks / max(1, $openTasks + $taskStatusCounts['in_progress'] + $completedTasks + $taskStatusCounts['closed'])) * 100)
    : 0;

$categoryBars = [];
foreach ($categoryCounts as $label => $count) {
    $categoryBars[] = ['label' => (string) $label, 'value' => (int) $count, 'display' => (string) $count];
}
$statusBars = [
    ['label' => 'Open', 'value' => $taskStatusCounts['open'], 'display' => (string) $taskStatusCounts['open']],
    ['label' => 'In progress', 'value' => $taskStatusCounts['in_progress'], 'display' => (string) $taskStatusCounts['in_progress']],
    ['label' => 'Completed', 'value' => $taskStatusCounts['completed'], 'display' => (string) $taskStatusCounts['completed']],
    ['label' => 'Closed', 'value' => $taskStatusCounts['closed'], 'display' => (string) $taskStatusCounts['closed']],
    ['label' => 'Archived', 'value' => $archivedTasks, 'display' => (string) $archivedTasks],
];

/* --------------------------------------------------------------------------
 * Lists: pending providers, open disputes, recent pitches, recent sign-ups
 * ----------------------------------------------------------------------- */
$pendingProvidersList = [];
if ($pendingProviders > 0) {
    $pendingProvidersList = $pdo->query(
        "SELECT user_id, full_name, email, organization_name, provider_type, city, kebele, phone, created_at
         FROM users
         WHERE role = 'provider' AND account_status = 'pending'
         ORDER BY created_at ASC, user_id ASC
         LIMIT 6"
    )->fetchAll();
}

$openDisputesList = $pdo->query(
    "SELECT d.dispute_id, d.subject, d.message, d.created_at, d.task_id, d.application_id,
            t.title AS task_title, u.full_name AS reporter_name, u.role AS reporter_role, u.organization_name AS reporter_org
     FROM disputes d
     INNER JOIN tasks t ON t.task_id = d.task_id
     INNER JOIN users u ON u.user_id = d.reporter_id
     WHERE d.status = 'open'
     ORDER BY d.created_at DESC, d.dispute_id DESC
     LIMIT 5"
)->fetchAll();

$recentPitches = $pdo->query(
    "SELECT a.application_id, a.status, a.applied_at, a.task_id, t.title AS task_title, t.reward_amount,
            u.full_name AS student_name
     FROM applications a
     INNER JOIN tasks t ON t.task_id = a.task_id
     INNER JOIN users u ON u.user_id = a.student_id
     ORDER BY a.applied_at DESC, a.application_id DESC
     LIMIT 6"
)->fetchAll();

$recentUsers = $pdo->query(
    'SELECT user_id, full_name, email, role, account_status, is_verified, created_at
     FROM users
     ORDER BY created_at DESC, user_id DESC
     LIMIT 6'
)->fetchAll();

$adminFirstName = first_name((string) (current_user()['full_name'] ?? 'Admin'), 'Admin');
$page_title = 'Admin dashboard | Campus Task Board';
$topbar_title = 'Moderation overview';

require __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/carousel.php';
?>

<?php render_role_carousel('admin'); ?>

<section class="role-hero role-hero--admin" data-role-hero="admin" aria-labelledby="admin-hero-title">
    <div class="role-hero__content">
        <p class="role-hero__eyebrow"><?= icon('shield') ?> Admin moderation &middot; Wachemo University</p>
        <h1 class="role-hero__title" id="admin-hero-title">Welcome back, <?= e($adminFirstName) ?>.</h1>
        <p class="role-hero__subtitle">
            <span><?= icon('shield') ?> System Administrator</span>
            <span class="role-hero__dot" aria-hidden="true"></span>
            <span><?= icon('lock') ?> Platform security &amp; approvals</span>
        </p>
        <p class="role-hero__lead">Approve providers, keep the task board healthy, protect student work, and resolve disputes fairly from one secure moderation console.</p>
        <div class="role-hero__stats" role="list" aria-label="Platform quick stats">
            <div class="role-hero__stat" role="listitem"><strong><?= $pendingProviders ?></strong><span>Provider approvals</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= $openDisputes ?></strong><span>Open disputes</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= $totalStudents + $totalProviders + $sumStatus($userCounts['admin'] ?? []) ?></strong><span>Platform accounts</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= $approvedCount ?></strong><span>Verified projects</span></div>
        </div>
        <div class="role-hero__actions">
            <a class="btn btn--primary" href="<?= e(url('admin/users.php')) ?>"><?= icon('users') ?> Manage users</a>
            <a class="btn btn--ghost" href="<?= e(url('admin/tasks.php')) ?>"><?= icon('briefcase') ?> Moderate tasks</a>
            <a class="btn btn--ghost" href="<?= e(url('admin/disputes.php')) ?>"><?= icon('scale') ?> Disputes</a>
        </div>
    </div>
</section>

<div class="stat-grid stat-grid--5">
    <article class="stat-card" style="--i: 0;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('graduation') ?></span>
            <span class="stat-card__trend"><?= $activeStudents ?> active</span>
        </div>
        <span class="stat-card__label">Total students</span>
        <span class="stat-card__value"><?= $totalStudents ?></span>
        <span class="stat-card__hint"><?= $suspendedStudents > 0 ? $suspendedStudents . ' suspended account' . ($suspendedStudents === 1 ? '' : 's') : 'No suspended student accounts' ?></span>
    </article>
    <article class="stat-card stat-card--emerald" style="--i: 1;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('building') ?></span>
            <span class="stat-card__trend"><?= $pendingProviders ?> pending</span>
        </div>
        <span class="stat-card__label">Total providers</span>
        <span class="stat-card__value"><?= $totalProviders ?></span>
        <span class="stat-card__hint"><?= $activeProviders ?> approved &middot; <?= $pendingProviders ?> awaiting review &middot; <?= $suspendedProviders ?> suspended</span>
    </article>
    <article class="stat-card stat-card--amber" style="--i: 2;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('briefcase') ?></span>
            <span class="stat-card__trend"><?= $taskStatusCounts['in_progress'] ?> in progress</span>
        </div>
        <span class="stat-card__label">Open tasks</span>
        <span class="stat-card__value"><?= $openTasks ?></span>
        <span class="stat-card__hint">Accepting student pitches on the public board right now</span>
    </article>
    <article class="stat-card stat-card--blue" style="--i: 3;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('check-circle') ?></span>
            <span class="stat-card__trend"><?= $completionRate ?>% of live tasks</span>
        </div>
        <span class="stat-card__label">Completed tasks</span>
        <span class="stat-card__value"><?= $completedTasks ?></span>
        <span class="stat-card__hint">Approved student work published on verified portfolios</span>
    </article>
    <article class="stat-card stat-card--dark" style="--i: 4;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('wallet') ?></span>
            <span class="stat-card__trend"><?= $approvedCount ?> approved</span>
        </div>
        <span class="stat-card__label">Total ETB transacted</span>
        <span class="stat-card__value"><?= e(etb($etbTransacted)) ?></span>
        <span class="stat-card__hint">Rewards on approved work across the whole board (Ethiopian Birr)</span>
    </article>
</div>

<div class="dash-grid">
    <article class="card chart-card">
        <div class="chart-card__head">
            <h2 class="chart-card__title"><?= icon('shield') ?> Provider approval rate</h2>
            <span class="badge badge--<?= $pendingProviders > 0 ? 'pending' : 'verified' ?>"><?= $pendingProviders > 0 ? $pendingProviders . ' waiting' : 'All reviewed' ?></span>
        </div>
        <div class="ring-block">
            <?= ring_html((float) $providerApprovalRate, $providerApprovalRate . '%', 'Approved', 'ring--emerald') ?>
            <div class="ring-block__text">
                <strong><?= $activeProviders ?> of <?= $totalProviders ?> provider<?= $totalProviders === 1 ? '' : 's' ?> approved</strong>
                <p>Only approved providers can post tasks and manage applicants. New providers stay pending until an admin reviews them.</p>
                <a class="text-link" href="<?= e(url('admin/users.php?role=provider')) ?>">Review providers <?= icon('arrow-right') ?></a>
            </div>
        </div>
        <ul class="check-list">
            <li class="<?= $activeProviders > 0 ? 'is-done' : '' ?>"><span class="check-list__dot" aria-hidden="true"><?= icon('check') ?></span><span><?= $activeProviders ?> active provider<?= $activeProviders === 1 ? '' : 's' ?></span></li>
            <li class="<?= $pendingProviders === 0 ? 'is-done' : '' ?>"><span class="check-list__dot" aria-hidden="true"><?= icon('clock') ?></span><span><?= $pendingProviders ?> pending admin approval</span></li>
            <li class="<?= $suspendedProviders === 0 ? 'is-done' : '' ?>"><span class="check-list__dot" aria-hidden="true"><?= icon('ban') ?></span><span><?= $suspendedProviders ?> suspended account<?= $suspendedProviders === 1 ? '' : 's' ?></span></li>
        </ul>
    </article>

    <article class="card chart-card span-2">
        <div class="chart-card__head">
            <div>
                <h2 class="chart-card__title"><?= icon('bar-chart') ?> Tasks by category</h2>
                <p class="chart-card__hint">Every task ever posted on the board, grouped by its category — including archived tasks that are kept for history.</p>
            </div>
            <span class="badge"><?= $totalTasks ?> total task<?= $totalTasks === 1 ? '' : 's' ?></span>
        </div>
        <?= bar_chart_html($categoryBars, 'No tasks have been posted yet.') ?>
        <p class="chart-card__hint">Categories: Web/IT, Design, Research, and Admin.</p>
    </article>
</div>

<div class="bento-grid">
    <div class="stack">
        <section class="card" aria-labelledby="pending-providers-title">
            <div class="chart-card__head" style="margin-bottom: .85rem;">
                <div>
                    <h2 class="chart-card__title" id="pending-providers-title"><?= icon('clock') ?> Providers waiting for approval</h2>
                    <p class="chart-card__hint">Approve trustworthy campus offices, clubs, and Hossana businesses — or suspend suspicious accounts.</p>
                </div>
                <span class="badge badge--<?= $pendingProviders > 0 ? 'pending' : 'verified' ?>"><?= $pendingProviders ?> pending</span>
            </div>

            <?php if (empty($pendingProvidersList)): ?>
                <div class="mini-empty">
                    <strong>No providers are waiting for review.</strong>
                    Every provider account has been approved or suspended. New registrations will appear here.
                    <a href="<?= e(url('admin/users.php?role=provider')) ?>">Open provider directory</a>
                </div>
            <?php else: ?>
                <div class="pending-list">
                    <?php foreach ($pendingProvidersList as $provider): ?>
                        <?php
                        $providerId = (int) $provider['user_id'];
                        $providerOrg = (string) (($provider['organization_name'] ?? '') !== '' ? $provider['organization_name'] : $provider['full_name']);
                        $providerLocation = trim(implode(', ', array_filter([(string) ($provider['kebele'] ?? ''), (string) ($provider['city'] ?? '')])));
                        ?>
                        <div class="pending-item">
                            <div class="pending-item__main">
                                <strong><?= e($providerOrg) ?></strong>
                                <span><?= e($provider['full_name']) ?> &middot; <?= e($provider['provider_type'] ?: 'Provider type not set') ?></span>
                                <span><?= e($providerLocation !== '' ? $providerLocation : 'Location not set') ?> &middot; <?= e($provider['phone'] ?: 'No phone') ?> &middot; <?= e($provider['email']) ?></span>
                                <span>Registered <?= e(time_ago($provider['created_at'])) ?></span>
                            </div>
                            <div class="pending-item__actions">
                                <form method="post" action="<?= e($dashboardUrl) ?>" data-confirm="Approve &quot;<?= e($providerOrg) ?>&quot; as a verified provider? They will be able to post tasks immediately.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="approve_provider">
                                    <input type="hidden" name="user_id" value="<?= $providerId ?>">
                                    <input type="hidden" name="return_to" value="admin/dashboard.php">
                                    <button class="btn btn--success btn--sm" type="submit"><?= icon('check') ?> Approve</button>
                                </form>
                                <form method="post" action="<?= e($dashboardUrl) ?>" data-confirm="Suspend &quot;<?= e($providerOrg) ?>&quot;? They will be signed out and unable to log in until reactivated.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="suspend_user">
                                    <input type="hidden" name="user_id" value="<?= $providerId ?>">
                                    <input type="hidden" name="return_to" value="admin/dashboard.php">
                                    <button class="btn btn--outline-danger btn--sm" type="submit"><?= icon('ban') ?> Suspend</button>
                                </form>
                                <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/users.php?role=provider&status=pending')) ?>#user-<?= $providerId ?>">Review details</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($pendingProviders > count($pendingProvidersList)): ?>
                    <p class="form-note">Showing <?= count($pendingProvidersList) ?> of <?= $pendingProviders ?> pending providers. <a class="text-link" href="<?= e(url('admin/users.php?role=provider&status=pending')) ?>">See all pending providers <?= icon('arrow-right') ?></a></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <section class="card" aria-labelledby="open-disputes-title">
            <div class="chart-card__head" style="margin-bottom: .85rem;">
                <div>
                    <h2 class="chart-card__title" id="open-disputes-title"><?= icon('scale') ?> Open disputes</h2>
                    <p class="chart-card__hint">Complaints raised by students or providers. Read the message, then resolve or dismiss with a written response.</p>
                </div>
                <span class="badge badge--<?= $openDisputes > 0 ? 'pending' : 'verified' ?>"><?= $openDisputes ?> open</span>
            </div>

            <?php if (empty($openDisputesList)): ?>
                <div class="mini-empty">
                    <strong>No open disputes.</strong>
                    Nothing needs moderation right now. <?= $resolvedDisputes > 0 ? $resolvedDisputes . ' dispute' . ($resolvedDisputes === 1 ? ' has' : 's have') . ' already been handled.' : '' ?>
                    <a href="<?= e(url('admin/disputes.php')) ?>">View dispute history</a>
                </div>
            <?php else: ?>
                <div class="pending-list">
                    <?php foreach ($openDisputesList as $dispute): ?>
                        <?php
                        $disputeId = (int) $dispute['dispute_id'];
                        $reporterLabel = (string) ($dispute['reporter_role'] === 'provider' && ($dispute['reporter_org'] ?? '') !== '' ? $dispute['reporter_org'] : $dispute['reporter_name']);
                        ?>
                        <div class="pending-item">
                            <div class="pending-item__main">
                                <strong><?= e($dispute['subject']) ?></strong>
                                <span>Reported by <?= e($reporterLabel) ?> (<?= e(role_label($dispute['reporter_role'])) ?>) on &ldquo;<?= e($dispute['task_title']) ?>&rdquo;</span>
                                <span><?= e(time_ago($dispute['created_at'])) ?> &middot; <?= e(format_date($dispute['created_at'])) ?></span>
                            </div>
                            <div class="pending-item__actions">
                                <a class="btn btn--primary btn--sm" href="<?= e(url('admin/disputes.php')) ?>#dispute-<?= $disputeId ?>">Resolve <?= icon('arrow-right') ?></a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="form-note"><a class="text-link" href="<?= e(url('admin/disputes.php')) ?>">Open the disputes desk <?= icon('arrow-right') ?></a></p>
            <?php endif; ?>
        </section>

        <section class="card" aria-labelledby="recent-pitches-title">
            <div class="chart-card__head" style="margin-bottom: .6rem;">
                <div>
                    <h2 class="chart-card__title" id="recent-pitches-title"><?= icon('layers') ?> Recent pitches</h2>
                    <p class="chart-card__hint">Latest applications across all tasks. <?= $pendingPitches ?> pending &middot; <?= $submittedWork ?> submitted for approval &middot; <?= $totalPitches ?> lifetime pitches.</p>
                </div>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/tasks.php')) ?>">Moderate tasks</a>
            </div>

            <?php if (empty($recentPitches)): ?>
                <div class="mini-empty"><strong>No pitches yet.</strong> Applications will appear here as students apply for tasks.</div>
            <?php else: ?>
                <ul class="activity-list">
                    <?php foreach ($recentPitches as $pitch): ?>
                        <li class="activity-item">
                            <span class="activity-item__icon" aria-hidden="true"><?= icon('send') ?></span>
                            <div class="activity-item__body">
                                <strong><?= e($pitch['student_name']) ?> pitched on <a href="<?= e(url('task.php?task_id=' . (int) $pitch['task_id'])) ?>"><?= e($pitch['task_title']) ?></a></strong>
                                <small><?= e(etb($pitch['reward_amount'])) ?> &middot; <?= e(time_ago($pitch['applied_at'])) ?> &middot; <span class="badge badge--<?= e(status_class($pitch['status'])) ?>"><?= e(status_label($pitch['status'])) ?></span></small>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <div class="stack">
        <article class="card chart-card">
            <div class="chart-card__head">
                <div>
                    <h2 class="chart-card__title"><?= icon('bar-chart') ?> Tasks by status</h2>
                    <p class="chart-card__hint">Live tasks by workflow status, plus tasks archived for history.</p>
                </div>
            </div>
            <?= bar_chart_html($statusBars, 'No tasks have been posted yet.') ?>
            <p class="chart-card__hint">Archived tasks are hidden from the public board but never deleted, so approved work stays on student portfolios.</p>
        </article>

        <section class="card" aria-labelledby="recent-users-title">
            <div class="chart-card__head" style="margin-bottom: .6rem;">
                <div>
                    <h2 class="chart-card__title" id="recent-users-title"><?= icon('users') ?> Newest accounts</h2>
                    <p class="chart-card__hint">The latest students, providers, and staff who joined the board.</p>
                </div>
                <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/users.php')) ?>">All users</a>
            </div>
            <ul class="activity-list">
                <?php foreach ($recentUsers as $recentUser): ?>
                    <?php $recentRole = (string) $recentUser['role']; ?>
                    <li class="activity-item">
                        <span class="activity-item__icon" aria-hidden="true"><?= icon($recentRole === 'provider' ? 'building' : ($recentRole === 'admin' ? 'shield' : 'graduation')) ?></span>
                        <div class="activity-item__body">
                            <strong><?= e($recentUser['full_name']) ?></strong>
                            <small><?= e($recentUser['email']) ?> &middot; <?= e(time_ago($recentUser['created_at'])) ?></small>
                            <div class="badge-row" style="margin-top: .25rem;">
                                <span class="badge <?= e(admin_role_badge_class($recentRole)) ?>"><?= e(role_label($recentRole)) ?></span>
                                <span class="badge badge--<?= e(status_class($recentUser['account_status'])) ?>"><?= e(status_label($recentUser['account_status'])) ?></span>
                                <?php if ((int) $recentUser['is_verified'] === 1): ?>
                                    <span class="badge badge--verified"><?= icon('check') ?> Verified</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <div class="privacy-note">
            <?= icon('shield') ?>
            <div>
                <strong>Moderation ground rules.</strong> Provider contact details (city, kebele, phone) are shown here for review only.
                Student university IDs and dormitory blocks are private to the student, admins, and the provider who accepts their pitch.
                Archive tasks instead of deleting them so portfolios and history stay intact.
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
