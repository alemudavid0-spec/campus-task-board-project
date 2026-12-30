<?php
require_once __DIR__ . '/../config/db.php';
require_role('admin', 'admin/disputes.php');
require_once __DIR__ . '/_common.php';

$adminId = (int) current_user_id();
$disputesUrl = url('admin/disputes.php');

/* --------------------------------------------------------------------------
 * Filters (GET)
 * ----------------------------------------------------------------------- */
$filterStatus = (string) ($_GET['status'] ?? '');
if (!in_array($filterStatus, ['open', 'resolved', 'dismissed'], true)) {
    $filterStatus = '';
}
$search = trim((string) ($_GET['q'] ?? ''));
if (text_length($search) > 80) {
    $search = function_exists('mb_substr') ? mb_substr($search, 0, 80, 'UTF-8') : substr($search, 0, 80);
}

$queryParams = [];
if ($filterStatus !== '') {
    $queryParams['status'] = $filterStatus;
}
if ($search !== '') {
    $queryParams['q'] = $search;
}
$queryString = http_build_query($queryParams);
$currentListUrl = 'admin/disputes.php' . ($queryString !== '' ? '?' . $queryString : '');
$listUrlWithAnchor = static fn(int $disputeId): string => url($currentListUrl) . '#dispute-' . $disputeId;

