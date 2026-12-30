<?php
require_once __DIR__ . '/config/db.php';

$taskId = positive_int_param($_GET['task_id'] ?? null);
$task = null;

if ($taskId > 0) {
    $taskStmt = $pdo->prepare(
        "SELECT t.task_id, t.provider_id, t.title, t.description, t.category, t.reward_amount,
                t.deadline, t.status, t.is_archived, t.archived_at, t.created_at,
                u.full_name AS provider_name, u.organization_name AS provider_org, u.provider_type AS provider_type,
                u.city AS provider_city, u.kebele AS provider_kebele, u.department AS provider_department,
                (SELECT COUNT(*) FROM applications a WHERE a.task_id = t.task_id) AS application_count
         FROM tasks t
         INNER JOIN users u ON u.user_id = t.provider_id
         WHERE t.task_id = ?
         LIMIT 1"
    );
    $taskStmt->execute([$taskId]);
    $task = $taskStmt->fetch();
}

$guest = !is_logged_in();

if (!$task) {
    http_response_code(404);
    $page_title = 'Task not found | Campus Task Board';
    require __DIR__ . '/includes/header.php';
    if ($guest): ?><div class="container"><?php endif; ?>
    <div class="error-page">
        <div class="error-page__code" aria-hidden="true">404</div>
        <h1>We could not find that task</h1>
        <p>The task may have been removed, or the link is incomplete. Head back to the board to see all currently open tasks.</p>
        <div class="error-page__actions">
            <a class="btn btn--primary" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
            <a class="btn btn--secondary" href="<?= e(url('index.php')) ?>">Back to home</a>
        </div>
    </div>
    <?php if ($guest): ?></div><?php endif; ?>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$errors = [];
$pitchValue = '';
$redirectTarget = 'task.php?task_id=' . $taskId;
$redirectUrl = url($redirectTarget);
$isArchived = (int) $task['is_archived'] === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to($redirectUrl);
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'apply') {
        if (!is_logged_in()) {
            flash('info', 'Log in with a student account to apply for this task.');
            redirect_to(url('login.php?redirect=' . rawurlencode($redirectTarget)));
        }
        if (current_role() !== 'student') {
            flash('error', 'Only student accounts can apply for tasks.');
            redirect_to($redirectUrl);
        }

        $pitchValue = trim((string) ($_POST['pitch_note'] ?? ''));

        $existingStmt = $pdo->prepare('SELECT application_id FROM applications WHERE task_id = ? AND student_id = ? LIMIT 1');
        $existingStmt->execute([$taskId, current_user_id()]);
        if ($existingStmt->fetch()) {
            flash('info', 'You have already applied for this task. Your application status is shown below.');
            redirect_to($redirectUrl);
        }

        if ($isArchived || $task['status'] !== 'open' || deadline_is_past((string) $task['deadline'])) {
            flash('warning', 'Applications are closed for this task.');
            redirect_to($redirectUrl);
        }

        $pitchLength = text_length($pitchValue);
        if ($pitchValue === '') {
            $errors['pitch_note'] = 'Please write a short pitch before submitting your application.';
        } elseif ($pitchLength < 20) {
            $errors['pitch_note'] = 'Your pitch is too short. Use at least 20 characters (' . $pitchLength . ' used).';
        } elseif ($pitchLength > 1000) {
            $errors['pitch_note'] = 'Your pitch must be 1,000 characters or fewer.';
        }

        if (empty($errors)) {
            try {
                $insertStmt = $pdo->prepare("INSERT INTO applications (task_id, student_id, pitch_note, status) VALUES (?, ?, ?, 'pending')");
                $insertStmt->execute([$taskId, current_user_id(), $pitchValue]);

                $applicantName = (string) (current_user()['full_name'] ?? 'A student');
                notify(
                    $pdo,
                    (int) $task['provider_id'],
                    'New applicant',
                    $applicantName . ' applied for "' . $task['title'] . '".',
                    'provider/dashboard.php#task-' . $taskId
                );

                flash('success', 'Application submitted! You can track its status on your student dashboard.');
                redirect_to($redirectUrl);
            } catch (PDOException $exception) {
                error_log('Application insert failed: ' . $exception->getMessage());
                if ($exception->getCode() === '23000') {
                    flash('info', 'You have already applied for this task.');
                    redirect_to($redirectUrl);
                }
                $errors['form'] = 'We could not submit your application right now. Please try again.';
            }
        }
    } else {
        flash('error', 'That action was not recognised.');
        redirect_to($redirectUrl);
    }
}

