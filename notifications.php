<?php
require_once __DIR__ . '/config/db.php';
require_login('notifications.php');

$userId = (int) current_user_id();

/** Build a root-aware URL for a stored notification link, or '' when the link is not local. */
function notification_target($link): string
{
    $link = trim((string) $link);
    if ($link === '' || !preg_match('~^[a-z0-9_\-]+(?:/[a-z0-9_\-]+)?\.php(?:[?#][^\s]*)?$~i', $link)) {
        return '';
    }
    return url($link);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_valid_csrf()) {
        flash('error', 'Your session expired. Please try again.');
        redirect_to(url('notifications.php'));
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'mark_all_read') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$userId]);
        $changed = $stmt->rowCount();
        flash('success', $changed > 0 ? 'All notifications marked as read.' : 'You had no unread notifications.');
        redirect_to(url('notifications.php'));
    }

    if ($action === 'mark_read') {
        $notificationId = positive_int_param($_POST['notification_id'] ?? null);
        $stmt = $pdo->prepare('SELECT notification_id, link FROM notifications WHERE notification_id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$notificationId, $userId]);
        $notification = $stmt->fetch();
        if (!$notification) {
            flash('error', 'That notification could not be found.');
            redirect_to(url('notifications.php'));
        }
        $update = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?');
        $update->execute([$notificationId, $userId]);

        $target = notification_target($notification['link'] ?? '');
        if (($_POST['go'] ?? '') === '1' && $target !== '') {
            redirect_to($target);
        }
        redirect_to(url('notifications.php') . '#notification-' . $notificationId);
    }

    flash('error', 'That action was not recognised.');
    redirect_to(url('notifications.php'));
}

$stmt = $pdo->prepare(
    'SELECT notification_id, title, message, link, is_read, created_at
     FROM notifications
     WHERE user_id = ?
     ORDER BY is_read ASC, created_at DESC, notification_id DESC
     LIMIT 100'
);
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();
$unreadCount = 0;
foreach ($notifications as $notification) {
    if ((int) $notification['is_read'] === 0) {
        $unreadCount++;
    }
}

$iconForNotification = static function (string $title, string $message): string {
    $haystack = lower_text($title . ' ' . $message);
    if (strpos($haystack, 'dispute') !== false) {
        return 'scale';
    }
    if (strpos($haystack, 'provider') !== false && (strpos($haystack, 'approv') !== false || strpos($haystack, 'verif') !== false)) {
        return 'building';
    }
    if (strpos($haystack, 'approved') !== false || strpos($haystack, 'completed') !== false) {
        return 'check-circle';
    }
    if (strpos($haystack, 'accept') !== false) {
        return 'check';
    }
    if (strpos($haystack, 'applic') !== false || strpos($haystack, 'pitch') !== false) {
        return 'users';
    }
    if (strpos($haystack, 'closed') !== false || strpos($haystack, 'archive') !== false) {
        return 'archive';
    }
    return 'bell';
};

$page_title = 'Notifications | Campus Task Board';
$topbar_title = 'Notifications';

require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
    <div>
        <p class="page-head__eyebrow"><?= icon('bell') ?> Activity inbox</p>
        <h1>Notifications</h1>
        <p class="page-head__sub">
            <?php if ($unreadCount > 0): ?>
                You have <strong><?= $unreadCount ?> unread notification<?= $unreadCount === 1 ? '' : 's' ?></strong>. Updates about pitches, approvals, moderation, and disputes appear here.
            <?php else: ?>
                You are all caught up. Updates about pitches, approvals, moderation, and disputes appear here.
            <?php endif; ?>
        </p>
    </div>
    <div class="page-head__actions">
        <?php if ($unreadCount > 0): ?>
            <form method="post" action="<?= e(url('notifications.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button class="btn btn--dark" type="submit"><?= icon('check') ?> Mark all as read</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if (empty($notifications)): ?>
    <div class="empty-state">
        <div class="empty-state__icon" aria-hidden="true"><?= icon('inbox') ?></div>
        <h3>No notifications yet</h3>
        <p>When a provider reviews your pitch, a student submits work, or an admin updates an account, the update will land here.</p>
        <div class="empty-state__actions">
            <a class="btn btn--primary" href="<?= e(role_home(current_role())) ?>">Go to dashboard</a>
            <a class="btn btn--secondary" href="<?= e(url('index.php')) ?>#task-board">Browse open tasks</a>
        </div>
    </div>
<?php else: ?>
    <div class="notice-list">
        <?php foreach ($notifications as $index => $notification): ?>
            <?php
            $notificationId = (int) $notification['notification_id'];
            $isUnread = (int) $notification['is_read'] === 0;
            $target = notification_target($notification['link'] ?? '');
            $noticeIcon = $iconForNotification((string) $notification['title'], (string) $notification['message']);
            ?>
            <article class="notice<?= $isUnread ? ' notice--unread' : '' ?>" id="notification-<?= $notificationId ?>" style="--i: <?= (int) $index ?>;">
                <?php if ($isUnread): ?>
                    <span class="notice__dot" aria-label="Unread"></span>
                <?php endif; ?>
                <span class="notice__icon" aria-hidden="true"><?= icon($noticeIcon) ?></span>
                <div class="notice__body">
                    <div class="notice__top">
                        <h2 class="notice__title"><?= e($notification['title']) ?></h2>
                        <?php if ($isUnread): ?>
                            <span class="badge badge--pending">New</span>
                        <?php endif; ?>
                        <span class="notice__time"><?= e(time_ago($notification['created_at'])) ?></span>
                    </div>
                    <p class="notice__message"><?= e($notification['message']) ?></p>
                    <div class="notice__actions">
                        <?php if ($isUnread && $target !== ''): ?>
                            <form method="post" action="<?= e(url('notifications.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?= $notificationId ?>">
                                <input type="hidden" name="go" value="1">
                                <button class="btn btn--primary btn--sm" type="submit">Open <?= icon('arrow-right') ?></button>
                            </form>
                        <?php elseif ($isUnread): ?>
                            <form method="post" action="<?= e(url('notifications.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?= $notificationId ?>">
                                <button class="btn btn--primary btn--sm" type="submit"><?= icon('check') ?> Mark as read</button>
                            </form>
                        <?php elseif ($target !== ''): ?>
                            <a class="btn btn--secondary btn--sm" href="<?= e($target) ?>">Open <?= icon('arrow-right') ?></a>
                        <?php endif; ?>
                        <?php if ($isUnread && $target !== ''): ?>
                            <form method="post" action="<?= e(url('notifications.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?= $notificationId ?>">
                                <button class="btn btn--ghost btn--sm" type="submit">Mark as read</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
