<?php
require_once __DIR__ . '/config/db.php';

$viewer = current_user();
$viewerRole = $viewer['role'] ?? null;
$isGuest = $viewer === null;
$studentId = positive_int_param($_GET['student_id'] ?? null);

if ($studentId === 0) {
    if ($viewerRole === 'student') {
        $studentId = (int) current_user_id();
    } elseif ($viewerRole === 'provider') {
        flash('info', 'Open a student portfolio from an applicant card on your provider dashboard.');
        redirect_to(url('provider/dashboard.php'));
    } elseif ($viewerRole === 'admin') {
        flash('info', 'Open a student portfolio from the Users page in the admin panel.');
        redirect_to(url('admin/users.php?role=student'));
    } else {
        flash('info', 'Log in as a student to view your own portfolio, or open a student portfolio from a provider applicant list.');
        redirect_to(url('login.php?redirect=' . rawurlencode('portfolio.php')));
    }
}

/**
 * Render the portfolio "not found" page in the right shell.
 */
function render_portfolio_not_found(bool $isGuest): void
{
    http_response_code(404);
    $page_title = 'Portfolio not found | Campus Task Board';
    require __DIR__ . '/includes/header.php';
    if ($isGuest) {
        echo '<div class="container">';
    }
    ?>
    <div class="error-page">
        <div class="error-page__code" aria-hidden="true">404</div>
        <h1>We could not find that student portfolio</h1>
        <p>The student account may not exist, or the link is incomplete. Head back to the task board to explore open campus tasks and providers.</p>
        <div class="error-page__actions">
            <a class="btn btn--primary" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
            <a class="btn btn--secondary" href="<?= e(url('index.php')) ?>">Back to home</a>
        </div>
    </div>
    <?php
    if ($isGuest) {
        echo '</div>';
    }
    require __DIR__ . '/includes/footer.php';
}

/* Public portfolio: never select student_id_num, block_number or email. */
$studentStmt = $pdo->prepare(
    "SELECT user_id, full_name, department, skills, created_at
     FROM users
     WHERE user_id = ? AND role = 'student'
     LIMIT 1"
);
$studentStmt->execute([$studentId]);
$student = $studentStmt->fetch();

if (!$student) {
    render_portfolio_not_found($isGuest);
    exit;
}

$portfolioStmt = $pdo->prepare(
    "SELECT a.application_id, a.submission_link, a.submission_file, a.submission_note, a.applied_at,
            t.task_id, t.title, t.category, t.reward_amount, t.deadline,
            r.rating, r.feedback, r.created_at AS reviewed_at,
            u.full_name AS provider_name, u.organization_name AS provider_org,
            u.provider_type AS provider_type, u.city AS provider_city
     FROM applications a
     INNER JOIN tasks t ON t.task_id = a.task_id
     INNER JOIN users u ON u.user_id = t.provider_id
     LEFT JOIN reviews r ON r.application_id = a.application_id
     WHERE a.student_id = ? AND a.status = 'approved'
     ORDER BY COALESCE(r.created_at, a.applied_at) DESC, a.application_id DESC"
);
$portfolioStmt->execute([$studentId]);
$completedTasks = $portfolioStmt->fetchAll();

$completedCount = count($completedTasks);
$ratingCount = 0;
$ratingSum = 0;
$fiveStarCount = 0;
$totalEarned = 0.0;
foreach ($completedTasks as $completedTask) {
    $totalEarned += (float) $completedTask['reward_amount'];
    if ($completedTask['rating'] !== null) {
        $ratingCount++;
        $ratingSum += (int) $completedTask['rating'];
        if ((int) $completedTask['rating'] === 5) {
            $fiveStarCount++;
        }
    }
}
$averageRating = $ratingCount > 0 ? $ratingSum / $ratingCount : 0.0;

$skills = skill_list($student['skills'] ?? '');
$isOwnPortfolio = $viewerRole === 'student' && (int) current_user_id() === $studentId;
$page_title = $student['full_name'] . ' — Verified Student Portfolio | Campus Task Board';
$meta_description = 'Verified portfolio of ' . $student['full_name'] . ' on Campus Task Board: completed Wachemo University campus tasks, provider ratings, feedback, and approved work links or files.';

require __DIR__ . '/includes/header.php';
if ($isGuest): ?><div class="container"><?php endif; ?>

