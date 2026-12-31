<?php
require_once __DIR__ . '/config/db.php';
require_role('provider', 'post_task.php');

/* Pending (or otherwise inactive) providers cannot publish tasks until an admin approves them. */
if (!is_provider_active()) {
    flash('warning', 'Your provider account is still waiting for admin approval. You can post tasks as soon as your account is active.');
    redirect_to(url('provider/dashboard.php'));
}

$categories = category_options();
$errors = [];
$old = [
    'title' => '',
    'description' => '',
    'category' => '',
    'reward_amount' => '',
    'deadline' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to(url('post_task.php'));
    }

    foreach ($old as $field => $default) {
        $old[$field] = trim((string) ($_POST[$field] ?? $default));
    }

    $titleLength = text_length($old['title']);
    if ($old['title'] === '') {
        $errors['title'] = 'Please enter a clear task title.';
    } elseif ($titleLength < 5 || $titleLength > 150) {
        $errors['title'] = 'The title must be between 5 and 150 characters.';
    }

    if ($old['category'] === '' || !in_array($old['category'], $categories, true)) {
        $errors['category'] = 'Choose a task category.';
    }

    /* Reward: Ethiopian Birr, numeric, 1 – 1,000,000 with up to 2 decimal places. Commas are accepted. */
    $rewardRaw = (string) preg_replace('/\s+/', '', $old['reward_amount']);
    $rewardRaw = (string) preg_replace('/^ETB/i', '', $rewardRaw);
    $rewardValue = 0.0;
    if ($old['reward_amount'] === '') {
        $errors['reward_amount'] = 'Enter the reward amount in Ethiopian Birr (ETB).';
    } elseif (!preg_match('/^(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d{1,2})?$/', $rewardRaw)) {
        $errors['reward_amount'] = 'Enter a valid ETB amount, for example 1500 or 1,500.50 (numbers only, up to 2 decimal places).';
    } else {
        $rewardValue = round((float) str_replace(',', '', $rewardRaw), 2);
        if ($rewardValue < 1) {
            $errors['reward_amount'] = 'The reward must be at least ETB 1.';
        } elseif ($rewardValue > 1000000) {
            $errors['reward_amount'] = 'The reward cannot be more than ETB 1,000,000 for a single micro-task.';
        }
    }

    if ($old['deadline'] === '') {
        $errors['deadline'] = 'Please choose a deadline.';
    } else {
        $deadlineDate = DateTimeImmutable::createFromFormat('!Y-m-d', $old['deadline']);
        if ($deadlineDate === false || $deadlineDate->format('Y-m-d') !== $old['deadline']) {
            $errors['deadline'] = 'Enter a valid deadline date.';
        } elseif ($old['deadline'] < date('Y-m-d')) {
            $errors['deadline'] = 'The deadline must be today or a later date.';
        }
    }

    $descriptionLength = text_length($old['description']);
    if ($old['description'] === '') {
        $errors['description'] = 'Please describe the task and the expected deliverable.';
    } elseif ($descriptionLength < 30 || $descriptionLength > 2000) {
        $errors['description'] = 'The description must be between 30 and 2,000 characters.';
    }

    if (empty($errors)) {
        try {
            $insertStmt = $pdo->prepare(
                "INSERT INTO tasks (provider_id, title, description, category, reward_amount, deadline, status)
                 VALUES (?, ?, ?, ?, ?, ?, 'open')"
            );
            $insertStmt->execute([
                current_user_id(),
                $old['title'],
                $old['description'],
                $old['category'],
                number_format($rewardValue, 2, '.', ''),
                $old['deadline'],
            ]);
            $newTaskId = (int) $pdo->lastInsertId();

            flash('success', 'Task published! It is now live on the public task board with a reward of ' . etb($rewardValue) . '.');
            redirect_to(url('provider/dashboard.php') . '#task-' . $newTaskId);
        } catch (PDOException $exception) {
            error_log('Task insert failed: ' . $exception->getMessage());
            $errors['form'] = 'We could not publish your task right now. Please try again.';
        }
    }
}

$page_title = 'Post a new task | Campus Task Board';
$topbar_title = 'Post a new task';
$hasFieldErrors = !empty(array_diff(array_keys($errors), ['form']));

