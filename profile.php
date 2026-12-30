<?php
require_once __DIR__ . '/config/db.php';
require_login('profile.php');

$userId = (int) current_user_id();
$departments = department_options();
$providerTypes = provider_type_options();

$userStmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
$userStmt->execute([$userId]);
$userRow = $userStmt->fetch();
if (!$userRow) {
    redirect_to(url('logout.php'));
}

$role = (string) $userRow['role'];
$profileErrors = [];
$passwordErrors = [];
$profileOld = [
    'full_name' => (string) $userRow['full_name'],
    'email' => (string) $userRow['email'],
    'student_id_num' => (string) ($userRow['student_id_num'] ?? ''),
    'department' => (string) ($userRow['department'] ?? ''),
    'block_number' => (string) ($userRow['block_number'] ?? ''),
    'skills' => (string) ($userRow['skills'] ?? ''),
    'organization_name' => (string) ($userRow['organization_name'] ?? ''),
    'provider_type' => (string) ($userRow['provider_type'] ?? ''),
    'city' => (string) ($userRow['city'] ?? 'Hossana'),
    'kebele' => (string) ($userRow['kebele'] ?? ''),
    'phone' => (string) ($userRow['phone'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to(url('profile.php'));
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        foreach ($profileOld as $field => $default) {
            $profileOld[$field] = trim((string) ($_POST[$field] ?? $default));
        }
        $profileOld['email'] = lower_text($profileOld['email']);

        $nameLength = text_length($profileOld['full_name']);
        if ($profileOld['full_name'] === '') {
            $profileErrors['full_name'] = 'Please enter your full name.';
        } elseif ($nameLength < 2 || $nameLength > 120) {
            $profileErrors['full_name'] = 'Your full name must be between 2 and 120 characters.';
        }

        if ($profileOld['email'] === '') {
            $profileErrors['email'] = 'Please enter your email address.';
        } elseif (!filter_var($profileOld['email'], FILTER_VALIDATE_EMAIL)) {
            $profileErrors['email'] = 'Enter a valid email address, for example name@wcu.edu.et.';
        } elseif (text_length($profileOld['email']) > 160) {
            $profileErrors['email'] = 'Your email address is too long.';
        }

        if ($role === 'student') {
            $profileOld['student_id_num'] = strtoupper((string) preg_replace('/\s+/', '', $profileOld['student_id_num']));
            if ($profileOld['student_id_num'] === '') {
                $profileErrors['student_id_num'] = 'Please enter your Wachemo University student ID.';
            } elseif (!preg_match('~^[A-Z]{2,8}/\d{3,10}/\d{2,4}$~', $profileOld['student_id_num'])) {
                $profileErrors['student_id_num'] = 'Use the format WCU/140234/15 (letters / number / year).';
            }
            if ($profileOld['department'] === '' || !in_array($profileOld['department'], $departments, true)) {
                $profileErrors['department'] = 'Choose your department.';
            }
            if ($profileOld['block_number'] === '') {
                $profileErrors['block_number'] = 'Enter your dormitory block and room.';
            } elseif (text_length($profileOld['block_number']) < 3 || text_length($profileOld['block_number']) > 120) {
                $profileErrors['block_number'] = 'Use the format Block 12, Room 204 (3–120 characters).';
            }
            if (text_length($profileOld['skills']) > 500) {
                $profileErrors['skills'] = 'Skills must be 500 characters or fewer.';
            }
        } elseif ($role === 'provider') {
            $profileOld['organization_name'] = (string) (preg_replace('/\s+/', ' ', $profileOld['organization_name']) ?? '');
            if ($profileOld['organization_name'] === '') {
                $profileErrors['organization_name'] = 'Enter the organization, department, or business name.';
            } elseif (text_length($profileOld['organization_name']) < 2 || text_length($profileOld['organization_name']) > 160) {
                $profileErrors['organization_name'] = 'The organization name must be between 2 and 160 characters.';
            }
            if (!in_array($profileOld['provider_type'], $providerTypes, true)) {
                $profileErrors['provider_type'] = 'Choose the type of provider you represent.';
            }
            if ($profileOld['city'] === '') {
                $profileOld['city'] = 'Hossana';
            }
            if (text_length($profileOld['city']) > 100) {
                $profileErrors['city'] = 'City must be 100 characters or fewer.';
            }
            if ($profileOld['kebele'] === '') {
                $profileErrors['kebele'] = 'Enter the kebele or specific location.';
            } elseif (text_length($profileOld['kebele']) < 3 || text_length($profileOld['kebele']) > 180) {
                $profileErrors['kebele'] = 'Kebele / location must be between 3 and 180 characters.';
            }
            $profileOld['phone'] = (string) (preg_replace('/\s+/', '', $profileOld['phone']) ?? '');
            if ($profileOld['phone'] === '') {
                $profileErrors['phone'] = 'Enter a phone number students can reach you on.';
            } elseif (!preg_match('/^\+251\d{9}$/', $profileOld['phone'])) {
                $profileErrors['phone'] = 'Enter the phone number in +251 format, for example +251911000001.';
            }
        } else {
            if ($profileOld['department'] !== '' && !in_array($profileOld['department'], $departments, true)) {
                $profileErrors['department'] = 'Choose a department from the list.';
            }
        }

        if (!isset($profileErrors['email'])) {
            $emailCheck = $pdo->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
            $emailCheck->execute([$profileOld['email'], $userId]);
            if ($emailCheck->fetch()) {
                $profileErrors['email'] = 'Another account already uses this email address.';
            }
        }
        if ($role === 'student' && !isset($profileErrors['student_id_num'])) {
            $idCheck = $pdo->prepare('SELECT user_id FROM users WHERE student_id_num = ? AND user_id <> ? LIMIT 1');
            $idCheck->execute([$profileOld['student_id_num'], $userId]);
            if ($idCheck->fetch()) {
                $profileErrors['student_id_num'] = 'This student ID is already linked to another account.';
            }
        }

        if (empty($profileErrors)) {
            if ($role === 'student') {
                $update = $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, student_id_num = ?, department = ?, block_number = ?, skills = ? WHERE user_id = ?'
                );
                $update->execute([
                    $profileOld['full_name'],
                    $profileOld['email'],
                    $profileOld['student_id_num'],
                    $profileOld['department'],
                    $profileOld['block_number'],
                    $profileOld['skills'] !== '' ? $profileOld['skills'] : null,
                    $userId,
                ]);
            } elseif ($role === 'provider') {
                $update = $pdo->prepare(
                    'UPDATE users SET full_name = ?, email = ?, organization_name = ?, provider_type = ?, city = ?, kebele = ?, phone = ? WHERE user_id = ?'
                );
                $update->execute([
                    $profileOld['full_name'],
                    $profileOld['email'],
                    $profileOld['organization_name'],
                    $profileOld['provider_type'],
                    $profileOld['city'],
                    $profileOld['kebele'],
                    $profileOld['phone'],
                    $userId,
                ]);
            } else {
                $update = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, department = ? WHERE user_id = ?');
                $update->execute([
                    $profileOld['full_name'],
                    $profileOld['email'],
                    $profileOld['department'] !== '' ? $profileOld['department'] : null,
                    $userId,
                ]);
            }
            flash('success', 'Profile updated successfully.');
            redirect_to(url('profile.php'));
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_new_password'] ?? '');

        if ($currentPassword === '') {
            $passwordErrors['current_password'] = 'Enter your current password.';
        } elseif (!password_verify($currentPassword, (string) $userRow['password'])) {
            $passwordErrors['current_password'] = 'Your current password is not correct.';
        }
        if ($newPassword === '') {
            $passwordErrors['new_password'] = 'Choose a new password.';
        } elseif (text_length($newPassword) < 6) {
            $passwordErrors['new_password'] = 'Your new password must be at least 6 characters long.';
        } elseif (strlen($newPassword) > 72) {
            $passwordErrors['new_password'] = 'Your new password is too long. Use 72 characters or fewer.';
        }
        if ($confirmPassword === '') {
            $passwordErrors['confirm_new_password'] = 'Re-enter your new password.';
        } elseif ($newPassword !== $confirmPassword) {
            $passwordErrors['confirm_new_password'] = 'The two new passwords do not match.';
        }

        if (empty($passwordErrors)) {
            $update = $pdo->prepare('UPDATE users SET password = ? WHERE user_id = ?');
            $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId]);
            flash('success', 'Password changed. Use your new password the next time you log in.');
            redirect_to(url('profile.php'));
        }
    } else {
        flash('error', 'That action was not recognised.');
        redirect_to(url('profile.php'));
    }
}

