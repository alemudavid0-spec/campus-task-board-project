<?php
require_once __DIR__ . '/../config/db.php';
require_role('provider', 'provider/dashboard.php');

$providerId = (int) current_user_id();
$user = current_user();
$dashboardUrl = url('provider/dashboard.php');

/* --------------------------------------------------------------------------
 * POST actions
 * ----------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to($dashboardUrl);
    }
    if (!is_provider_active()) {
        flash('warning', 'Your provider account is still waiting for admin approval, so task actions are locked.');
        redirect_to($dashboardUrl);
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        if ($action === 'accept_applicant' || $action === 'reject_applicant') {
            $applicationId = positive_int_param($_POST['application_id'] ?? null);
            if ($applicationId <= 0) {
                flash('error', 'Invalid application selected.');
                redirect_to($dashboardUrl);
            }

            $pdo->beginTransaction();
            $lockStmt = $pdo->prepare(
                'SELECT a.application_id, a.status, a.task_id, a.student_id,
                        t.title, t.status AS task_status, t.is_archived, t.provider_id
                 FROM applications a
                 INNER JOIN tasks t ON t.task_id = a.task_id
                 WHERE a.application_id = ?
                 FOR UPDATE'
            );
            $lockStmt->execute([$applicationId]);
            $application = $lockStmt->fetch();

            if (!$application || (int) $application['provider_id'] !== $providerId) {
                $pdo->rollBack();
                flash('error', 'Application not found or you do not have permission to manage it.');
                redirect_to($dashboardUrl);
            }
            $taskId = (int) $application['task_id'];
            $anchor = $dashboardUrl . '#task-' . $taskId;

            if ((int) $application['is_archived'] === 1) {
                $pdo->rollBack();
                flash('warning', 'Restore this task before managing its applicants.');
                redirect_to($anchor);
            }
            if ($application['status'] !== 'pending') {
                $pdo->rollBack();
                flash('warning', 'Only pending applications can be accepted or rejected.');
                redirect_to($anchor);
            }

            if ($action === 'reject_applicant') {
                $rejectStmt = $pdo->prepare("UPDATE applications SET status = 'rejected' WHERE application_id = ? AND status = 'pending'");
                $rejectStmt->execute([$applicationId]);
                $pdo->commit();

                notify(
                    $pdo,
                    (int) $application['student_id'],
                    'Application not selected',
                    'Your pitch for "' . $application['title'] . '" was not selected this time. Keep exploring open campus tasks.',
                    'task.php?task_id=' . $taskId
                );
                flash('success', 'Application rejected. The student can keep exploring other open tasks.');
                redirect_to($anchor);
            }

            if ($application['task_status'] !== 'open') {
                $pdo->rollBack();
                flash('warning', 'This task is no longer open, so a new applicant cannot be accepted. You can still reject pending applicants.');
                redirect_to($anchor);
            }

            $othersStmt = $pdo->prepare("SELECT application_id, student_id FROM applications WHERE task_id = ? AND application_id <> ? AND status = 'pending' FOR UPDATE");
            $othersStmt->execute([$taskId, $applicationId]);
            $others = $othersStmt->fetchAll();

            $acceptStmt = $pdo->prepare("UPDATE applications SET status = 'accepted' WHERE application_id = ? AND status = 'pending'");
            $acceptStmt->execute([$applicationId]);

            $rejectOthersStmt = $pdo->prepare("UPDATE applications SET status = 'rejected' WHERE task_id = ? AND application_id <> ? AND status = 'pending'");
            $rejectOthersStmt->execute([$taskId, $applicationId]);

            $taskStmt = $pdo->prepare("UPDATE tasks SET status = 'in_progress' WHERE task_id = ? AND provider_id = ? AND is_archived = 0");
            $taskStmt->execute([$taskId, $providerId]);
            $pdo->commit();

            notify(
                $pdo,
                (int) $application['student_id'],
                'Application accepted',
                'Your pitch for "' . $application['title'] . '" was accepted. Submit your work link from the dashboard.',
                'student/dashboard.php#application-' . $applicationId
            );
            foreach ($others as $other) {
                notify(
                    $pdo,
                    (int) $other['student_id'],
                    'Application not selected',
                    'Your pitch for "' . $application['title'] . '" was not selected because the provider accepted another applicant.',
                    'task.php?task_id=' . $taskId
                );
            }

            $message = 'Applicant accepted! The task is now in progress and the student has been notified.';
            if (count($others) > 0) {
                $count = count($others);
                $message .= ' ' . $count . ' other pending ' . ($count === 1 ? 'applicant was' : 'applicants were') . ' marked as rejected and notified.';
            }
            flash('success', $message);
            redirect_to($anchor);
        }

        if ($action === 'approve_review') {
            $applicationId = positive_int_param($_POST['application_id'] ?? null);
            $ratingRaw = trim((string) ($_POST['rating'] ?? ''));
            $feedback = trim((string) ($_POST['feedback'] ?? ''));
            $feedbackLength = text_length($feedback);

            if ($applicationId <= 0) {
                flash('error', 'Invalid application selected.');
                redirect_to($dashboardUrl);
            }

            $pdo->beginTransaction();
            $lockStmt = $pdo->prepare(
                'SELECT a.application_id, a.status, a.task_id, a.student_id,
                        t.title, t.status AS task_status, t.is_archived, t.provider_id
                 FROM applications a
                 INNER JOIN tasks t ON t.task_id = a.task_id
                 WHERE a.application_id = ?
                 FOR UPDATE'
            );
            $lockStmt->execute([$applicationId]);
            $application = $lockStmt->fetch();

            if (!$application || (int) $application['provider_id'] !== $providerId) {
                $pdo->rollBack();
                flash('error', 'Application not found or you do not have permission to manage it.');
                redirect_to($dashboardUrl);
            }
            $taskId = (int) $application['task_id'];
            $anchor = $dashboardUrl . '#task-' . $taskId;

            if ($application['status'] !== 'submitted') {
                $pdo->rollBack();
                flash('warning', 'Only applications with submitted work can be approved and reviewed.');
                redirect_to($anchor);
            }
            if ($application['task_status'] !== 'in_progress' || (int) $application['is_archived'] === 1) {
                $pdo->rollBack();
                flash('warning', 'This task is not currently in progress, so the submission cannot be approved.');
                redirect_to($anchor);
            }
            if (!preg_match('/^[1-5]$/', $ratingRaw)) {
                $pdo->rollBack();
                flash('error', 'Choose a rating from 1 to 5 stars.');
                redirect_to($anchor);
            }
            if ($feedbackLength < 5 || $feedbackLength > 1000) {
                $pdo->rollBack();
                flash('error', 'Feedback must be between 5 and 1,000 characters.');
                redirect_to($anchor);
            }

            $approveStmt = $pdo->prepare("UPDATE applications SET status = 'approved' WHERE application_id = ? AND status = 'submitted'");
            $approveStmt->execute([$applicationId]);
            if ($approveStmt->rowCount() !== 1) {
                $pdo->rollBack();
                flash('warning', 'That submission was already updated. Please refresh and try again.');
                redirect_to($anchor);
            }
            $reviewStmt = $pdo->prepare('INSERT INTO reviews (application_id, rating, feedback) VALUES (?, ?, ?)');
            $reviewStmt->execute([$applicationId, (int) $ratingRaw, $feedback]);
            $completeStmt = $pdo->prepare("UPDATE tasks SET status = 'completed' WHERE task_id = ? AND provider_id = ?");
            $completeStmt->execute([$taskId, $providerId]);
            $pdo->commit();

            notify(
                $pdo,
                (int) $application['student_id'],
                'Work approved',
                'Your work for "' . $application['title'] . '" was approved with a ' . (int) $ratingRaw . '-star review and now appears on your portfolio.',
                'portfolio.php?student_id=' . (int) $application['student_id']
            );

            flash('success', 'Work approved! The task is complete and the review now appears on the student\'s verified portfolio.');
            redirect_to($anchor);
        }

        if (in_array($action, ['close_task', 'reopen_task', 'archive_task', 'restore_task'], true)) {
            $taskId = positive_int_param($_POST['task_id'] ?? null);
            if ($taskId <= 0) {
                flash('error', 'Invalid task selected.');
                redirect_to($dashboardUrl);
            }
            $anchor = $dashboardUrl . '#task-' . $taskId;

            $taskStmt = $pdo->prepare('SELECT task_id, title, status, is_archived, deadline FROM tasks WHERE task_id = ? AND provider_id = ? LIMIT 1');
            $taskStmt->execute([$taskId, $providerId]);
            $taskRow = $taskStmt->fetch();
            if (!$taskRow) {
                flash('error', 'Task not found or you do not have permission to manage it.');
                redirect_to($dashboardUrl);
            }
            $isArchived = (int) $taskRow['is_archived'] === 1;
            $taskTitle = (string) $taskRow['title'];

            if ($action === 'close_task') {
                if ($isArchived) {
                    flash('warning', 'Restore this task before closing it.');
                    redirect_to($anchor);
                }
                if ($taskRow['status'] !== 'open') {
                    flash('warning', 'Only open tasks can be closed.');
                    redirect_to($anchor);
                }

                $pdo->beginTransaction();
                $pendingStmt = $pdo->prepare("SELECT application_id, student_id FROM applications WHERE task_id = ? AND status = 'pending' FOR UPDATE");
                $pendingStmt->execute([$taskId]);
                $pendingApps = $pendingStmt->fetchAll();

                $pdo->prepare("UPDATE tasks SET status = 'closed' WHERE task_id = ? AND provider_id = ? AND status = 'open' AND is_archived = 0")->execute([$taskId, $providerId]);
                $pdo->prepare("UPDATE applications SET status = 'rejected' WHERE task_id = ? AND status = 'pending'")->execute([$taskId]);
                $pdo->commit();

                foreach ($pendingApps as $pendingApp) {
                    notify(
                        $pdo,
                        (int) $pendingApp['student_id'],
                        'Task closed',
                        'The provider closed "' . $taskTitle . '" before reviewing your pitch. Browse other open campus tasks.',
                        'task.php?task_id=' . $taskId
                    );
                }
                $closedCount = count($pendingApps);
                flash('success', 'Task closed.' . ($closedCount > 0 ? ' ' . $closedCount . ' pending ' . ($closedCount === 1 ? 'pitch was' : 'pitches were') . ' marked as rejected and the students were notified.' : ' You can reopen it later.'));
                redirect_to($anchor);
            }

            if ($action === 'reopen_task') {
                if ($isArchived) {
                    flash('warning', 'Restore this task before reopening it.');
                    redirect_to($anchor);
                }
                if ($taskRow['status'] !== 'closed') {
                    flash('warning', 'Only closed tasks can be reopened.');
                    redirect_to($anchor);
                }
                if (deadline_is_past((string) $taskRow['deadline'])) {
                    flash('warning', 'This task\'s deadline has already passed, so it cannot be reopened. Ask an admin to update the deadline first.');
                    redirect_to($anchor);
                }
                $pdo->prepare("UPDATE tasks SET status = 'open' WHERE task_id = ? AND provider_id = ? AND status = 'closed' AND is_archived = 0")->execute([$taskId, $providerId]);
                flash('success', 'Task reopened! It is back on the public board and accepting new pitches.');
                redirect_to($anchor);
            }

            if ($action === 'archive_task') {
                if ($isArchived) {
                    flash('info', 'This task is already archived.');
                    redirect_to($anchor);
                }
                if ($taskRow['status'] === 'in_progress') {
                    flash('warning', 'Tasks with active student work can\'t be archived. Approve the submitted work first so the student\'s portfolio keeps the proof.');
                    redirect_to($anchor);
                }
                $pendingCount = (int) $pdo->query('SELECT COUNT(*) FROM applications WHERE task_id = ' . $taskId . " AND status = 'pending'")->fetchColumn();
                if ($pendingCount > 0) {
                    flash('warning', 'This task still has ' . $pendingCount . ' pending ' . ($pendingCount === 1 ? 'pitch' : 'pitches') . '. Close the task first (which notifies applicants) and then archive it.');
                    redirect_to($anchor);
                }
                $pdo->prepare("UPDATE tasks SET is_archived = 1, archived_at = NOW(), status = CASE WHEN status = 'open' THEN 'closed' ELSE status END WHERE task_id = ? AND provider_id = ? AND is_archived = 0")->execute([$taskId, $providerId]);
                flash('success', 'Task archived. Nothing was deleted — approved work and portfolio history stay intact. You can restore it any time.');
                redirect_to($anchor);
            }

            if ($action === 'restore_task') {
                if (!$isArchived) {
                    flash('info', 'This task is not archived.');
                    redirect_to($anchor);
                }
                $pdo->prepare('UPDATE tasks SET is_archived = 0, archived_at = NULL WHERE task_id = ? AND provider_id = ? AND is_archived = 1')->execute([$taskId, $providerId]);
                flash('success', 'Task restored to your dashboard. Reopen it if you want to accept new pitches.');
                redirect_to($anchor);
            }
        }

        if ($action === 'report_dispute') {
            $taskId = positive_int_param($_POST['task_id'] ?? null);
            if ($taskId <= 0) {
                flash('error', 'Invalid task selected.');
                redirect_to($dashboardUrl);
            }
            $anchor = $dashboardUrl . '#task-' . $taskId;

            $taskStmt = $pdo->prepare('SELECT task_id, title FROM tasks WHERE task_id = ? AND provider_id = ? LIMIT 1');
            $taskStmt->execute([$taskId, $providerId]);
            $taskRow = $taskStmt->fetch();
            if (!$taskRow) {
                flash('error', 'Task not found or you do not have permission to manage it.');
                redirect_to($dashboardUrl);
            }

            $subject = trim((string) ($_POST['subject'] ?? ''));
            $message = trim((string) ($_POST['message'] ?? ''));
            $subjectLength = text_length($subject);
            $messageLength = text_length($message);

            if ($subjectLength < 5 || $subjectLength > 160) {
                flash('error', 'The dispute subject must be between 5 and 160 characters.');
                redirect_to($anchor);
            }
            if ($messageLength < 10 || $messageLength > 1000) {
                flash('error', 'Describe the issue in 10 to 1,000 characters.');
                redirect_to($anchor);
            }

            $openStmt = $pdo->prepare("SELECT dispute_id FROM disputes WHERE reporter_id = ? AND task_id = ? AND status = 'open' LIMIT 1");
            $openStmt->execute([$providerId, $taskId]);
            if ($openStmt->fetch()) {
                flash('info', 'You already have an open dispute on this task. An admin will respond soon.');
                redirect_to($anchor);
            }

            $applicationId = positive_int_param($_POST['application_id'] ?? null);
            if ($applicationId > 0) {
                $checkApp = $pdo->prepare('SELECT application_id FROM applications WHERE application_id = ? AND task_id = ? LIMIT 1');
                $checkApp->execute([$applicationId, $taskId]);
                if (!$checkApp->fetch()) {
                    $applicationId = 0;
                }
            }

            $insert = $pdo->prepare("INSERT INTO disputes (task_id, application_id, reporter_id, subject, message, status) VALUES (?, ?, ?, ?, ?, 'open')");
            $insert->execute([$taskId, $applicationId > 0 ? $applicationId : null, $providerId, $subject, $message]);

            $providerLabel = (string) (($user['organization_name'] ?? '') !== '' ? $user['organization_name'] : $user['full_name']);
            notify_admins(
                $pdo,
                'New dispute opened',
                $providerLabel . ' reported an issue on "' . $taskRow['title'] . '": ' . $subject,
                'admin/disputes.php'
            );

            flash('success', 'Your dispute was sent to the campus admins. You will see their response on this task card.');
            redirect_to($anchor);
        }

        flash('error', 'That action was not recognised.');
        redirect_to($dashboardUrl);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Provider dashboard action failed: ' . $exception->getMessage());
        flash('error', 'Something went wrong while updating the task. Please try again.');
        redirect_to($dashboardUrl);
    }
}

$page_title = 'Provider dashboard | Campus Task Board';
$topbar_title = 'Provider dashboard';
$providerName = (string) $user['full_name'];
$providerOrg = (string) (($user['organization_name'] ?? '') !== '' ? $user['organization_name'] : $providerName);

/* --------------------------------------------------------------------------
 * Pending providers see an approval gate instead of the task workspace
 * ----------------------------------------------------------------------- */
