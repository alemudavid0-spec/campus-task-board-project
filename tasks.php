<?php
require_once __DIR__ . '/../config/db.php';
require_role('admin', 'admin/tasks.php');
require_once __DIR__ . '/_common.php';

$adminId = (int) current_user_id();
$tasksUrl = url('admin/tasks.php');
$categories = category_options();

/* --------------------------------------------------------------------------
 * Filters (GET)
 * ----------------------------------------------------------------------- */
$filterStatus = (string) ($_GET['status'] ?? '');
if (!in_array($filterStatus, ['open', 'in_progress', 'completed', 'closed'], true)) {
    $filterStatus = '';
}
$filterCategory = (string) ($_GET['category'] ?? '');
if (!in_array($filterCategory, $categories, true)) {
    $filterCategory = '';
}
$filterArchived = (string) ($_GET['archived'] ?? '');
if (!in_array($filterArchived, ['0', '1'], true)) {
    $filterArchived = '';
}
$search = trim((string) ($_GET['q'] ?? ''));
if (text_length($search) > 80) {
    $search = function_exists('mb_substr') ? mb_substr($search, 0, 80, 'UTF-8') : substr($search, 0, 80);
}

$queryParams = [];
if ($filterStatus !== '') {
    $queryParams['status'] = $filterStatus;
}
if ($filterCategory !== '') {
    $queryParams['category'] = $filterCategory;
}
if ($filterArchived !== '') {
    $queryParams['archived'] = $filterArchived;
}
if ($search !== '') {
    $queryParams['q'] = $search;
}
$queryString = http_build_query($queryParams);
$currentListUrl = 'admin/tasks.php' . ($queryString !== '' ? '?' . $queryString : '');
$listUrlWithAnchor = static fn(int $taskId): string => url($currentListUrl) . '#task-' . $taskId;