$page_title = 'Profile & settings | Campus Task Board';
$topbar_title = 'Profile & settings';

$displayName = $profileOld['full_name'] !== '' ? $profileOld['full_name'] : (string) $userRow['full_name'];
$displayEmail = $profileOld['email'] !== '' ? $profileOld['email'] : (string) $userRow['email'];
$status = (string) $userRow['account_status'];
$isVerified = (int) $userRow['is_verified'] === 1;
$avatarTone = $role === 'admin' ? 'avatar--dark' : ($role === 'provider' ? 'avatar--emerald' : 'avatar--coral');
$hasProfileErrors = !empty($profileErrors);
$hasPasswordErrors = !empty($passwordErrors);

require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <p class="page-head__eyebrow"><?= icon('settings') ?> Account settings</p>
        <h1>Profile &amp; settings</h1>
        <p class="page-head__sub">Keep your contact and campus details up to date. <strong>Your email is used to log in</strong>, so update it carefully.</p>
    </div>
    <div class="page-head__actions">
        <a class="btn btn--ghost" href="<?= e(role_home($role)) ?>"><?= icon('arrow-left') ?> Back to dashboard</a>
    </div>
</div>

<?php if ($role === 'provider' && $status === 'pending'): ?>
    <div class="status-panel status-panel--pending" style="margin-bottom: 18px;">
        <span class="status-panel__title"><?= icon('clock') ?> Awaiting admin approval</span>
        <p>Your provider account is still under review. You can update your details below — you will be able to post and manage tasks as soon as an administrator approves the account.</p>
    </div>
