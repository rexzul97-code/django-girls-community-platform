<?php
// mentorship.php - find a mentor and request mentorship; mentors respond to requests.
// A mentorship_requests row IS the relationship once its status becomes 'accepted'.
require_once 'config.php';
$me = require_login(); $uid = (int)$me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('mentorship.php');
    $action = $_POST['action'] ?? ''; $rid = int_param('request_id', 'POST');
    if ($action === 'request') {
        $mentorId = int_param('mentor_id', 'POST'); $topic = clean_line($_POST['topic'] ?? '', 150); $msg = trim($_POST['message'] ?? '');
        $mentor = q_one("SELECT id, full_name FROM users WHERE id = ? AND is_mentor = 1 AND status = 'active'", [$mentorId]);
        if (!$mentor || $mentorId === $uid)       flash('That mentor is not available.', 'error');
        elseif (mb_strlen($topic) < 3)            flash('Please enter a topic (at least 3 characters).', 'error');
        elseif (mb_strlen($msg) < 10 || mb_strlen($msg) > 1000) flash('Describe the help you need (10-1000 characters).', 'error');
        elseif (q_one("SELECT id FROM mentorship_requests WHERE mentee_id=? AND mentor_id=? AND status IN ('pending','accepted')", [$uid, $mentorId]))
                                                  flash('You already have an open request or active mentorship with this mentor.', 'error');
        else {
            q_run('INSERT INTO mentorship_requests (mentee_id, mentor_id, topic, message) VALUES (?,?,?,?)', [$uid, $mentorId, $topic, $msg]);
            notify($mentorId, 'New mentorship request', $me['full_name'] . ' asked for help with: ' . $topic, 'mentorship.php#requests');
            notify($uid, 'Mentorship request sent', 'Your request to ' . $mentor['full_name'] . ' is pending.', 'mentorship.php');
            log_activity('mentor_request', 'Requested mentorship from ' . $mentor['full_name']);
            flash('Your request has been sent to ' . $mentor['full_name'] . '.');
        }
    } elseif ($action === 'cancel') {   // mentee cancels own pending request
        $row = q_one("SELECT mentor_id FROM mentorship_requests WHERE id=? AND mentee_id=? AND status='pending'", [$rid, $uid]);
        if ($row && q_run("UPDATE mentorship_requests SET status='cancelled' WHERE id=? AND mentee_id=? AND status='pending'", [$rid, $uid])) {
            notify((int)$row['mentor_id'], 'Mentorship request cancelled', $me['full_name'] . ' cancelled their request.', 'mentorship.php#requests'); flash('Request cancelled.');
        } else flash('Request not found.', 'error');
    } elseif ($action === 'accept' || $action === 'decline') {   // only the mentor named on the request
        $row = q_one("SELECT mentee_id FROM mentorship_requests WHERE id=? AND mentor_id=? AND status='pending'", [$rid, $uid]);
        $note = clean_line($_POST['note'] ?? '', 255);
        if ($row) {
            $new = $action === 'accept' ? 'accepted' : 'declined';
            q_run('UPDATE mentorship_requests SET status=?, response_note=? WHERE id=? AND mentor_id=?', [$new, $note !== '' ? $note : null, $rid, $uid]);
            notify((int)$row['mentee_id'], 'Mentorship request ' . $new, $me['full_name'] . ' ' . $new . ' your request.' . ($note ? ' Note: ' . $note : ''), 'mentorship.php');
            log_activity('mentor_' . $action, 'Mentorship request #' . $rid . ' ' . $new); flash('Request ' . $new . '.');
        } else flash('Request not found or already answered.', 'error');
    } elseif ($action === 'complete') {   // mentor or mentee of an accepted relationship
        $row = q_one("SELECT mentee_id, mentor_id FROM mentorship_requests WHERE id=? AND status='accepted' AND (mentor_id=? OR mentee_id=?)", [$rid, $uid, $uid]);
        if ($row) {
            q_run("UPDATE mentorship_requests SET status='completed' WHERE id=?", [$rid]);
            $other = (int)$row['mentor_id'] === $uid ? (int)$row['mentee_id'] : (int)$row['mentor_id'];
            notify($other, 'Mentorship completed', $me['full_name'] . ' marked your mentorship as completed.', 'mentorship.php'); flash('Mentorship marked as completed.');
        } else flash('Mentorship not found.', 'error');
    }
    redirect('mentorship.php');
}

