<?php
require_once __DIR__ . '/../config/db.php';
require_role('student', 'student/dashboard.php');

$studentId = (int) current_user_id();
$user = current_user();
$studentName = (string) $user['full_name'];

/* --------------------------------------------------------------------------
 * POST actions: submit work link, report a dispute
 * ----------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to(url('student/dashboard.php'));
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'submit_work') {
        $applicationId = positive_int_param($_POST['application_id'] ?? null);
        if ($applicationId <= 0) {
            flash('error', 'Invalid application selected.');
            redirect_to(url('student/dashboard.php'));
        }
        $anchor = url('student/dashboard.php') . '#application-' . $applicationId;

        $appStmt = $pdo->prepare(
            'SELECT a.application_id, a.status, a.task_id, t.title, t.provider_id
             FROM applications a
             INNER JOIN tasks t ON t.task_id = a.task_id
             WHERE a.application_id = ? AND a.student_id = ?
             LIMIT 1'
        );
        $appStmt->execute([$applicationId, $studentId]);
        $application = $appStmt->fetch();

        if (!$application) {
            flash('error', 'We could not find that application on your account.');
            redirect_to(url('student/dashboard.php'));
        }
        if ($application['status'] !== 'accepted') {
            flash('warning', 'Only accepted applications can receive a work submission.');
            redirect_to($anchor);
        }

        $rawLink = trim((string) ($_POST['submission_link'] ?? ''));
        $rawNote = trim((string) ($_POST['submission_note'] ?? ''));
        $mode = (string) ($_POST['submission_mode'] ?? '');
        $upload = $_FILES['submission_file'] ?? null;
        $hasUpload = is_array($upload) && isset($upload['error']) && (int) $upload['error'] !== UPLOAD_ERR_NO_FILE;

        if (!in_array($mode, ['link', 'file'], true)) {
            // Backward compatible: older forms and direct posts send only a link or only a file.
            $mode = ($rawLink !== '' || !$hasUpload) ? 'link' : 'file';
        }

        if (text_length($rawNote) > 1000) {
            flash('error', 'The delivery note must be 1,000 characters or fewer.');
            redirect_to($anchor);
        }
        $submissionNote = $rawNote !== '' ? $rawNote : null;
        $submissionUrl = null;
        $submissionFile = null;

        if ($mode === 'file') {
            if (!$hasUpload) {
                flash('error', 'Choose a file to upload (PDF, PNG, JPG, JPEG, WEBP, ZIP, or DOCX, up to 5 MB).');
                redirect_to($anchor);
            }
            $uploadError = null;
            $storedFile = store_submission_upload($upload, $uploadError);
            if ($storedFile === null) {
                flash('error', $uploadError ?: 'We could not save the uploaded file. Please try again.');
                redirect_to($anchor);
            }
            $submissionFile = $storedFile;
        } else {
            if ($rawLink === '') {
                flash('error', 'Please paste your submission link before submitting.');
                redirect_to($anchor);
            }
            $submissionUrl = safe_external_url($rawLink);
            if ($submissionUrl === null) {
                flash('error', 'Enter a valid work link starting with http:// or https:// (maximum 500 characters).');
                redirect_to($anchor);
            }
        }

        $updateStmt = $pdo->prepare(
            "UPDATE applications
             SET submission_link = ?, submission_file = ?, submission_note = ?, status = 'submitted'
             WHERE application_id = ? AND student_id = ? AND status = 'accepted'"
        );
        $updateStmt->execute([$submissionUrl, $submissionFile, $submissionNote, $applicationId, $studentId]);
        if ($updateStmt->rowCount() !== 1) {
            if ($submissionFile !== null) {
                $storedPath = submission_file_absolute_path($submissionFile);
                if ($storedPath !== null && is_file($storedPath)) {
                    @unlink($storedPath);
                }
            }
            flash('warning', 'That application was already updated. Please refresh the page and try again.');
            redirect_to($anchor);
        }

        notify(
            $pdo,
            (int) $application['provider_id'],
            'Work submitted',
            $studentName . ' submitted work for "' . $application['title'] . '". Review it and add a rating.',
            'provider/dashboard.php#task-' . (int) $application['task_id']
        );

        flash('success', $submissionFile !== null
            ? 'Work file uploaded! The provider will review it and add feedback to your portfolio.'
            : 'Work link submitted! The provider will review it and add feedback to your portfolio.');
        redirect_to($anchor);
    }

    if ($action === 'report_dispute') {
        $applicationId = positive_int_param($_POST['application_id'] ?? null);
        if ($applicationId <= 0) {
            flash('error', 'Invalid application selected.');
            redirect_to(url('student/dashboard.php'));
        }
        $anchor = url('student/dashboard.php') . '#application-' . $applicationId;

        $appStmt = $pdo->prepare(
            'SELECT a.application_id, a.task_id, a.status, t.title
             FROM applications a
             INNER JOIN tasks t ON t.task_id = a.task_id
             WHERE a.application_id = ? AND a.student_id = ?
             LIMIT 1'
        );
        $appStmt->execute([$applicationId, $studentId]);
        $application = $appStmt->fetch();
        if (!$application) {
            flash('error', 'We could not find that application on your account.');
            redirect_to(url('student/dashboard.php'));
        }

        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        $subjectLength = text_length($subject);
        $messageLength = text_length($message);

        $problem = '';
        if ($subjectLength < 5 || $subjectLength > 160) {
            $problem = 'The dispute subject must be between 5 and 160 characters.';
        } elseif ($messageLength < 10 || $messageLength > 1000) {
            $problem = 'Describe the issue in 10 to 1,000 characters.';
        } else {
            $openStmt = $pdo->prepare("SELECT dispute_id FROM disputes WHERE reporter_id = ? AND application_id = ? AND status = 'open' LIMIT 1");
            $openStmt->execute([$studentId, $applicationId]);
            if ($openStmt->fetch()) {
                flash('info', 'You already have an open dispute for this application. An admin will respond soon.');
                redirect_to($anchor);
            }
        }

        if ($problem !== '') {
            flash('error', $problem);
            redirect_to($anchor);
        }

        $insert = $pdo->prepare("INSERT INTO disputes (task_id, application_id, reporter_id, subject, message, status) VALUES (?, ?, ?, ?, ?, 'open')");
        $insert->execute([(int) $application['task_id'], $applicationId, $studentId, $subject, $message]);

        notify_admins(
            $pdo,
            'New dispute opened',
            $studentName . ' reported an issue on "' . $application['title'] . '": ' . $subject,
            'admin/disputes.php'
        );

        flash('success', 'Your dispute was sent to the campus admins. You will see their response on this application.');
        redirect_to($anchor);
    }

    flash('error', 'That action was not recognised.');
    redirect_to(url('student/dashboard.php'));
}

/* --------------------------------------------------------------------------
 * Page data
 * ----------------------------------------------------------------------- */
