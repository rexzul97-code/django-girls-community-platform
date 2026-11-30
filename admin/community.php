<?php
// admin/community.php - forum moderation: review reports, remove / restore discussions and comments.
// "Removing" is a soft delete (status = 'removed'): members no longer see it, but admins can restore it.
require_once __DIR__ . '/../config.php';
$me = admin_page('Community Moderation', 'admin-community');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('admin/community.php');
    $action = $_POST['action'] ?? ''; $tab = in_array($_POST['tab'] ?? '', ['reports', 'discussions', 'comments'], true) ? $_POST['tab'] : 'reports';
    $type = ($_POST['type'] ?? '') === 'comment' ? 'comment' : 'discussion'; $tid = int_param('target_id', 'POST');
    $table = $type === 'comment' ? 'discussion_comments' : 'discussions';
    if (in_array($action, ['remove', 'restore'], true)) {
        $row = q_one("SELECT user_id FROM $table WHERE id = ?", [$tid]);
        if ($row) {
            q_run("UPDATE $table SET status = ? WHERE id = ?", [$action === 'remove' ? 'removed' : 'visible', $tid]);
            if ($action === 'remove') {
                q_run("UPDATE content_reports SET status='resolved' WHERE target_type=? AND target_id=? AND status='open'", [$type, $tid]);
                notify((int)$row['user_id'], 'Your ' . $type . ' was removed', 'A moderator removed your ' . $type . ' because it did not follow the community guidelines.', 'community.php');
            }
            log_activity('admin_moderate', ucfirst($action) . ' ' . $type . ' #' . $tid); flash(ucfirst($type) . ($action === 'remove' ? ' removed.' : ' restored.'));
        } else flash('Content not found.', 'error');
    } elseif (in_array($action, ['resolve', 'dismiss'], true)) {
        q_run('UPDATE content_reports SET status = ? WHERE id = ?', [$action === 'resolve' ? 'resolved' : 'dismissed', int_param('report_id', 'POST')]); flash('Report ' . ($action === 'resolve' ? 'resolved.' : 'dismissed.'));
    } elseif ($action === 'suspend') {   // restrict the author of the content
        $uid = int_param('user_id', 'POST');
        if ($uid === (int)$me['id']) flash('You cannot suspend yourself.', 'error');
        elseif (q_run("UPDATE users SET status='suspended' WHERE id = ? AND role <> 'admin'", [$uid])) { log_activity('admin_status', 'Suspended member #' . $uid . ' from moderation'); flash('Member suspended.'); }
        else flash('That member cannot be suspended (not found, or an administrator).', 'error');
    }
    redirect('admin/community.php?tab=' . $tab);
}
$tab = in_array($_GET['tab'] ?? '', ['discussions', 'comments'], true) ? $_GET['tab'] : 'reports';
$nOpen = (int)q_val("SELECT COUNT(*) FROM content_reports WHERE status='open'");
require __DIR__ . '/../includes/header.php';

/** One small POST button used in all tables. */
function mod_btn(string $tab, string $action, string $label, string $cls, array $extra, ?string $confirm = null): void { ?>
  <form method="post" class="inline-form" <?= $confirm ? 'data-confirm="' . e($confirm) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="hidden" name="action" value="<?= e($action) ?>">
  <?php foreach ($extra as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string)$v) ?>"><?php endforeach; ?><button class="btn btn-sm <?= e($cls) ?>" type="submit" data-keep="1"><?= e($label) ?></button></form>
<?php } ?>
<div class="page-head"><div><h1>Community moderation</h1><p>Review reports and manage discussions and comments.</p></div></div>
<p class="actions"><a class="btn btn-sm <?= $tab === 'reports' ? '' : 'btn-outline' ?>" href="?tab=reports">Reports (<?= $nOpen ?> open)</a><a class="btn btn-sm <?= $tab === 'discussions' ? '' : 'btn-outline' ?>" href="?tab=discussions">Discussions</a><a class="btn btn-sm <?= $tab === 'comments' ? '' : 'btn-outline' ?>" href="?tab=comments">Comments</a></p>