$currentStudentApplication = null;
if (current_role() === 'student') {
    $applicationStmt = $pdo->prepare(
        "SELECT a.application_id, a.task_id, a.student_id, a.pitch_note, a.submission_link, a.submission_file, a.submission_note, a.status, a.applied_at,
                r.rating, r.feedback, r.created_at AS reviewed_at
         FROM applications a
         LEFT JOIN reviews r ON r.application_id = a.application_id
         WHERE a.task_id = ? AND a.student_id = ?
         LIMIT 1"
    );
    $applicationStmt->execute([$taskId, current_user_id()]);
    $currentStudentApplication = $applicationStmt->fetch() ?: null;
}

$review = null;
if ($currentStudentApplication !== null && $currentStudentApplication['rating'] !== null) {
    $review = [
        'rating' => (int) $currentStudentApplication['rating'],
        'feedback' => (string) $currentStudentApplication['feedback'],
        'reviewed_at' => (string) $currentStudentApplication['reviewed_at'],
    ];
}

$submittedHtml = $currentStudentApplication !== null
    ? submission_work_html(
        $currentStudentApplication['submission_link'] ?? null,
        $currentStudentApplication['submission_file'] ?? null,
        $currentStudentApplication['submission_note'] ?? null,
        ($currentStudentApplication['status'] ?? '') === 'approved' ? 'Your approved work' : 'Your submitted work'
    )
    : '';
$applicationsOpen = !$isArchived && $task['status'] === 'open' && !deadline_is_past((string) $task['deadline']);
$isOwner = current_role() === 'provider' && current_user_id() === (int) $task['provider_id'];
$hasPitchError = isset($errors['pitch_note']);
$providerOrg = (string) (($task['provider_org'] ?? '') !== '' ? $task['provider_org'] : $task['provider_name']);
$providerWhere = trim(implode(' · ', array_filter([(string) ($task['provider_type'] ?? ''), (string) ($task['provider_city'] ?? ''), (string) ($task['provider_kebele'] ?? '')])));

$page_title = $task['title'] . ' | Campus Task Board';
$meta_description = 'Campus task at Wachemo University: ' . $task['title'] . ' — reward ' . etb($task['reward_amount']) . ' · deadline ' . format_date($task['deadline']) . '.';

require __DIR__ . '/includes/header.php';
if ($guest): ?><div class="container"><?php endif; ?>

<a class="back-link" href="<?= e(url('index.php')) ?>#task-board"><?= icon('arrow-left') ?> Back to task board</a>