/** Find one task with its provider details for moderation. */
function admin_find_task(PDO $pdo, int $taskId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT t.*, u.full_name AS provider_name, u.organization_name AS provider_org, u.email AS provider_email
         FROM tasks t INNER JOIN users u ON u.user_id = t.provider_id
         WHERE t.task_id = ? LIMIT 1'
    );
    $stmt->execute([$taskId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Validate moderation edits to a task. Returns [$values, $errors]. */
function admin_validate_task_update(array $raw): array
{
    $values = [
        'title' => trim((string) ($raw['title'] ?? '')),
        'description' => trim((string) ($raw['description'] ?? '')),
        'category' => trim((string) ($raw['category'] ?? '')),
        'reward_amount' => trim((string) ($raw['reward_amount'] ?? '')),
        'deadline' => trim((string) ($raw['deadline'] ?? '')),
    ];
    $errors = [];

    $titleLength = text_length($values['title']);
    if ($values['title'] === '') {
        $errors['title'] = 'Enter a clear task title.';
    } elseif ($titleLength < 5 || $titleLength > 160) {
        $errors['title'] = 'The title must be between 5 and 160 characters.';
    }

    if (!in_array($values['category'], category_options(), true)) {
        $errors['category'] = 'Choose a valid category.';
    }

    $rewardRaw = (string) preg_replace('/\s+/', '', $values['reward_amount']);
    $rewardRaw = (string) preg_replace('/^ETB/i', '', $rewardRaw);
    if ($values['reward_amount'] === '') {
        $errors['reward_amount'] = 'Enter the reward amount in Ethiopian Birr (ETB).';
    } elseif (!preg_match('/^(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d{1,2})?$/', $rewardRaw)) {
        $errors['reward_amount'] = 'Enter a valid ETB amount, for example 1500 or 1,500.50 (numbers only, up to 2 decimal places).';
    } else {
        $rewardValue = round((float) str_replace(',', '', $rewardRaw), 2);
        if ($rewardValue < 1) {
            $errors['reward_amount'] = 'The reward must be at least ETB 1.';
        } elseif ($rewardValue > 1000000) {
            $errors['reward_amount'] = 'The reward cannot be more than ETB 1,000,000.';
        } else {
            $values['reward_amount'] = number_format($rewardValue, 2, '.', '');
        }
    }

    if ($values['deadline'] === '') {
        $errors['deadline'] = 'Choose a deadline date.';
    } else {
        $deadlineDate = DateTimeImmutable::createFromFormat('!Y-m-d', $values['deadline']);
        if ($deadlineDate === false || $deadlineDate->format('Y-m-d') !== $values['deadline']) {
            $errors['deadline'] = 'Enter a valid deadline date.';
        }
    }

    $descLength = text_length($values['description']);
    if ($values['description'] === '') {
        $errors['description'] = 'Describe the task and the expected deliverable.';
    } elseif ($descLength < 30 || $descLength > 2000) {
        $errors['description'] = 'The description must be between 30 and 2,000 characters.';
    }

    return [$values, $errors];
}

/* --------------------------------------------------------------------------
 * POST actions: edit, close, reopen, archive, restore
 * ----------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to($tasksUrl);
    }

    $action = (string) ($_POST['action'] ?? '');
    $returnTo = safe_redirect_target($_POST['return_to'] ?? '', $currentListUrl);
    $taskId = positive_int_param($_POST['task_id'] ?? null);
    $task = $taskId > 0 ? admin_find_task($pdo, $taskId) : null;

    if (!$task) {
        flash('error', 'That task could not be found.');
        redirect_to($returnTo);
    }

    $taskTitle = (string) $task['title'];
    $isArchived = (int) $task['is_archived'] === 1;
    $status = (string) $task['status'];
    $providerLink = 'provider/dashboard.php#task-' . $taskId;

    try {
        if ($action === 'update_task') {
            [$values, $errors] = admin_validate_task_update($_POST);
            if (!empty($errors)) {
                $_SESSION['admin_task_edit'] = ['task_id' => $taskId, 'values' => $values, 'errors' => $errors];
                flash('error', 'The task was not updated. Please fix the highlighted fields.');
                redirect_to($listUrlWithAnchor($taskId));
            }

            $update = $pdo->prepare('UPDATE tasks SET title = ?, description = ?, category = ?, reward_amount = ?, deadline = ? WHERE task_id = ?');
            $update->execute([$values['title'], $values['description'], $values['category'], $values['reward_amount'], $values['deadline'], $taskId]);

            notify(
                $pdo,
                (int) $task['provider_id'],
                'Task details updated by admin',
                'An administrator updated the details of "' . $values['title'] . '". Review the changes on your dashboard.',
                $providerLink
            );
            flash('success', 'Task updated. The provider was notified in-app of the moderation edit.');
            redirect_to($listUrlWithAnchor($taskId));
        }

        if ($action === 'close_task') {
            if ($isArchived) {
                flash('warning', 'Restore this task before closing it.');
                redirect_to($listUrlWithAnchor($taskId));
            }
            if ($status !== 'open') {
                flash('warning', 'Only open tasks can be closed.');
                redirect_to($listUrlWithAnchor($taskId));
            }

            $pdo->beginTransaction();
            $pendingStmt = $pdo->prepare("SELECT application_id, student_id FROM applications WHERE task_id = ? AND status = 'pending' FOR UPDATE");
            $pendingStmt->execute([$taskId]);
            $pendingApps = $pendingStmt->fetchAll();

            $pdo->prepare("UPDATE tasks SET status = 'closed' WHERE task_id = ? AND status = 'open' AND is_archived = 0")->execute([$taskId]);
            $pdo->prepare("UPDATE applications SET status = 'rejected' WHERE task_id = ? AND status = 'pending'")->execute([$taskId]);
            $pdo->commit();

            foreach ($pendingApps as $pendingApp) {
                notify(
                    $pdo,
                    (int) $pendingApp['student_id'],
                    'Task closed',
                    'An administrator closed "' . $taskTitle . '" before reviewing your pitch. Browse other open campus tasks.',
                    'task.php?task_id=' . $taskId
                );
            }
            notify(
                $pdo,
                (int) $task['provider_id'],
                'Task closed by admin',
                'An administrator closed "' . $taskTitle . '". You can reopen it from your dashboard if the deadline still allows.',
                $providerLink
            );
            $closedCount = count($pendingApps);
            flash('success', 'Task closed.' . ($closedCount > 0 ? ' ' . $closedCount . ' pending ' . ($closedCount === 1 ? 'pitch was' : 'pitches were') . ' marked as rejected and the students were notified.' : ' There were no pending pitches.'));
            redirect_to($listUrlWithAnchor($taskId));
        }

        if ($action === 'reopen_task') {
            if ($isArchived) {
                flash('warning', 'Restore this task before reopening it.');
                redirect_to($listUrlWithAnchor($taskId));
            }
            if ($status !== 'closed') {
                flash('warning', 'Only closed tasks can be reopened.');
                redirect_to($listUrlWithAnchor($taskId));
            }
            if (deadline_is_past((string) $task['deadline'])) {
                flash('warning', 'The deadline (' . format_date($task['deadline']) . ') has already passed. Edit the task deadline first, then reopen it.');
                redirect_to($listUrlWithAnchor($taskId));
            }
            $pdo->prepare("UPDATE tasks SET status = 'open' WHERE task_id = ? AND status = 'closed' AND is_archived = 0")->execute([$taskId]);
            notify(
                $pdo,
                (int) $task['provider_id'],
                'Task reopened by admin',
                'An administrator reopened "' . $taskTitle . '". It is back on the public task board and accepting pitches until ' . format_date($task['deadline']) . '.',
                $providerLink
            );
            flash('success', 'Task reopened. It is back on the public board and accepting student pitches.');
            redirect_to($listUrlWithAnchor($taskId));
        }

        if ($action === 'archive_task') {
            if ($isArchived) {
                flash('info', 'This task is already archived.');
                redirect_to($listUrlWithAnchor($taskId));
            }
            if ($status === 'in_progress') {
                flash('warning', 'Tasks with active student work cannot be archived. Wait for the provider to approve the submitted work so the student\'s portfolio keeps its proof.');
                redirect_to($listUrlWithAnchor($taskId));
            }
            $pendingStmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE task_id = ? AND status = 'pending'");
            $pendingStmt->execute([$taskId]);
            $pendingCount = (int) $pendingStmt->fetchColumn();
            if ($pendingCount > 0) {
                flash('warning', 'This task still has ' . $pendingCount . ' pending ' . ($pendingCount === 1 ? 'pitch' : 'pitches') . '. Close the task first (students are notified), then archive it.');
                redirect_to($listUrlWithAnchor($taskId));
            }
            $pdo->prepare("UPDATE tasks SET is_archived = 1, archived_at = NOW(), status = CASE WHEN status = 'open' THEN 'closed' ELSE status END WHERE task_id = ? AND is_archived = 0")->execute([$taskId]);
            notify(
                $pdo,
                (int) $task['provider_id'],
                'Task archived by admin',
                'An administrator archived "' . $taskTitle . '" from the public board. Nothing was deleted — approved work and portfolio history stay intact, and the task can be restored.',
                $providerLink
            );
            flash('success', 'Task archived. Nothing was deleted — history and approved portfolio work remain intact, and the task can be restored at any time.');
            redirect_to($listUrlWithAnchor($taskId));
        }

        if ($action === 'restore_task') {
            if (!$isArchived) {
                flash('info', 'This task is not archived.');
                redirect_to($listUrlWithAnchor($taskId));
            }
            $pdo->prepare('UPDATE tasks SET is_archived = 0, archived_at = NULL WHERE task_id = ? AND is_archived = 1')->execute([$taskId]);
            notify(
                $pdo,
                (int) $task['provider_id'],
                'Task restored by admin',
                'An administrator restored "' . $taskTitle . '" to active moderation. It is visible on the provider dashboard again.',
                $providerLink
            );
            flash('success', 'Task restored. It is visible on the provider dashboard and on the public board again if it is open.');
            redirect_to($listUrlWithAnchor($taskId));
        }

        flash('error', 'That action was not recognised.');
        redirect_to($returnTo);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Admin task action failed: ' . $exception->getMessage());
        flash('error', 'Something went wrong while moderating that task. Please try again.');
        redirect_to($returnTo);
    }
}

/* One-shot edit state so a failed edit reopens with the submitted values. */
$editState = $_SESSION['admin_task_edit'] ?? null;
unset($_SESSION['admin_task_edit']);
if (!is_array($editState) || empty($editState['task_id'])) {
    $editState = null;
}

/* --------------------------------------------------------------------------
 * Summary counts + filtered list
 * ----------------------------------------------------------------------- */
$summary = ['total' => 0, 'open' => 0, 'in_progress' => 0, 'completed' => 0, 'closed' => 0, 'archived' => 0];
foreach ($pdo->query('SELECT status, is_archived, COUNT(*) AS total FROM tasks GROUP BY status, is_archived')->fetchAll() as $row) {
    $count = (int) $row['total'];
    $summary['total'] += $count;
    if ((int) $row['is_archived'] === 1) {
        $summary['archived'] += $count;
        continue;
    }
    if (isset($summary[$row['status']])) {
        $summary[$row['status']] += $count;
    }
}

$where = [];
$params = [];
if ($filterStatus !== '') {
    $where[] = 't.status = ?';
    $params[] = $filterStatus;
}
if ($filterCategory !== '') {
    $where[] = 't.category = ?';
    $params[] = $filterCategory;
}
if ($filterArchived !== '') {
    $where[] = 't.is_archived = ?';
    $params[] = (int) $filterArchived;
}
if ($search !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    $where[] = '(t.title LIKE ? OR t.description LIKE ? OR u.full_name LIKE ? OR u.organization_name LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$listSql = 'SELECT t.*, u.full_name AS provider_name, u.organization_name AS provider_org
            FROM tasks t INNER JOIN users u ON u.user_id = t.provider_id'
    . (!empty($where) ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY t.is_archived ASC, FIELD(t.status, 'in_progress', 'open', 'completed', 'closed'), t.created_at DESC, t.task_id DESC LIMIT 200";
$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$tasks = $listStmt->fetchAll();

$appCounts = [];
foreach ($pdo->query(
    "SELECT task_id, COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) AS submitted,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approved
     FROM applications GROUP BY task_id"
)->fetchAll() as $countRow) {
    $appCounts[(int) $countRow['task_id']] = $countRow;
}

$hasActiveFilters = $filterStatus !== '' || $filterCategory !== '' || $filterArchived !== '' || $search !== '';
$displayedIds = array_map(static fn(array $row): int => (int) $row['task_id'], $tasks);
if ($editState !== null && !in_array((int) $editState['task_id'], $displayedIds, true)) {
    $firstError = reset($editState['errors']);
    flash('error', 'The task was not updated: ' . (is_string($firstError) ? $firstError : 'please check the form.'));
    $editState = null;
}

$page_title = 'Moderate tasks | Admin | Campus Task Board';
$topbar_title = 'Task moderation';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <p class="page-head__eyebrow"><?= icon('briefcase') ?> Admin moderation</p>
        <h1>Moderate tasks</h1>
        <p class="page-head__sub">Edit task details, close or reopen tasks, and archive or restore them. Tasks are <strong>never permanently deleted</strong> — archiving hides a task while keeping approved work and student portfolios intact.</p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost" href="<?= e(url('admin/dashboard.php')) ?>"><?= icon('arrow-left') ?> Admin dashboard</a>
        <a class="btn btn--dark" href="<?= e(url('admin/users.php')) ?>"><?= icon('users') ?> Manage users</a>
    </div>
</div>

<div class="summary-chips">
    <span class="summary-chip"><?= icon('layers') ?> All tasks <strong><?= $summary['total'] ?></strong></span>
    <span class="summary-chip summary-chip--ok"><?= icon('briefcase') ?> Open <strong><?= $summary['open'] ?></strong></span>
    <span class="summary-chip"><?= icon('clock') ?> In progress <strong><?= $summary['in_progress'] ?></strong></span>
    <span class="summary-chip"><?= icon('check-circle') ?> Completed <strong><?= $summary['completed'] ?></strong></span>
    <span class="summary-chip"><?= icon('x') ?> Closed <strong><?= $summary['closed'] ?></strong></span>
    <span class="summary-chip summary-chip--warn"><?= icon('archive') ?> Archived <strong><?= $summary['archived'] ?></strong></span>
</div>

<form class="filter-bar" method="get" action="<?= e($tasksUrl) ?>" role="search" aria-label="Filter tasks">
    <div class="filter-field">
        <label for="filter-status">Status</label>
        <select class="form-control" id="filter-status" name="status">
            <option value="">Any status</option>
            <option value="open" <?= $filterStatus === 'open' ? 'selected' : '' ?>>Open</option>
            <option value="in_progress" <?= $filterStatus === 'in_progress' ? 'selected' : '' ?>>In progress</option>
            <option value="completed" <?= $filterStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
            <option value="closed" <?= $filterStatus === 'closed' ? 'selected' : '' ?>>Closed</option>
        </select>
    </div>
    <div class="filter-field">
        <label for="filter-category">Category</label>
        <select class="form-control" id="filter-category" name="category">
            <option value="">All categories</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= e($category) ?>" <?= $filterCategory === $category ? 'selected' : '' ?>><?= e($category) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <label for="filter-archived">Archive state</label>
        <select class="form-control" id="filter-archived" name="archived">
            <option value="">Active &amp; archived</option>
            <option value="0" <?= $filterArchived === '0' ? 'selected' : '' ?>>Active only (not archived)</option>
            <option value="1" <?= $filterArchived === '1' ? 'selected' : '' ?>>Archived only</option>
        </select>
    </div>
    <div class="filter-field filter-field--grow">
        <label for="filter-q">Search title, description, or provider</label>
        <input class="form-control" type="search" id="filter-q" name="q" value="<?= e($search) ?>" maxlength="80" placeholder="e.g. landing page, Innovation Hub, Selam">
    </div>
    <button class="btn btn--primary" type="submit"><?= icon('search') ?> Filter</button>
    <?php if ($hasActiveFilters): ?>
        <a class="btn btn--ghost" href="<?= e($tasksUrl) ?>">Clear</a>
    <?php endif; ?>
</form>

<?php if (empty($tasks)): ?>
    <div class="empty-state">
        <div class="empty-state__icon" aria-hidden="true"><?= icon('briefcase') ?></div>
        <h3>No tasks match these filters</h3>
        <p>Try a different status, category, archive state, or search term. Clear the filters to see every task on the board.</p>
        <div class="empty-state__actions">
            <a class="btn btn--primary" href="<?= e($tasksUrl) ?>">Show all tasks</a>
            <a class="btn btn--secondary" href="<?= e(url('admin/dashboard.php')) ?>">Back to dashboard</a>
        </div>
    </div>
<?php else: ?>
    <div class="admin-user-list">
        <?php foreach ($tasks as $index => $taskRow): ?>
            <?php
            $taskId = (int) $taskRow['task_id'];
            $taskStatus = (string) $taskRow['status'];
            $isArchived = (int) $taskRow['is_archived'] === 1;
            $deadlinePast = deadline_is_past((string) $taskRow['deadline']);
            $providerOrg = (string) (($taskRow['provider_org'] ?? '') !== '' ? $taskRow['provider_org'] : $taskRow['provider_name']);
            $counts = $appCounts[$taskId] ?? ['total' => 0, 'pending' => 0, 'submitted' => 0, 'approved' => 0];
            $pendingCount = (int) $counts['pending'];
            $canClose = !$isArchived && $taskStatus === 'open';
            $canReopen = !$isArchived && $taskStatus === 'closed' && !$deadlinePast;
            $canArchive = !$isArchived && $taskStatus !== 'in_progress' && $pendingCount === 0;
            $returnTo = $listUrlWithAnchor($taskId);
            $isEditing = $editState !== null && (int) $editState['task_id'] === $taskId;
            $fieldErrors = $isEditing ? (array) ($editState['errors'] ?? []) : [];
            $defaults = [
                'title' => (string) $taskRow['title'],
                'description' => (string) $taskRow['description'],
                'category' => (string) $taskRow['category'],
                'reward_amount' => rtrim(rtrim(number_format((float) $taskRow['reward_amount'], 2, '.', ''), '0'), '.'),
                'deadline' => substr((string) $taskRow['deadline'], 0, 10),
            ];
            $editValues = $isEditing ? array_merge($defaults, (array) ($editState['values'] ?? [])) : $defaults;

            $ctrlClass = static function (string $field) use ($fieldErrors): string {
                return 'form-control' . (isset($fieldErrors[$field]) ? ' is-invalid' : '');
            };
            $fieldError = static function (string $field) use ($fieldErrors): string {
                if (isset($fieldErrors[$field])) {
                    return '<p class="field-error" data-error-for="' . e($field) . '">' . e($fieldErrors[$field]) . '</p>';
                }
                return '<p class="field-error" data-error-for="' . e($field) . '" hidden></p>';
            };
            ?>
            <article class="user-card" id="task-<?= $taskId ?>" style="--i: <?= min((int) $index, 10) ?>;">
                <div class="user-card__top">
                    <div class="user-card__identity">
                        <span class="avatar <?= $isArchived ? 'avatar--dark' : 'avatar--amber' ?>" aria-hidden="true"><?= e(initials((string) $taskRow['title'])) ?></span>
                        <div>
                            <h2 class="user-card__name">
                                <a href="<?= e(url('task.php?task_id=' . $taskId)) ?>"><?= e($taskRow['title']) ?></a>
                            </h2>
                            <p class="user-card__email">Task #<?= $taskId ?> &middot; Posted by <?= e($providerOrg) ?> (<?= e($taskRow['provider_name']) ?>)</p>
                        </div>
                    </div>
                    <div class="user-card__badges">
                        <span class="badge badge--cat-<?= e(category_slug($taskRow['category'])) ?>"><?= e($taskRow['category']) ?></span>
                        <span class="badge badge--<?= e(status_class($taskStatus)) ?>"><?= e(status_label($taskStatus)) ?></span>
                        <?php if ($isArchived): ?>
                            <span class="badge badge--archived"><?= icon('archive') ?> Archived</span>
                        <?php endif; ?>
                        <?php if (!$isArchived && $taskStatus === 'open' && $deadlinePast): ?>
                            <span class="badge badge--closed">Deadline passed</span>
                        <?php endif; ?>
                        <?php if ($pendingCount > 0): ?>
                            <span class="badge badge--pending"><?= icon('clock') ?> <?= $pendingCount ?> pending pitch<?= $pendingCount === 1 ? '' : 'es' ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="user-card__details">
                    <div class="detail-item"><span class="detail-item__label">Reward (ETB)</span><span class="detail-item__value"><?= e(etb($taskRow['reward_amount'])) ?></span></div>
                    <div class="detail-item"><span class="detail-item__label">Deadline</span><span class="detail-item__value"><?= e(format_date($taskRow['deadline'])) ?><?= $isArchived ? ' &middot; Archived ' . e(format_date($taskRow['archived_at'])) : ' &middot; ' . e(days_left_label((string) $taskRow['deadline'])) ?></span></div>
                    <div class="detail-item"><span class="detail-item__label">Applications</span><span class="detail-item__value"><?= (int) $counts['total'] ?> total &middot; <?= $pendingCount ?> pending &middot; <?= (int) $counts['submitted'] ?> submitted &middot; <?= (int) $counts['approved'] ?> approved</span></div>
                    <div class="detail-item"><span class="detail-item__label">Posted</span><span class="detail-item__value"><?= e(format_date($taskRow['created_at'])) ?> &middot; <?= e(time_ago($taskRow['created_at'])) ?></span></div>
                </div>

                <div class="user-card__actions">
                    <?php if ($canClose): ?>
                        <form method="post" action="<?= e($tasksUrl) ?>#task-<?= $taskId ?>" data-confirm="Close &quot;<?= e($taskRow['title']) ?>&quot;? <?= $pendingCount > 0 ? $pendingCount . ' pending ' . ($pendingCount === 1 ? 'pitch will' : 'pitches will') . ' be marked as rejected and the students notified. ' : '' ?>The provider is notified and the task can be reopened later.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="close_task">
                            <input type="hidden" name="task_id" value="<?= $taskId ?>">
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button class="btn btn--ghost btn--sm" type="submit"><?= icon('x') ?> Close task</button>
                        </form>
                    <?php elseif ($canReopen): ?>
                        <form method="post" action="<?= e($tasksUrl) ?>#task-<?= $taskId ?>" data-confirm="Reopen &quot;<?= e($taskRow['title']) ?>&quot;? It will appear on the public board again and accept new pitches until <?= e(format_date($taskRow['deadline'])) ?>.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reopen_task">
                            <input type="hidden" name="task_id" value="<?= $taskId ?>">
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button class="btn btn--secondary btn--sm" type="submit"><?= icon('rotate-ccw') ?> Reopen task</button>
                        </form>
                    <?php elseif (!$isArchived && $taskStatus === 'closed' && $deadlinePast): ?>
                        <span class="field-hint">Deadline passed — edit the deadline first to reopen this task.</span>
                    <?php endif; ?>

                    <?php if ($isArchived): ?>
                        <form method="post" action="<?= e($tasksUrl) ?>#task-<?= $taskId ?>" data-confirm="Restore &quot;<?= e($taskRow['title']) ?>&quot; from the archive? It will return to the provider dashboard and the public board if it is open.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="restore_task">
                            <input type="hidden" name="task_id" value="<?= $taskId ?>">
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button class="btn btn--secondary btn--sm" type="submit"><?= icon('rotate-ccw') ?> Restore task</button>
                        </form>
                    <?php elseif ($canArchive): ?>
                        <form method="post" action="<?= e($tasksUrl) ?>#task-<?= $taskId ?>" data-confirm="Archive &quot;<?= e($taskRow['title']) ?>&quot;? It is hidden from the public board and the provider's active list, but nothing is deleted — approved work, reviews, and portfolios stay intact, and the task can be restored.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="archive_task">
                            <input type="hidden" name="task_id" value="<?= $taskId ?>">
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                            <button class="btn btn--outline-danger btn--sm" type="submit"><?= icon('archive') ?> Archive task</button>
                        </form>
                    <?php elseif (!$isArchived && $taskStatus === 'in_progress'): ?>
                        <span class="field-hint">Archive unlocks once the active student's work is approved.</span>
                    <?php elseif (!$isArchived && $pendingCount > 0): ?>
                        <span class="field-hint">Close the task (and notify pending applicants) before archiving.</span>
                    <?php endif; ?>

                    <a class="btn btn--ghost btn--sm" href="<?= e(url('task.php?task_id=' . $taskId)) ?>"><?= icon('eye') ?> View public page</a>
                </div>

                <details class="editor"<?= $isEditing ? ' open' : '' ?>>
                    <summary><?= icon('edit') ?> Edit task details</summary>
                    <form method="post" action="<?= e($tasksUrl) ?>#task-<?= $taskId ?>" data-validate novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="update_task">
                        <input type="hidden" name="task_id" value="<?= $taskId ?>">
                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">

                        <div class="alert alert--error" role="alert" data-form-alert<?= !empty($fieldErrors) ? '' : ' hidden' ?>>
                            <span class="alert__icon" aria-hidden="true"><?= icon('alert') ?></span>
                            <p class="alert__text">Please fix the highlighted fields and try again.</p>
                        </div>

                        <div class="form-grid">
                            <div class="form-group form-group--full">
                                <label class="form-label" for="task_title_<?= $taskId ?>">Task title * <span class="form-label__optional">5–160 characters</span></label>
                                <input class="<?= e($ctrlClass('title')) ?>" type="text" id="task_title_<?= $taskId ?>" name="title" value="<?= e($editValues['title']) ?>" minlength="5" maxlength="160" required autocomplete="off" aria-invalid="<?= isset($fieldErrors['title']) ? 'true' : 'false' ?>">
                                <?= $fieldError('title') ?>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="task_category_<?= $taskId ?>">Category *</label>
                                <select class="<?= e($ctrlClass('category')) ?>" id="task_category_<?= $taskId ?>" name="category" required aria-invalid="<?= isset($fieldErrors['category']) ? 'true' : 'false' ?>">
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= e($category) ?>" <?= $editValues['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?= $fieldError('category') ?>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="task_reward_<?= $taskId ?>">Reward in ETB * <span class="form-label__optional">1 – 1,000,000</span></label>
                                <input class="<?= e($ctrlClass('reward_amount')) ?>" type="text" id="task_reward_<?= $taskId ?>" name="reward_amount" value="<?= e($editValues['reward_amount']) ?>" maxlength="16" required inputmode="decimal" autocomplete="off" pattern="\d{1,3}(,\d{3})+(\.\d{1,2})?|\d+(\.\d{1,2})?" title="Enter an ETB amount such as 1500 or 1,500.50 (numbers only, up to 2 decimal places)." aria-invalid="<?= isset($fieldErrors['reward_amount']) ? 'true' : 'false' ?>">
                                <?= $fieldError('reward_amount') ?>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="task_deadline_<?= $taskId ?>">Deadline *</label>
                                <input class="<?= e($ctrlClass('deadline')) ?>" type="date" id="task_deadline_<?= $taskId ?>" name="deadline" value="<?= e($editValues['deadline']) ?>" required aria-invalid="<?= isset($fieldErrors['deadline']) ? 'true' : 'false' ?>">
                                <?= $fieldError('deadline') ?>
                            </div>
                            <div class="form-group form-group--full">
                                <label class="form-label" for="task_description_<?= $taskId ?>">Description and deliverable * <span class="form-label__optional">30–2,000 characters</span></label>
                                <textarea class="<?= e($ctrlClass('description')) ?>" id="task_description_<?= $taskId ?>" name="description" rows="5" minlength="30" maxlength="2000" required data-counter-for="task_desc_count_<?= $taskId ?>" aria-invalid="<?= isset($fieldErrors['description']) ? 'true' : 'false' ?>"><?= e($editValues['description']) ?></textarea>
                                <div class="field-meta">
                                    <span class="field-hint">Shown on the public task page exactly as written.</span>
                                    <span class="char-count" id="task_desc_count_<?= $taskId ?>"><?= text_length($editValues['description']) ?> / 2000</span>
                                </div>
                                <?= $fieldError('description') ?>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button class="btn btn--primary btn--sm" type="submit"><?= icon('check') ?> Save task changes</button>
                        </div>
                        <p class="form-note">Edits apply immediately to the public task page and the provider dashboard. The provider receives an in-app notification about the moderation edit.</p>
                    </form>
                </details>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if (count($tasks) >= 200): ?>
        <p class="form-note">Showing the first 200 matching tasks. Narrow the list with the filters above to find a specific task.</p>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
