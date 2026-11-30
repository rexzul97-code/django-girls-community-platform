<?php
// discussion.php - read a discussion, comment, reply, edit/delete OWN content, report content.
// Ownership is checked in SQL (WHERE user_id = me) so one member can never change another member's content.
require_once 'config.php';
$me = require_login(); $uid = (int)$me['id'];
$id = int_param('id');
$back = 'discussion.php?id=' . $id;
$d = q_one("SELECT d.*, c.name AS category, u.full_name, u.id AS author_id, p.photo FROM discussions d
            JOIN discussion_categories c ON c.id = d.category_id JOIN users u ON u.id = d.user_id LEFT JOIN profiles p ON p.user_id = u.id
            WHERE d.id = ? AND (d.status = 'visible' OR ? = 1)", [$id, is_admin() ? 1 : 0]);
if (!$d) {
    http_response_code(404); $pageTitle = 'Not found'; $layout = 'app'; $active = 'community';
    require 'includes/header.php'; echo '<div class="empty"><h2>Discussion not found</h2><p>It may have been removed.</p><a class="btn" href="community.php">Back to community</a></div>'; require 'includes/footer.php'; exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf($back);
    $action = $_POST['action'] ?? '';
    if ($action === 'comment') {
        $text = trim($_POST['body'] ?? ''); $parent = int_param('parent_id', 'POST') ?: null;
        if (mb_strlen($text) < 2 || mb_strlen($text) > 3000) { flash('A comment must be between 2 and 3000 characters.', 'error'); redirect($back); }
        $parentRow = null;
        if ($parent) {   // parent must be a visible comment in THIS discussion; replies attach to the top-level comment
            $parentRow = q_one("SELECT id, user_id, parent_id FROM discussion_comments WHERE id = ? AND discussion_id = ? AND status='visible'", [$parent, $id]);
            if (!$parentRow) { flash('The comment you replied to no longer exists.', 'error'); redirect($back); }
            $parent = $parentRow['parent_id'] ?: $parentRow['id'];
        }
        q_run('INSERT INTO discussion_comments (discussion_id, user_id, parent_id, body) VALUES (?,?,?,?)', [$id, $uid, $parent, $text]);
        if ((int)$d['author_id'] !== $uid) notify((int)$d['author_id'], 'New comment on your discussion', $me['full_name'] . ' commented on "' . $d['title'] . '"', $back);
        if ($parentRow && (int)$parentRow['user_id'] !== $uid && (int)$parentRow['user_id'] !== (int)$d['author_id']) notify((int)$parentRow['user_id'], 'Someone replied to your comment', $me['full_name'] . ' replied in "' . $d['title'] . '"', $back);
        log_activity('comment', 'Commented on: ' . $d['title']);
        flash('Comment posted.');
    } elseif ($action === 'edit_post') {
        $t = clean_line($_POST['title'] ?? '', 200); $b = trim($_POST['body'] ?? '');
        if (mb_strlen($t) < 5 || mb_strlen($b) < 10 || mb_strlen($b) > 5000) { flash('Title (5+ characters) and post (10-5000 characters) are required.', 'error'); }
        else { $n = q_run('UPDATE discussions SET title=?, body=? WHERE id=? AND user_id=?', [$t, $b, $id, $uid]); flash($n ? 'Post updated.' : 'You can only edit your own posts.', $n ? 'success' : 'error'); }
    } elseif ($action === 'delete_post') {
        $n = q_run('DELETE FROM discussions WHERE id=? AND user_id=?', [$id, $uid]);
        if ($n) { log_activity('discussion_delete', 'Deleted discussion: ' . $d['title']); flash('Your discussion was deleted.'); redirect('community.php'); }
        flash('You can only delete your own posts.', 'error');
    } elseif ($action === 'edit_comment') {
        $b = trim($_POST['body'] ?? '');
        if (mb_strlen($b) < 2 || mb_strlen($b) > 3000) flash('A comment must be between 2 and 3000 characters.', 'error');
        else { $n = q_run('UPDATE discussion_comments SET body=? WHERE id=? AND discussion_id=? AND user_id=?', [$b, int_param('comment_id', 'POST'), $id, $uid]); flash($n ? 'Comment updated.' : 'You can only edit your own comments.', $n ? 'success' : 'error'); }
    } elseif ($action === 'delete_comment') {
        $n = q_run('DELETE FROM discussion_comments WHERE id=? AND discussion_id=? AND user_id=?', [int_param('comment_id', 'POST'), $id, $uid]);
        flash($n ? 'Comment deleted.' : 'You can only delete your own comments.', $n ? 'success' : 'error');
    } elseif ($action === 'report') {
        $type = ($_POST['target_type'] ?? '') === 'comment' ? 'comment' : 'discussion';
        $tid = $type === 'comment' ? int_param('target_id', 'POST') : $id;
        $reason = clean_line($_POST['reason'] ?? '', 255);
        $target = $type === 'comment' ? q_one("SELECT id, user_id FROM discussion_comments WHERE id=? AND discussion_id=? AND status='visible'", [$tid, $id]) : ['id' => $id, 'user_id' => $d['author_id']];
        if (!$target)                          flash('That content no longer exists.', 'error');
        elseif ((int)$target['user_id'] === $uid) flash('You cannot report your own content.', 'error');
        elseif (mb_strlen($reason) < 5)        flash('Please describe the problem (at least 5 characters).', 'error');
        elseif (q_one('SELECT id FROM content_reports WHERE reporter_id=? AND target_type=? AND target_id=?', [$uid, $type, $tid])) flash('You have already reported this content.', 'error');
        else { q_run('INSERT INTO content_reports (reporter_id, target_type, target_id, reason) VALUES (?,?,?,?)', [$uid, $type, $tid, $reason]); log_activity('report', 'Reported ' . $type . ' #' . $tid); flash('Thank you. An administrator will review your report.'); }
    }
    redirect($back);
}

$comments = q_all("SELECT m.*, u.full_name, p.photo FROM discussion_comments m JOIN users u ON u.id = m.user_id LEFT JOIN profiles p ON p.user_id = u.id
                   WHERE m.discussion_id = ? AND m.status = 'visible' ORDER BY m.created_at, m.id", [$id]);
$top = []; $replies = [];
foreach ($comments as $c) { if ($c['parent_id']) { $replies[$c['parent_id']][] = $c; } else { $top[] = $c; } }

/** Renders one comment block (own comments get edit/delete, others get report). */
function render_comment(array $c, int $uid, bool $isReply): void { ?>
    <div class="comment <?= $isReply ? 'reply' : '' ?>" id="c<?= (int)$c['id'] ?>">
        <div class="comment-head"><?= avatar($c['full_name'], $c['photo']) ?><a href="profile.php?id=<?= (int)$c['user_id'] ?>"><strong><?= e($c['full_name']) ?></strong></a><span><?= e(time_ago($c['created_at'])) ?></span></div>
        <p class="post-body"><?= text_block($c['body']) ?></p>
        <div class="actions">
        <?php if (!$isReply): ?><details class="edit"><summary>Reply</summary>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="comment"><input type="hidden" name="parent_id" value="<?= (int)$c['id'] ?>">
            <label for="rp<?= (int)$c['id'] ?>" class="hint">Your reply</label><textarea id="rp<?= (int)$c['id'] ?>" name="body" maxlength="3000" required></textarea><button class="btn btn-sm" type="submit">Post reply</button></form></details><?php endif; ?>
        <?php if ((int)$c['user_id'] === $uid): ?>
            <details class="edit"><summary>Edit</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="edit_comment"><input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>">
                <label for="ec<?= (int)$c['id'] ?>" class="hint">Edit comment</label><textarea id="ec<?= (int)$c['id'] ?>" name="body" maxlength="3000" required><?= e($c['body']) ?></textarea><button class="btn btn-sm" type="submit">Save</button></form></details>
            <form method="post" class="inline-form" data-confirm="Delete this comment?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_comment"><input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-danger" type="submit" data-keep="1">Delete</button></form>
        <?php else: ?>
            <details class="edit"><summary>Report</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="report"><input type="hidden" name="target_type" value="comment"><input type="hidden" name="target_id" value="<?= (int)$c['id'] ?>">
                <label for="rc<?= (int)$c['id'] ?>" class="hint">Why are you reporting this comment?</label><input id="rc<?= (int)$c['id'] ?>" name="reason" maxlength="255" required><button class="btn btn-sm btn-outline" type="submit">Send report</button></form></details>
        <?php endif; ?>
        </div>
    </div>
<?php }

$pageTitle = $d['title']; $layout = 'app'; $active = 'community';
require 'includes/header.php';
$mine = (int)$d['author_id'] === $uid;
?>
<p><a href="community.php">&larr; All discussions</a></p>
<article class="panel">
    <div><?= badge($d['category'], 'blue') ?></div>
    <h1 style="margin-top:8px"><?= e($d['title']) ?></h1>
    <div class="comment-head"><?= avatar($d['full_name'], $d['photo']) ?><a href="profile.php?id=<?= (int)$d['author_id'] ?>"><strong><?= e($d['full_name']) ?></strong></a>
        <span><?= e(date('d M Y, H:i', strtotime($d['created_at']))) ?><?= $d['updated_at'] > $d['created_at'] ? ' (edited)' : '' ?></span></div>
    <p class="post-body" style="margin-top:14px"><?= text_block($d['body']) ?></p>
    <div class="actions">
    <?php if ($mine): ?>
        <details class="edit"><summary>Edit post</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="edit_post">
            <label for="et">Title</label><input id="et" name="title" value="<?= e($d['title']) ?>" maxlength="200" required>
            <label for="eb">Post</label><textarea id="eb" name="body" maxlength="5000" required><?= e($d['body']) ?></textarea><button class="btn btn-sm" type="submit">Save changes</button></form></details>
        <form method="post" class="inline-form" data-confirm="Delete this discussion and all its comments?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_post"><button class="btn btn-sm btn-danger" type="submit" data-keep="1">Delete post</button></form>
    <?php else: ?>
        <details class="edit"><summary>Report post</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="report"><input type="hidden" name="target_type" value="discussion">
            <label for="rd" class="hint">Why are you reporting this post?</label><input id="rd" name="reason" maxlength="255" required><button class="btn btn-sm btn-outline" type="submit">Send report</button></form></details>
    <?php endif; ?>
    </div>
</article>

<section class="panel"><h2><?= count($comments) ?> comment<?= count($comments) === 1 ? '' : 's' ?></h2>
<?php if (!$top): ?><p class="muted">No comments yet. Start the conversation below.</p><?php endif; ?>
<?php foreach ($top as $c): render_comment($c, $uid, false); foreach ($replies[$c['id']] ?? [] as $r) { render_comment($r, $uid, true); } endforeach; ?>
<hr style="border:0;border-top:1px solid var(--line);margin:20px 0">
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="comment">
    <label for="newc">Add a comment</label><textarea id="newc" name="body" maxlength="3000" data-max="3000" required></textarea>
    <button class="btn" type="submit">Post comment</button></form>
</section>
<?php require 'includes/footer.php'; ?>
