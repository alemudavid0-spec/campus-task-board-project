<?php
require_once __DIR__ . '/../config/db.php';
require_role('admin', 'admin/users.php');
require_once __DIR__ . '/_common.php';

$adminId = (int) current_user_id();
$usersUrl = url('admin/users.php');

/* --------------------------------------------------------------------------
 * Filters (GET)
 * ----------------------------------------------------------------------- */
$filterRole = (string) ($_GET['role'] ?? '');
if (!in_array($filterRole, ['student', 'provider', 'admin'], true)) {
    $filterRole = '';
}
$filterStatus = (string) ($_GET['status'] ?? '');
if (!in_array($filterStatus, ['pending', 'active', 'suspended'], true)) {
    $filterStatus = '';
}
$search = trim((string) ($_GET['q'] ?? ''));
if (text_length($search) > 80) {
    $search = function_exists('mb_substr') ? mb_substr($search, 0, 80, 'UTF-8') : substr($search, 0, 80);
}

$queryParams = [];
if ($filterRole !== '') {
    $queryParams['role'] = $filterRole;
}
if ($filterStatus !== '') {
    $queryParams['status'] = $filterStatus;
}
if ($search !== '') {
    $queryParams['q'] = $search;
}
$queryString = http_build_query($queryParams);
$currentListUrl = 'admin/users.php' . ($queryString !== '' ? '?' . $queryString : '');
$listUrlWithAnchor = static fn(int $userId): string => url($currentListUrl) . '#user-' . $userId;

/**
 * Validate an admin edit of a student / provider account.
 * Returns [$values, $errors].
 */
function admin_validate_user_update(PDO $pdo, array $target, array $raw): array
{
    $role = (string) $target['role'];
    $targetId = (int) $target['user_id'];
    $departments = department_options();
    $providerTypes = provider_type_options();

    $values = [
        'full_name' => trim((string) ($raw['full_name'] ?? '')),
        'email' => lower_text(trim((string) ($raw['email'] ?? ''))),
        'department' => trim((string) ($raw['department'] ?? '')),
        'student_id_num' => strtoupper((string) preg_replace('/\s+/', '', (string) ($raw['student_id_num'] ?? ''))),
        'block_number' => trim((string) ($raw['block_number'] ?? '')),
        'skills' => trim((string) ($raw['skills'] ?? '')),
        'organization_name' => (string) (preg_replace('/\s+/', ' ', trim((string) ($raw['organization_name'] ?? ''))) ?? ''),
        'provider_type' => trim((string) ($raw['provider_type'] ?? '')),
        'city' => trim((string) ($raw['city'] ?? '')),
        'kebele' => trim((string) ($raw['kebele'] ?? '')),
        'phone' => (string) (preg_replace('/\s+/', '', (string) ($raw['phone'] ?? '')) ?? ''),
    ];
    $errors = [];

    $nameLength = text_length($values['full_name']);
    if ($values['full_name'] === '') {
        $errors['full_name'] = 'Enter the full name.';
    } elseif ($nameLength < 2 || $nameLength > 120) {
        $errors['full_name'] = 'Full name must be between 2 and 120 characters.';
    }

    if ($values['email'] === '') {
        $errors['email'] = 'Enter an email address.';
    } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address, for example name@wcu.edu.et.';
    } elseif (text_length($values['email']) > 160) {
        $errors['email'] = 'The email address is too long.';
    } else {
        $check = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
        $check->execute([$values['email'], $targetId]);
        if ($check->fetch()) {
            $errors['email'] = 'Another account already uses this email address.';
        }
    }

    if ($role === 'student') {
        if ($values['student_id_num'] === '') {
            $errors['student_id_num'] = 'Enter the Wachemo University student ID.';
        } elseif (!preg_match('~^[A-Z]{2,8}/\d{3,10}/\d{2,4}$~', $values['student_id_num'])) {
            $errors['student_id_num'] = 'Use the format WCU/140234/15 (letters / number / year).';
        } elseif (text_length($values['student_id_num']) > 60) {
            $errors['student_id_num'] = 'The student ID is too long.';
        } else {
            $check = $pdo->prepare('SELECT user_id FROM users WHERE student_id_num = ? AND user_id <> ? LIMIT 1');
            $check->execute([$values['student_id_num'], $targetId]);
            if ($check->fetch()) {
                $errors['student_id_num'] = 'This student ID is already linked to another account.';
            }
        }

        if ($values['department'] === '' || !in_array($values['department'], $departments, true)) {
            $errors['department'] = 'Choose a department from the list.';
        }
        if ($values['block_number'] === '') {
            $errors['block_number'] = 'Enter the dormitory block and room.';
        } elseif (text_length($values['block_number']) < 3 || text_length($values['block_number']) > 120) {
            $errors['block_number'] = 'Dormitory block & room must be between 3 and 120 characters.';
        }
        if (text_length($values['skills']) > 500) {
            $errors['skills'] = 'Skills must be 500 characters or fewer.';
        }
    } elseif ($role === 'provider') {
        $orgLength = text_length($values['organization_name']);
        if ($values['organization_name'] === '') {
            $errors['organization_name'] = 'Enter the organization, department, or business name.';
        } elseif ($orgLength < 2 || $orgLength > 160) {
            $errors['organization_name'] = 'The organization name must be between 2 and 160 characters.';
        }
        if (!in_array($values['provider_type'], $providerTypes, true)) {
            $errors['provider_type'] = 'Choose the provider type.';
        }
        if ($values['city'] === '') {
            $values['city'] = 'Hossana';
        }
        if (text_length($values['city']) > 100) {
            $errors['city'] = 'City must be 100 characters or fewer.';
        }
        $kebeleLength = text_length($values['kebele']);
        if ($values['kebele'] === '') {
            $errors['kebele'] = 'Enter the kebele or specific location.';
        } elseif ($kebeleLength < 3 || $kebeleLength > 180) {
            $errors['kebele'] = 'Kebele / location must be between 3 and 180 characters.';
        }
        if ($values['phone'] === '') {
            $errors['phone'] = 'Enter a phone number.';
        } elseif (!preg_match('/^\+251\d{9}$/', $values['phone'])) {
            $errors['phone'] = 'Use the +251 format, for example +251911000001.';
        }
    } else {
        if ($values['department'] !== '' && !in_array($values['department'], $departments, true)) {
            $errors['department'] = 'Choose a department from the list.';
        }
    }

    return [$values, $errors];
}