$applicationsStmt = $pdo->prepare(
    "SELECT a.application_id, a.task_id, a.pitch_note, a.submission_link, a.submission_file, a.submission_note, a.status, a.applied_at,
            t.title, t.category, t.reward_amount, t.deadline, t.status AS task_status, t.is_archived,
            u.full_name AS provider_name, u.organization_name AS provider_org,
            r.rating, r.feedback, r.created_at AS reviewed_at
     FROM applications a
     INNER JOIN tasks t ON t.task_id = a.task_id
     INNER JOIN users u ON u.user_id = t.provider_id
     LEFT JOIN reviews r ON r.application_id = a.application_id
     WHERE a.student_id = ?
     ORDER BY FIELD(a.status, 'accepted', 'submitted', 'pending', 'approved', 'rejected'), a.applied_at DESC, a.application_id DESC"
);
$applicationsStmt->execute([$studentId]);
$applications = $applicationsStmt->fetchAll();

$disputesStmt = $pdo->prepare(
    "SELECT dispute_id, application_id, subject, status, admin_response, created_at, resolved_at
     FROM disputes
     WHERE reporter_id = ? AND application_id IS NOT NULL
     ORDER BY created_at DESC, dispute_id DESC"
);
$disputesStmt->execute([$studentId]);
$disputesByApplication = [];
foreach ($disputesStmt->fetchAll() as $disputeRow) {
    $appKey = (int) $disputeRow['application_id'];
    if (!isset($disputesByApplication[$appKey])) {
        $disputesByApplication[$appKey] = $disputeRow;
    }
}