<section class="portfolio-hero" aria-labelledby="portfolio-title">
    <div class="portfolio-identity">
        <span class="avatar avatar--xl avatar--amber" aria-hidden="true"><?= e(initials((string) $student['full_name'])) ?></span>
        <div class="portfolio-identity__text">
            <p class="eyebrow"><?= icon('award') ?> Verified student portfolio</p>
            <h1 id="portfolio-title"><?= e($student['full_name']) ?></h1>
            <p class="portfolio-headline">
                <?= e($student['department'] ?: 'Wachemo University student') ?>
                &middot; Member since <?= e(format_date($student['created_at'], 'M Y')) ?>
                &middot; <?= $completedCount ?> approved task<?= $completedCount === 1 ? '' : 's' ?>
            </p>
            <?php if (!empty($skills)): ?>
                <div class="portfolio-skills" aria-label="Skills">
                    <?php foreach ($skills as $skill): ?>
                        <span class="chip chip--light"><?= e($skill) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="portfolio-hero__actions">
        <?php if ($isOwnPortfolio): ?>
            <a class="btn btn--amber" href="<?= e(url('student/dashboard.php')) ?>"><?= icon('grid') ?> Student dashboard</a>
            <a class="btn btn--hero" href="<?= e(url('index.php')) ?>#task-board"><?= icon('search') ?> Find another task</a>
        <?php elseif ($viewerRole === 'provider'): ?>
            <a class="btn btn--hero" href="<?= e(url('provider/dashboard.php')) ?>"><?= icon('arrow-left') ?> Back to dashboard</a>
        <?php elseif ($viewerRole === 'admin'): ?>
            <a class="btn btn--hero" href="<?= e(url('admin/users.php?role=student')) ?>"><?= icon('users') ?> All students</a>
        <?php else: ?>
            <a class="btn btn--amber" href="<?= e(url('register.php')) ?>"><?= icon('graduation') ?> Build your portfolio</a>
            <a class="btn btn--hero" href="<?= e(url('index.php')) ?>#task-board"><?= icon('search') ?> Browse open tasks</a>
        <?php endif; ?>
    </div>
</section>

<section class="page-section" aria-label="Portfolio summary">
    <div class="stat-grid">
        <article class="stat-card" style="--i: 0;">
            <div class="stat-card__top">
                <span class="stat-card__icon" aria-hidden="true"><?= icon('check-circle') ?></span>
                <span class="stat-card__trend">Verified</span>
            </div>
            <span class="stat-card__label">Completed &amp; approved</span>
            <span class="stat-card__value"><?= $completedCount ?></span>
            <span class="stat-card__hint">Task<?= $completedCount === 1 ? '' : 's' ?> checked and approved by campus providers</span>
        </article>
        <article class="stat-card stat-card--dark" style="--i: 1;">
            <div class="stat-card__top">
                <span class="stat-card__icon" aria-hidden="true"><?= icon('wallet') ?></span>
                <span class="stat-card__trend">Ethiopian Birr</span>
            </div>
            <span class="stat-card__label">Total rewards earned</span>
            <span class="stat-card__value"><?= e(etb($totalEarned)) ?></span>
            <span class="stat-card__hint">Across approved tasks on the board</span>
        </article>
        <article class="stat-card stat-card--amber" style="--i: 2;">
            <div class="stat-card__top">
                <span class="stat-card__icon" aria-hidden="true"><?= icon('star') ?></span>
                <span class="stat-card__trend"><?= $ratingCount > 0 ? 'Provider rated' : 'No ratings yet' ?></span>
            </div>
            <span class="stat-card__label">Average rating</span>
            <span class="stat-card__value"><?= $ratingCount > 0 ? e(number_format($averageRating, 1)) : '—' ?> <small>/ 5</small></span>
            <span class="stat-card__hint">
                <?php if ($ratingCount > 0): ?>
                    <?= stars_html($averageRating) ?> Across <?= $ratingCount ?> verified review<?= $ratingCount === 1 ? '' : 's' ?>
                <?php else: ?>
                    Ratings appear when a provider approves submitted work
                <?php endif; ?>
            </span>
        </article>
        <article class="stat-card stat-card--emerald" style="--i: 3;">
            <div class="stat-card__top">
                <span class="stat-card__icon" aria-hidden="true"><?= icon('award') ?></span>
                <span class="stat-card__trend">Feedback</span>
            </div>
            <span class="stat-card__label">Verified reviews</span>
            <span class="stat-card__value"><?= $ratingCount ?></span>
            <span class="stat-card__hint">
                <?= $ratingCount > 0
                    ? $fiveStarCount . ' five-star review' . ($fiveStarCount === 1 ? '' : 's') . ' from providers'
                    : 'Written provider feedback appears after approval' ?>
            </span>
        </article>
    </div>

    <div class="privacy-note">
        <?= icon('shield') ?>
        <div>
            <strong>Privacy protected.</strong> This portfolio only shows approved work, provider feedback, skills, and department.
            The student's university ID, dormitory block, and email address are never published here.
        </div>
    </div>
</section>