/* --------------------------------------------------------------------------
 * POST actions (moderation + editing)
 * ----------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to($usersUrl);
    }

    $action = (string) ($_POST['action'] ?? '');
    $returnTo = safe_redirect_target($_POST['return_to'] ?? '', $currentListUrl);

    if (in_array($action, ['approve_provider', 'activate_user', 'suspend_user', 'toggle_verify'], true)) {
        $targetId = positive_int_param($_POST['user_id'] ?? null);
        [$type, $message] = admin_apply_user_action($pdo, $action, $targetId, $adminId);
        flash($type, $message);
        redirect_to($returnTo);
    }

    if ($action === 'update_user') {
        $targetId = positive_int_param($_POST['user_id'] ?? null);
        $target = $targetId > 0 ? admin_find_user($pdo, $targetId) : null;
        if (!$target) {
            flash('error', 'That user account could not be found.');
            redirect_to($returnTo);
        }
        if ($target['role'] === 'admin') {
            flash('error', 'Admin accounts cannot be edited from the user list.');
            redirect_to($returnTo);
        }

        [$values, $errors] = admin_validate_user_update($pdo, $target, $_POST);
        if (!empty($errors)) {
            $_SESSION['admin_user_edit'] = ['user_id' => $targetId, 'values' => $values, 'errors' => $errors];
            flash('error', 'The account details were not saved. Please fix the highlighted fields.');
            redirect_to($listUrlWithAnchor($targetId));
        }

        try {
            if ($target['role'] === 'student') {
                $update = $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, department = ?, student_id_num = ?, block_number = ?, skills = ? WHERE user_id = ?'
                );
                $update->execute([
                    $values['full_name'],
                    $values['email'],
                    $values['department'],
                    $values['student_id_num'],
                    $values['block_number'],
                    $values['skills'] !== '' ? $values['skills'] : null,
                    $targetId,
                ]);
                $message = 'Student account updated. The student will see the new details on their next page load.';
            } else {
                $update = $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, organization_name = ?, provider_type = ?, city = ?, kebele = ?, phone = ? WHERE user_id = ?'
                );
                $update->execute([
                    $values['full_name'],
                    $values['email'],
                    $values['organization_name'],
                    $values['provider_type'],
                    $values['city'],
                    $values['kebele'],
                    $values['phone'],
                    $targetId,
                ]);
                $message = 'Provider account updated. The new organization and location details are visible on their tasks.';
            }

            notify(
                $pdo,
                $targetId,
                'Profile updated by admin',
                'An administrator updated your account details. Review your profile to make sure everything is accurate.',
                'profile.php'
            );
            flash('success', $message);
        } catch (Throwable $exception) {
            error_log('Admin user update failed: ' . $exception->getMessage());
            flash('error', 'We could not save those changes right now. Please try again.');
        }
        redirect_to($listUrlWithAnchor($targetId));
    }

    flash('error', 'That action was not recognised.');
    redirect_to($usersUrl);
}

/* One-shot edit state (kept so the form can reopen with the submitted values and inline errors). */
$editState = $_SESSION['admin_user_edit'] ?? null;
unset($_SESSION['admin_user_edit']);
if (!is_array($editState) || empty($editState['user_id'])) {
    $editState = null;
}

