<?php
require_once __DIR__ . '/config/db.php';
require_guest();

$errors = [];
$email = '';
$redirectValue = safe_redirect_target($_GET['redirect'] ?? '', '');

if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    flash('info', 'You have been logged out. See you soon!');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try logging in again.');
        redirect_to(url('login.php'));
    }

    $email = lower_text(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $redirectValue = safe_redirect_target($_POST['redirect'] ?? '', '');

    if ($email === '') {
        $errors['email'] = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }

    if ($password === '') {
        $errors['password'] = 'Please enter your password.';
    }

    if (empty($errors)) {
        $userStmt = $pdo->prepare(
            'SELECT user_id, full_name, email, password, role, account_status, is_verified, department, organization_name
             FROM users WHERE email = ? LIMIT 1'
        );
        $userStmt->execute([$email]);
        $user = $userStmt->fetch();

        if ($user && password_verify($password, (string) $user['password'])) {
            if ($user['account_status'] === 'suspended') {
                $errors['login'] = 'This account has been suspended. Please contact the university administrator.';
            } else {
                sign_in_user($user);
                $firstName = first_name((string) $user['full_name'], 'there');

                if ($user['role'] === 'provider' && $user['account_status'] === 'pending') {
                    flash('warning', 'Welcome, ' . $firstName . '! Your provider account is waiting for admin approval, so posting tasks is locked for now.');
                    redirect_to(url('provider/dashboard.php'));
                }

                flash('success', 'Welcome back, ' . $firstName . '!');
                $destination = $redirectValue !== '' ? $redirectValue : role_home((string) $user['role']);
                redirect_to($destination);
            }
        } else {
            // One generic message so we never reveal whether an email is registered.
            $errors['login'] = 'Invalid email or password. Please check your details and try again.';
        }
    }
}

$page_title = 'Log in | Campus Task Board';
$hasFieldErrors = isset($errors['email']) || isset($errors['password']);

$demoAccounts = [
    ['role' => 'Admin', 'email' => 'admin@wcu.edu.et', 'password' => 'admin123', 'note' => 'Moderation panel'],
    ['role' => 'Provider · active', 'email' => 'provider@campus.edu', 'password' => '123456', 'note' => 'Posts tasks'],
    ['role' => 'Provider · pending', 'email' => 'club@hossana.org', 'password' => '123456', 'note' => 'Awaiting approval'],
    ['role' => 'Student · portfolio', 'email' => 'hanna@campus.edu', 'password' => '123456', 'note' => 'Approved work'],
    ['role' => 'Student · pitches', 'email' => 'dawit@campus.edu', 'password' => '123456', 'note' => 'Pending review'],
];

require __DIR__ . '/includes/header.php';
?>

<section class="auth-wrap" aria-labelledby="login-title">
    <div class="container auth-grid">
        <aside class="auth-aside">
            <p class="eyebrow"><?= icon('sparkles') ?> Welcome back</p>
            <h2 class="auth-aside__title">Pick up where you left off.</h2>
            <p class="auth-aside__lead">
                Log in to track your pitches, review student work, or keep the campus board safe and fair. Every role gets
                its own focused workspace.
            </p>

            <ul class="auth-points">
                <li class="auth-point">
                    <span class="auth-point__icon" aria-hidden="true"><?= icon('check') ?></span>
                    <span><strong>Students:</strong> apply with a pitch, submit work links, and collect verified reviews in ETB-paid tasks.</span>
                </li>
                <li class="auth-point">
                    <span class="auth-point__icon" aria-hidden="true"><?= icon('check') ?></span>
                    <span><strong>Providers:</strong> post micro-tasks, compare applicants, and approve finished work with a 1–5 rating.</span>
                </li>
                <li class="auth-point">
                    <span class="auth-point__icon" aria-hidden="true"><?= icon('check') ?></span>
                    <span><strong>Admins:</strong> approve providers, moderate users and tasks, and resolve disputes.</span>
                </li>
            </ul>

            <div class="demo-panel">
                <p class="demo-panel__title"><?= icon('zap') ?> Demo accounts</p>
                <p class="demo-panel__hint">Seeded by <code>schema.sql</code> / <code>seed_demo.php</code>. Click <strong>Fill form</strong> to autofill the login fields.</p>
                <div class="demo-list">
                    <?php foreach ($demoAccounts as $account): ?>
                        <div class="demo-account">
                            <span class="demo-account__info">
                                <span class="demo-account__role"><?= e($account['role']) ?> &middot; <?= e($account['note']) ?></span>
                                <span class="demo-account__email"><?= e($account['email']) ?></span>
                            </span>
                            <button type="button" class="btn btn--amber btn--sm" data-demo-email="<?= e($account['email']) ?>" data-demo-password="<?= e($account['password']) ?>">Fill form</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </aside>

        <div class="auth-card">
            <div class="auth-card__head">
                <p class="eyebrow">Account login</p>
                <h1 id="login-title">Log in to Campus Board</h1>
                <p>Use the email address and password you registered with.</p>
            </div>

            <form method="post" action="<?= e(url('login.php')) ?>" data-validate novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="redirect" value="<?= e($redirectValue) ?>">

                <?php if (!empty($errors['login'])): ?>
                    <div class="alert alert--error" role="alert" style="margin-bottom: 1rem;">
                        <span class="alert__icon"><?= icon('alert') ?></span>
                        <p class="alert__text"><?= e($errors['login']) ?></p>
                    </div>
                <?php endif; ?>

                <div class="alert alert--error" role="alert" data-form-alert<?= $hasFieldErrors ? '' : ' hidden' ?> style="margin-bottom: 1rem;">
                    <span class="alert__icon"><?= icon('alert') ?></span>
                    <p class="alert__text">Please fix the highlighted fields and try again.</p>
                </div>

                <div class="form-group" style="margin-bottom: 1rem;">
                    <label class="form-label" for="email">Email address</label>
                    <input class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="150" required autocomplete="email" placeholder="you@campus.edu" aria-describedby="email-error" aria-invalid="<?= isset($errors['email']) ? 'true' : 'false' ?>">
                    <p class="field-error" id="email-error" data-error-for="email"<?= isset($errors['email']) ? '' : ' hidden' ?>><?= e($errors['email'] ?? '') ?></p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" type="password" id="password" name="password" required autocomplete="current-password" placeholder="Enter your password" aria-describedby="password-error" aria-invalid="<?= isset($errors['password']) ? 'true' : 'false' ?>">
                    <p class="field-error" id="password-error" data-error-for="password"<?= isset($errors['password']) ? '' : ' hidden' ?>><?= e($errors['password'] ?? '') ?></p>
                </div>

                <div class="form-actions">
                    <button class="btn btn--primary btn--lg btn--block" type="submit">Log in to my account</button>
                </div>
            </form>

            <p class="form-switch">New to Campus Board? <a href="<?= e(url('register.php')) ?>">Create an account</a></p>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