<?php if ($tab === 'reports'):
  $rows = q_all("SELECT r.*, ru.full_name AS reporter,
        CASE r.target_type WHEN 'discussion' THEN d.title ELSE c.body END AS content, CASE r.target_type WHEN 'discussion' THEN d.status ELSE c.status END AS cstatus,
        CASE r.target_type WHEN 'discussion' THEN d.user_id ELSE c.user_id END AS author_id, CASE r.target_type WHEN 'discussion' THEN d.id ELSE c.discussion_id END AS disc_id,
        au.full_name AS author FROM content_reports r JOIN users ru ON ru.id = r.reporter_id
        LEFT JOIN discussions d ON r.target_type='discussion' AND d.id = r.target_id LEFT JOIN discussion_comments c ON r.target_type='comment' AND c.id = r.target_id
        LEFT JOIN users au ON au.id = CASE r.target_type WHEN 'discussion' THEN d.user_id ELSE c.user_id END
        ORDER BY FIELD(r.status,'open','resolved','dismissed'), r.created_at DESC LIMIT 100");
  if (!$rows): ?><div class="empty"><h3>No reports</h3><p>Reported content will appear here.</p></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Reported content</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= badge(ucfirst($r['target_type']), 'blue') ?> <?php if ($r['content'] !== null): ?><a href="../discussion.php?id=<?= (int)$r['disc_id'] ?>"><?= e(excerpt($r['content'], 90)) ?></a><div class="hint">by <?= e($r['author']) ?><?= $r['cstatus'] === 'removed' ? ' - ' . 'removed' : '' ?></div><?php else: ?><span class="muted">(content deleted)</span><?php endif; ?></td>
  <td><?= e($r['reason']) ?><div class="hint">reported by <?= e($r['reporter']) ?>, <?= e(time_ago($r['created_at'])) ?></div></td>
  <td><?= badge(ucfirst($r['status']), ['open' => 'amber', 'resolved' => 'green', 'dismissed' => 'grey'][$r['status']]) ?></td>
  <td><div class="actions"><?php if ($r['content'] !== null && $r['cstatus'] === 'visible') mod_btn('reports', 'remove', 'Remove content', 'btn-danger', ['type' => $r['target_type'], 'target_id' => $r['target_id']], 'Remove this ' . $r['target_type'] . '?');
      if ($r['status'] === 'open') { mod_btn('reports', 'dismiss', 'Dismiss', 'btn-outline', ['report_id' => $r['id']]); mod_btn('reports', 'resolve', 'Resolve', '', ['report_id' => $r['id']]); }
      if ($r['content'] !== null && $r['author_id']) mod_btn('reports', 'suspend', 'Suspend author', 'btn-outline', ['user_id' => $r['author_id']], 'Suspend this member?'); ?></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>

<?php elseif ($tab === 'discussions'):
  $rows = q_all("SELECT d.id, d.title, d.status, d.created_at, d.user_id, u.full_name, c.name AS category,
                 (SELECT COUNT(*) FROM discussion_comments m WHERE m.discussion_id=d.id) AS replies FROM discussions d JOIN users u ON u.id=d.user_id JOIN discussion_categories c ON c.id=d.category_id ORDER BY d.created_at DESC LIMIT 100");
  if (!$rows): ?><div class="empty"><h3>No discussions yet</h3></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Discussion</th><th>Author</th><th>Replies</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $d): ?><tr><td><a href="../discussion.php?id=<?= (int)$d['id'] ?>"><?= e($d['title']) ?></a><div class="hint"><?= e($d['category']) ?> &middot; <?= e(time_ago($d['created_at'])) ?></div></td><td><?= e($d['full_name']) ?></td><td><?= (int)$d['replies'] ?></td>
  <td><?= badge(ucfirst($d['status']), $d['status'] === 'visible' ? 'green' : 'red') ?></td>
  <td><div class="actions"><?php if ($d['status'] === 'visible') mod_btn('discussions', 'remove', 'Remove', 'btn-danger', ['type' => 'discussion', 'target_id' => $d['id']], 'Remove this discussion?'); else mod_btn('discussions', 'restore', 'Restore', '', ['type' => 'discussion', 'target_id' => $d['id']]);
     mod_btn('discussions', 'suspend', 'Suspend author', 'btn-outline', ['user_id' => $d['user_id']], 'Suspend this member?'); ?></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>

<?php else:
  $rows = q_all("SELECT m.id, m.body, m.status, m.created_at, m.user_id, m.discussion_id, u.full_name, d.title FROM discussion_comments m JOIN users u ON u.id=m.user_id JOIN discussions d ON d.id=m.discussion_id ORDER BY m.created_at DESC LIMIT 100");
  if (!$rows): ?><div class="empty"><h3>No comments yet</h3></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Comment</th><th>Author</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($rows as $m): ?><tr><td><?= e(excerpt($m['body'], 140)) ?><div class="hint">in <a href="../discussion.php?id=<?= (int)$m['discussion_id'] ?>"><?= e($m['title']) ?></a> &middot; <?= e(time_ago($m['created_at'])) ?></div></td><td><?= e($m['full_name']) ?></td>
  <td><?= badge(ucfirst($m['status']), $m['status'] === 'visible' ? 'green' : 'red') ?></td>
  <td><div class="actions"><?php if ($m['status'] === 'visible') mod_btn('comments', 'remove', 'Remove', 'btn-danger', ['type' => 'comment', 'target_id' => $m['id']], 'Remove this comment?'); else mod_btn('comments', 'restore', 'Restore', '', ['type' => 'comment', 'target_id' => $m['id']]);
     mod_btn('comments', 'suspend', 'Suspend author', 'btn-outline', ['user_id' => $m['user_id']], 'Suspend this member?'); ?></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