require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <p class="page-head__eyebrow"><?= icon('briefcase') ?> Provider workspace</p>
        <h1>Post a new micro-task</h1>
        <p class="page-head__sub">Describe a clear, short project for students. Set a reward in Ethiopian Birr and a realistic deadline so the right applicants can decide quickly.</p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost" href="<?= e(url('provider/dashboard.php')) ?>"><?= icon('arrow-left') ?> Back to dashboard</a>
    </div>
</div>

<div class="detail-wrap">
    <form class="form-card" method="post" action="<?= e(url('post_task.php')) ?>" data-validate novalidate>
        <?= csrf_field() ?>

        <div class="form-card__head">
            <h2>Task details</h2>
            <p>All fields are required. Students will see this information on the public task board.</p>
        </div>

        <?php if (!empty($errors['form'])): ?>
            <div class="alert alert--error" role="alert" style="margin-bottom: 1rem;">
                <span class="alert__icon" aria-hidden="true"><?= icon('alert') ?></span>
                <p class="alert__text"><?= e($errors['form']) ?></p>
            </div>
        <?php endif; ?>

        <div class="alert alert--error" role="alert" data-form-alert<?= $hasFieldErrors ? '' : ' hidden' ?>>
            <span class="alert__icon" aria-hidden="true"><?= icon('alert') ?></span>
            <p class="alert__text">Please fix the highlighted fields and try again.</p>
        </div>

        <div class="form-grid">
            <div class="form-group form-group--full">
                <label class="form-label" for="title">Task title * <span class="form-label__optional">5–150 characters</span></label>
                <input class="form-control<?= isset($errors['title']) ? ' is-invalid' : '' ?>" type="text" id="title" name="title" value="<?= e($old['title']) ?>" minlength="5" maxlength="150" required placeholder="e.g. Design a welcome poster for the library" aria-describedby="title-help title-error" aria-invalid="<?= isset($errors['title']) ? 'true' : 'false' ?>">
                <p class="field-hint" id="title-help">Start with an action verb and name the deliverable.</p>
                <p class="field-error" id="title-error" data-error-for="title"<?= isset($errors['title']) ? '' : ' hidden' ?>><?= e($errors['title'] ?? '') ?></p>
            </div>

            <div class="form-group">
                <label class="form-label" for="category">Category *</label>
                <select class="form-control<?= isset($errors['category']) ? ' is-invalid' : '' ?>" id="category" name="category" required aria-describedby="category-error" aria-invalid="<?= isset($errors['category']) ? 'true' : 'false' ?>">
                    <option value="" disabled <?= $old['category'] === '' ? 'selected' : '' ?>>Choose a category</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e($category) ?>" <?= $old['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="field-error" id="category-error" data-error-for="category"<?= isset($errors['category']) ? '' : ' hidden' ?>><?= e($errors['category'] ?? '') ?></p>
            </div>

            <div class="form-group">
                <label class="form-label" for="deadline">Deadline *</label>
                <input class="form-control<?= isset($errors['deadline']) ? ' is-invalid' : '' ?>" type="date" id="deadline" name="deadline" value="<?= e($old['deadline']) ?>" min="<?= e(date('Y-m-d')) ?>" data-min-message="Choose today or a later date as the deadline." required aria-describedby="deadline-help deadline-error" aria-invalid="<?= isset($errors['deadline']) ? 'true' : 'false' ?>">
                <p class="field-hint" id="deadline-help">Students can apply until 11:59 PM on this date.</p>
                <p class="field-error" id="deadline-error" data-error-for="deadline"<?= isset($errors['deadline']) ? '' : ' hidden' ?>><?= e($errors['deadline'] ?? '') ?></p>
            </div>

            <div class="form-group form-group--full">
                <label class="form-label" for="reward_amount">Reward in Ethiopian Birr (ETB) * <span class="form-label__optional">ETB 1 – 1,000,000</span></label>
                <input class="form-control<?= isset($errors['reward_amount']) ? ' is-invalid' : '' ?>" type="text" id="reward_amount" name="reward_amount" value="<?= e($old['reward_amount']) ?>" maxlength="16" required inputmode="decimal" autocomplete="off" pattern="\d{1,3}(,\d{3})+(\.\d{1,2})?|\d+(\.\d{1,2})?" title="Enter an ETB amount such as 1500 or 1,500.50 (numbers only, up to 2 decimal places)." placeholder="e.g. 1500 or 1,500.50" aria-describedby="reward-help reward-error" aria-invalid="<?= isset($errors['reward_amount']) ? 'true' : 'false' ?>">
                <p class="field-hint" id="reward-help">Students see this as a pill such as <strong>ETB 1,500</strong> on the public board. <span id="reward-preview" aria-live="polite"></span></p>
                <p class="field-error" id="reward-error" data-error-for="reward_amount"<?= isset($errors['reward_amount']) ? '' : ' hidden' ?>><?= e($errors['reward_amount'] ?? '') ?></p>
            </div>

            <div class="form-group form-group--full">
                <label class="form-label" for="description">Description and deliverable * <span class="form-label__optional">30–2,000 characters</span></label>
                <textarea class="form-control<?= isset($errors['description']) ? ' is-invalid' : '' ?>" id="description" name="description" rows="7" minlength="30" maxlength="2000" required data-counter-for="description-count" placeholder="Explain what needs to be done, what the final deliverable looks like, and any tools or formats the student should use..." aria-describedby="description-help description-error" aria-invalid="<?= isset($errors['description']) ? 'true' : 'false' ?>"><?= e($old['description']) ?></textarea>
                <div class="field-meta">
                    <span class="field-hint" id="description-help">Be specific about the deliverable: a link, a document, a design file, or an event schedule.</span>
                    <span class="char-count" id="description-count"><?= text_length($old['description']) ?> / 2000</span>
                </div>
                <p class="field-error" id="description-error" data-error-for="description"<?= isset($errors['description']) ? '' : ' hidden' ?>><?= e($errors['description'] ?? '') ?></p>
            </div>
        </div>

        <div class="form-actions">
            <button class="btn btn--primary btn--lg" type="submit"><?= icon('plus') ?> Publish task</button>
            <a class="btn btn--ghost" href="<?= e(url('provider/dashboard.php')) ?>">Cancel</a>
        </div>
        <p class="form-note">Your task will be published with the status <strong>Open</strong> and will appear on the public task board immediately. Tasks can be closed or archived later — never deleted — so student history stays protected.</p>
    </form>

    <aside class="detail-side" aria-label="Tips for posting a task">
        <div class="card tip-card">
            <h3>Tips for a strong task post</h3>
            <ul class="tip-list">
                <li><strong>Keep it small.</strong> A micro-task should be doable in a few hours to a few days.</li>
                <li><strong>Name the deliverable.</strong> Say exactly what the student should submit as a link.</li>
                <li><strong>Be clear about the reward.</strong> Enter a fair amount in ETB; students see it on the card.</li>
                <li><strong>Pick a realistic deadline.</strong> Give students enough time to pitch and deliver.</li>
            </ul>
        </div>

        <div class="card tip-card">
            <h3>What happens next</h3>
            <ol class="tip-list" style="list-style: decimal; padding-left: 1.1rem;">
                <li><strong>Students pitch</strong> with a short note explaining why they fit.</li>
                <li><strong>You accept one applicant.</strong> The task moves to In progress and other pending applicants are marked as rejected and notified.</li>
                <li><strong>The student submits a work link</strong> from their dashboard.</li>
                <li><strong>You approve with a 1–5 star rating and feedback.</strong> The task becomes completed and is added to the student's verified portfolio.</li>
            </ol>
        </div>

        <div class="privacy-note">
            <?= icon('shield') ?>
            <div><strong>Protected history.</strong> Closing or archiving a task never deletes applications, reviews, or portfolio work. Active student work cannot be archived until it is approved.</div>
        </div>
    </aside>
</div>

<script>
    (function () {
        var input = document.getElementById('reward_amount');
        var preview = document.getElementById('reward-preview');
        if (!input || !preview) { return; }
        function update() {
            var raw = input.value.replace(/\s+/g, '').replace(/^ETB/i, '').replace(/,/g, '');
            if (!/^\d+(\.\d{1,2})?$/.test(raw)) { preview.textContent = ''; return; }
            var value = parseFloat(raw);
            if (!isFinite(value) || value <= 0) { preview.textContent = ''; return; }
            var decimals = Math.abs(value - Math.round(value)) > 0.004 ? 2 : 0;
            preview.textContent = 'Preview: ' + (decimals ? 'ETB ' + value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'ETB ' + Math.round(value).toLocaleString('en-US'));
        }
        input.addEventListener('input', update);
        update();
    })();
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
