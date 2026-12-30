<?php
require_once __DIR__ . '/config/db.php';
require_guest();

$departments = department_options();
$providerTypes = provider_type_options();
$errors = [];
$old = [
    'full_name' => '',
    'email' => '',
    'role' => 'student',
    'student_id_num' => '',
    'department' => '',
    'block_number' => '',
    'skills' => '',
    'organization_name' => '',
    'provider_type' => '',
    'city' => 'Hossana',
    'kebele' => '',
    'phone' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try submitting the form again.');
        redirect_to(url('register.php'));
    }

    foreach ($old as $field => $default) {
        $old[$field] = trim((string) ($_POST[$field] ?? $default));
    }
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($old['role'] !== 'student' && $old['role'] !== 'provider') {
        $errors['role'] = 'Choose whether you are joining as a student or a provider.';
        $old['role'] = 'student';
    }

    $nameLength = text_length($old['full_name']);
    if ($old['full_name'] === '') {
        $errors['full_name'] = 'Please enter your full name.';
    } elseif ($nameLength < 2 || $nameLength > 120) {
        $errors['full_name'] = 'Your full name must be between 2 and 120 characters.';
    }

    $old['email'] = lower_text($old['email']);
    if ($old['email'] === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address, for example name@wcu.edu.et.';
    } elseif (text_length($old['email']) > 160) {
        $errors['email'] = 'Your email address is too long.';
    }

    if ($password === '') {
        $errors['password'] = 'Please choose a password.';
    } elseif (text_length($password) < 6) {
        $errors['password'] = 'Your password must be at least 6 characters long.';
    } elseif (strlen($password) > 72) {
        $errors['password'] = 'Your password is too long. Use 72 characters or fewer.';
    }

    if ($confirmPassword === '') {
        $errors['confirm_password'] = 'Please re-enter your password.';
    } elseif ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'The two passwords do not match.';
    }

    if ($old['role'] === 'student') {
        $old['student_id_num'] = strtoupper(preg_replace('/\s+/', '', $old['student_id_num']) ?? '');
        if ($old['student_id_num'] === '') {
            $errors['student_id_num'] = 'Please enter your Wachemo University student ID.';
        } elseif (!preg_match('~^[A-Z]{2,8}/\d{3,10}/\d{2,4}$~', $old['student_id_num'])) {
            $errors['student_id_num'] = 'Use the format WCU/140234/15 (letters / number / year).';
        }

        if ($old['department'] === '' || !in_array($old['department'], $departments, true)) {
            $errors['department'] = 'Choose your department.';
        }

        if ($old['block_number'] === '') {
            $errors['block_number'] = 'Enter your dormitory block and room.';
        } elseif (text_length($old['block_number']) < 3 || text_length($old['block_number']) > 120) {
            $errors['block_number'] = 'Use the format Block 12, Room 204 (3–120 characters).';
        }

        if (text_length($old['skills']) > 500) {
            $errors['skills'] = 'Skills must be 500 characters or fewer.';
        }
    } else {
        $old['organization_name'] = preg_replace('/\s+/', ' ', $old['organization_name']) ?? '';
        if ($old['organization_name'] === '') {
            $errors['organization_name'] = 'Enter the organization, department, or business name.';
        } elseif (text_length($old['organization_name']) < 2 || text_length($old['organization_name']) > 160) {
            $errors['organization_name'] = 'The organization name must be between 2 and 160 characters.';
        }

        if (!in_array($old['provider_type'], $providerTypes, true)) {
            $errors['provider_type'] = 'Choose the type of provider you represent.';
        }

        if ($old['city'] === '') {
            $old['city'] = 'Hossana';
        }
        if (text_length($old['city']) > 100) {
            $errors['city'] = 'City must be 100 characters or fewer.';
        }

        if ($old['kebele'] === '') {
            $errors['kebele'] = 'Enter the kebele or specific location.';
        } elseif (text_length($old['kebele']) < 3 || text_length($old['kebele']) > 180) {
            $errors['kebele'] = 'Kebele / location must be between 3 and 180 characters.';
        }

        $old['phone'] = preg_replace('/\s+/', '', $old['phone']) ?? '';
        if ($old['phone'] === '') {
            $errors['phone'] = 'Enter a phone number students can reach you on.';
        } elseif (!preg_match('/^\+251\d{9}$/', $old['phone'])) {
            $errors['phone'] = 'Enter the phone number in +251 format, for example +251911000001.';
        }
    }

    if (!isset($errors['email'])) {
        $checkStmt = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
        $checkStmt->execute([$old['email']]);
        if ($checkStmt->fetch()) {
            $errors['email'] = 'An account with this email already exists. Try logging in instead.';
        }
    }

    if ($old['role'] === 'student' && !isset($errors['student_id_num']) && $old['student_id_num'] !== '') {
        $idStmt = $pdo->prepare('SELECT user_id FROM users WHERE student_id_num = ? LIMIT 1');
        $idStmt->execute([$old['student_id_num']]);
        if ($idStmt->fetch()) {
            $errors['student_id_num'] = 'This student ID is already linked to an account. Contact the admin if this is a mistake.';
        }
    }

    if (empty($errors)) {
        try {
            if ($old['role'] === 'student') {
                $insertStmt = $pdo->prepare(
                    "INSERT INTO users (full_name, email, password, role, student_id_num, department, block_number, skills, account_status, is_verified)
                     VALUES (?, ?, ?, 'student', ?, ?, ?, ?, 'active', 0)"
                );
                $insertStmt->execute([
                    $old['full_name'],
                    $old['email'],
                    password_hash($password, PASSWORD_DEFAULT),
                    $old['student_id_num'],
                    $old['department'],
                    $old['block_number'],
                    $old['skills'] !== '' ? $old['skills'] : null,
                ]);

                flash('success', 'Student account created! Log in with your email and password to start pitching on tasks.');
                redirect_to(url('login.php'));
            }

            $insertStmt = $pdo->prepare(
                "INSERT INTO users (full_name, email, password, role, organization_name, provider_type, city, kebele, phone, account_status, is_verified)
                 VALUES (?, ?, ?, 'provider', ?, ?, ?, ?, ?, 'pending', 0)"
            );
            $insertStmt->execute([
                $old['full_name'],
                $old['email'],
                password_hash($password, PASSWORD_DEFAULT),
                $old['organization_name'],
                $old['provider_type'],
                $old['city'],
                $old['kebele'],
                $old['phone'],
            ]);

            notify_admins(
                $pdo,
                'Provider awaiting approval',
                $old['organization_name'] . ' (' . $old['provider_type'] . ', ' . $old['city'] . ') registered and needs verification.',
                'admin/users.php?role=provider&status=pending'
            );

            flash('success', 'Provider account created! An administrator must approve it before you can post tasks. You can log in now to review your profile.');
            redirect_to(url('login.php'));
        } catch (PDOException $exception) {
            error_log('Registration failed: ' . $exception->getMessage());
            if ($exception->getCode() === '23000') {
                $errors['email'] = 'An account with this email or student ID already exists. Try logging in instead.';
            } else {
                $errors['form'] = 'We could not create your account right now. Please try again.';
            }
        }
    }
}