$mentors = q_all("SELECT u.id, u.full_name, p.photo, p.bio, p.skills, p.interests,
                         (SELECT COUNT(*) FROM mentorship_requests m WHERE m.mentor_id=u.id AND m.status='accepted') AS mentees,
                         (SELECT m.status FROM mentorship_requests m WHERE m.mentor_id=u.id AND m.mentee_id=? AND m.status IN ('pending','accepted') LIMIT 1) AS mine
                  FROM users u LEFT JOIN profiles p ON p.user_id=u.id WHERE u.is_mentor=1 AND u.status='active' AND u.id<>? ORDER BY u.full_name", [$uid, $uid]);
$sent = q_all('SELECT m.*, u.full_name AS mentor FROM mentorship_requests m JOIN users u ON u.id=m.mentor_id WHERE m.mentee_id=? ORDER BY m.created_at DESC', [$uid]);
$incoming = $me['is_mentor'] ? q_all('SELECT m.*, u.full_name AS mentee FROM mentorship_requests m JOIN users u ON u.id=m.mentee_id WHERE m.mentor_id=? ORDER BY FIELD(m.status,\'pending\',\'accepted\',\'completed\',\'declined\',\'cancelled\'), m.created_at DESC', [$uid]) : [];
$sb = ['pending' => 'amber', 'accepted' => 'green', 'declined' => 'red', 'completed' => 'blue', 'cancelled' => 'grey'];

$pageTitle = 'Mentorship'; $layout = 'app'; $active = 'mentorship';
require 'includes/header.php';
?>
<div class="page-head"><div><h1>Mentorship</h1><p>Connect with experienced members who can guide your learning.</p></div></div>

<?php if ($me['is_mentor']): ?>
<section class="panel" id="requests"><h2>Requests sent to me</h2>
<?php if (!$incoming): ?><p class="muted">No one has requested your mentorship yet.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Mentee</th><th>Topic and message</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($incoming as $m): ?>
<tr><td><a href="profile.php?id=<?= (int)$m['mentee_id'] ?>"><?= e($m['mentee']) ?></a><div class="hint"><?= e(time_ago($m['created_at'])) ?></div></td>
    <td><strong><?= e($m['topic']) ?></strong><br><?= text_block($m['message']) ?><?= $m['response_note'] ? '<div class="hint">Your note: ' . e($m['response_note']) . '</div>' : '' ?></td>
    <td><?= badge(ucfirst($m['status']), $sb[$m['status']]) ?></td>
    <td><?php if ($m['status'] === 'pending'): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$m['id'] ?>">
            <label for="note<?= (int)$m['id'] ?>" class="hint" style="margin:0">Note (optional)</label><input id="note<?= (int)$m['id'] ?>" name="note" maxlength="255">
            <div class="actions"><button class="btn btn-sm" name="action" value="accept" type="submit" data-keep="1">Accept</button><button class="btn btn-sm btn-danger" name="action" value="decline" type="submit" data-keep="1">Decline</button></div></form>
    <?php elseif ($m['status'] === 'accepted'): ?>
        <form method="post" data-confirm="Mark this mentorship as completed?"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="request_id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-outline" type="submit">Mark completed</button></form>
    <?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php endif; ?>

<section class="panel"><h2>Available mentors</h2>
<?php if (!$mentors): ?><div class="empty"><h3>No mentors available yet</h3><p>Administrators designate experienced members as mentors. Please check back soon.</p></div><?php else: ?>
<div class="grid-3">
<?php foreach ($mentors as $mt): ?>
    <article class="item-card" id="mentor-<?= (int)$mt['id'] ?>"><div class="body">
        <div style="display:flex;gap:12px;align-items:center"><?= avatar($mt['full_name'], $mt['photo'], 'lg') ?><div><h3><a href="profile.php?id=<?= (int)$mt['id'] ?>"><?= e($mt['full_name']) ?></a></h3><span class="meta"><?= (int)$mt['mentees'] ?> active mentee(s)</span></div></div>
        <p class="meta"><?= e(excerpt($mt['bio'], 120)) ?></p>
        <div class="tags"><?php foreach (array_slice(array_filter(array_map('trim', explode(',', (string)$mt['skills']))), 0, 5) as $s): ?><span><?= e($s) ?></span><?php endforeach; ?></div>
        <?php if ($mt['interests']): ?><p class="meta">Interests: <?= e($mt['interests']) ?></p><?php endif; ?>
        <?php if ($mt['mine']): ?><p><?= badge('Your request: ' . ucfirst($mt['mine']), $sb[$mt['mine']]) ?></p>
        <?php else: ?><details class="edit"><summary>Request mentorship</summary>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="request"><input type="hidden" name="mentor_id" value="<?= (int)$mt['id'] ?>">
                <label for="tp<?= (int)$mt['id'] ?>">Topic</label><input id="tp<?= (int)$mt['id'] ?>" name="topic" maxlength="150" required>
                <label for="ms<?= (int)$mt['id'] ?>">What help do you need?</label><textarea id="ms<?= (int)$mt['id'] ?>" name="message" maxlength="1000" required></textarea>
                <button class="btn btn-sm" type="submit">Send request</button></form></details><?php endif; ?>
    </div></article>
<?php endforeach; ?></div><?php endif; ?></section>

<section class="panel"><h2>My mentorship requests</h2>
<?php if (!$sent): ?><p class="muted">You have not requested a mentor yet.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Mentor</th><th>Topic</th><th>Sent</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($sent as $m): ?>
<tr><td><a href="profile.php?id=<?= (int)$m['mentor_id'] ?>"><?= e($m['mentor']) ?></a></td><td><?= e($m['topic']) ?><?= $m['response_note'] ? '<div class="hint">Mentor note: ' . e($m['response_note']) . '</div>' : '' ?></td>
    <td><?= e(fmt_date($m['created_at'], 'd M Y')) ?></td><td><?= badge(ucfirst($m['status']), $sb[$m['status']]) ?></td>
    <td><?php if ($m['status'] === 'pending'): ?><form method="post" data-confirm="Cancel this request?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="request_id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-outline" type="submit">Cancel</button></form>
    <?php elseif ($m['status'] === 'accepted'): ?><form method="post" data-confirm="Mark this mentorship as completed?"><?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="request_id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-outline" type="submit">Mark completed</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php require 'includes/footer.php'; ?>