<?php endif; ?>

<div class="profile-layout">
    <div class="stack">
        <form class="form-card" id="profile-form" method="post" action="<?= e(url('profile.php')) ?>#profile-form" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-card__head">
                <h2>Profile details</h2>
                <p><?= $role === 'student' ? 'These details appear on your pitches and portfolio. Your student ID and dorm block stay private except to admins and a provider who accepts your pitch.' : ($role === 'provider' ? 'Students see your organization name, provider type, and location on every task you post.' : 'Your admin account details.') ?></p>
            </div>

            <?php if ($hasProfileErrors): ?>
                <div class="alert alert--error" role="alert" style="margin-bottom: 1rem;">
                    <span class="alert__icon"><?= icon('alert') ?></span>
                    <p class="alert__text">Please fix the highlighted fields and try again.</p>
                </div>
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="full_name">Full name *</label>
                    <input class="form-control<?= isset($profileErrors['full_name']) ? ' is-invalid' : '' ?>" type="text" id="full_name" name="full_name" value="<?= e($profileOld['full_name']) ?>" maxlength="120" required autocomplete="name" aria-describedby="full_name-error" aria-invalid="<?= isset($profileErrors['full_name']) ? 'true' : 'false' ?>">
                    <p class="field-error" id="full_name-error" data-error-for="full_name"<?= isset($profileErrors['full_name']) ? '' : ' hidden' ?>><?= e($profileErrors['full_name'] ?? '') ?></p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Email address *</label>
                    <input class="form-control<?= isset($profileErrors['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e($profileOld['email']) ?>" maxlength="160" required autocomplete="email" aria-describedby="email-error" aria-invalid="<?= isset($profileErrors['email']) ? 'true' : 'false' ?>">
                    <p class="field-error" id="email-error" data-error-for="email"<?= isset($profileErrors['email']) ? '' : ' hidden' ?>><?= e($profileErrors['email'] ?? '') ?></p>
                </div>

                <?php if ($role === 'student'): ?>
                    <div class="form-group">
                        <label class="form-label" for="student_id_num">University student ID * <span class="form-label__optional">e.g. WCU/140234/15</span></label>
                        <input class="form-control<?= isset($profileErrors['student_id_num']) ? ' is-invalid' : '' ?>" type="text" id="student_id_num" name="student_id_num" value="<?= e($profileOld['student_id_num']) ?>" maxlength="30" required pattern="[A-Za-z]{2,8}/\d{3,10}/\d{2,4}" title="Use the format WCU/140234/15 (letters / number / year)." autocomplete="off" aria-describedby="student_id_num-help student_id_num-error" aria-invalid="<?= isset($profileErrors['student_id_num']) ? 'true' : 'false' ?>">
                        <p class="field-hint" id="student_id_num-help"><?= icon('lock') ?> Private — visible only to you, admins, and a provider who accepts your pitch.</p>
                        <p class="field-error" id="student_id_num-error" data-error-for="student_id_num"<?= isset($profileErrors['student_id_num']) ? '' : ' hidden' ?>><?= e($profileErrors['student_id_num'] ?? '') ?></p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="department">Department *</label>
                        <select class="form-control<?= isset($profileErrors['department']) ? ' is-invalid' : '' ?>" id="department" name="department" required aria-describedby="department-error" aria-invalid="<?= isset($profileErrors['department']) ? 'true' : 'false' ?>">
                            <option value="" disabled <?= $profileOld['department'] === '' ? 'selected' : '' ?>>Choose your department</option>
                            <?php foreach ($departments as $department): ?>
                                <option value="<?= e($department) ?>" <?= $profileOld['department'] === $department ? 'selected' : '' ?>><?= e($department) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="field-error" id="department-error" data-error-for="department"<?= isset($profileErrors['department']) ? '' : ' hidden' ?>><?= e($profileErrors['department'] ?? '') ?></p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="block_number">Dormitory block &amp; room * <span class="form-label__optional">Private by default</span></label>
                        <input class="form-control<?= isset($profileErrors['block_number']) ? ' is-invalid' : '' ?>" type="text" id="block_number" name="block_number" value="<?= e($profileOld['block_number']) ?>" maxlength="120" required placeholder="Block 12, Room 204" aria-describedby="block_number-help block_number-error" aria-invalid="<?= isset($profileErrors['block_number']) ? 'true' : 'false' ?>">
                        <p class="field-hint" id="block_number-help"><?= icon('lock') ?> Private — shared only after you are accepted for a task.</p>
                        <p class="field-error" id="block_number-error" data-error-for="block_number"<?= isset($profileErrors['block_number']) ? '' : ' hidden' ?>><?= e($profileErrors['block_number'] ?? '') ?></p>
                    </div>

                    <div class="form-group form-group--full">
                        <label class="form-label" for="skills">Skills <span class="form-label__optional">Optional, comma separated</span></label>
                        <input class="form-control<?= isset($profileErrors['skills']) ? ' is-invalid' : '' ?>" type="text" id="skills" name="skills" value="<?= e($profileOld['skills']) ?>" maxlength="500" placeholder="e.g. PHP, UI/UX, Research, Technical Writing" aria-describedby="skills-help skills-error" aria-invalid="<?= isset($profileErrors['skills']) ? 'true' : 'false' ?>">
                        <p class="field-hint" id="skills-help">Shown on your portfolio and on pitches you send to providers.</p>
                        <p class="field-error" id="skills-error" data-error-for="skills"<?= isset($profileErrors['skills']) ? '' : ' hidden' ?>><?= e($profileErrors['skills'] ?? '') ?></p>
                    </div>

                <?php elseif ($role === 'provider'): ?>
                    <div class="form-group form-group--full">
                        <label class="form-label" for="organization_name">Organization / department / business name *</label>
                        <input class="form-control<?= isset($profileErrors['organization_name']) ? ' is-invalid' : '' ?>" type="text" id="organization_name" name="organization_name" value="<?= e($profileOld['organization_name']) ?>" maxlength="160" required aria-describedby="organization_name-error" aria-invalid="<?= isset($profileErrors['organization_name']) ? 'true' : 'false' ?>">
                        <p class="field-error" id="organization_name-error" data-error-for="organization_name"<?= isset($profileErrors['organization_name']) ? '' : ' hidden' ?>><?= e($profileErrors['organization_name'] ?? '') ?></p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="provider_type">Provider type *</label>
                        <select class="form-control<?= isset($profileErrors['provider_type']) ? ' is-invalid' : '' ?>" id="provider_type" name="provider_type" required aria-describedby="provider_type-error" aria-invalid="<?= isset($profileErrors['provider_type']) ? 'true' : 'false' ?>">
                            <option value="" disabled <?= $profileOld['provider_type'] === '' ? 'selected' : '' ?>>Choose provider type</option>
                            <?php foreach ($providerTypes as $type): ?>
                                <option value="<?= e($type) ?>" <?= $profileOld['provider_type'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="field-error" id="provider_type-error" data-error-for="provider_type"<?= isset($profileErrors['provider_type']) ? '' : ' hidden' ?>><?= e($profileErrors['provider_type'] ?? '') ?></p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="city">City *</label>
                        <input class="form-control<?= isset($profileErrors['city']) ? ' is-invalid' : '' ?>" type="text" id="city" name="city" value="<?= e($profileOld['city'] !== '' ? $profileOld['city'] : 'Hossana') ?>" maxlength="100" required aria-describedby="city-error" aria-invalid="<?= isset($profileErrors['city']) ? 'true' : 'false' ?>">
                        <p class="field-error" id="city-error" data-error-for="city"<?= isset($profileErrors['city']) ? '' : ' hidden' ?>><?= e($profileErrors['city'] ?? '') ?></p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="kebele">Kebele / specific location *</label>
                        <input class="form-control<?= isset($profileErrors['kebele']) ? ' is-invalid' : '' ?>" type="text" id="kebele" name="kebele" value="<?= e($profileOld['kebele']) ?>" maxlength="180" required placeholder="e.g. Sech Duna Kebele, Near WCU Main Gate" aria-describedby="kebele-error" aria-invalid="<?= isset($profileErrors['kebele']) ? 'true' : 'false' ?>">
                        <p class="field-error" id="kebele-error" data-error-for="kebele"<?= isset($profileErrors['kebele']) ? '' : ' hidden' ?>><?= e($profileErrors['kebele'] ?? '') ?></p>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="phone">Phone number * <span class="form-label__optional">+251 format</span></label>
                        <input class="form-control<?= isset($profileErrors['phone']) ? ' is-invalid' : '' ?>" type="tel" id="phone" name="phone" value="<?= e($profileOld['phone']) ?>" maxlength="16" required pattern="\+251\d{9}" title="Enter the phone number in +251 format, for example +251911000001." inputmode="tel" aria-describedby="phone-error" aria-invalid="<?= isset($profileErrors['phone']) ? 'true' : 'false' ?>">
                        <p class="field-error" id="phone-error" data-error-for="phone"<?= isset($profileErrors['phone']) ? '' : ' hidden' ?>><?= e($profileErrors['phone'] ?? '') ?></p>
                    </div>

                <?php else: ?>
                    <div class="form-group form-group--full">
                        <label class="form-label" for="department">Department / office <span class="form-label__optional">Optional</span></label>
                        <select class="form-control<?= isset($profileErrors['department']) ? ' is-invalid' : '' ?>" id="department" name="department" aria-describedby="department-error" aria-invalid="<?= isset($profileErrors['department']) ? 'true' : 'false' ?>">
                            <option value="" <?= $profileOld['department'] === '' ? 'selected' : '' ?>>Not specified</option>
                            <?php foreach ($departments as $department): ?>
                                <option value="<?= e($department) ?>" <?= $profileOld['department'] === $department ? 'selected' : '' ?>><?= e($department) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="field-error" id="department-error" data-error-for="department"<?= isset($profileErrors['department']) ? '' : ' hidden' ?>><?= e($profileErrors['department'] ?? '') ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="form-actions">
                <button class="btn btn--primary" type="submit"><?= icon('check') ?> Save changes</button>
            </div>
        </form>

        <form class="form-card" id="password-form" method="post" action="<?= e(url('profile.php')) ?>#password-form" data-validate novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-card__head">
                <h2>Change password</h2>
                <p>Use at least 6 characters. You will stay logged in after changing your password.</p>
            </div>

            <?php if ($hasPasswordErrors): ?>
                <div class="alert alert--error" role="alert" style="margin-bottom: 1rem;">
                    <span class="alert__icon"><?= icon('alert') ?></span>
                    <p class="alert__text">Please fix the highlighted fields and try again.</p>
                </div>
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group form-group--full">
                    <label class="form-label" for="current_password">Current password *</label>
                    <input class="form-control<?= isset($passwordErrors['current_password']) ? ' is-invalid' : '' ?>" type="password" id="current_password" name="current_password" required autocomplete="current-password" aria-describedby="current_password-error" aria-invalid="<?= isset($passwordErrors['current_password']) ? 'true' : 'false' ?>">
                    <p class="field-error" id="current_password-error" data-error-for="current_password"<?= isset($passwordErrors['current_password']) ? '' : ' hidden' ?>><?= e($passwordErrors['current_password'] ?? '') ?></p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="new_password">New password * <span class="form-label__optional">At least 6 characters</span></label>
                    <input class="form-control<?= isset($passwordErrors['new_password']) ? ' is-invalid' : '' ?>" type="password" id="new_password" name="new_password" minlength="6" maxlength="72" required autocomplete="new-password" aria-describedby="new_password-error" aria-invalid="<?= isset($passwordErrors['new_password']) ? 'true' : 'false' ?>">
                    <p class="field-error" id="new_password-error" data-error-for="new_password"<?= isset($passwordErrors['new_password']) ? '' : ' hidden' ?>><?= e($passwordErrors['new_password'] ?? '') ?></p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="confirm_new_password">Confirm new password *</label>
                    <input class="form-control<?= isset($passwordErrors['confirm_new_password']) ? ' is-invalid' : '' ?>" type="password" id="confirm_new_password" name="confirm_new_password" required autocomplete="new-password" data-match="#new_password" aria-describedby="confirm_new_password-error" aria-invalid="<?= isset($passwordErrors['confirm_new_password']) ? 'true' : 'false' ?>">
                    <p class="field-error" id="confirm_new_password-error" data-error-for="confirm_new_password"<?= isset($passwordErrors['confirm_new_password']) ? '' : ' hidden' ?>><?= e($passwordErrors['confirm_new_password'] ?? '') ?></p>
                </div>
            </div>

            <div class="form-actions">
                <button class="btn btn--dark" type="submit"><?= icon('lock') ?> Update password</button>
            </div>
        </form>
    </div>

    <aside class="profile-aside" aria-label="Account summary">
        <div class="card account-card">
            <span class="avatar avatar--xl <?= e($avatarTone) ?>" aria-hidden="true"><?= e(initials($displayName)) ?></span>
            <h2><?= e($displayName) ?></h2>
            <p class="account-card__email"><?= e($displayEmail) ?></p>
            <div class="account-card__badges">
                <span class="badge badge--role-<?= e($role) ?>"><?= e(role_label($role)) ?></span>
                <span class="badge badge--<?= e(status_class($status)) ?>"><?= e(status_label($status)) ?></span>
                <?php if ($isVerified): ?>
                    <span class="badge badge--verified"><?= icon('check') ?> Verified</span>
                <?php else: ?>
                    <span class="badge badge--closed">Not verified</span>
                <?php endif; ?>
            </div>

            <div class="account-meta">
                <div class="account-meta__row">
                    <span>Member since</span>
                    <strong><?= e(format_date($userRow['created_at'], 'M j, Y')) ?></strong>
                </div>
                <div class="account-meta__row">
                    <span>Account type</span>
                    <strong><?= e(role_label($role)) ?></strong>
                </div>
                <?php if ($role === 'provider'): ?>
                    <div class="account-meta__row">
                        <span>Organization</span>
                        <strong><?= e($userRow['organization_name'] ?: '—') ?></strong>
                    </div>
                    <div class="account-meta__row">
                        <span>Location</span>
                        <strong><?= e(trim(($userRow['city'] ?: 'Hossana') . (($userRow['kebele'] ?? '') !== '' ? ' · ' . $userRow['kebele'] : ''), ' ·')) ?></strong>
                    </div>
                <?php elseif ($role === 'student'): ?>
                    <div class="account-meta__row">
                        <span>Department</span>
                        <strong><?= e($userRow['department'] ?: '—') ?></strong>
                    </div>
                    <div class="account-meta__row">
                        <span>University ID</span>
                        <strong><?= e($userRow['student_id_num'] ?: '—') ?></strong>
                    </div>
                <?php else: ?>
                    <div class="account-meta__row">
                        <span>Department / office</span>
                        <strong><?= e($userRow['department'] ?: 'Wachemo University') ?></strong>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="privacy-note">
            <?= icon('shield') ?>
            <div>
                <?php if ($role === 'student'): ?>
                    <strong>Your privacy is protected.</strong> Your university student ID and dormitory block are never shown on the public task board or portfolio. They are visible only to you, admins, and a provider once they accept your pitch.
                <?php elseif ($role === 'provider'): ?>
                    <strong>Public provider details.</strong> Your organization name, provider type, and location help students trust your tasks. Your email and phone are shared only with students whose work you approve or who are working on your task.
                <?php else: ?>
                    <strong>Admin access.</strong> Your account can moderate providers, students, tasks, and disputes. Use these powers carefully and keep your login secure.
                <?php endif; ?>
            </div>
        </div>
    </aside>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