$stats = ['total' => count($applications), 'pending' => 0, 'in_progress' => 0, 'approved' => 0, 'rejected' => 0];
$earned = 0.0;
$ratingSum = 0;
$ratingCount = 0;
$categoryCounts = array_fill_keys(category_options(), 0);
foreach ($applications as $applicationRow) {
    $statusKey = (string) $applicationRow['status'];
    if ($statusKey === 'pending') {
        $stats['pending']++;
    } elseif ($statusKey === 'accepted' || $statusKey === 'submitted') {
        $stats['in_progress']++;
    } elseif ($statusKey === 'approved') {
        $stats['approved']++;
        $earned += (float) $applicationRow['reward_amount'];
        if ($applicationRow['rating'] !== null) {
            $ratingSum += (int) $applicationRow['rating'];
            $ratingCount++;
        }
    } else {
        $stats['rejected']++;
    }
    if (isset($categoryCounts[$applicationRow['category']])) {
        $categoryCounts[$applicationRow['category']]++;
    }
}

$averageRating = $ratingCount > 0 ? $ratingSum / $ratingCount : 0.0;
$approvalRate = $stats['total'] > 0 ? round(($stats['approved'] / $stats['total']) * 100) : 0;

$profileStmt = $pdo->prepare('SELECT student_id_num, department, block_number, skills FROM users WHERE user_id = ? LIMIT 1');
$profileStmt->execute([$studentId]);
$profileRow = $profileStmt->fetch() ?: [];
$studentDepartment = trim((string) ($profileRow['department'] ?? ''));
$studentDepartmentLabel = $studentDepartment !== '' ? $studentDepartment : 'Wachemo University student';
$completionItems = [
    ['label' => 'Full name', 'done' => trim((string) $user['full_name']) !== ''],
    ['label' => 'Email address', 'done' => trim((string) $user['email']) !== ''],
    ['label' => 'University student ID', 'done' => trim((string) ($profileRow['student_id_num'] ?? '')) !== ''],
    ['label' => 'Department', 'done' => trim((string) ($profileRow['department'] ?? '')) !== ''],
    ['label' => 'Dormitory block & room', 'done' => trim((string) ($profileRow['block_number'] ?? '')) !== ''],
    ['label' => 'Skills listed', 'done' => trim((string) ($profileRow['skills'] ?? '')) !== ''],
];
$completionDone = 0;
foreach ($completionItems as $item) {
    if ($item['done']) {
        $completionDone++;
    }
}
$completionRate = (int) round(($completionDone / max(1, count($completionItems))) * 100);

$categoryBars = [];
if ($stats['total'] > 0) {
    foreach ($categoryCounts as $label => $count) {
        $categoryBars[] = ['label' => (string) $label, 'value' => (int) $count, 'display' => (string) $count];
    }
}

$firstName = first_name($studentName, 'Student');
$stepLabels = ['pending' => 'Applied', 'accepted' => 'Accepted', 'submitted' => 'Work submitted', 'approved' => 'Approved'];
$stepOrder = array_keys($stepLabels);

$page_title = 'Student dashboard | Campus Task Board';
$topbar_title = 'Student dashboard';

require __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/carousel.php';
?>

<?php render_role_carousel('student'); ?>