/* --------------------------------------------------------------------------
 * Summary + filtered list
 * ----------------------------------------------------------------------- */
$pendingProviderCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'provider' AND account_status = 'pending'")->fetchColumn();
$suspendedCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE account_status = 'suspended'")->fetchColumn();
$totalAccounts = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

$where = [];
$params = [];
if ($filterRole !== '') {
    $where[] = 'role = ?';
    $params[] = $filterRole;
}
if ($filterStatus !== '') {
    $where[] = 'account_status = ?';
    $params[] = $filterStatus;
}
if ($search !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    $where[] = '(full_name LIKE ? OR email LIKE ? OR organization_name LIKE ? OR phone LIKE ? OR city LIKE ? OR kebele LIKE ? OR student_id_num LIKE ? OR department LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
}
$listSql = 'SELECT * FROM users'
    . (!empty($where) ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY FIELD(role, 'provider', 'student', 'admin'), FIELD(account_status, 'pending', 'suspended', 'active'), created_at DESC, user_id DESC LIMIT 200";
$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$users = $listStmt->fetchAll();

$hasActiveFilters = $filterRole !== '' || $filterStatus !== '' || $search !== '';
$displayedIds = array_map(static fn(array $row): int => (int) $row['user_id'], $users);
if ($editState !== null && !in_array((int) $editState['user_id'], $displayedIds, true)) {
    $firstError = reset($editState['errors']);
    flash('error', 'The account details were not saved: ' . (is_string($firstError) ? $firstError : 'please check the form.'));
    $editState = null;
}

$departments = department_options();
$providerTypes = provider_type_options();
$page_title = 'Manage users | Admin | Campus Task Board';
$topbar_title = 'Users & providers';

require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <p class="page-head__eyebrow"><?= icon('users') ?> Admin moderation</p>
        <h1>Users &amp; providers</h1>
        <p class="page-head__sub">Approve or suspend providers, verify accounts, and correct student or provider details. Student university IDs and dorm blocks are visible here for moderation only — never on the public board or portfolios.</p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost" href="<?= e(url('admin/dashboard.php')) ?>"><?= icon('arrow-left') ?> Admin dashboard</a>
        <a class="btn btn--dark" href="<?= e(url('admin/tasks.php')) ?>"><?= icon('briefcase') ?> Moderate tasks</a>
    </div>
</div>

<div class="summary-chips">
    <span class="summary-chip"><?= icon('users') ?> Showing <strong><?= count($users) ?></strong> of <strong><?= $totalAccounts ?></strong> account<?= $totalAccounts === 1 ? '' : 's' ?></span>
    <span class="summary-chip <?= $pendingProviderCount > 0 ? 'summary-chip--warn' : 'summary-chip--ok' ?>"><?= icon('clock') ?> Pending providers <strong><?= $pendingProviderCount ?></strong></span>
    <span class="summary-chip <?= $suspendedCount > 0 ? 'summary-chip--danger' : 'summary-chip--ok' ?>"><?= icon('ban') ?> Suspended accounts <strong><?= $suspendedCount ?></strong></span>
    <?php if ($hasActiveFilters): ?>
        <span class="summary-chip summary-chip--warn"><?= icon('search') ?> Filters active <strong><a class="text-link" href="<?= e($usersUrl) ?>">Reset</a></strong></span>
    <?php endif; ?>
</div>

<form class="filter-bar" method="get" action="<?= e($usersUrl) ?>" role="search" aria-label="Filter accounts">
    <div class="filter-field">
        <label for="filter-role">Role</label>
        <select class="form-control" id="filter-role" name="role">
            <option value="">All roles</option>
            <option value="student" <?= $filterRole === 'student' ? 'selected' : '' ?>>Students</option>
            <option value="provider" <?= $filterRole === 'provider' ? 'selected' : '' ?>>Providers</option>
            <option value="admin" <?= $filterRole === 'admin' ? 'selected' : '' ?>>Admins</option>
        </select>
    </div>
    <div class="filter-field">
        <label for="filter-status">Account status</label>
        <select class="form-control" id="filter-status" name="status">
            <option value="">Any status</option>
            <option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>Pending approval</option>
            <option value="active" <?= $filterStatus === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="suspended" <?= $filterStatus === 'suspended' ? 'selected' : '' ?>>Suspended</option>
        </select>
    </div>
    <div class="filter-field filter-field--grow">
        <label for="filter-q">Search name, email, organization, city, kebele, phone, student ID</label>
        <input class="form-control" type="search" id="filter-q" name="q" value="<?= e($search) ?>" maxlength="80" placeholder="e.g. Hanna, Hossana, WCU/140234/15, +2519...">
    </div>
    <button class="btn btn--primary" type="submit"><?= icon('search') ?> Filter</button>
    <?php if ($hasActiveFilters): ?>
        <a class="btn btn--ghost" href="<?= e($usersUrl) ?>">Clear</a>
    <?php endif; ?>
</form>

<?php if (empty($users)): ?>
    <div class="empty-state">
        <div class="empty-state__icon" aria-hidden="true"><?= icon('users') ?></div>
        <h3>No accounts match these filters</h3>
        <p>Try a different role, status, or search term. You can also clear the filters to see every student, provider, and admin account.</p>
        <div class="empty-state__actions">
            <a class="btn btn--primary" href="<?= e($usersUrl) ?>">Show all accounts</a>
            <a class="btn btn--secondary" href="<?= e(url('admin/dashboard.php')) ?>">Back to dashboard</a>
        </div>
    </div>
<?php else: ?>
    <div class="admin-user-list">
        <?php foreach ($users as $index => $userRow): ?>
            <?php
            $userId = (int) $userRow['user_id'];
            $userRole = (string) $userRow['role'];
            $userStatus = (string) $userRow['account_status'];
            $isVerified = (int) $userRow['is_verified'] === 1;
            $isSelf = $userId === $adminId;
            $isEditing = $editState !== null && (int) $editState['user_id'] === $userId;
            $fieldErrors = $isEditing ? (array) ($editState['errors'] ?? []) : [];

            $defaults = [
                'full_name' => (string) $userRow['full_name'],
                'email' => (string) $userRow['email'],
                'department' => (string) ($userRow['department'] ?? ''),
                'student_id_num' => (string) ($userRow['student_id_num'] ?? ''),
                'block_number' => (string) ($userRow['block_number'] ?? ''),
                'skills' => (string) ($userRow['skills'] ?? ''),
                'organization_name' => (string) ($userRow['organization_name'] ?? ''),
                'provider_type' => (string) ($userRow['provider_type'] ?? ''),
                'city' => (string) ($userRow['city'] ?? 'Hossana'),
                'kebele' => (string) ($userRow['kebele'] ?? ''),
                'phone' => (string) ($userRow['phone'] ?? ''),
            ];
            $editValues = $isEditing ? array_merge($defaults, (array) ($editState['values'] ?? [])) : $defaults;

            $avatarTone = $userRole === 'admin' ? 'avatar--dark' : ($userRole === 'provider' ? 'avatar--emerald' : 'avatar--coral');
            $displayOrg = (string) ($userRow['organization_name'] ?: $userRow['full_name']);
            $userLocation = trim(implode(', ', array_filter([(string) ($userRow['kebele'] ?? ''), (string) ($userRow['city'] ?? '')])));
            $cardClass = 'user-card' . ($userStatus === 'pending' ? ' user-card--pending' : ($userStatus === 'suspended' ? ' user-card--suspended' : ''));
            $returnTo = $listUrlWithAnchor($userId);

            $ctrlClass = static function (string $field) use ($fieldErrors): string {
                return 'form-control' . (isset($fieldErrors[$field]) ? ' is-invalid' : '');
            };
            $fieldError = static function (string $field) use ($fieldErrors): string {
                if (isset($fieldErrors[$field])) {
                    return '<p class="field-error" data-error-for="' . e($field) . '">' . e($fieldErrors[$field]) . '</p>';
                }
                return '<p class="field-error" data-error-for="' . e($field) . '" hidden></p>';
            };

            $deptChoices = $departments;
            if ($editValues['department'] !== '' && !in_array($editValues['department'], $deptChoices, true)) {
                $deptChoices[] = $editValues['department'];
            }
            $typeChoices = $providerTypes;
            if ($editValues['provider_type'] !== '' && !in_array($editValues['provider_type'], $typeChoices, true)) {
                $typeChoices[] = $editValues['provider_type'];
            }
            ?>
            <article class="<?= e($cardClass) ?>" id="user-<?= $userId ?>" style="--i: <?= min((int) $index, 10) ?>;">
                <div class="user-card__top">
                    <div class="user-card__identity">
                        <span class="avatar <?= e($avatarTone) ?>" aria-hidden="true"><?= e(initials((string) $userRow['full_name'])) ?></span>
                        <div>
                            <h2 class="user-card__name"><?= e($userRow['full_name']) ?><?= $isSelf ? ' <span class="badge badge--closed">You</span>' : '' ?></h2>
                            <p class="user-card__email"><?= e($userRow['email']) ?></p>
                        </div>
                    </div>
                    <div class="user-card__badges">
                        <span class="badge <?= e(admin_role_badge_class($userRole)) ?>"><?= e(role_label($userRole)) ?></span>
                        <span class="badge badge--<?= e(status_class($userStatus)) ?>"><?= e($userStatus === 'pending' ? 'Pending approval' : status_label($userStatus)) ?></span>
                        <?php if ($isVerified): ?>
                            <span class="badge badge--verified"><?= icon('check') ?> Verified</span>
                        <?php else: ?>
                            <span class="badge badge--closed">Not verified</span>
                        <?php endif; ?>
                        <?php if ($userRole === 'provider' && $userStatus === 'pending'): ?>
                            <span class="badge badge--pending"><?= icon('clock') ?> Needs approval</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="user-card__details">
                    <?php if ($userRole === 'provider'): ?>
                        <div class="detail-item"><span class="detail-item__label">Organization / business</span><span class="detail-item__value"><?= e($userRow['organization_name'] ?: '—') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">Provider type</span><span class="detail-item__value"><?= e($userRow['provider_type'] ?: '—') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">City</span><span class="detail-item__value"><?= e($userRow['city'] ?: 'Hossana') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">Kebele / specific location</span><span class="detail-item__value"><?= e($userRow['kebele'] ?: '—') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">Phone</span><span class="detail-item__value"><?= e($userRow['phone'] ?: '—') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">Registered</span><span class="detail-item__value"><?= e(format_date($userRow['created_at'])) ?> &middot; <?= e(time_ago($userRow['created_at'])) ?></span></div>
                    <?php elseif ($userRole === 'student'): ?>
                        <div class="detail-item"><span class="detail-item__label">Department</span><span class="detail-item__value"><?= e($userRow['department'] ?: '—') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">University ID <?= icon('lock') ?> private</span><span class="detail-item__value"><?= e($userRow['student_id_num'] ?: '—') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">Dorm block &amp; room <?= icon('lock') ?> private</span><span class="detail-item__value"><?= e($userRow['block_number'] ?: '—') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">Skills</span><span class="detail-item__value"><?= e($userRow['skills'] ?: 'No skills listed') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">Joined</span><span class="detail-item__value"><?= e(format_date($userRow['created_at'])) ?> &middot; <?= e(time_ago($userRow['created_at'])) ?></span></div>
                    <?php else: ?>
                        <div class="detail-item"><span class="detail-item__label">Department / office</span><span class="detail-item__value"><?= e($userRow['department'] ?: 'Wachemo University') ?></span></div>
                        <div class="detail-item"><span class="detail-item__label">Joined</span><span class="detail-item__value"><?= e(format_date($userRow['created_at'])) ?> &middot; <?= e(time_ago($userRow['created_at'])) ?></span></div>
                    <?php endif; ?>
                </div>

                <div class="user-card__actions">
                    <?php if ($userRole === 'provider'): ?>
                        <?php if ($userStatus === 'pending' || !$isVerified): ?>
                            <form method="post" action="<?= e($usersUrl) ?>#user-<?= $userId ?>" data-confirm="Approve &quot;<?= e($displayOrg) ?>&quot; as a verified provider? They will be able to post tasks immediately.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="approve_provider">
                                <input type="hidden" name="user_id" value="<?= $userId ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button class="btn btn--success btn--sm" type="submit"><?= icon('check') ?> <?= $userStatus === 'pending' ? 'Approve provider' : 'Approve & verify' ?></button>
                            </form>
                        <?php endif; ?>

                        <?php if ($userStatus === 'active'): ?>
                            <form method="post" action="<?= e($usersUrl) ?>#user-<?= $userId ?>" data-confirm="Suspend &quot;<?= e($displayOrg) ?>&quot;? They will be signed out and unable to post tasks until reactivated.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="suspend_user">
                                <input type="hidden" name="user_id" value="<?= $userId ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button class="btn btn--outline-danger btn--sm" type="submit"><?= icon('ban') ?> Suspend</button>
                            </form>
                        <?php elseif ($userStatus === 'suspended'): ?>
                            <form method="post" action="<?= e($usersUrl) ?>#user-<?= $userId ?>" data-confirm="Reactivate &quot;<?= e($displayOrg) ?>&quot;? They will be able to log in and manage their tasks again.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="activate_user">
                                <input type="hidden" name="user_id" value="<?= $userId ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button class="btn btn--secondary btn--sm" type="submit"><?= icon('rotate-ccw') ?> Reactivate</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($userStatus === 'active'): ?>
                            <form method="post" action="<?= e($usersUrl) ?>#user-<?= $userId ?>" data-confirm="<?= $isVerified ? 'Remove the verified badge from ' . e($displayOrg) . '?' : 'Mark ' . e($displayOrg) . ' as a verified provider?' ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_verify">
                                <input type="hidden" name="user_id" value="<?= $userId ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button class="btn btn--ghost btn--sm" type="submit"><?= icon('user-check') ?> <?= $isVerified ? 'Remove verification' : 'Mark verified' ?></button>
                            </form>
                        <?php endif; ?>

                    <?php elseif ($userRole === 'student'): ?>
                        <?php if ($userStatus === 'suspended'): ?>
                            <form method="post" action="<?= e($usersUrl) ?>#user-<?= $userId ?>" data-confirm="Reactivate <?= e($userRow['full_name']) ?>'s student account? They will be able to log in and pitch again.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="activate_user">
                                <input type="hidden" name="user_id" value="<?= $userId ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button class="btn btn--secondary btn--sm" type="submit"><?= icon('rotate-ccw') ?> Reactivate</button>
                            </form>
                        <?php else: ?>
                            <form method="post" action="<?= e($usersUrl) ?>#user-<?= $userId ?>" data-confirm="Suspend <?= e($userRow['full_name']) ?>'s student account? They will be signed out immediately and cannot pitch until reactivated. Their portfolio stays intact.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="suspend_user">
                                <input type="hidden" name="user_id" value="<?= $userId ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button class="btn btn--outline-danger btn--sm" type="submit"><?= icon('ban') ?> Suspend</button>
                            </form>
                            <form method="post" action="<?= e($usersUrl) ?>#user-<?= $userId ?>" data-confirm="<?= $isVerified ? 'Remove the verified badge from ' . e($userRow['full_name']) . '?' : 'Mark ' . e($userRow['full_name']) . ' as a verified student?' ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_verify">
                                <input type="hidden" name="user_id" value="<?= $userId ?>">
                                <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                                <button class="btn btn--ghost btn--sm" type="submit"><?= icon('user-check') ?> <?= $isVerified ? 'Remove verification' : 'Mark verified' ?></button>
                            </form>
                        <?php endif; ?>
                        <a class="btn btn--ghost btn--sm" href="<?= e(url('portfolio.php?student_id=' . $userId)) ?>"><?= icon('award') ?> View portfolio</a>
                    <?php else: ?>
                        <span class="field-hint"><?= $isSelf ? 'This is your signed-in admin account. Manage your details from Profile & settings.' : 'Admin accounts cannot be suspended or edited from this list.' ?></span>
                        <?php if ($isSelf): ?>
                            <a class="btn btn--ghost btn--sm" href="<?= e(url('profile.php')) ?>"><?= icon('settings') ?> Profile &amp; settings</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <?php if ($userRole !== 'admin'): ?>
                    <details class="editor"<?= $isEditing ? ' open' : '' ?>>
                        <summary><?= icon('edit') ?> Edit account details</summary>
                        <form method="post" action="<?= e($usersUrl) ?>#user-<?= $userId ?>" data-validate novalidate>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_user">
                            <input type="hidden" name="user_id" value="<?= $userId ?>">
                            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">

                            <div class="alert alert--error" role="alert" data-form-alert<?= !empty($fieldErrors) ? '' : ' hidden' ?>>
                                <span class="alert__icon" aria-hidden="true"><?= icon('alert') ?></span>
                                <p class="alert__text">Please fix the highlighted fields and try again.</p>
                            </div>

                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label" for="full_name_<?= $userId ?>">Full name *</label>
                                    <input class="<?= e($ctrlClass('full_name')) ?>" type="text" id="full_name_<?= $userId ?>" name="full_name" value="<?= e($editValues['full_name']) ?>" minlength="2" maxlength="120" required autocomplete="off" aria-invalid="<?= isset($fieldErrors['full_name']) ? 'true' : 'false' ?>">
                                    <?= $fieldError('full_name') ?>
                                </div>
                                <div class="form-group">
                                    <label class="form-label" for="email_<?= $userId ?>">Email address *</label>
                                    <input class="<?= e($ctrlClass('email')) ?>" type="email" id="email_<?= $userId ?>" name="email" value="<?= e($editValues['email']) ?>" maxlength="160" required autocomplete="off" aria-invalid="<?= isset($fieldErrors['email']) ? 'true' : 'false' ?>">
                                    <?= $fieldError('email') ?>
                                </div>

                                <?php if ($userRole === 'student'): ?>
                                    <div class="form-group">
                                        <label class="form-label" for="student_id_num_<?= $userId ?>">University student ID * <span class="form-label__optional">e.g. WCU/140234/15</span></label>
                                        <input class="<?= e($ctrlClass('student_id_num')) ?>" type="text" id="student_id_num_<?= $userId ?>" name="student_id_num" value="<?= e($editValues['student_id_num']) ?>" maxlength="30" required pattern="[A-Za-z]{2,8}/\d{3,10}/\d{2,4}" title="Use the format WCU/140234/15 (letters / number / year)." autocomplete="off" aria-invalid="<?= isset($fieldErrors['student_id_num']) ? 'true' : 'false' ?>">
                                        <?= $fieldError('student_id_num') ?>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="department_<?= $userId ?>">Department *</label>
                                        <select class="<?= e($ctrlClass('department')) ?>" id="department_<?= $userId ?>" name="department" required aria-invalid="<?= isset($fieldErrors['department']) ? 'true' : 'false' ?>">
                                            <option value="" disabled <?= $editValues['department'] === '' ? 'selected' : '' ?>>Choose department</option>
                                            <?php foreach ($deptChoices as $department): ?>
                                                <option value="<?= e($department) ?>" <?= $editValues['department'] === $department ? 'selected' : '' ?>><?= e($department) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?= $fieldError('department') ?>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="block_number_<?= $userId ?>">Dormitory block &amp; room * <span class="form-label__optional">Private</span></label>
                                        <input class="<?= e($ctrlClass('block_number')) ?>" type="text" id="block_number_<?= $userId ?>" name="block_number" value="<?= e($editValues['block_number']) ?>" minlength="3" maxlength="120" required placeholder="Block 12, Room 204" autocomplete="off" aria-invalid="<?= isset($fieldErrors['block_number']) ? 'true' : 'false' ?>">
                                        <?= $fieldError('block_number') ?>
                                    </div>
                                    <div class="form-group form-group--full">
                                        <label class="form-label" for="skills_<?= $userId ?>">Skills <span class="form-label__optional">Optional, comma separated</span></label>
                                        <input class="<?= e($ctrlClass('skills')) ?>" type="text" id="skills_<?= $userId ?>" name="skills" value="<?= e($editValues['skills']) ?>" maxlength="500" placeholder="e.g. PHP, UI/UX, Research" autocomplete="off" aria-invalid="<?= isset($fieldErrors['skills']) ? 'true' : 'false' ?>">
                                        <?= $fieldError('skills') ?>
                                    </div>

                                <?php elseif ($userRole === 'provider'): ?>
                                    <div class="form-group form-group--full">
                                        <label class="form-label" for="organization_name_<?= $userId ?>">Organization / department / business name *</label>
                                        <input class="<?= e($ctrlClass('organization_name')) ?>" type="text" id="organization_name_<?= $userId ?>" name="organization_name" value="<?= e($editValues['organization_name']) ?>" minlength="2" maxlength="160" required autocomplete="off" aria-invalid="<?= isset($fieldErrors['organization_name']) ? 'true' : 'false' ?>">
                                        <?= $fieldError('organization_name') ?>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="provider_type_<?= $userId ?>">Provider type *</label>
                                        <select class="<?= e($ctrlClass('provider_type')) ?>" id="provider_type_<?= $userId ?>" name="provider_type" required aria-invalid="<?= isset($fieldErrors['provider_type']) ? 'true' : 'false' ?>">
                                            <option value="" disabled <?= $editValues['provider_type'] === '' ? 'selected' : '' ?>>Choose provider type</option>
                                            <?php foreach ($typeChoices as $type): ?>
                                                <option value="<?= e($type) ?>" <?= $editValues['provider_type'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?= $fieldError('provider_type') ?>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="city_<?= $userId ?>">City *</label>
                                        <input class="<?= e($ctrlClass('city')) ?>" type="text" id="city_<?= $userId ?>" name="city" value="<?= e($editValues['city'] !== '' ? $editValues['city'] : 'Hossana') ?>" maxlength="100" required autocomplete="off" aria-invalid="<?= isset($fieldErrors['city']) ? 'true' : 'false' ?>">
                                        <?= $fieldError('city') ?>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="kebele_<?= $userId ?>">Kebele / specific location *</label>
                                        <input class="<?= e($ctrlClass('kebele')) ?>" type="text" id="kebele_<?= $userId ?>" name="kebele" value="<?= e($editValues['kebele']) ?>" minlength="3" maxlength="180" required placeholder="e.g. Sech Duna Kebele, Near WCU Main Gate" autocomplete="off" aria-invalid="<?= isset($fieldErrors['kebele']) ? 'true' : 'false' ?>">
                                        <?= $fieldError('kebele') ?>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="phone_<?= $userId ?>">Phone number * <span class="form-label__optional">+251 format</span></label>
                                        <input class="<?= e($ctrlClass('phone')) ?>" type="tel" id="phone_<?= $userId ?>" name="phone" value="<?= e($editValues['phone']) ?>" maxlength="16" required pattern="\+251\d{9}" title="Use the +251 format, for example +251911000001." inputmode="tel" autocomplete="off" aria-invalid="<?= isset($fieldErrors['phone']) ? 'true' : 'false' ?>">
                                        <?= $fieldError('phone') ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="form-actions">
                                <button class="btn btn--primary btn--sm" type="submit"><?= icon('check') ?> Save account changes</button>
                            </div>
                            <p class="form-note"><?= $userRole === 'student' ? 'Changes apply immediately. An in-app notification tells the student their details were updated.' : 'Changes apply immediately to this provider\'s public tasks and dashboard. The provider is notified in-app.' ?></p>
                        </form>
                    </details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
    <?php if (count($users) >= 200): ?>
        <p class="form-note">Showing the first 200 matching accounts. Narrow the list with the role, status, or search filters to find a specific person.</p>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
