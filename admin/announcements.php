<?php
// admin/announcements.php - create / edit / publish / unpublish / delete announcements; publishing notifies members.
require_once __DIR__ . '/../config.php';
$me = admin_page('Announcements', 'admin-announce');
$myId = (int)$me['id'];

function announce_notify(array $a): void { notify_all('Announcement: ' . $a['title'], excerpt($a['body'], 200), 'dashboard.php', $a['audience'] === 'mentors'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { flash('Invalid form submission. Please try again.', 'error'); redirect('admin/announcements.php'); }
    $action = $_POST['action'] ?? ''; $aid = int_param('announcement_id', 'POST');
    if ($action === 'save') {
        $title = clean_line($_POST['title'] ?? '', 150); $body = trim($_POST['body'] ?? ''); $aud = ($_POST['audience'] ?? '') === 'mentors' ? 'mentors' : 'everyone'; $pub = !empty($_POST['is_published']) ? 1 : 0;
        $errs = [];
        if (mb_strlen($title) < 3)  $errs[] = 'Title is required (at least 3 characters).';
        if (mb_strlen($body) < 5 || mb_strlen($body) > 5000) $errs[] = 'The message must be between 5 and 5000 characters.';
        $old = $aid ? q_one('SELECT * FROM announcements WHERE id = ?', [$aid]) : null;
        if ($aid && !$old) $errs[] = 'Announcement not found.';
        if ($errs) { $_SESSION['ann_form'] = ['errors' => $errs, 'data' => compact('title', 'body') + ['audience' => $aud, 'is_published' => $pub]]; redirect('admin/announcements.php?' . ($aid ? 'edit=' . $aid : 'action=new')); }
        if ($aid) { q_run('UPDATE announcements SET title=?, body=?, audience=?, is_published=? WHERE id=?', [$title, $body, $aud, $pub, $aid]); if ($pub && !$old['is_published']) announce_notify(compact('title', 'body') + ['audience' => $aud]); }
        else { q_run('INSERT INTO announcements (title, body, audience, is_published, created_by) VALUES (?,?,?,?,?)', [$title, $body, $aud, $pub, $myId]); if ($pub) announce_notify(compact('title', 'body') + ['audience' => $aud]); }
        log_activity('admin_announcement', ($aid ? 'Updated' : 'Created') . ' announcement: ' . $title); flash('Announcement saved' . ($pub ? ' and published.' : ' as a draft.'));
        unset($_SESSION['ann_form']);
    } elseif ($action === 'toggle') {
        $a = q_one('SELECT * FROM announcements WHERE id = ?', [$aid]);
        if ($a) { $new = $a['is_published'] ? 0 : 1; q_run('UPDATE announcements SET is_published=? WHERE id=?', [$new, $aid]); if ($new) announce_notify($a); flash($new ? 'Announcement published.' : 'Announcement unpublished.'); }
    } elseif ($action === 'delete') { q_run('DELETE FROM announcements WHERE id = ?', [$aid]); log_activity('admin_announcement_delete', 'Deleted announcement #' . $aid); flash('Announcement removed.'); }
    redirect('admin/announcements.php');
}
$form = $_SESSION['ann_form'] ?? null; unset($_SESSION['ann_form']);
$isForm = ($_GET['action'] ?? '') === 'new' || isset($_GET['edit']);
$editId = int_param('edit'); $a = ($isForm && $editId) ? q_one('SELECT * FROM announcements WHERE id = ?', [$editId]) : null;
if ($isForm && $editId && !$a) { flash('Announcement not found.', 'error'); redirect('admin/announcements.php'); }
require __DIR__ . '/../includes/header.php';
if ($isForm):
    $v = $a ?: ['title' => '', 'body' => '', 'audience' => 'everyone', 'is_published' => 1]; if ($form) $v = array_merge($v, $form['data']); ?>
<p><a href="announcements.php">&larr; All announcements</a></p>
<div class="page-head"><div><h1><?= $a ? 'Edit announcement' : 'New announcement' ?></h1></div></div>
<section class="panel"><?php foreach (($form['errors'] ?? []) as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="announcement_id" value="<?= (int)($a['id'] ?? 0) ?>">
  <label for="title">Title</label><input id="title" name="title" value="<?= e($v['title']) ?>" maxlength="150" required>
  <label for="body">Message</label><textarea id="body" name="body" maxlength="5000" data-max="5000" required><?= e($v['body']) ?></textarea>
  <label for="audience">Visible to</label><select id="audience" name="audience"><option value="everyone" <?= $v['audience'] === 'everyone' ? 'selected' : '' ?>>All members</option><option value="mentors" <?= $v['audience'] === 'mentors' ? 'selected' : '' ?>>Mentors only</option></select>
  <label class="check"><input type="checkbox" name="is_published" value="1" <?= $v['is_published'] ? 'checked' : '' ?>> Publish now (members are notified when it is first published)</label>
  <div class="actions"><button class="btn" type="submit">Save announcement</button><a class="btn btn-outline" href="announcements.php">Cancel</a></div></form></section>
<?php else: $rows = q_all('SELECT a.*, u.full_name FROM announcements a LEFT JOIN users u ON u.id = a.created_by ORDER BY a.created_at DESC'); ?>
<div class="page-head"><div><h1>Announcements</h1><p>Messages shown on member dashboards.</p></div><a class="btn btn-sm" href="?action=new"><?= icon('plus', 16) ?> New announcement</a></div>
<?php if (!$rows): ?><div class="empty"><h3>No announcements yet</h3><a class="btn" href="?action=new">Create one</a></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Announcement</th><th>Audience</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $a): ?><tr><td><strong><?= e($a['title']) ?></strong><div class="hint"><?= e(excerpt($a['body'], 110)) ?></div></td><td><?= $a['audience'] === 'mentors' ? 'Mentors' : 'All members' ?></td>
  <td><?= badge($a['is_published'] ? 'Published' : 'Draft', $a['is_published'] ? 'green' : 'grey') ?></td><td><?= e(fmt_date($a['created_at'], 'd M Y')) ?><div class="hint"><?= e($a['full_name'] ?? '') ?></div></td>
  <td><div class="actions"><a class="btn btn-sm btn-outline" href="?edit=<?= (int)$a['id'] ?>">Edit</a>
   <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="announcement_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm" type="submit" data-keep="1"><?= $a['is_published'] ? 'Unpublish' : 'Publish' ?></button></form>
   <form method="post" class="inline-form" data-confirm="Remove this announcement?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="announcement_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm btn-danger" type="submit" data-keep="1">Remove</button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