<section class="role-hero role-hero--student" data-role-hero="student" aria-labelledby="student-hero-title">
    <div class="role-hero__content">
        <p class="role-hero__eyebrow"><?= icon('graduation') ?> Student workspace &middot; Wachemo University</p>
        <h1 class="role-hero__title" id="student-hero-title">Welcome back, <?= e($firstName) ?>.</h1>
        <p class="role-hero__subtitle">
            <span><?= icon('user') ?> <?= e($studentName) ?></span>
            <span class="role-hero__dot" aria-hidden="true"></span>
            <span><?= icon('graduation') ?> <?= e($studentDepartmentLabel) ?></span>
        </p>
        <p class="role-hero__lead">Track every pitch, deliver accepted work as a link or file, and watch your verified portfolio grow with campus projects.</p>
        <div class="role-hero__stats" role="list" aria-label="Your quick stats">
            <div class="role-hero__stat" role="listitem"><strong><?= $stats['total'] ?></strong><span>Total pitches</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= $stats['in_progress'] ?></strong><span>In progress</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= $stats['approved'] ?></strong><span>Verified</span></div>
            <div class="role-hero__stat" role="listitem"><strong><?= e(etb($earned)) ?></strong><span>Earned in ETB</span></div>
        </div>
        <div class="role-hero__actions">
            <a class="btn btn--primary" href="<?= e(url('index.php')) ?>#task-board"><?= icon('search') ?> Browse open tasks</a>
            <a class="btn btn--ghost" href="<?= e(url('portfolio.php')) ?>"><?= icon('award') ?> View my portfolio</a>
        </div>
    </div>
</section>

<div class="stat-grid">
    <article class="stat-card" style="--i: 0;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('file-text') ?></span>
            <span class="stat-card__trend">All time</span>
        </div>
        <span class="stat-card__label">Total pitches</span>
        <span class="stat-card__value"><?= $stats['total'] ?></span>
        <span class="stat-card__hint">Pitches sent across campus tasks</span>
    </article>
    <article class="stat-card stat-card--amber" style="--i: 1;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('clock') ?></span>
            <span class="stat-card__trend">Waiting</span>
        </div>
        <span class="stat-card__label">Pending review</span>
        <span class="stat-card__value"><?= $stats['pending'] ?></span>
        <span class="stat-card__hint">Waiting for a provider decision</span>
    </article>
    <article class="stat-card stat-card--blue" style="--i: 2;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('send') ?></span>
            <span class="stat-card__trend">Active</span>
        </div>
        <span class="stat-card__label">In progress</span>
        <span class="stat-card__value"><?= $stats['in_progress'] ?></span>
        <span class="stat-card__hint">Accepted or submitted work</span>
    </article>
    <article class="stat-card stat-card--dark" style="--i: 3;">
        <div class="stat-card__top">
            <span class="stat-card__icon" aria-hidden="true"><?= icon('award') ?></span>
            <span class="stat-card__trend"><?= e(etb($earned)) ?></span>
        </div>
        <span class="stat-card__label">Verified in portfolio</span>
        <span class="stat-card__value"><?= $stats['approved'] ?></span>
        <span class="stat-card__hint">Approved tasks &middot; <?= $ratingCount > 0 ? 'avg ' . e(number_format($averageRating, 1)) . ' / 5 rating' : 'no reviews yet' ?></span>
    </article>
</div>

