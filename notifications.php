<?php
// notifications.php - list, mark as read, mark all as read. Every query is restricted to the logged-in user's id.
require_once 'config.php';
$me = require_login(); $uid = (int)$me['id'];

// open a notification: mark it read, then go to its link (only safe internal links are followed)
if (isset($_GET['go'])) {
    $n = q_one('SELECT id, link FROM notifications WHERE id = ? AND user_id = ?', [int_param('go'), $uid]);
    if ($n) {
        q_run('UPDATE notifications SET is_read = 1 WHERE id = ?', [$n['id']]);
        if ($n['link'] && preg_match('#^[a-z0-9/_-]+\.php(\?[A-Za-z0-9=&_%.-]*)?(\#[A-Za-z0-9_-]+)?$#i', $n['link'])) { redirect($n['link']); }
    }
    redirect('notifications.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('notifications.php');
    if (($_POST['action'] ?? '') === 'read_all') { q_run('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]); flash('All notifications marked as read.'); }
    elseif (($_POST['action'] ?? '') === 'read') { q_run('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [int_param('id', 'POST'), $uid]); }
    redirect('notifications.php');
}
$total = (int)q_val('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$uid]);
[$off, $pages, $page] = paginate($total, 15);
$rows = q_all('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 15 OFFSET ' . (int)$off, [$uid]);
$unread = unread_count($uid);
$pageTitle = 'Notifications'; $layout = 'app'; $active = 'notifications';
require 'includes/header.php';
?>
<div class="page-head"><div><h1>Notifications</h1><p><?= $unread ?> unread</p></div>
<?php if ($unread): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-sm btn-outline" type="submit">Mark all as read</button></form><?php endif; ?></div>
<?php if (!$rows): ?><div class="empty"><h3>No notifications yet</h3><p>You will be notified about registrations, announcements and mentorship updates.</p></div><?php else: ?>
<section class="panel"><ul class="list">
<?php foreach ($rows as $n): ?>
    <li class="notif <?= $n['is_read'] ? '' : 'unread' ?>">
        <div><span class="t"><?= $n['is_read'] ? '' : '&#9679; ' ?><?= e($n['title']) ?></span>
            <?php if ($n['body']): ?><div><?= e($n['body']) ?></div><?php endif; ?>
            <div class="s"><?= e(date('d M Y, H:i', strtotime($n['created_at']))) ?> (<?= e(time_ago($n['created_at'])) ?>)</div></div>
        <div class="actions">
            <?php if ($n['link']): ?><a class="btn btn-sm btn-outline" href="notifications.php?go=<?= (int)$n['id'] ?>">Open</a><?php endif; ?>
            <?php if (!$n['is_read']): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="btn btn-sm" type="submit">Mark read</button></form><?php endif; ?>
        </div>
    </li>
<?php endforeach; ?></ul></section>
<?= pagination_html($pages, $page) ?>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