/** Find one dispute with everything needed to resolve it and notify the reporter. */
function admin_find_dispute(PDO $pdo, int $disputeId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT d.*, t.title AS task_title, t.category AS task_category, t.status AS task_status,
                t.is_archived AS task_archived, t.provider_id,
                reporter.full_name AS reporter_name, reporter.role AS reporter_role, reporter.email AS reporter_email,
                resolver.full_name AS resolver_name
         FROM disputes d
         INNER JOIN tasks t ON t.task_id = d.task_id
         INNER JOIN users reporter ON reporter.user_id = d.reporter_id
         LEFT JOIN users resolver ON resolver.user_id = d.resolved_by
         WHERE d.dispute_id = ? LIMIT 1"
    );
    $stmt->execute([$disputeId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/* --------------------------------------------------------------------------
 * POST: resolve or dismiss a dispute (always with a written admin response)
 * ----------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to($disputesUrl);
    }

    $action = (string) ($_POST['action'] ?? '');
    $disputeId = positive_int_param($_POST['dispute_id'] ?? null);
    $returnTo = safe_redirect_target($_POST['return_to'] ?? '', $currentListUrl);

    if (!in_array($action, ['resolve_dispute', 'dismiss_dispute'], true)) {
        flash('error', 'That action was not recognised.');
        redirect_to($returnTo);
    }

    $dispute = $disputeId > 0 ? admin_find_dispute($pdo, $disputeId) : null;
    if (!$dispute) {
        flash('error', 'That dispute could not be found.');
        redirect_to($returnTo);
    }
    if ((string) $dispute['status'] !== 'open') {
        flash('info', 'That dispute has already been handled (' . status_label($dispute['status']) . ').');
        redirect_to($listUrlWithAnchor($disputeId));
    }

    $response = trim((string) ($_POST['admin_response'] ?? ''));
    $responseLength = text_length($response);
    if ($response === '') {
        $_SESSION['admin_dispute_draft'] = ['dispute_id' => $disputeId, 'admin_response' => $response, 'error' => 'Write a short response for the reporter before submitting.'];
        flash('error', 'Please write a response explaining your decision to the reporter.');
        redirect_to($listUrlWithAnchor($disputeId));
    }
    if ($responseLength < 10 || $responseLength > 2000) {
        $_SESSION['admin_dispute_draft'] = ['dispute_id' => $disputeId, 'admin_response' => $response, 'error' => 'The response must be between 10 and 2,000 characters.'];
        flash('error', 'The response must be between 10 and 2,000 characters.');
        redirect_to($listUrlWithAnchor($disputeId));
    }

    $newStatus = $action === 'resolve_dispute' ? 'resolved' : 'dismissed';
    $taskTitle = (string) $dispute['task_title'];

    try {
        $pdo->beginTransaction();
        $lockStmt = $pdo->prepare('SELECT status FROM disputes WHERE dispute_id = ? FOR UPDATE');
        $lockStmt->execute([$disputeId]);
        $lockedStatus = (string) $lockStmt->fetchColumn();
        if ($lockedStatus !== 'open') {
            $pdo->rollBack();
            flash('info', 'That dispute was already handled by another admin.');
            redirect_to($listUrlWithAnchor($disputeId));
        }

        $update = $pdo->prepare(
            'UPDATE disputes SET status = ?, admin_response = ?, resolved_by = ?, resolved_at = NOW() WHERE dispute_id = ? AND status = \'open\''
        );
        $update->execute([$newStatus, $response, $adminId, $disputeId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Dispute resolution failed: ' . $exception->getMessage());
        $_SESSION['admin_dispute_draft'] = ['dispute_id' => $disputeId, 'admin_response' => $response, 'error' => ''];
        flash('error', 'We could not save the dispute decision right now. Please try again.');
        redirect_to($listUrlWithAnchor($disputeId));
    }

    $reporterRole = (string) $dispute['reporter_role'];
    if ($reporterRole === 'provider') {
        $reporterLink = 'provider/dashboard.php#task-' . (int) $dispute['task_id'];
    } elseif (!empty($dispute['application_id'])) {
        $reporterLink = 'student/dashboard.php#application-' . (int) $dispute['application_id'];
    } else {
        $reporterLink = 'student/dashboard.php';
    }

    $notifyTitle = $newStatus === 'resolved' ? 'Dispute resolved by admin' : 'Dispute reviewed by admin';
    $notifyMessage = ($newStatus === 'resolved'
            ? 'An administrator resolved your report on "' . $taskTitle . '". '
            : 'An administrator reviewed your report on "' . $taskTitle . '" and dismissed it. ')
        . 'Admin response: ' . (text_length($response) > 300 ? (function_exists('mb_substr') ? mb_substr($response, 0, 297, 'UTF-8') : substr($response, 0, 297)) . '...' : $response);

    try {
        notify($pdo, (int) $dispute['reporter_id'], $notifyTitle, $notifyMessage, $reporterLink);
    } catch (Throwable $exception) {
        error_log('Dispute notification failed: ' . $exception->getMessage());
    }

    flash('success', $newStatus === 'resolved'
        ? 'Dispute resolved. Your written response was saved and the reporter was notified in-app.'
        : 'Dispute dismissed with a written response. The reporter was notified in-app.');
    redirect_to($listUrlWithAnchor($disputeId));
}

/* One-shot draft so a failed validation reopens the same textarea with the typed response. */
$draft = $_SESSION['admin_dispute_draft'] ?? null;
unset($_SESSION['admin_dispute_draft']);
if (!is_array($draft) || empty($draft['dispute_id'])) {
    $draft = null;
}

/* --------------------------------------------------------------------------
 * Summary counts + filtered list
 * ----------------------------------------------------------------------- */
$summary = ['total' => 0, 'open' => 0, 'resolved' => 0, 'dismissed' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM disputes GROUP BY status')->fetchAll() as $row) {
    $count = (int) $row['total'];
    $summary['total'] += $count;
    if (isset($summary[$row['status']])) {
        $summary[$row['status']] = $count;
    }
}

$where = [];
$params = [];
if ($filterStatus !== '') {
    $where[] = 'd.status = ?';
    $params[] = $filterStatus;
}
if ($search !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    $where[] = '(d.subject LIKE ? OR d.message LIKE ? OR t.title LIKE ? OR reporter.full_name LIKE ? OR reporter.organization_name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
$listSql = "SELECT d.*, t.title AS task_title, t.category AS task_category, t.status AS task_status,
                   t.is_archived AS task_archived, t.provider_id,
                   reporter.full_name AS reporter_name, reporter.role AS reporter_role,
                   reporter.organization_name AS reporter_org, reporter.email AS reporter_email,
                   resolver.full_name AS resolver_name,
                   student.full_name AS student_name, student.department AS student_department,
                   a.status AS application_status, a.pitch_note
            FROM disputes d
            INNER JOIN tasks t ON t.task_id = d.task_id
            INNER JOIN users reporter ON reporter.user_id = d.reporter_id
            LEFT JOIN users resolver ON resolver.user_id = d.resolved_by
            LEFT JOIN applications a ON a.application_id = d.application_id
            LEFT JOIN users student ON student.user_id = a.student_id"
    . (!empty($where) ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY FIELD(d.status, 'open', 'resolved', 'dismissed'), d.created_at DESC, d.dispute_id DESC LIMIT 200";
$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$disputes = $listStmt->fetchAll();

$hasActiveFilters = $filterStatus !== '' || $search !== '';
$page_title = 'Disputes desk | Admin | Campus Task Board';
$topbar_title = 'Dispute resolution';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <p class="page-head__eyebrow"><?= icon('scale') ?> Admin moderation</p>
        <h1>Disputes desk</h1>
        <p class="page-head__sub">Read complaints raised by students and providers, then resolve or dismiss each one with a written response. The reporter is notified in-app and nothing is deleted, so the full history stays on record.</p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost" href="<?= e(url('admin/dashboard.php')) ?>"><?= icon('arrow-left') ?> Admin dashboard</a>
        <a class="btn btn--dark" href="<?= e(url('admin/tasks.php')) ?>"><?= icon('briefcase') ?> Moderate tasks</a>
    </div>
</div>

<div class="summary-chips">
    <span class="summary-chip"><?= icon('scale') ?> All disputes <strong><?= $summary['total'] ?></strong></span>
    <span class="summary-chip <?= $summary['open'] > 0 ? 'summary-chip--warn' : 'summary-chip--ok' ?>"><?= icon('clock') ?> Open <strong><?= $summary['open'] ?></strong></span>
    <span class="summary-chip <?= $summary['resolved'] > 0 ? 'summary-chip--ok' : '' ?>"><?= icon('check-circle') ?> Resolved <strong><?= $summary['resolved'] ?></strong></span>
    <span class="summary-chip"><?= icon('x') ?> Dismissed <strong><?= $summary['dismissed'] ?></strong></span>
</div>

<form class="filter-bar" method="get" action="<?= e($disputesUrl) ?>" role="search" aria-label="Filter disputes">
    <div class="filter-field">
        <label for="filter-status">Status</label>
        <select class="form-control" id="filter-status" name="status">
            <option value="">Any status</option>
            <option value="open" <?= $filterStatus === 'open' ? 'selected' : '' ?>>Open — needs a decision</option>
            <option value="resolved" <?= $filterStatus === 'resolved' ? 'selected' : '' ?>>Resolved</option>
            <option value="dismissed" <?= $filterStatus === 'dismissed' ? 'selected' : '' ?>>Dismissed</option>
        </select>
    </div>
    <div class="filter-field filter-field--grow">
        <label for="filter-q">Search subject, message, task, or reporter</label>
        <input class="form-control" type="search" id="filter-q" name="q" value="<?= e($search) ?>" maxlength="80" placeholder="e.g. submission format, Dawit, Social Media Kit">
    </div>
    <button class="btn btn--primary" type="submit"><?= icon('search') ?> Filter</button>
    <?php if ($hasActiveFilters): ?>
        <a class="btn btn--ghost" href="<?= e($disputesUrl) ?>">Clear</a>
    <?php endif; ?>
</form>

<?php if (empty($disputes)): ?>
    <div class="empty-state">
        <div class="empty-state__icon" aria-hidden="true"><?= icon('scale') ?></div>
        <?php if ($hasActiveFilters): ?>
            <h3>No disputes match these filters</h3>
            <p>Try a different status or search term. Clear the filters to see every dispute that has been reported on the board.</p>
            <div class="empty-state__actions">
                <a class="btn btn--primary" href="<?= e($disputesUrl) ?>">Show all disputes</a>
                <a class="btn btn--secondary" href="<?= e(url('admin/dashboard.php')) ?>">Back to dashboard</a>
            </div>
        <?php else: ?>
            <h3>No disputes have been reported</h3>
            <p>When a student or provider reports a problem with a task, application, or review, it will appear here with the full message so you can resolve it fairly.</p>
            <div class="empty-state__actions">
                <a class="btn btn--primary" href="<?= e(url('admin/dashboard.php')) ?>">Back to dashboard</a>
                <a class="btn btn--secondary" href="<?= e(url('admin/tasks.php')) ?>">Moderate tasks</a>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="dispute-list">
        <?php foreach ($disputes as $index => $dispute): ?>
            <?php
            $disputeId = (int) $dispute['dispute_id'];
            $disputeStatus = (string) $dispute['status'];
            $isOpen = $disputeStatus === 'open';
            $taskId = (int) $dispute['task_id'];
            $reporterRole = (string) $dispute['reporter_role'];
            $reporterLabel = $reporterRole === 'provider' && ($dispute['reporter_org'] ?? '') !== ''
                ? (string) $dispute['reporter_org']
                : (string) $dispute['reporter_name'];
            $taskArchived = (int) $dispute['task_archived'] === 1;
            $applicationId = (int) ($dispute['application_id'] ?? 0);
            $isDraft = $draft !== null && (int) $draft['dispute_id'] === $disputeId;
            $draftText = $isDraft ? (string) ($draft['admin_response'] ?? '') : '';
            $draftError = $isDraft ? (string) ($draft['error'] ?? '') : '';
            $returnTo = $listUrlWithAnchor($disputeId);

            $statusBadgeClass = $disputeStatus === 'open' ? 'pending' : ($disputeStatus === 'resolved' ? 'verified' : 'closed');
            $statusBadgeLabel = $disputeStatus === 'open' ? 'Open — needs a decision' : ($disputeStatus === 'resolved' ? 'Resolved' : 'Dismissed');
            ?>
            <article class="dispute-card<?= $isOpen ? ' dispute-card--open' : '' ?>" id="dispute-<?= $disputeId ?>" style="--i: <?= min((int) $index, 10) ?>;">
                <div class="dispute-card__head">
                    <div>
                        <div class="badge-row" style="margin-bottom: .4rem;">
                            <span class="badge badge--<?= e($statusBadgeClass) ?>"><?= e($statusBadgeLabel) ?></span>
                            <span class="badge badge--cat-<?= e(category_slug($dispute['task_category'])) ?>"><?= e($dispute['task_category']) ?></span>
                            <?php if ($taskArchived): ?>
                                <span class="badge badge--archived"><?= icon('archive') ?> Task archived</span>
                            <?php endif; ?>
                            <span class="badge badge--closed">Dispute #<?= $disputeId ?></span>
                        </div>
                        <h2 class="dispute-card__subject"><?= e($dispute['subject']) ?></h2>
                        <p class="dispute-card__meta">
                            <span>Reported by <strong><?= e($reporterLabel) ?></strong> (<?= e(role_label($reporterRole)) ?>)</span>
                            <span><?= e(time_ago($dispute['created_at'])) ?> &middot; <?= e(format_date($dispute['created_at'], 'M j, Y g:i A')) ?></span>
                        </p>
                    </div>
                    <div class="badge-row">
                        <a class="btn btn--ghost btn--sm" href="<?= e(url('task.php?task_id=' . $taskId)) ?>"><?= icon('eye') ?> View task</a>
                        <?php if ($reporterRole === 'student'): ?>
                            <a class="btn btn--ghost btn--sm" href="<?= e(url('portfolio.php?student_id=' . (int) $dispute['reporter_id'])) ?>"><?= icon('award') ?> Reporter portfolio</a>
                        <?php endif; ?>
                        <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/users.php?q=' . rawurlencode((string) $dispute['reporter_email']))) ?>"><?= icon('users') ?> Reporter account</a>
                    </div>
                </div>

                <div class="user-card__details">
                    <div class="detail-item">
                        <span class="detail-item__label">Task</span>
                        <span class="detail-item__value"><a href="<?= e(url('task.php?task_id=' . $taskId)) ?>"><?= e($dispute['task_title']) ?></a></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-item__label">Task status</span>
                        <span class="detail-item__value"><?= e(status_label($dispute['task_status'])) ?><?= $taskArchived ? ' &middot; Archived' : '' ?></span>
                    </div>
                    <?php if ($applicationId > 0): ?>
                        <div class="detail-item">
                            <span class="detail-item__label">Related application</span>
                            <span class="detail-item__value">
                                #<?= $applicationId ?> &middot; <?= e($dispute['student_name'] ?: 'Student') ?>
                                <?php if (!empty($dispute['application_status'])): ?>
                                    &middot; <?= e(status_label($dispute['application_status'])) ?>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php if (!empty($dispute['student_department'])): ?>
                            <div class="detail-item">
                                <span class="detail-item__label">Student department</span>
                                <span class="detail-item__value"><?= e($dispute['student_department']) ?></span>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="dispute-message">
                    <strong>Message from the reporter</strong><br>
                    <?= nl2br(e($dispute['message'])) ?>
                </div>

                <?php if (!$isOpen): ?>
                    <div class="dispute-response<?= $disputeStatus === 'dismissed' ? ' dispute-response--dismissed' : '' ?>">
                        <span class="dispute-response__label"><?= $disputeStatus === 'resolved' ? 'Admin resolution' : 'Reviewed and dismissed by admin' ?></span>
                        <div><?= nl2br(e((string) ($dispute['admin_response'] ?? 'No written response was recorded.'))) ?></div>
                        <span class="dispute-response__meta">
                            <?= $disputeStatus === 'resolved' ? 'Resolved' : 'Dismissed' ?> by <?= e($dispute['resolver_name'] ?: 'an administrator') ?>
                            <?php if (!empty($dispute['resolved_at'])): ?>
                                &middot; <?= e(format_date($dispute['resolved_at'], 'M j, Y g:i A')) ?>
                            <?php endif; ?>
                            &middot; Reporter notified in-app
                        </span>
                    </div>
                <?php else: ?>
                    <form class="dispute-resolve" method="post" action="<?= e($disputesUrl) ?>#dispute-<?= $disputeId ?>" data-validate novalidate data-confirm="Send this decision to the reporter? Your written response is saved on the dispute record and the reporter is notified in-app. This cannot be undone.">
                        <?= csrf_field() ?>
                        <input type="hidden" name="dispute_id" value="<?= $disputeId ?>">
                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">

                        <div class="dispute-resolve__row">
                            <div>
                                <label class="form-label" for="admin_response_<?= $disputeId ?>">Response for the reporter *</label>
                                <p class="field-hint">10–2,000 characters. This is saved on the dispute record and sent to <?= e($reporterLabel) ?> as an in-app notification.</p>
                            </div>
                            <div>
                                <textarea class="form-control<?= $draftError !== '' ? ' is-invalid' : '' ?>" id="admin_response_<?= $disputeId ?>" name="admin_response" rows="4" minlength="10" maxlength="2000" required data-counter-for="admin_response_count_<?= $disputeId ?>" placeholder="Explain what you checked and what happens next, for example: 'We reviewed the task brief and asked the provider to accept PDF links as well as Canva and Figma. You can now submit your previews as a single PDF.'" aria-describedby="admin_response_help_<?= $disputeId ?> admin_response_error_<?= $disputeId ?>" aria-invalid="<?= $draftError !== '' ? 'true' : 'false' ?>"><?= e($draftText) ?></textarea>
                                <div class="field-meta">
                                    <span class="field-hint" id="admin_response_help_<?= $disputeId ?>">Be specific and respectful. Both outcomes notify the reporter and keep this dispute on record.</span>
                                    <span class="char-count" id="admin_response_count_<?= $disputeId ?>"><?= text_length($draftText) ?> / 2000</span>
                                </div>
                                <p class="field-error" id="admin_response_error_<?= $disputeId ?>" data-error-for="admin_response"<?= $draftError !== '' ? '' : ' hidden' ?>><?= e($draftError) ?></p>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button class="btn btn--success btn--sm" type="submit" name="action" value="resolve_dispute"><?= icon('check') ?> Resolve dispute</button>
                            <button class="btn btn--ghost btn--sm" type="submit" name="action" value="dismiss_dispute"><?= icon('x') ?> Dismiss with response</button>
                        </div>
                        <p class="form-note"><strong>Resolve</strong> when you have fixed or clarified the issue. <strong>Dismiss</strong> when the report is unfounded, duplicated, or already handled. Either way your response is required and the reporter is notified.</p>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if (count($disputes) >= 200): ?>
        <p class="form-note">Showing the first 200 matching disputes. Narrow the list with the status or search filters to find a specific report.</p>
    <?php endif; ?>
<?php endif; ?>

<div class="privacy-note" style="margin-top: 1.4rem;">
    <?= icon('shield') ?>
    <div>
        <strong>Fair moderation.</strong> Disputes are never deleted. Every decision stores the admin response, the moderator, and the time so students, providers, and admins can see how the issue was handled.
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
