<?php
/**
 * Shared helpers for the admin moderation pages (dashboard, users, tasks, disputes).
 * Every page still calls require_role('admin', ...) before requiring this file.
 */
require_once __DIR__ . '/../config/db.php';

/** Workspace home route (relative to the app root) for a role — used for notification links. */
function admin_home_route(string $role): string
{
    if ($role === 'provider') {
        return 'provider/dashboard.php';
    }
    if ($role === 'student') {
        return 'student/dashboard.php';
    }
    return 'admin/dashboard.php';
}

/** Small role badge class helper. */
function admin_role_badge_class(string $role): string
{
    return in_array($role, ['student', 'provider', 'admin'], true) ? 'badge--role-' . $role : 'badge--closed';
}

/** Human label for a provider/staff role. */
function admin_role_label(string $role): string
{
    return $role === 'provider' ? 'Provider' : ($role === 'student' ? 'Student' : ($role === 'admin' ? 'Admin' : ucfirst($role)));
}

/** Find one user row for moderation. */
function admin_find_user(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Apply one of the account moderation actions:
 * approve_provider | activate_user | suspend_user | toggle_verify.
 * Returns [flash_type, message]. Never allows an admin to lock themselves out.
 */
function admin_apply_user_action(PDO $pdo, string $action, int $targetId, int $actorId): array
{
    $user = admin_find_user($pdo, $targetId);
    if (!$user) {
        return ['error', 'That user account could not be found.'];
    }

    $name = (string) $user['full_name'];
    $role = (string) $user['role'];
    $status = (string) $user['account_status'];
    $verified = (int) $user['is_verified'] === 1;
    $label = admin_role_label($role);

    try {
        switch ($action) {
            case 'approve_provider':
                if ($role !== 'provider') {
                    return ['error', 'Only provider accounts can be approved as providers.'];
                }
                if ($status === 'active' && $verified) {
                    return ['info', $name . ' is already approved, active, and verified.'];
                }
                $stmt = $pdo->prepare("UPDATE users SET account_status = 'active', is_verified = 1 WHERE user_id = ? AND role = 'provider'");
                $stmt->execute([$targetId]);
                notify(
                    $pdo,
                    $targetId,
                    'Provider account approved',
                    'Your provider account has been approved and verified. You can now post tasks and manage student pitches from your dashboard.',
                    'provider/dashboard.php'
                );
                return ['success', $name . ' has been approved and verified. They can now post tasks and were notified in-app.'];

            case 'activate_user':
                if ($targetId === $actorId) {
                    return ['info', 'Your own admin account is already active.'];
                }
                if ($status === 'active') {
                    return ['info', $name . ' is already active.'];
                }
                if ($role === 'admin') {
                    return ['error', 'Admin accounts cannot be changed from the user list.'];
                }
                if ($role === 'provider' && $status === 'pending') {
                    return admin_apply_user_action($pdo, 'approve_provider', $targetId, $actorId);
                }
                $pdo->prepare("UPDATE users SET account_status = 'active' WHERE user_id = ?")->execute([$targetId]);
                notify(
                    $pdo,
                    $targetId,
                    'Account reactivated',
                    'Your ' . strtolower($label) . ' account has been reactivated by an administrator. You can log in and continue where you left off.',
                    admin_home_route($role)
                );
                return ['success', $name . '\'s account has been reactivated and they were notified in-app.'];

            case 'suspend_user':
                if ($targetId === $actorId) {
                    return ['error', 'You cannot suspend your own admin account.'];
                }
                if ($role === 'admin') {
                    return ['error', 'Admin accounts cannot be suspended from the user list.'];
                }
                if ($status === 'suspended') {
                    return ['info', $name . ' is already suspended.'];
                }
                $pdo->prepare("UPDATE users SET account_status = 'suspended' WHERE user_id = ?")->execute([$targetId]);
                notify(
                    $pdo,
                    $targetId,
                    'Account suspended',
                    'Your account has been suspended by a campus administrator. Contact the admin team if you believe this was a mistake.',
                    ''
                );
                return ['success', $name . '\'s account has been suspended. Any active session is signed out on their next request.'];

            case 'toggle_verify':
                if ($role === 'admin') {
                    return ['error', 'Admin accounts do not need verification badges.'];
                }
                $newVerified = $verified ? 0 : 1;
                $pdo->prepare('UPDATE users SET is_verified = ? WHERE user_id = ?')->execute([$newVerified, $targetId]);
                if ($newVerified === 1) {
                    notify(
                        $pdo,
                        $targetId,
                        'Account verified',
                        'Your ' . strtolower($label) . ' account now shows a verified badge on the board. Keep your profile details accurate.',
                        'profile.php'
                    );
                    return ['success', $name . ' is now verified. The verified badge is visible to the campus community.'];
                }
                return ['success', $name . ' is no longer marked as verified.'];
        }
    } catch (Throwable $exception) {
        error_log('Admin user action failed: ' . $exception->getMessage());
        return ['error', 'Something went wrong while updating that account. Please try again.'];
    }

    return ['error', 'That action was not recognised.'];
}