<section class="page-section" id="verified-work" aria-labelledby="verified-work-title">
    <div class="section-head section-head--compact">
        <div>
            <p class="eyebrow">Portfolio evidence</p>
            <h2 id="verified-work-title">Verified work &amp; provider feedback</h2>
            <p>Each item below was delivered by the student, checked by the provider, and approved with a rating and written review.</p>
        </div>
    </div>

    <?php if (empty($completedTasks)): ?>
        <div class="empty-state">
            <div class="empty-state__icon" aria-hidden="true"><?= icon('award') ?></div>
            <h3>No verified tasks yet</h3>
            <p>
                <?php if ($isOwnPortfolio): ?>
                    When a provider approves your submitted work, the task, star rating, feedback, and work link will appear here automatically.
                <?php else: ?>
                    This student has not completed an approved campus task yet. Check back later to see their verified work and provider feedback.
                <?php endif; ?>
            </p>
            <div class="empty-state__actions">
                <?php if ($isOwnPortfolio): ?>
                    <a class="btn btn--primary" href="<?= e(url('index.php')) ?>#task-board"><?= icon('search') ?> Find your first task</a>
                    <a class="btn btn--secondary" href="<?= e(url('student/dashboard.php')) ?>">Back to dashboard</a>
                <?php elseif ($isGuest): ?>
                    <a class="btn btn--primary" href="<?= e(url('register.php')) ?>">Start building your portfolio</a>
                    <a class="btn btn--secondary" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
                <?php elseif ($viewerRole === 'provider'): ?>
                    <a class="btn btn--primary" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
                    <a class="btn btn--secondary" href="<?= e(url('provider/dashboard.php')) ?>">Back to dashboard</a>
                <?php else: ?>
                    <a class="btn btn--primary" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
                    <a class="btn btn--secondary" href="<?= e(url('admin/users.php?role=student')) ?>">All students</a>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="portfolio-list">
            <?php foreach ($completedTasks as $index => $completedTask): ?>
                <?php
                $submissionHtml = submission_work_html(
                    $completedTask['submission_link'] ?? null,
                    $completedTask['submission_file'] ?? null,
                    $completedTask['submission_note'] ?? null,
                    'Approved work'
                );
                $hasReview = $completedTask['rating'] !== null;
                $providerOrg = (string) (($completedTask['provider_org'] ?? '') !== '' ? $completedTask['provider_org'] : $completedTask['provider_name']);
                $taskId = (int) $completedTask['task_id'];
                ?>
                <article class="portfolio-card" id="work-<?= (int) $completedTask['application_id'] ?>" style="--i: <?= min((int) $index, 8) ?>;">
                    <div class="portfolio-card__head">
                        <div class="badge-row">
                            <span class="badge badge--verified"><?= icon('check') ?> Verified task</span>
                            <span class="badge badge--cat-<?= e(category_slug($completedTask['category'])) ?>"><?= e($completedTask['category']) ?></span>
                            <?php if ((int) $completedTask['task_id'] > 0): ?>
                                <a class="badge badge--archived" href="<?= e(url('task.php?task_id=' . $taskId)) ?>"><?= icon('external-link') ?> Task #<?= $taskId ?></a>
                            <?php endif; ?>
                        </div>
                        <h3 class="portfolio-card__title"><?= e($completedTask['title']) ?></h3>
                        <p class="portfolio-card__meta">
                            <span>Completed for <strong><?= e($providerOrg) ?></strong></span>
                            <span>Reward <strong><?= e(etb($completedTask['reward_amount'])) ?></strong></span>
                            <?php if ($hasReview): ?>
                                <span>Reviewed <strong><?= e(format_date($completedTask['reviewed_at'])) ?></strong></span>
                            <?php endif; ?>
                        </p>
                    </div>

                    <div class="portfolio-card__grid">
                        <div class="review-quote">
                            <?php if ($hasReview): ?>
                                <div class="review-quote__top">
                                    <?= stars_html((int) $completedTask['rating']) ?>
                                    <span class="review-quote__score"><?= (int) $completedTask['rating'] ?> / 5</span>
                                    <span class="review-quote__label">Provider feedback</span>
                                </div>
                                <blockquote class="review-quote__text">&ldquo;<?= nl2br(e($completedTask['feedback'])) ?>&rdquo;</blockquote>
                                <p class="review-quote__author">
                                    <strong><?= e($completedTask['provider_name']) ?></strong>
                                    <?php if (!empty($completedTask['provider_org'])): ?>
                                        &middot; <?= e($completedTask['provider_org']) ?>
                                    <?php endif; ?>
                                    <?php if (!empty($completedTask['provider_type'])): ?>
                                        &middot; <?= e($completedTask['provider_type']) ?>
                                    <?php endif; ?>
                                    &middot; <?= e(format_date($completedTask['reviewed_at'])) ?>
                                </p>
                            <?php else: ?>
                                <div class="review-quote__top">
                                    <span class="review-quote__label">Verified completion</span>
                                </div>
                                <p class="review-quote__text">Approved by <?= e($providerOrg) ?>. A written review has not been added yet.</p>
                            <?php endif; ?>
                        </div>

                        <div class="proof-box">
                            <span class="proof-box__label">Approved work</span>
                            <?php if ($submissionHtml !== ''): ?>
                                <?= $submissionHtml ?>
                                <p class="proof-box__note">Link, file, and delivery note submitted by the student and approved by the provider.</p>
                            <?php else: ?>
                                <p class="proof-box__note">No public submission link or file is attached to this approved task.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($isGuest): ?></div><?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