<div class="detail-wrap">
    <div class="stack">
        <article class="card task-article" aria-labelledby="task-title">
            <div class="task-article__badges">
                <span class="badge badge--cat-<?= e(category_slug($task['category'])) ?>"><?= e($task['category']) ?></span>
                <span class="badge badge--<?= e(status_class($task['status'])) ?>"><?= e(status_label($task['status'])) ?></span>
                <?php if ($isArchived): ?>
                    <span class="badge badge--archived"><?= icon('archive') ?> Archived</span>
                <?php endif; ?>
                <?php if (!$isArchived && $task['status'] === 'open' && deadline_is_past((string) $task['deadline'])): ?>
                    <span class="badge badge--closed">Deadline passed</span>
                <?php endif; ?>
            </div>

            <h1 class="task-article__title" id="task-title"><?= e($task['title']) ?></h1>

            <div class="task-article__meta">
                <span>Posted <strong><?= e(format_date($task['created_at'])) ?></strong></span>
                <span>Deadline <strong><?= e(format_date($task['deadline'])) ?></strong></span>
                <span><strong><?= (int) $task['application_count'] ?></strong> application<?= (int) $task['application_count'] === 1 ? '' : 's' ?> received</span>
                <span>Reward <strong><?= e(etb($task['reward_amount'])) ?></strong></span>
            </div>

            <div class="prose">
                <p><?= nl2br(e($task['description'])) ?></p>
            </div>
        </article>

        <?php if (current_role() === 'student'): ?>
            <?php if ($currentStudentApplication !== null): ?>
                <?php
                $appStatus = (string) $currentStudentApplication['status'];
                $stepLabels = ['pending' => 'Applied', 'accepted' => 'Accepted', 'submitted' => 'Work submitted', 'approved' => 'Approved'];
                $stepOrder = array_keys($stepLabels);
                $currentStepIndex = array_search($appStatus, $stepOrder, true);
                if ($currentStepIndex === false) {
                    $currentStepIndex = -1;
                }
                ?>
                <section class="application-panel" id="my-application" aria-labelledby="my-application-title">
                    <div class="application-panel__head">
                        <h2 id="my-application-title">Your application</h2>
                        <span class="badge badge--<?= e(status_class($appStatus)) ?>"><?= e(status_label($appStatus)) ?></span>
                    </div>

                    <p class="application-card__meta">
                        <span>Applied on <strong><?= e(format_date($currentStudentApplication['applied_at'])) ?></strong></span>
                        <span>Task reward: <strong><?= e(etb($task['reward_amount'])) ?></strong></span>
                    </p>

                    <?php if ($appStatus !== 'rejected'): ?>
                        <ol class="progress-steps" aria-label="Application progress">
                            <?php foreach ($stepLabels as $stepKey => $stepLabel): ?>
                                <?php
                                $stepIndex = (int) array_search($stepKey, $stepOrder, true);
                                $stepClass = $stepIndex < $currentStepIndex ? ' is-done' : ($stepIndex === $currentStepIndex ? ' is-current' : '');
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
                        <p><?= nl2br(e($currentStudentApplication['pitch_note'])) ?></p>
                    </div>

                    <?php if ($appStatus === 'pending'): ?>
                        <div class="status-panel status-panel--pending">
                            <span class="status-panel__title"><?= icon('clock') ?> Awaiting provider review</span>
                            <p>The provider will review all pitches and accept the best fit. You will be able to submit your work link from the student dashboard once you are accepted.</p>
                            <div class="status-panel__actions">
                                <a class="btn btn--secondary btn--sm" href="<?= e(url('student/dashboard.php#application-' . (int) $currentStudentApplication['application_id'])) ?>">Open student dashboard</a>
                                <a class="btn btn--ghost btn--sm" href="<?= e(url('index.php')) ?>#task-board">Browse more tasks</a>
                            </div>
                        </div>
                    <?php elseif ($appStatus === 'accepted'): ?>
                        <div class="status-panel status-panel--accepted">
                            <span class="status-panel__title"><?= icon('check-circle') ?> You have been accepted!</span>
                            <p>Submit your GitHub, Google Drive, or live demo link from the student dashboard. Once submitted, the provider will review your work and add feedback to your portfolio.</p>
                            <div class="status-panel__actions">
                                <a class="btn btn--primary btn--sm" href="<?= e(url('student/dashboard.php#application-' . (int) $currentStudentApplication['application_id'])) ?>">Submit my work link</a>
                            </div>
                        </div>
                    <?php elseif ($appStatus === 'rejected'): ?>
                        <div class="status-panel status-panel--rejected">
                            <span class="status-panel__title">Not selected this time</span>
                            <p>The provider chose another applicant for this task. Your pitch stays on record, and there are plenty of other open campus tasks to explore.</p>
                            <div class="status-panel__actions">
                                <a class="btn btn--primary btn--sm" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
                            </div>
                        </div>
                    <?php elseif ($appStatus === 'submitted'): ?>
                        <div class="status-panel status-panel--submitted">
                            <span class="status-panel__title"><?= icon('send') ?> Work submitted — waiting for approval</span>
                            <p>The provider will check your work and approve it with a rating and feedback. Approved tasks appear on your verified portfolio.</p>
                            <?= $submittedHtml ?>
                            <div class="status-panel__actions">
                                <a class="btn btn--secondary btn--sm" href="<?= e(url('student/dashboard.php#application-' . (int) $currentStudentApplication['application_id'])) ?>">View on dashboard</a>
                            </div>
                        </div>
                    <?php elseif ($appStatus === 'approved'): ?>
                        <div class="status-panel status-panel--approved">
                            <span class="status-panel__title"><?= icon('check-circle') ?> Approved and verified</span>
                            <p>Great work! This task is now part of your verified student portfolio.</p>

                            <?php if ($review !== null): ?>
                                <div class="review-box">
                                    <div class="review-box__top">
                                        <?= stars_html($review['rating']) ?>
                                        <span class="review-box__score"><?= (int) $review['rating'] ?> / 5</span>
                                    </div>
                                    <p class="review-box__text"><?= nl2br(e($review['feedback'])) ?></p>
                                    <p class="review-box__meta">Reviewed by <?= e($providerOrg) ?> &middot; <?= e(format_date($review['reviewed_at'])) ?></p>
                                </div>
                            <?php endif; ?>

                            <?= $submittedHtml ?>

                            <div class="status-panel__actions">
                                <a class="btn btn--primary btn--sm" href="<?= e(url('portfolio.php?student_id=' . (int) current_user_id())) ?>">View my portfolio</a>
                                <a class="btn btn--secondary btn--sm" href="<?= e(url('index.php')) ?>#task-board">Browse more tasks</a>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            <?php elseif ($applicationsOpen): ?>
                <section class="apply-panel" id="apply" aria-labelledby="apply-title">
                    <div class="apply-panel__head">
                        <h2 id="apply-title">Apply for this task</h2>
                        <p>Send a short pitch explaining why you are a good fit. The provider will see it alongside your name, department, and skills.</p>
                    </div>

                    <?php if (!empty($errors['form'])): ?>
                        <div class="alert alert--error" role="alert">
                            <span class="alert__icon"><?= icon('alert') ?></span>
                            <p class="alert__text"><?= e($errors['form']) ?></p>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?= e(url('task.php?task_id=' . $taskId)) ?>#apply" data-validate novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="apply">

                        <div class="alert alert--error" role="alert" data-form-alert<?= $hasPitchError ? '' : ' hidden' ?>>
                            <span class="alert__icon"><?= icon('alert') ?></span>
                            <p class="alert__text">Please fix the highlighted field and try again.</p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="pitch_note">Your pitch note * <span class="form-label__optional">20–1,000 characters</span></label>
                            <textarea class="form-control<?= $hasPitchError ? ' is-invalid' : '' ?>" id="pitch_note" name="pitch_note" rows="5" minlength="20" maxlength="1000" required data-counter-for="pitch-count" placeholder="Tell the provider why you are a good fit, what you will deliver, and when you can start..." aria-describedby="pitch-help pitch-error" aria-invalid="<?= $hasPitchError ? 'true' : 'false' ?>"><?= e($pitchValue) ?></textarea>
                            <div class="field-meta">
                                <span class="field-hint" id="pitch-help">Mention relevant skills, a quick idea for the task, and your availability.</span>
                                <span class="char-count" id="pitch-count"><?= text_length($pitchValue) ?> / 1000</span>
                            </div>
                            <p class="field-error" id="pitch-error" data-error-for="pitch_note"<?= $hasPitchError ? '' : ' hidden' ?>><?= e($errors['pitch_note'] ?? '') ?></p>
                        </div>

                        <div class="form-actions">
                            <button class="btn btn--primary btn--lg" type="submit"><?= icon('send') ?> Submit application</button>
                        </div>
                        <p class="form-note">You can apply only once per task. Track the provider's decision from your student dashboard.</p>
                    </form>
                </section>
            <?php else: ?>
                <section class="application-panel" aria-labelledby="closed-title">
                    <div class="application-panel__head">
                        <h2 id="closed-title">Applications are closed</h2>
                        <span class="badge badge--<?= e(status_class($task['status'])) ?>"><?= e(status_label($task['status'])) ?></span>
                    </div>
                    <p>
                        <?php if ($isArchived): ?>
                            This task was archived by its provider and is kept for history. Its approved work stays on student portfolios.
                        <?php elseif ($task['status'] === 'open' && deadline_is_past((string) $task['deadline'])): ?>
                            The deadline for this task passed on <?= e(format_date($task['deadline'])) ?>, so it is no longer accepting new applications.
                        <?php elseif ($task['status'] === 'in_progress'): ?>
                            The provider has already accepted a student for this task. It is currently in progress.
                        <?php elseif ($task['status'] === 'completed'): ?>
                            This task has been completed and approved. Its verified work now appears on the student's portfolio.
                        <?php else: ?>
                            This task has been closed and is no longer accepting applications.
                        <?php endif; ?>
                    </p>
                    <div class="status-panel__actions">
                        <a class="btn btn--primary btn--sm" href="<?= e(url('index.php')) ?>#task-board">Browse other open tasks</a>
                    </div>
                </section>
            <?php endif; ?>

        <?php elseif (current_role() === 'provider'): ?>
            <section class="apply-panel" aria-labelledby="provider-cta-title">
                <div class="apply-panel__head">
                    <h2 id="provider-cta-title"><?= $isOwner ? 'This is your task' : 'Provider account' ?></h2>
                    <p>
                        <?php if ($isOwner): ?>
                            Review applicants, accept a student, approve submitted work, or archive this task from your provider dashboard.
                        <?php else: ?>
                            Only student accounts can apply for tasks. Log in with a student account to submit a pitch.
                        <?php endif; ?>
                    </p>
                </div>
                <div class="status-panel__actions">
                    <?php if ($isOwner): ?>
                        <a class="btn btn--primary" href="<?= e(url('provider/dashboard.php#task-' . $taskId)) ?>"><?= icon('briefcase') ?> Manage applicants</a>
                    <?php endif; ?>
                    <a class="btn btn--secondary" href="<?= e(url('provider/dashboard.php')) ?>">Go to provider dashboard</a>
                </div>
            </section>

        <?php elseif (current_role() === 'admin'): ?>
            <section class="apply-panel" aria-labelledby="admin-cta-title">
                <div class="apply-panel__head">
                    <h2 id="admin-cta-title">Admin view</h2>
                    <p>You are viewing this task as an administrator. Use the moderation panel to edit details, close or reopen it, or archive and restore it.</p>
                </div>
                <div class="status-panel__actions">
                    <a class="btn btn--primary" href="<?= e(url('admin/tasks.php')) ?>#task-<?= $taskId ?>"><?= icon('shield') ?> Open in moderation panel</a>
                    <a class="btn btn--secondary" href="<?= e(url('admin/dashboard.php')) ?>">Admin dashboard</a>
                </div>
            </section>

        <?php else: ?>
            <section class="apply-panel" aria-labelledby="guest-cta-title">
                <div class="apply-panel__head">
                    <h2 id="guest-cta-title">Interested in this task?</h2>
                    <p>
                        <?php if ($applicationsOpen): ?>
                            Log in with a student account to apply with a short pitch. New here? Creating a student account takes less than a minute.
                        <?php else: ?>
                            Applications for this task are currently closed. Log in or create an account to hear about the next open task.
                        <?php endif; ?>
                    </p>
                </div>
                <div class="status-panel__actions">
                    <?php if ($applicationsOpen): ?>
                        <a class="btn btn--primary" href="<?= e(url('login.php?redirect=' . rawurlencode($redirectTarget))) ?>">Log in as a student to apply</a>
                        <a class="btn btn--secondary" href="<?= e(url('register.php')) ?>">Create a student account</a>
                    <?php else: ?>
                        <a class="btn btn--primary" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
                        <a class="btn btn--secondary" href="<?= e(url('login.php')) ?>">Log in</a>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <aside class="detail-side" aria-label="Task summary and tips">
        <div class="card snapshot-card">
            <h2 class="card__title">Task snapshot</h2>
            <dl class="snapshot-list">
                <div class="snapshot-item">
                    <dt>Reward in Ethiopian Birr</dt>
                    <dd class="snapshot-reward"><?= e(etb($task['reward_amount'])) ?></dd>
                </div>
                <div class="snapshot-item">
                    <dt>Deadline</dt>
                    <dd><?= e(format_date($task['deadline'])) ?><?= $isArchived ? '' : ' · ' . e(days_left_label((string) $task['deadline'])) ?></dd>
                </div>
                <div class="snapshot-item">
                    <dt>Category</dt>
                    <dd><?= e($task['category']) ?></dd>
                </div>
                <div class="snapshot-item">
                    <dt>Task status</dt>
                    <dd><?= e(status_label($task['status'])) ?><?= $isArchived ? ' · Archived' : '' ?></dd>
                </div>
            </dl>

            <div class="snapshot-divider"></div>

            <div class="provider-mini">
                <span class="avatar avatar--amber" aria-hidden="true"><?= e(initials((string) $task['provider_name'])) ?></span>
                <div>
                    <span class="provider-mini__name"><?= e($providerOrg) ?></span>
                    <span class="provider-mini__dept"><?= e($providerWhere !== '' ? $providerWhere : 'Task provider') ?></span>
                    <?php if ($providerOrg !== $task['provider_name']): ?>
                        <span class="provider-mini__dept">Contact: <?= e($task['provider_name']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card tip-card">
            <h3>Make your pitch stand out</h3>
            <ul class="tip-list">
                <li>Name one or two skills that directly match the task.</li>
                <li>Share a quick idea for how you would approach the work.</li>
                <li>Be clear about when you can start and deliver.</li>
                <li>Keep it concise, specific, and professional.</li>
            </ul>
        </div>
    </aside>
</div>

<?php if ($guest): ?></div><?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