$page_title = 'Create an account | Campus Task Board';
$hasFieldErrors = !empty(array_diff(array_keys($errors), ['form']));

require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap" aria-labelledby="register-title">
    <div class="container auth-grid">
        <aside class="auth-aside">
            <p class="eyebrow"><?= icon('sparkles') ?> Join the board</p>
            <h2 class="auth-aside__title">Start building proof that you can do the work.</h2>
            <p class="auth-aside__lead">
                One account gives you a clear role on campus. Choose the side that fits you today — students pitch and
                build portfolios, providers post tasks and hire student talent.
            </p>

            <ul class="auth-points">
                <li class="auth-point">
                    <span class="auth-point__icon" aria-hidden="true"><?= icon('check') ?></span>
                    <span><strong>For students:</strong> apply with a short pitch, submit your work link, and collect verified reviews on your portfolio.</span>
                </li>
                <li class="auth-point">
                    <span class="auth-point__icon" aria-hidden="true"><?= icon('check') ?></span>
                    <span><strong>For providers:</strong> university departments, student clubs, and local businesses in Hossana can post tasks after a quick admin approval.</span>
                </li>
                <li class="auth-point">
                    <span class="auth-point__icon" aria-hidden="true"><?= icon('check') ?></span>
                    <span><strong>Your privacy:</strong> student ID and dorm block are only visible to you, admins, and a provider who accepts your pitch.</span>
                </li>
            </ul>

            <p class="auth-aside__note">Already have an account? <a href="<?= e(url('login.php')) ?>">Log in here</a> to return to your workspace.</p>
        </aside>

        <div class="auth-card">
            <div class="auth-card__head">
                <p class="eyebrow">Create your account</p>
                <h1 id="register-title">Join Campus Board</h1>
                <p>It takes less than a minute. Fields marked with an asterisk (*) are required.</p>
            </div>

            <form method="post" action="<?= e(url('register.php')) ?>" data-validate novalidate>
                <?= csrf_field() ?>

                <?php if (!empty($errors['form'])): ?>
                    <div class="alert alert--error" role="alert" style="margin-bottom: 1rem;">
                        <span class="alert__icon"><?= icon('alert') ?></span>
                        <p class="alert__text"><?= e($errors['form']) ?></p>
                    </div>
                <?php endif; ?>

                <div class="alert alert--error" role="alert" data-form-alert<?= $hasFieldErrors ? '' : ' hidden' ?> style="margin-bottom: 1rem;">
                    <span class="alert__icon"><?= icon('alert') ?></span>
                    <p class="alert__text">Please fix the highlighted fields and try again.</p>
                </div>

                <div class="form-grid">
                    <div class="form-group form-group--full">
                        <label class="form-label" for="full_name">Full name *</label>
                        <input class="form-control<?= isset($errors['full_name']) ? ' is-invalid' : '' ?>" type="text" id="full_name" name="full_name" value="<?= e($old['full_name']) ?>" maxlength="120" required autocomplete="name" placeholder="e.g. Hanna Tesfaye" aria-describedby="full_name-error" aria-invalid="<?= isset($errors['full_name']) ? 'true' : 'false' ?>">
                        <p class="field-error" id="full_name-error" data-error-for="full_name"<?= isset($errors['full_name']) ? '' : ' hidden' ?>><?= e($errors['full_name'] ?? '') ?></p>
                    </div>

                    <div class="form-group form-group--full">
                        <label class="form-label" for="email">Email address *</label>
                        <input class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e($old['email']) ?>" maxlength="160" required autocomplete="email" placeholder="you@wcu.edu.et" aria-describedby="email-error" aria-invalid="<?= isset($errors['email']) ? 'true' : 'false' ?>">
                        <p class="field-error" id="email-error" data-error-for="email"<?= isset($errors['email']) ? '' : ' hidden' ?>><?= e($errors['email'] ?? '') ?></p>
                    </div>

                    <div class="form-group form-group--full">
                        <span class="form-label" id="role-label">I am joining as *</span>
                        <div class="role-options" role="radiogroup" aria-labelledby="role-label">
                            <label class="role-option">
                                <input type="radio" name="role" value="student" data-role-choice <?= $old['role'] === 'student' ? 'checked' : '' ?> required>
                                <span class="role-option__body">
                                    <span class="role-option__icon" aria-hidden="true"><?= icon('graduation') ?></span>
                                    <span class="role-option__text">
                                        <span class="role-option__title">Student</span>
                                        <span class="role-option__desc">Pitch on tasks, submit work, and build a verified portfolio.</span>
                                    </span>
                                </span>
                            </label>
                            <label class="role-option">
                                <input type="radio" name="role" value="provider" data-role-choice <?= $old['role'] === 'provider' ? 'checked' : '' ?> required>
                                <span class="role-option__body">
                                    <span class="role-option__icon" aria-hidden="true"><?= icon('briefcase') ?></span>
                                    <span class="role-option__text">
                                        <span class="role-option__title">Provider</span>
                                        <span class="role-option__desc">Post campus tasks, review pitches, and approve work.</span>
                                    </span>
                                </span>
                            </label>
                        </div>
                        <p class="field-error" data-error-for="role"<?= isset($errors['role']) ? '' : ' hidden' ?>><?= e($errors['role'] ?? '') ?></p>
                    </div>

                    <div class="role-fields" data-role-fields="student"<?= $old['role'] === 'student' ? '' : ' hidden' ?>>
                        <p class="role-fields__title"><?= icon('graduation') ?> Student details</p>

                        <div class="form-group">
                            <label class="form-label" for="student_id_num">University student ID * <span class="form-label__optional">e.g. WCU/140234/15</span></label>
                            <input class="form-control<?= isset($errors['student_id_num']) ? ' is-invalid' : '' ?>" type="text" id="student_id_num" name="student_id_num" value="<?= e($old['student_id_num']) ?>" maxlength="30" data-required autocomplete="off" placeholder="WCU/140234/15" aria-describedby="student_id_num-error" aria-invalid="<?= isset($errors['student_id_num']) ? 'true' : 'false' ?>">
                            <p class="field-error" id="student_id_num-error" data-error-for="student_id_num"<?= isset($errors['student_id_num']) ? '' : ' hidden' ?>><?= e($errors['student_id_num'] ?? '') ?></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="department">Department *</label>
                            <select class="form-control<?= isset($errors['department']) ? ' is-invalid' : '' ?>" id="department" name="department" data-required aria-describedby="department-error" aria-invalid="<?= isset($errors['department']) ? 'true' : 'false' ?>">
                                <option value="" disabled <?= $old['department'] === '' ? 'selected' : '' ?>>Choose your department</option>
                                <?php foreach ($departments as $department): ?>
                                    <option value="<?= e($department) ?>" <?= $old['department'] === $department ? 'selected' : '' ?>><?= e($department) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="field-error" id="department-error" data-error-for="department"<?= isset($errors['department']) ? '' : ' hidden' ?>><?= e($errors['department'] ?? '') ?></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="block_number">Dormitory block &amp; room * <span class="form-label__optional">Private by default</span></label>
                            <input class="form-control<?= isset($errors['block_number']) ? ' is-invalid' : '' ?>" type="text" id="block_number" name="block_number" value="<?= e($old['block_number']) ?>" maxlength="120" data-required placeholder="Block 12, Room 204" aria-describedby="block_number-help block_number-error" aria-invalid="<?= isset($errors['block_number']) ? 'true' : 'false' ?>">
                            <p class="field-hint" id="block_number-help">Only you, admins, and a provider who accepts your pitch can see this.</p>
                            <p class="field-error" id="block_number-error" data-error-for="block_number"<?= isset($errors['block_number']) ? '' : ' hidden' ?>><?= e($errors['block_number'] ?? '') ?></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="skills">Skills <span class="form-label__optional">Optional, comma separated</span></label>
                            <input class="form-control<?= isset($errors['skills']) ? ' is-invalid' : '' ?>" type="text" id="skills" name="skills" value="<?= e($old['skills']) ?>" maxlength="500" placeholder="e.g. PHP, UI/UX, Research" aria-describedby="skills-error" aria-invalid="<?= isset($errors['skills']) ? 'true' : 'false' ?>">
                            <p class="field-error" id="skills-error" data-error-for="skills"<?= isset($errors['skills']) ? '' : ' hidden' ?>><?= e($errors['skills'] ?? '') ?></p>
                        </div>
                    </div>

                    <div class="role-fields" data-role-fields="provider"<?= $old['role'] === 'provider' ? '' : ' hidden' ?>>
                        <p class="role-fields__title"><?= icon('building') ?> Provider details</p>

                        <div class="form-group form-group--full">
                            <label class="form-label" for="organization_name">Organization / department / business name *</label>
                            <input class="form-control<?= isset($errors['organization_name']) ? ' is-invalid' : '' ?>" type="text" id="organization_name" name="organization_name" value="<?= e($old['organization_name']) ?>" maxlength="160" data-required placeholder="e.g. Hossana Youth Tech Club" aria-describedby="organization_name-error" aria-invalid="<?= isset($errors['organization_name']) ? 'true' : 'false' ?>">
                            <p class="field-error" id="organization_name-error" data-error-for="organization_name"<?= isset($errors['organization_name']) ? '' : ' hidden' ?>><?= e($errors['organization_name'] ?? '') ?></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="provider_type">Provider type *</label>
                            <select class="form-control<?= isset($errors['provider_type']) ? ' is-invalid' : '' ?>" id="provider_type" name="provider_type" data-required aria-describedby="provider_type-error" aria-invalid="<?= isset($errors['provider_type']) ? 'true' : 'false' ?>">
                                <option value="" disabled <?= $old['provider_type'] === '' ? 'selected' : '' ?>>Choose provider type</option>
                                <?php foreach ($providerTypes as $type): ?>
                                    <option value="<?= e($type) ?>" <?= $old['provider_type'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="field-error" id="provider_type-error" data-error-for="provider_type"<?= isset($errors['provider_type']) ? '' : ' hidden' ?>><?= e($errors['provider_type'] ?? '') ?></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="city">City *</label>
                            <input class="form-control<?= isset($errors['city']) ? ' is-invalid' : '' ?>" type="text" id="city" name="city" value="<?= e($old['city'] !== '' ? $old['city'] : 'Hossana') ?>" maxlength="100" data-required placeholder="Hossana" aria-describedby="city-error" aria-invalid="<?= isset($errors['city']) ? 'true' : 'false' ?>">
                            <p class="field-error" id="city-error" data-error-for="city"<?= isset($errors['city']) ? '' : ' hidden' ?>><?= e($errors['city'] ?? '') ?></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="kebele">Kebele / specific location *</label>
                            <input class="form-control<?= isset($errors['kebele']) ? ' is-invalid' : '' ?>" type="text" id="kebele" name="kebele" value="<?= e($old['kebele']) ?>" maxlength="180" data-required placeholder="e.g. Sech Duna Kebele, Near WCU Main Gate" aria-describedby="kebele-error" aria-invalid="<?= isset($errors['kebele']) ? 'true' : 'false' ?>">
                            <p class="field-error" id="kebele-error" data-error-for="kebele"<?= isset($errors['kebele']) ? '' : ' hidden' ?>><?= e($errors['kebele'] ?? '') ?></p>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="phone">Phone number * <span class="form-label__optional">+251 format</span></label>
                            <input class="form-control<?= isset($errors['phone']) ? ' is-invalid' : '' ?>" type="tel" id="phone" name="phone" value="<?= e($old['phone']) ?>" maxlength="16" data-required placeholder="+251911000001" inputmode="tel" aria-describedby="phone-error" aria-invalid="<?= isset($errors['phone']) ? 'true' : 'false' ?>">
                            <p class="field-error" id="phone-error" data-error-for="phone"<?= isset($errors['phone']) ? '' : ' hidden' ?>><?= e($errors['phone'] ?? '') ?></p>
                        </div>
                    </div>

                    <div class="form-group form-group--full">
                        <label class="form-label" for="password">Password * <span class="form-label__optional">At least 6 characters</span></label>
                        <input class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" type="password" id="password" name="password" minlength="6" maxlength="72" required autocomplete="new-password" placeholder="Choose a password" aria-describedby="password-error" aria-invalid="<?= isset($errors['password']) ? 'true' : 'false' ?>">
                        <p class="field-error" id="password-error" data-error-for="password"<?= isset($errors['password']) ? '' : ' hidden' ?>><?= e($errors['password'] ?? '') ?></p>
                    </div>

                    <div class="form-group form-group--full">
                        <label class="form-label" for="confirm_password">Confirm password *</label>
                        <input class="form-control<?= isset($errors['confirm_password']) ? ' is-invalid' : '' ?>" type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password" placeholder="Re-enter your password" data-match="#password" aria-describedby="confirm_password-error" aria-invalid="<?= isset($errors['confirm_password']) ? 'true' : 'false' ?>">
                        <p class="field-error" id="confirm_password-error" data-error-for="confirm_password"<?= isset($errors['confirm_password']) ? '' : ' hidden' ?>><?= e($errors['confirm_password'] ?? '') ?></p>
                    </div>
                </div>

                <div class="form-actions">
                    <button class="btn btn--primary btn--lg btn--block" type="submit">Create my account</button>
                </div>
                <p class="form-note">By creating an account you agree to use the board respectfully and submit only your own work. Provider accounts are activated after admin approval.</p>
            </form>

            <p class="form-switch">Already registered? <a href="<?= e(url('login.php')) ?>">Log in to your account</a></p>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
