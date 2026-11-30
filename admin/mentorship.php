<?php
// admin/mentorship.php - oversee mentors, requests and mentor-mentee relationships.
require_once __DIR__ . '/../config.php';
$me = admin_page('Manage Mentorship', 'admin-mentorship');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('admin/mentorship.php');
    $action = $_POST['action'] ?? ''; $rid = int_param('request_id', 'POST');
    if ($action === 'set_status' && in_array($_POST['status'] ?? '', ['pending', 'accepted', 'declined', 'completed', 'cancelled'], true)) {
        $m = q_one('SELECT mentee_id, mentor_id, status FROM mentorship_requests WHERE id = ?', [$rid]);
        if ($m && $m['status'] !== $_POST['status']) {
            q_run('UPDATE mentorship_requests SET status = ? WHERE id = ?', [$_POST['status'], $rid]);
            foreach ([(int)$m['mentee_id'], (int)$m['mentor_id']] as $u) notify($u, 'Mentorship updated by an administrator', 'A mentorship connection is now "' . $_POST['status'] . '".', 'mentorship.php');
            log_activity('admin_mentorship', 'Set mentorship #' . $rid . ' to ' . $_POST['status']); flash('Mentorship status updated.');
        } else flash('Nothing to change.', 'error');
    } elseif ($action === 'set_mentor') {
        $uid = int_param('user_id', 'POST'); $v = !empty($_POST['is_mentor']) ? 1 : 0;
        if (q_run("UPDATE users SET is_mentor = ? WHERE id = ? AND status = 'active'", [$v, $uid]) !== false && q_one('SELECT id FROM users WHERE id = ?', [$uid])) {
            if ($v) notify($uid, 'You are now a mentor', 'An administrator made you a mentor.', 'mentorship.php'); log_activity('admin_mentor', 'Mentor flag ' . $v . ' for member #' . $uid); flash('Mentor list updated.');
        }
    }
    redirect('admin/mentorship.php');
}
$status = in_array($_GET['status'] ?? '', ['pending', 'accepted', 'declined', 'completed', 'cancelled'], true) ? $_GET['status'] : '';
$counts = []; foreach (q_all('SELECT status, COUNT(*) n FROM mentorship_requests GROUP BY status') as $r) $counts[$r['status']] = (int)$r['n'];
$rows = q_all('SELECT m.*, a.full_name AS mentee, b.full_name AS mentor FROM mentorship_requests m JOIN users a ON a.id=m.mentee_id JOIN users b ON b.id=m.mentor_id ' . ($status ? 'WHERE m.status = ? ' : '') . 'ORDER BY m.created_at DESC LIMIT 100', $status ? [$status] : []);
$mentors = q_all("SELECT u.id, u.full_name, u.email, (SELECT COUNT(*) FROM mentorship_requests m WHERE m.mentor_id=u.id AND m.status='accepted') AS active_n,
                  (SELECT COUNT(*) FROM mentorship_requests m WHERE m.mentor_id=u.id AND m.status='completed') AS done_n,
                  (SELECT COUNT(*) FROM mentorship_requests m WHERE m.mentor_id=u.id AND m.status='pending') AS pend_n FROM users u WHERE u.is_mentor = 1 ORDER BY u.full_name");
$candidates = q_all("SELECT id, full_name FROM users WHERE is_mentor = 0 AND status = 'active' ORDER BY full_name LIMIT 300");
$sb = ['pending' => 'amber', 'accepted' => 'green', 'declined' => 'red', 'completed' => 'blue', 'cancelled' => 'grey'];
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Mentorship</h1><p>Monitor mentors and mentorship connections.</p></div></div>
<section class="grid"><?php foreach (['pending', 'accepted', 'completed', 'declined', 'cancelled'] as $st): ?><div class="stat"><div class="ico"><?= icon('award') ?></div><div><strong><?= $counts[$st] ?? 0 ?></strong><span class="lbl"><?= ucfirst($st) ?></span></div></div><?php endforeach; ?></section>

<section class="panel"><h2>Mentors (<?= count($mentors) ?>)</h2>
<?php if ($mentors): ?><div class="table-wrap"><table><thead><tr><th>Mentor</th><th>Pending</th><th>Active mentees</th><th>Completed</th><th></th></tr></thead><tbody>
<?php foreach ($mentors as $m): ?><tr><td><a href="../profile.php?id=<?= (int)$m['id'] ?>"><?= e($m['full_name']) ?></a><div class="hint"><?= e($m['email']) ?></div></td><td><?= (int)$m['pend_n'] ?></td><td><?= (int)$m['active_n'] ?></td><td><?= (int)$m['done_n'] ?></td>
  <td><form method="post" data-confirm="Remove this member as a mentor?"><?= csrf_field() ?><input type="hidden" name="action" value="set_mentor"><input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-outline" type="submit" data-keep="1">Remove mentor role</button></form></td></tr>
<?php endforeach; ?></tbody></table></div><?php else: ?><p class="muted">No mentors yet. Add one below.</p><?php endif; ?>
<form method="post" class="actions" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="set_mentor"><input type="hidden" name="is_mentor" value="1">
  <label for="mu" class="hint" style="margin:0">Make a member a mentor</label><select id="mu" name="user_id" style="width:auto;min-width:220px"><?php foreach ($candidates as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['full_name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-sm" type="submit">Add mentor</button></form></section>

<p class="actions"><a class="btn btn-sm <?= $status === '' ? '' : 'btn-outline' ?>" href="?">All requests</a><?php foreach (array_keys($sb) as $st): ?><a class="btn btn-sm <?= $status === $st ? '' : 'btn-outline' ?>" href="?status=<?= $st ?>"><?= ucfirst($st) ?></a><?php endforeach; ?></p>
<?php if (!$rows): ?><div class="empty"><h3>No mentorship requests</h3></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Mentee &rarr; Mentor</th><th>Topic</th><th>Created</th><th>Status</th><th>Set status</th></tr></thead><tbody>
<?php foreach ($rows as $m): ?><tr><td><?= e($m['mentee']) ?> &rarr; <?= e($m['mentor']) ?></td><td><strong><?= e($m['topic']) ?></strong><div class="hint"><?= e(excerpt($m['message'], 120)) ?></div></td><td><?= e(fmt_date($m['created_at'], 'd M Y')) ?></td><td><?= badge(ucfirst($m['status']), $sb[$m['status']]) ?></td>
  <td><form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="action" value="set_status"><input type="hidden" name="request_id" value="<?= (int)$m['id'] ?>">
    <label class="hint" for="s<?= (int)$m['id'] ?>" style="margin:0">Status</label><select id="s<?= (int)$m['id'] ?>" name="status" style="width:auto"><?php foreach (array_keys($sb) as $st): ?><option <?= $m['status'] === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select><button class="btn btn-sm" type="submit" data-keep="1">Update</button></form></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