if (!is_provider_active()) {
    $profileStmt = $pdo->prepare('SELECT provider_type, city, kebele, phone FROM users WHERE user_id = ? LIMIT 1');
    $profileStmt->execute([$providerId]);
    $providerProfile = $profileStmt->fetch() ?: [];
    $pendingLocation = trim(implode(', ', array_filter([(string) ($providerProfile['kebele'] ?? ''), (string) ($providerProfile['city'] ?? '')])));
    require __DIR__ . '/../includes/header.php';
    ?>
    <div class="gate-card">
        <span class="gate-card__icon" aria-hidden="true"><?= icon('clock') ?></span>
        <p class="page-head__eyebrow" style="margin:0;">Provider approval pending</p>
        <h1>Your provider account is waiting for admin approval.</h1>
        <p>
            Thanks for joining, <?= e(first_name($providerName)) ?>. An administrator reviews every new provider before tasks go live so
            students can trust the board. You can log in, check your details, and browse open tasks meanwhile — posting and
            managing tasks unlocks as soon as your account is approved.
        </p>

        <div class="gate-card__steps">
            <div class="gate-step">
                <strong>1. Account created</strong>
                <span>Your details are saved and visible to admins for review.</span>
            </div>
            <div class="gate-step">
                <strong>2. Admin review</strong>
                <span>The campus team checks your organization and location.</span>
            </div>
            <div class="gate-step">
                <strong>3. Start posting</strong>
                <span>You will be notified in-app once your account is active.</span>
            </div>
        </div>

        <div class="card card--subtle" style="padding: 1rem 1.1rem;">
            <div class="user-card__details" style="padding:0; background:transparent; border:0;">
                <div class="detail-item"><span class="detail-item__label">Organization</span><span class="detail-item__value"><?= e($providerOrg) ?></span></div>
                <div class="detail-item"><span class="detail-item__label">Provider type</span><span class="detail-item__value"><?= e($providerProfile['provider_type'] ?? '—') ?></span></div>
                <div class="detail-item"><span class="detail-item__label">Location</span><span class="detail-item__value"><?= e($pendingLocation !== '' ? $pendingLocation : '—') ?></span></div>
                <div class="detail-item"><span class="detail-item__label">Phone</span><span class="detail-item__value"><?= e($providerProfile['phone'] ?? '—') ?></span></div>
            </div>
        </div>

        <div class="status-panel__actions">
            <a class="btn btn--primary" href="<?= e(url('profile.php')) ?>"><?= icon('settings') ?> Review my profile</a>
            <a class="btn btn--secondary" href="<?= e(url('index.php')) ?>#task-board"><?= icon('search') ?> Browse open tasks</a>
            <a class="btn btn--ghost" href="<?= e(url('notifications.php')) ?>"><?= icon('bell') ?> Notifications</a>
        </div>
    </div>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

/* --------------------------------------------------------------------------
 * Load this provider's tasks, applicants and disputes
 * ----------------------------------------------------------------------- */
$tasksStmt = $pdo->prepare(
    "SELECT t.task_id, t.title, t.description, t.category, t.reward_amount, t.deadline, t.status, t.is_archived, t.archived_at, t.created_at,
            (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.task_id) AS application_count,
            (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.task_id AND a.status = 'pending') AS pending_count,
            (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.task_id AND a.status = 'submitted') AS submitted_count
     FROM tasks t
     WHERE t.provider_id = ?
     ORDER BY t.is_archived ASC,
              CASE t.status WHEN 'in_progress' THEN 1 WHEN 'open' THEN 2 WHEN 'completed' THEN 3 ELSE 4 END,
              t.created_at DESC, t.task_id DESC"
);
$tasksStmt->execute([$providerId]);
$tasks = $tasksStmt->fetchAll();

/* Privacy: student ID and dorm block are only selected for accepted/submitted/approved applications. */
$applicationsStmt = $pdo->prepare(
    "SELECT a.application_id, a.task_id, a.student_id, a.pitch_note, a.submission_link, a.submission_file, a.submission_note, a.status, a.applied_at,
            u.full_name AS student_name, u.email AS student_email, u.department AS student_department, u.skills AS student_skills,
            CASE WHEN a.status IN ('accepted', 'submitted', 'approved') THEN u.student_id_num END AS student_id_num,
            CASE WHEN a.status IN ('accepted', 'submitted', 'approved') THEN u.block_number END AS student_block,
            r.rating, r.feedback, r.created_at AS reviewed_at
     FROM applications a
     INNER JOIN tasks t ON t.task_id = a.task_id
     INNER JOIN users u ON u.user_id = a.student_id
     LEFT JOIN reviews r ON r.application_id = a.application_id
     WHERE t.provider_id = ?
     ORDER BY FIELD(a.status, 'submitted', 'pending', 'accepted', 'approved', 'rejected'), a.applied_at DESC, a.application_id DESC"
);
$applicationsStmt->execute([$providerId]);
$applications = $applicationsStmt->fetchAll();

$applicationsByTask = [];
foreach ($applications as $applicationRow) {
    $applicationsByTask[(int) $applicationRow['task_id']][] = $applicationRow;
}

$disputesStmt = $pdo->prepare(
    "SELECT dispute_id, task_id, subject, status, admin_response, created_at, resolved_at
     FROM disputes
     WHERE reporter_id = ?
     ORDER BY created_at DESC, dispute_id DESC"
);
$disputesStmt->execute([$providerId]);
$disputesByTask = [];
foreach ($disputesStmt->fetchAll() as $disputeRow) {
    $key = (int) $disputeRow['task_id'];
    if (!isset($disputesByTask[$key])) {
        $disputesByTask[$key] = $disputeRow;
    }
}

$stats = [
    'active_tasks' => 0, 'open_tasks' => 0, 'in_progress_tasks' => 0, 'completed_tasks' => 0, 'closed_tasks' => 0, 'archived_tasks' => 0,
    'total_apps' => 0, 'pending_apps' => 0, 'submitted_apps' => 0, 'approved_apps' => 0, 'rejected_apps' => 0,
];
$activeTaskIds = [];
foreach ($tasks as $taskRow) {
    if ((int) $taskRow['is_archived'] === 1) {
        $stats['archived_tasks']++;
        continue;
    }
    $stats['active_tasks']++;
    $activeTaskIds[(int) $taskRow['task_id']] = true;
    if ($taskRow['status'] === 'open') {
        $stats['open_tasks']++;
    } elseif ($taskRow['status'] === 'in_progress') {
        $stats['in_progress_tasks']++;
    } elseif ($taskRow['status'] === 'completed') {
        $stats['completed_tasks']++;
    } else {
        $stats['closed_tasks']++;
    }
}
foreach ($applications as $applicationRow) {
    if (!isset($activeTaskIds[(int) $applicationRow['task_id']])) {
        continue;
    }
    $stats['total_apps']++;
    if ($applicationRow['status'] === 'pending') {
        $stats['pending_apps']++;
    } elseif ($applicationRow['status'] === 'submitted') {
        $stats['submitted_apps']++;
    } elseif ($applicationRow['status'] === 'approved') {
        $stats['approved_apps']++;
    } elseif ($applicationRow['status'] === 'rejected') {
        $stats['rejected_apps']++;
    }
}

$etbTransacted = (float) $pdo->query(
    'SELECT COALESCE(SUM(t.reward_amount), 0) FROM applications a INNER JOIN tasks t ON t.task_id = a.task_id
     WHERE t.provider_id = ' . $providerId . " AND a.status = 'approved'"
)->fetchColumn();
$avgRow = $pdo->query(
    'SELECT AVG(r.rating) AS avg_rating, COUNT(*) AS review_count FROM reviews r
     INNER JOIN applications a ON a.application_id = r.application_id
     INNER JOIN tasks t ON t.task_id = a.task_id
     WHERE t.provider_id = ' . $providerId
)->fetch();
$avgRating = $avgRow && $avgRow['avg_rating'] !== null ? (float) $avgRow['avg_rating'] : 0.0;
$reviewCount = $avgRow ? (int) $avgRow['review_count'] : 0;

$approvalRate = $stats['active_tasks'] > 0 ? (int) round(($stats['completed_tasks'] / $stats['active_tasks']) * 100) : 0;

$pitchBars = [];
$chartTasks = array_values(array_filter($tasks, static fn($row) => (int) $row['is_archived'] === 0));
usort($chartTasks, static function ($a, $b) {
    $diff = (int) $b['application_count'] <=> (int) $a['application_count'];
    return $diff !== 0 ? $diff : ((int) $b['task_id'] <=> (int) $a['task_id']);
});
foreach (array_slice($chartTasks, 0, 6) as $chartTask) {
    $pitchBars[] = ['label' => (string) $chartTask['title'], 'value' => (int) $chartTask['application_count'], 'display' => (string) (int) $chartTask['application_count']];
}

$firstName = first_name($providerName, 'Provider');
require __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/carousel.php';
?>

<?php render_role_carousel('provider'); ?>

<section class="role-hero role-hero--provider" data-role-hero="provider" aria-labelledby="provider-hero-title">
    <div class="role-hero__content">
        <p class="role-hero__eyebrow"><?= icon('briefcase') ?> Provider workspace &middot; <?= e($providerOrg) ?></p>
        <h1 class="role-hero__title" id="provider-hero-title">Welcome back, <?= e($firstName) ?>.</h1>
        <p class="role-hero__subtitle">
            <span><?= icon('building') ?> <?= e($providerOrg) ?></span>
            <span class="role-hero__dot" aria-hidden="true"></span>
            <span><?= icon('user') ?> <?= e($providerName) ?></span>
        </p>
        <p class="role-hero__lead">Post micro-tasks, compare student pitches, accept the best fit, and review submitted links or files with a verified rating.</p>
        <div class="role-hero__stats" role="list" aria-label="Organization quick stats">
            <div class="role-hero__stat" role="listitem"><strong><?= $stats['open_tasks'] ?></strong><span>Open tasks</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= $stats['pending_apps'] ?></strong><span>Pending pitches</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= $stats['submitted_apps'] ?></strong><span>Ready to approve</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= e(etb($etbTransacted)) ?></strong><span>Transacted in ETB</span></div>
        </div>
        <div class="role-hero__actions">
            <a class="btn btn--primary" href="<?= e(url('post_task.php')) ?>"><?= icon('plus') ?> Post a new task</a>
            <a class="btn btn--ghost" href="#tasks"><?= icon('inbox') ?> Review applicants</a>
            <a class="btn btn--ghost" href="<?= e(url('index.php')) ?>#task-board"><?= icon('eye') ?> View public board</a>
        </div>
    </div>
</section>

<div class="stat-grid">
    <article class="stat-card" style="--i: 0;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('briefcase') ?></span>
            <span class="stat-card__trend"><?= $stats['active_tasks'] ?> active</span>
        </div>
        <span class="stat-card__label">Open tasks</span>
        <span class="stat-card__value"><?= $stats['open_tasks'] ?></span>
        <span class="stat-card__hint">Accepting student pitches right now</span>
    </article>
    <article class="stat-card stat-card--blue" style="--i: 1;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('send') ?></span>
            <span class="stat-card__trend"><?= $stats['completed_tasks'] ?> completed</span>
        </div>
        <span class="stat-card__label">In progress</span>
        <span class="stat-card__value"><?= $stats['in_progress_tasks'] ?></span>
        <span class="stat-card__hint">Students working on a task</span>
    </article>
    <article class="stat-card stat-card--amber" style="--i: 2;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('inbox') ?></span>
            <span class="stat-card__trend">Needs decision</span>
        </div>
        <span class="stat-card__label">New applicants</span>
        <span class="stat-card__value"><?= $stats['pending_apps'] ?></span>
        <span class="stat-card__hint">Pending your review</span>
    </article>
    <article class="stat-card stat-card--dark" style="--i: 3;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('check-circle') ?></span>
            <span class="stat-card__trend"><?= e(etb($etbTransacted)) ?></span>
        </div>
        <span class="stat-card__label">Ready to approve</span>
        <span class="stat-card__value"><?= $stats['submitted_apps'] ?></span>
        <span class="stat-card__hint">Submitted links or files waiting for review</span>
    </article>
</div>

<div class="dash-grid">
    <article class="card chart-card span-2">
        <div class="chart-card__head">
            <div>
                <h2 class="chart-card__title"><?= icon('bar-chart') ?> Pitches per task</h2>
                <p class="chart-card__hint">How many students have pitched on each of your active tasks (top 6 by interest).</p>
            </div>
            <span class="badge"><?= $stats['total_apps'] ?> total pitches</span>
        </div>
        <?= bar_chart_html($pitchBars, 'Post a task and student pitches will be charted here.') ?>
    </article>

    <article class="card chart-card">
        <div class="chart-card__head">
            <h2 class="chart-card__title"><?= icon('trending-up') ?> Task approval rate</h2>
            <span class="badge"><?= $stats['completed_tasks'] ?> completed</span>
        </div>
        <div class="ring-block">
            <?= ring_html((float) $approvalRate, $approvalRate . '%', 'Completed', 'ring--emerald') ?>
            <div class="ring-block__text">
                <strong>From post to portfolio</strong>
                <p><?= $stats['active_tasks'] > 0 ? $stats['completed_tasks'] . ' of ' . $stats['active_tasks'] . ' active tasks reached completed &amp; approved.' : 'Post your first task to start tracking completions.' ?></p>
            </div>
        </div>
        <ul class="check-list">
            <li><span class="check-list__dot" aria-hidden="true"><?= icon('wallet') ?></span><span><strong><?= e(etb($etbTransacted)) ?></strong> transacted in approved tasks</span></li>
            <li><span class="check-list__dot" aria-hidden="true"><?= icon('star') ?></span><span><?= $reviewCount > 0 ? e(number_format($avgRating, 1)) . ' / 5 average rating from ' . $reviewCount . ' review' . ($reviewCount === 1 ? '' : 's') : 'No reviews yet — approve work to collect ratings' ?></span></li>
            <li><span class="check-list__dot" aria-hidden="true"><?= icon('archive') ?></span><span><?= $stats['archived_tasks'] ?> archived task<?= $stats['archived_tasks'] === 1 ? '' : 's' ?> kept for history</span></li>
        </ul>
    </article>
</div>

<section class="page-section" id="tasks" aria-labelledby="posted-tasks-title">
    <div class="section-head section-head--compact">
        <div>
            <p class="eyebrow">Manage your work</p>
            <h2 id="posted-tasks-title">My posted tasks</h2>
            <p>Accepting one applicant moves the task to In progress and automatically marks the other pending pitches for that task as rejected. Archived tasks stay here so portfolios and history are never lost.</p>
        </div>
    </div>

    <?php if (empty($tasks)): ?>
        <div class="empty-state">
            <div class="empty-state__icon" aria-hidden="true"><?= icon('briefcase') ?></div>
            <h3>You have not posted a task yet</h3>
            <p>Create your first micro-task with a clear deliverable, reward in ETB, and deadline. It will appear on the public task board immediately.</p>
            <div class="empty-state__actions">
                <a class="btn btn--primary" href="<?= e(url('post_task.php')) ?>"><?= icon('plus') ?> Post your first task</a>
                <a class="btn btn--secondary" href="<?= e(url('index.php')) ?>#task-board">View public board</a>
            </div>
        </div>
    <?php else: ?>
        <div class="stack">
            <?php foreach ($tasks as $index => $task): ?>
                <?php
                $taskId = (int) $task['task_id'];
                $taskStatus = (string) $task['status'];
                $isArchived = (int) $task['is_archived'] === 1;
                $taskApplications = $applicationsByTask[$taskId] ?? [];
                $applicantCount = count($taskApplications);
                $pendingCount = (int) $task['pending_count'];
                $submittedCount = (int) $task['submitted_count'];
                $existingDispute = $disputesByTask[$taskId] ?? null;
                $deadlinePast = deadline_is_past((string) $task['deadline']);
                $autoOpen = !$isArchived && ($pendingCount > 0 || $submittedCount > 0);

                if ($isArchived) {
                    $taskHelper = 'Archived ' . format_date($task['archived_at']) . '. History and approved work are kept intact.';
                } elseif ($taskStatus === 'open' && $deadlinePast) {
                    $taskHelper = 'The deadline has passed, so new pitches are closed. You can still accept or reject pending applicants, or close the task.';
                } elseif ($taskStatus === 'open') {
                    $taskHelper = 'Accept one applicant to start the task. Other pending pitches are then marked as rejected.';
                } elseif ($taskStatus === 'in_progress') {
                    $taskHelper = 'A student has been accepted. Review their work link here once it is submitted.';
                } elseif ($taskStatus === 'completed') {
                    $taskHelper = 'This task is completed. The approved review is visible on the student portfolio.';
                } else {
                    $taskHelper = 'This task is closed and no longer accepts applications.';
                }
                $canArchive = !$isArchived && $taskStatus !== 'in_progress' && $pendingCount === 0;
                ?>
                <details class="manage-card<?= $isArchived ? ' manage-card--archived' : '' ?>" id="task-<?= $taskId ?>"<?= $autoOpen ? ' open' : '' ?> style="--i: <?= min((int) $index, 8) ?>;">
                    <summary>
                        <div class="manage-card__title-wrap">
                            <div class="badge-row">
                                <span class="badge badge--<?= e(status_class($taskStatus)) ?>"><?= e(status_label($taskStatus)) ?></span>
                                <span class="badge badge--cat-<?= e(category_slug($task['category'])) ?>"><?= e($task['category']) ?></span>
                                <?php if ($isArchived): ?>
                                    <span class="badge badge--archived"><?= icon('archive') ?> Archived</span>
                                <?php endif; ?>
                                <?php if (!$isArchived && $taskStatus === 'open' && $deadlinePast): ?>
                                    <span class="badge badge--closed">Deadline passed</span>
                                <?php endif; ?>
                            </div>
                            <h3 class="manage-card__title">
                                <a href="<?= e(url('task.php?task_id=' . $taskId)) ?>"><?= e($task['title']) ?></a>
                            </h3>
                            <div class="manage-card__meta">
                                <span>Reward <strong><?= e(etb($task['reward_amount'])) ?></strong></span>
                                <span>Deadline <strong><?= e(format_date($task['deadline'])) ?></strong><?= $isArchived ? '' : ' (' . e(days_left_label((string) $task['deadline'])) . ')' ?></span>
                                <span>Posted <strong><?= e(format_date($task['created_at'])) ?></strong></span>
                            </div>
                        </div>
                        <div class="manage-card__side">
                            <div class="manage-card__count" aria-label="<?= $applicantCount ?> applicant<?= $applicantCount === 1 ? '' : 's' ?>">
                                <strong><?= $applicantCount ?></strong>
                                <span>applicant<?= $applicantCount === 1 ? '' : 's' ?></span>
                            </div>
                            <?= icon('chevron-down', 'manage-card__chev') ?>
                        </div>
                    </summary>

                    <div class="manage-card__body">
                        <div class="manage-card__section-head">
                            <h3>Applicants</h3>
                            <span><?= e($taskHelper) ?></span>
                        </div>

                        <?php if (empty($taskApplications)): ?>
                            <div class="mini-empty">
                                <strong>No applications yet</strong>
                                Share the public task page with students so they can read the details and send a pitch.
                                <a href="<?= e(url('task.php?task_id=' . $taskId)) ?>">Open public task page</a>
                            </div>
                        <?php else: ?>
                            <div class="applicant-list">
                                <?php foreach ($taskApplications as $application): ?>
                                    <?php
                                    $applicationId = (int) $application['application_id'];
                                    $studentId = (int) $application['student_id'];
                                    $appStatus = (string) $application['status'];
                                    $studentName = (string) $application['student_name'];
                                    $studentSkills = skill_list($application['student_skills'] ?? '');
                                    $submissionHtml = submission_work_html(
                                        $application['submission_link'] ?? null,
                                        $application['submission_file'] ?? null,
                                        $application['submission_note'] ?? null,
                                        'Submitted work'
                                    );
                                    $canSeePrivate = in_array($appStatus, ['accepted', 'submitted', 'approved'], true);
                                    $confirmAccept = 'Accept ' . $studentName . ' for "' . $task['title'] . '"? Any other pending applicants for this task will be marked as rejected.';
                                    $confirmReject = 'Reject ' . $studentName . '\'s application for "' . $task['title'] . '"? This cannot be undone.';
                                    ?>
                                    <div class="applicant-card applicant-card--<?= e(status_class($appStatus)) ?>">
                                        <div class="applicant-card__top">
                                            <div class="applicant-identity">
                                                <span class="avatar" aria-hidden="true"><?= e(initials($studentName)) ?></span>
                                                <div class="applicant-identity__text">
                                                    <a class="applicant-identity__name" href="<?= e(url('portfolio.php?student_id=' . $studentId)) ?>"><?= e($studentName) ?></a>
                                                    <p class="applicant-meta">
                                                        <?= e($application['student_department'] ?: 'Department not listed') ?>
                                                        &middot; <?= e($application['student_email']) ?>
                                                    </p>
                                                </div>
                                            </div>
                                            <span class="badge badge--<?= e(status_class($appStatus)) ?>"><?= e(status_label($appStatus)) ?></span>
                                        </div>

                                        <div class="applicant-skills" aria-label="Student skills">
                                            <?php if (empty($studentSkills)): ?>
                                                <span class="chip chip--neutral">No skills listed</span>
                                            <?php else: ?>
                                                <?php foreach ($studentSkills as $skill): ?>
                                                    <span class="chip"><?= e($skill) ?></span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>

                                        <div class="pitch-box">
                                            <span class="pitch-box__label">Pitch note</span>
                                            <p><?= nl2br(e($application['pitch_note'])) ?></p>
                                        </div>

                                        <?php if ($canSeePrivate): ?>
                                            <div class="applicant-private">
                                                <span><?= icon('lock') ?> University ID: <strong><?= e($application['student_id_num'] ?: 'Not provided') ?></strong></span>
                                                <span><?= icon('map-pin') ?> Dorm/block: <strong><?= e($application['student_block'] ?: 'Not provided') ?></strong></span>
                                            </div>
                                        <?php else: ?>
                                            <p class="applicant-meta"><?= icon('lock') ?> Student ID and dorm block stay private until you accept this applicant.</p>
                                        <?php endif; ?>

                                        <p class="applicant-date">Applied <?= e(format_date($application['applied_at'])) ?> &middot; <a href="<?= e(url('portfolio.php?student_id=' . $studentId)) ?>">View verified portfolio</a></p>

                                        <?php if ($appStatus === 'pending'): ?>
                                            <div class="applicant-actions">
                                                <?php if (!$isArchived && $taskStatus === 'open'): ?>
                                                    <form method="post" action="<?= e($dashboardUrl) ?>#task-<?= $taskId ?>" data-confirm="<?= e($confirmAccept) ?>">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="accept_applicant">
                                                        <input type="hidden" name="application_id" value="<?= $applicationId ?>">
                                                        <button class="btn btn--success btn--sm" type="submit"><?= icon('check') ?> Accept applicant</button>
                                                    </form>
                                                <?php endif; ?>
                                                <form method="post" action="<?= e($dashboardUrl) ?>#task-<?= $taskId ?>" data-confirm="<?= e($confirmReject) ?>">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="reject_applicant">
                                                    <input type="hidden" name="application_id" value="<?= $applicationId ?>">
                                                    <button class="btn btn--outline-danger btn--sm" type="submit"><?= icon('x') ?> Reject</button>
                                                </form>
                                                <a class="btn btn--ghost btn--sm" href="<?= e(url('portfolio.php?student_id=' . $studentId)) ?>">View portfolio</a>
                                            </div>

                                        <?php elseif ($appStatus === 'accepted'): ?>
                                            <div class="inline-note inline-note--info"><?= icon('clock') ?> Accepted — waiting for the student to submit a work link or file.</div>

                                        <?php elseif ($appStatus === 'submitted'): ?>
                                            <?php if ($submissionHtml !== ''): ?>
                                                <?= $submissionHtml ?>
                                            <?php else: ?>
                                                <div class="inline-note inline-note--warning">This submission does not contain a valid http(s) link or uploaded file. Contact the student or report a dispute for admin help.</div>
                                            <?php endif; ?>

                                            <form method="post" action="<?= e($dashboardUrl) ?>#task-<?= $taskId ?>" class="review-form" data-validate novalidate>
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="approve_review">
                                                <input type="hidden" name="application_id" value="<?= $applicationId ?>">

                                                <div class="alert alert--error" role="alert" data-form-alert hidden>
                                                    <span class="alert__icon" aria-hidden="true"><?= icon('alert') ?></span>
                                                    <p class="alert__text">Please fix the highlighted fields and try again.</p>
                                                </div>

                                                <div class="review-form__grid">
                                                    <fieldset class="form-group rating-fieldset">
                                                        <legend class="form-label">Rating * <span class="form-label__optional">1–5 stars</span></legend>
                                                        <div class="rating-input">
                                                            <span class="rating-input__value" data-rating-output>5 / 5</span>
                                                            <?php for ($star = 5; $star >= 1; $star--): ?>
                                                                <input type="radio" id="rating_<?= $star ?>_<?= $applicationId ?>" name="rating" value="<?= $star ?>" <?= $star === 5 ? 'checked' : '' ?> required aria-label="<?= $star ?> star<?= $star === 1 ? '' : 's' ?>">
                                                                <label for="rating_<?= $star ?>_<?= $applicationId ?>" aria-hidden="true">&#9733;</label>
                                                            <?php endfor; ?>
                                                        </div>
                                                        <p class="field-error" data-error-for="rating" hidden></p>
                                                    </fieldset>

                                                    <div class="form-group">
                                                        <label class="form-label" for="feedback_<?= $applicationId ?>">Feedback * <span class="form-label__optional">5–1,000 characters</span></label>
                                                        <textarea class="form-control" id="feedback_<?= $applicationId ?>" name="feedback" rows="3" minlength="5" maxlength="1000" required data-counter-for="feedback_count_<?= $applicationId ?>" placeholder="Share what went well and any tips for next time..."></textarea>
                                                        <div class="field-meta">
                                                            <span class="field-hint">Published on the student's verified portfolio.</span>
                                                            <span class="char-count" id="feedback_count_<?= $applicationId ?>">0 / 1000</span>
                                                        </div>
                                                        <p class="field-error" data-error-for="feedback" hidden></p>
                                                    </div>
                                                </div>

                                                <div class="form-actions">
                                                    <button class="btn btn--primary" type="submit"><?= icon('check-circle') ?> Approve &amp; add to portfolio</button>
                                                </div>
                                                <p class="form-note">Approving marks the task as completed and publishes your rating and feedback on the student's verified portfolio.</p>
                                            </form>

                                        <?php elseif ($appStatus === 'approved'): ?>
                                            <div class="review-display">
                                                <div class="review-display__top">
                                                    <?= stars_html((int) $application['rating']) ?>
                                                    <span class="review-display__score"><?= (int) $application['rating'] ?> / 5</span>
                                                </div>
                                                <p class="review-display__text"><?= nl2br(e($application['feedback'])) ?></p>
                                                <p class="review-display__meta">Approved <?= e(format_date($application['reviewed_at'])) ?> &middot; Published on the student's verified portfolio</p>
                                            </div>
                                            <?= submission_work_html(
                                                $application['submission_link'] ?? null,
                                                $application['submission_file'] ?? null,
                                                $application['submission_note'] ?? null,
                                                'Approved work'
                                            ) ?>

                                        <?php else: ?>
                                            <div class="inline-note inline-note--muted">This applicant was not selected for this task.</div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($existingDispute !== null): ?>
                            <?php if ($existingDispute['status'] === 'open'): ?>
                                <div class="inline-note inline-note--warning"><?= icon('scale') ?> Dispute under admin review: &ldquo;<?= e($existingDispute['subject']) ?>&rdquo; &middot; opened <?= e(time_ago($existingDispute['created_at'])) ?>.</div>
                            <?php else: ?>
                                <div class="inline-note <?= $existingDispute['status'] === 'resolved' ? 'inline-note--info' : 'inline-note--muted' ?>">
                                    <strong>Dispute <?= e(status_label($existingDispute['status'])) ?>:</strong> &ldquo;<?= e($existingDispute['subject']) ?>&rdquo;<br>
                                    Admin response: <?= e($existingDispute['admin_response'] ?: 'No written response was recorded.') ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($existingDispute === null || $existingDispute['status'] !== 'open'): ?>
                            <details class="dispute-details">
                                <summary><?= icon('scale') ?> Report a problem with this task</summary>
                                <form method="post" action="<?= e($dashboardUrl) ?>#task-<?= $taskId ?>" class="dispute-form" data-validate novalidate>
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="report_dispute">
                                    <input type="hidden" name="task_id" value="<?= $taskId ?>">
                                    <div class="alert alert--error" role="alert" data-form-alert hidden>
                                        <span class="alert__icon" aria-hidden="true"><?= icon('alert') ?></span>
                                        <p class="alert__text">Please fix the highlighted fields and try again.</p>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="provider_dispute_subject_<?= $taskId ?>">Subject *</label>
                                        <input class="form-control" type="text" id="provider_dispute_subject_<?= $taskId ?>" name="subject" minlength="5" maxlength="160" required placeholder="e.g. Student has not responded for a week">
                                        <p class="field-error" data-error-for="subject" hidden></p>
                                    </div>
                                    <?php if (!empty($taskApplications)): ?>
                                        <div class="form-group">
                                            <label class="form-label" for="provider_dispute_app_<?= $taskId ?>">Related applicant <span class="form-label__optional">Optional</span></label>
                                            <select class="form-control" id="provider_dispute_app_<?= $taskId ?>" name="application_id">
                                                <option value="">Not about a specific applicant</option>
                                                <?php foreach ($taskApplications as $application): ?>
                                                    <option value="<?= (int) $application['application_id'] ?>"><?= e($application['student_name']) ?> — <?= e(status_label($application['status'])) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php endif; ?>
                                    <div class="form-group">
                                        <label class="form-label" for="provider_dispute_message_<?= $taskId ?>">What happened? * <span class="form-label__optional">10–1,000 characters</span></label>
                                        <textarea class="form-control" id="provider_dispute_message_<?= $taskId ?>" name="message" rows="3" minlength="10" maxlength="1000" required data-counter-for="provider_dispute_count_<?= $taskId ?>" placeholder="Explain the issue clearly so an admin can help resolve it..."></textarea>
                                        <div class="field-meta">
                                            <span class="field-hint">Admins read this message and respond on this task card.</span>
                                            <span class="char-count" id="provider_dispute_count_<?= $taskId ?>">0 / 1000</span>
                                        </div>
                                        <p class="field-error" data-error-for="message" hidden></p>
                                    </div>
                                    <div class="form-actions">
                                        <button class="btn btn--dark btn--sm" type="submit"><?= icon('send') ?> Send to admin</button>
                                    </div>
                                </form>
                            </details>
                        <?php endif; ?>
                    </div>

                    <div class="manage-card__foot">
                        <?php if ($isArchived): ?>
                            <span class="archived-note"><?= icon('archive') ?> Archived <?= e(format_date($task['archived_at'])) ?> — kept for history &amp; portfolios.</span>
                            <span class="spacer"></span>
                            <form method="post" action="<?= e($dashboardUrl) ?>#task-<?= $taskId ?>" data-confirm="Restore &quot;<?= e($task['title']) ?>&quot; to your dashboard? Its previous status will be kept and you can reopen it if needed.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="restore_task">
                                <input type="hidden" name="task_id" value="<?= $taskId ?>">
                                <button class="btn btn--secondary btn--sm" type="submit"><?= icon('rotate-ccw') ?> Restore task</button>
                            </form>
                        <?php else: ?>
                            <?php if ($taskStatus === 'open'): ?>
                                <form method="post" action="<?= e($dashboardUrl) ?>#task-<?= $taskId ?>" data-confirm="Close &quot;<?= e($task['title']) ?>&quot;? <?= $pendingCount > 0 ? $pendingCount . ' pending ' . ($pendingCount === 1 ? 'pitch will' : 'pitches will') . ' be marked as rejected and the students notified. ' : '' ?>You can reopen it later.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="close_task">
                                    <input type="hidden" name="task_id" value="<?= $taskId ?>">
                                    <button class="btn btn--ghost btn--sm" type="submit"><?= icon('x') ?> Close task</button>
                                </form>
                            <?php elseif ($taskStatus === 'closed'): ?>
                                <?php if (!$deadlinePast): ?>
                                    <form method="post" action="<?= e($dashboardUrl) ?>#task-<?= $taskId ?>" data-confirm="Reopen &quot;<?= e($task['title']) ?>&quot;? It will appear on the public board again and accept new pitches until <?= e(format_date($task['deadline'])) ?>.">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reopen_task">
                                        <input type="hidden" name="task_id" value="<?= $taskId ?>">
                                        <button class="btn btn--secondary btn--sm" type="submit"><?= icon('rotate-ccw') ?> Reopen task</button>
                                    </form>
                                <?php else: ?>
                                    <span class="field-hint">Deadline passed — ask an admin to update the deadline before reopening.</span>
                                <?php endif; ?>
                            <?php endif; ?>

                            <span class="spacer"></span>

                            <?php if ($canArchive): ?>
                                <form method="post" action="<?= e($dashboardUrl) ?>#task-<?= $taskId ?>" data-confirm="Archive &quot;<?= e($task['title']) ?>&quot;? It will be hidden from your active list and the public board, but nothing is deleted — approved work and portfolios stay intact, and you can restore it any time.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="archive_task">
                                    <input type="hidden" name="task_id" value="<?= $taskId ?>">
                                    <button class="btn btn--outline-danger btn--sm" type="submit"><?= icon('archive') ?> Archive task</button>
                                </form>
                            <?php elseif ($taskStatus === 'in_progress'): ?>
                                <span class="field-hint">Archive unlocks after the student's work is approved.</span>
                            <?php elseif ($pendingCount > 0): ?>
                                <span class="field-hint">Resolve or close pending pitches before archiving.</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