<div class="dash-grid">
    <article class="card chart-card">
        <div class="chart-card__head">
            <h2 class="chart-card__title"><?= icon('user-check') ?> Profile completion</h2>
            <span class="badge badge--<?= $completionRate === 100 ? 'verified' : 'pending' ?>"><?= $completionRate === 100 ? 'Complete' : 'In progress' ?></span>
        </div>
        <div class="ring-block">
            <?= ring_html((float) $completionRate, $completionRate . '%', 'Complete', 'ring--emerald' . ($completionRate < 100 ? '' : '')) ?>
            <div class="ring-block__text">
                <strong><?= $completionDone ?> of <?= count($completionItems) ?> details ready</strong>
                <p>Complete profiles help providers trust your pitches. Your ID and block stay private.</p>
                <a class="text-link" href="<?= e(url('profile.php')) ?>">Update profile <?= icon('arrow-right') ?></a>
            </div>
        </div>
        <ul class="check-list">
            <?php foreach ($completionItems as $item): ?>
                <li class="<?= $item['done'] ? 'is-done' : '' ?>">
                    <span class="check-list__dot" aria-hidden="true"><?= icon($item['done'] ? 'check' : 'x') ?></span>
                    <span><?= e($item['label']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </article>

    <article class="card chart-card">
        <div class="chart-card__head">
            <h2 class="chart-card__title"><?= icon('trending-up') ?> Pitch approval rate</h2>
            <span class="badge"><?= $stats['approved'] ?> approved</span>
        </div>
        <div class="ring-block">
            <?= ring_html((float) $approvalRate, $approvalRate . '%', 'Approved', 'ring--blue') ?>
            <div class="ring-block__text">
                <strong>Keep pitching</strong>
                <p><?= $stats['total'] > 0 ? $stats['approved'] . ' of ' . $stats['total'] . ' pitches turned into approved work.' : 'Send your first pitch to start tracking your approval rate.' ?></p>
            </div>
        </div>
        <ul class="check-list">
            <li class="<?= $stats['pending'] === 0 ? 'is-done' : '' ?>"><span class="check-list__dot" aria-hidden="true"><?= icon('clock') ?></span><span><?= $stats['pending'] ?> waiting for review</span></li>
            <li class="<?= $stats['in_progress'] === 0 ? 'is-done' : '' ?>"><span class="check-list__dot" aria-hidden="true"><?= icon('send') ?></span><span><?= $stats['in_progress'] ?> accepted or submitted</span></li>
            <li class="<?= $stats['approved'] > 0 ? 'is-done' : '' ?>"><span class="check-list__dot" aria-hidden="true"><?= icon('award') ?></span><span><?= $stats['approved'] ?> verified portfolio item<?= $stats['approved'] === 1 ? '' : 's' ?></span></li>
        </ul>
    </article>

    <article class="card chart-card">
        <div class="chart-card__head">
            <h2 class="chart-card__title"><?= icon('bar-chart') ?> Pitches by category</h2>
            <span class="badge"><?= $stats['total'] ?> total</span>
        </div>
        <?= bar_chart_html($categoryBars, 'Send your first pitch and your category mix will appear here.') ?>
        <p class="chart-card__hint">Where your pitches land across Web/IT, Design, Research, and Admin tasks.</p>
    </article>
</div>

<section class="page-section" id="applications" aria-labelledby="applications-title">
    <div class="section-head section-head--compact">
        <div>
            <p class="eyebrow">Your activity</p>
            <h2 id="applications-title">My pitches &amp; tasks</h2>
            <p>Accepted applications show a submission form below. Approved work includes the provider's rating and feedback.</p>
        </div>
    </div>

    <?php if (empty($applications)): ?>
        <div class="empty-state">
            <div class="empty-state__icon" aria-hidden="true"><?= icon('file-text') ?></div>
            <h3>You have not pitched on a task yet</h3>
            <p>Browse the open task board, find a project that fits your skills, and send your first pitch. Your applications will appear here with a live progress tracker.</p>
            <div class="empty-state__actions">
                <a class="btn btn--primary" href="<?= e(url('index.php')) ?>#task-board"><?= icon('search') ?> Browse open tasks</a>
                <a class="btn btn--secondary" href="<?= e(url('portfolio.php')) ?>">View my portfolio</a>
            </div>
        </div>
    <?php else: ?>
        <div class="stack">
            <?php foreach ($applications as $index => $application): ?>
                <?php
                $applicationId = (int) $application['application_id'];
                $taskId = (int) $application['task_id'];
                $appStatus = (string) $application['status'];
                $submissionHtml = submission_work_html(
                    $application['submission_link'] ?? null,
                    $application['submission_file'] ?? null,
                    $application['submission_note'] ?? null,
                    $appStatus === 'approved' ? 'Approved work' : 'Submitted work'
                );
                $isRejected = $appStatus === 'rejected';
                $currentStepIndex = array_search($appStatus, $stepOrder, true);
                if ($currentStepIndex === false) {
                    $currentStepIndex = -1;
                }
                $providerLabel = (string) (($application['provider_org'] ?? '') !== '' ? $application['provider_org'] : $application['provider_name']);
                $existingDispute = $disputesByApplication[$applicationId] ?? null;
                ?>
                <article class="application-card" id="application-<?= $applicationId ?>" style="--i: <?= min((int) $index, 8) ?>;">
                    <div class="application-card__head">
                        <div class="application-card__main">
                            <div class="badge-row">
                                <span class="badge badge--cat-<?= e(category_slug($application['category'])) ?>"><?= e($application['category']) ?></span>
                                <span class="badge badge--<?= e(status_class($appStatus)) ?>"><?= e(status_label($appStatus)) ?></span>
                                <?php if ((int) $application['is_archived'] === 1): ?>
                                    <span class="badge badge--archived"><?= icon('archive') ?> Archived task</span>
                                <?php endif; ?>
                            </div>
                            <h3 class="application-card__title">
                                <a href="<?= e(url('task.php?task_id=' . $taskId)) ?>"><?= e($application['title']) ?></a>
                            </h3>
                            <p class="application-card__provider">Posted by <strong><?= e($providerLabel) ?></strong></p>
                        </div>
                        <div class="application-card__reward">
                            <span>Reward</span>
                            <strong><?= e(etb($application['reward_amount'])) ?></strong>
                        </div>
                    </div>

                    <div class="application-card__meta">
                        <span>Applied <strong><?= e(format_date($application['applied_at'])) ?></strong></span>
                        <span>Deadline <strong><?= e(format_date($application['deadline'])) ?></strong></span>
                        <span>Task status <strong><?= e(status_label($application['task_status'])) ?></strong></span>
                    </div>

                    <?php if (!$isRejected): ?>
                        <ol class="progress-steps" aria-label="Application progress">
                            <?php foreach ($stepLabels as $stepKey => $stepLabel): ?>
                                <?php
                                $stepIndex = (int) array_search($stepKey, $stepOrder, true);
                                $stepClass = '';
                                if ($stepIndex < $currentStepIndex) {
                                    $stepClass = ' is-done';
                                } elseif ($stepIndex === $currentStepIndex) {
                                    $stepClass = ' is-current';
                                }
                                ?>
                                <li class="progress-step<?= $stepClass ?>"<?= $stepIndex === $currentStepIndex ? ' aria-current="step"' : '' ?>>
                                    <span class="progress-step__dot" aria-hidden="true"><?= $stepIndex + 1 ?></span>
                                    <span class="progress-step__label"><?= e($stepLabel) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>

                    <div class="pitch-box">
                        <span class="pitch-box__label">Your pitch note</span>
                        <p><?= nl2br(e($application['pitch_note'])) ?></p>
                    </div>

                    <?php if ($appStatus === 'pending'): ?>
                        <div class="status-panel status-panel--pending">
                            <span class="status-panel__title"><?= icon('clock') ?> Awaiting provider review</span>
                            <p>The provider is comparing pitches for this task. If you are accepted, a submission form will appear right here.</p>
                        </div>

                    <?php elseif ($appStatus === 'accepted'): ?>
                        <div class="status-panel status-panel--accepted">
                            <span class="status-panel__title"><?= icon('check-circle') ?> You have been accepted — submit your work</span>
                            <p>Share a public link or upload your finished file (PDF, PNG, JPG, JPEG, WEBP, ZIP, or DOCX up to 5 MB) and add an optional delivery note. The provider will review it and add a rating and feedback to your portfolio.</p>

                            <form method="post" action="<?= e(url('student/dashboard.php')) ?>#application-<?= $applicationId ?>" class="submit-work-form" enctype="multipart/form-data" data-validate data-submit-form novalidate>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="submit_work">
                                <input type="hidden" name="application_id" value="<?= $applicationId ?>">

                                <div class="alert alert--error" role="alert" data-form-alert hidden>
                                    <span class="alert__icon" aria-hidden="true"><?= icon('alert') ?></span>
                                    <p class="alert__text">Please fix the highlighted field and try again.</p>
                                </div>

                                <fieldset class="submit-methods">
                                    <legend class="form-label">How are you delivering your work? *</legend>
                                    <div class="submit-methods__grid">
                                        <label class="submit-method">
                                            <input type="radio" name="submission_mode" value="link" checked data-submit-mode>
                                            <span class="submit-method__dot" aria-hidden="true"></span>
                                            <span class="submit-method__text">
                                                <strong><?= icon('external-link') ?> Paste a link</strong>
                                                <small>GitHub, Google Drive, Figma, or a live demo URL</small>
                                            </span>
                                        </label>
                                        <label class="submit-method">
                                            <input type="radio" name="submission_mode" value="file" data-submit-mode>
                                            <span class="submit-method__dot" aria-hidden="true"></span>
                                            <span class="submit-method__text">
                                                <strong><?= icon('inbox') ?> Upload a file</strong>
                                                <small>PDF, PNG, JPG, JPEG, WEBP, ZIP, or DOCX up to 5 MB</small>
                                            </span>
                                        </label>
                                    </div>
                                </fieldset>

                                <div class="submit-mode-panel" data-submit-panel="link">
                                    <div class="form-group">
                                        <label class="form-label" for="submission_link_<?= $applicationId ?>">Submission link *</label>
                                        <input class="form-control" type="url" id="submission_link_<?= $applicationId ?>" name="submission_link" maxlength="500" placeholder="https://github.com/your-name/your-project" aria-describedby="submission_help_<?= $applicationId ?> submission_error_<?= $applicationId ?>" data-mode-required>
                                        <p class="field-hint" id="submission_help_<?= $applicationId ?>">Check that anyone with the link can view it — for example, enable sharing on Google Drive.</p>
                                        <p class="field-error" id="submission_error_<?= $applicationId ?>" data-error-for="submission_link" hidden></p>
                                    </div>
                                </div>

                                <div class="submit-mode-panel" data-submit-panel="file" hidden>
                                    <div class="form-group">
                                        <label class="form-label" for="submission_file_<?= $applicationId ?>">Upload file * <span class="form-label__optional">PDF, PNG, JPG, JPEG, WEBP, ZIP, or DOCX &middot; max 5 MB</span></label>
                                        <input class="form-control" type="file" id="submission_file_<?= $applicationId ?>" name="submission_file" accept=".pdf,.png,.jpg,.jpeg,.webp,.zip,.docx" data-mode-required data-max-size="5242880" data-allowed-ext="pdf,png,jpg,jpeg,webp,zip,docx">
                                        <p class="field-hint">Files are verified on the server and stored under a random safe name. For design work, export a PDF or PNG preview and bundle source files in a ZIP.</p>
                                        <p class="field-error" data-error-for="submission_file" hidden></p>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label class="form-label" for="submission_note_<?= $applicationId ?>">Delivery note <span class="form-label__optional">Optional &middot; up to 1,000 characters</span></label>
                                    <textarea class="form-control" id="submission_note_<?= $applicationId ?>" name="submission_note" rows="3" maxlength="1000" data-counter-for="submission_note_count_<?= $applicationId ?>" placeholder="Describe what you delivered, which files are included, or where the provider should look first..."></textarea>
                                    <div class="field-meta">
                                        <span class="field-hint">Helps the provider understand your submitted design or file.</span>
                                        <span class="char-count" id="submission_note_count_<?= $applicationId ?>">0 / 1000</span>
                                    </div>
                                    <p class="field-error" data-error-for="submission_note" hidden></p>
                                </div>

                                <div class="form-actions">
                                    <button class="btn btn--primary" type="submit"><?= icon('send') ?> Submit work</button>
                                </div>
                                <p class="form-note">You can submit once. Double-check your link or file before sending it for review.</p>
                            </form>
                        </div>

                    <?php elseif ($appStatus === 'submitted'): ?>
                        <div class="status-panel status-panel--submitted">
                            <span class="status-panel__title"><?= icon('send') ?> Work submitted — waiting for approval</span>
                            <p><?= e($providerLabel) ?> will check your submission and approve it with a rating and feedback. Approved tasks appear on your verified portfolio.</p>
                            <?= $submissionHtml ?>
                        </div>

                    <?php elseif ($appStatus === 'approved'): ?>
                        <div class="status-panel status-panel--approved">
                            <span class="status-panel__title"><?= icon('award') ?> Approved — added to your verified portfolio</span>
                            <p>Great work! <?= e($providerLabel) ?> approved this task, so it now appears on your public portfolio with the review below.</p>

                            <?php if ($application['rating'] !== null): ?>
                                <div class="review-box">
                                    <div class="review-box__top">
                                        <?= stars_html((int) $application['rating']) ?>
                                        <span class="review-box__score"><?= (int) $application['rating'] ?> / 5</span>
                                    </div>
                                    <p class="review-box__text"><?= nl2br(e($application['feedback'])) ?></p>
                                    <p class="review-box__meta">Reviewed by <?= e($providerLabel) ?> &middot; <?= e(format_date($application['reviewed_at'])) ?></p>
                                </div>
                            <?php endif; ?>

                            <?= $submissionHtml ?>

                            <div class="status-panel__actions">
                                <a class="btn btn--primary btn--sm" href="<?= e(url('portfolio.php')) ?>">View in my portfolio</a>
                                <a class="btn btn--secondary btn--sm" href="<?= e(url('task.php?task_id=' . $taskId)) ?>">View task</a>
                            </div>
                        </div>

                    <?php else: ?>
                        <div class="status-panel status-panel--rejected">
                            <span class="status-panel__title">Not selected this time</span>
                            <p><?= e($providerLabel) ?> chose another applicant for this task. Keep building your skills — there are more open campus tasks waiting for a strong pitch.</p>
                            <div class="status-panel__actions">
                                <a class="btn btn--primary btn--sm" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
                            </div>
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
                            <summary><?= icon('scale') ?> Report a problem with this application</summary>
                            <form method="post" action="<?= e(url('student/dashboard.php')) ?>#application-<?= $applicationId ?>" class="dispute-form" data-validate novalidate>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="report_dispute">
                                <input type="hidden" name="application_id" value="<?= $applicationId ?>">
                                <div class="alert alert--error" role="alert" data-form-alert hidden>
                                    <span class="alert__icon" aria-hidden="true"><?= icon('alert') ?></span>
                                    <p class="alert__text">Please fix the highlighted fields and try again.</p>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="dispute_subject_<?= $applicationId ?>">Subject *</label>
                                    <input class="form-control" type="text" id="dispute_subject_<?= $applicationId ?>" name="subject" minlength="5" maxlength="160" required placeholder="e.g. Submission link not reviewed for two weeks">
                                    <p class="field-error" data-error-for="subject" hidden></p>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="dispute_message_<?= $applicationId ?>">What happened? * <span class="form-label__optional">10–1,000 characters</span></label>
                                    <textarea class="form-control" id="dispute_message_<?= $applicationId ?>" name="message" rows="3" minlength="10" maxlength="1000" required data-counter-for="dispute_count_<?= $applicationId ?>" placeholder="Explain the issue clearly so an admin can help resolve it..."></textarea>
                                    <div class="field-meta">
                                        <span class="field-hint">Admins read this message and respond on your dashboard.</span>
                                        <span class="char-count" id="dispute_count_<?= $applicationId ?>">0 / 1000</span>
                                    </div>
                                    <p class="field-error" data-error-for="message" hidden></p>
                                </div>
                                <div class="form-actions">
                                    <button class="btn btn--dark btn--sm" type="submit"><?= icon('send') ?> Send to admin</button>
                                </div>
                            </form>
                        </details>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
