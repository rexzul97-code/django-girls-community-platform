<?php
// profile.php - view a member profile. ?id= shows another member (private details hidden unless admin).
require_once 'config.php';
$me = require_login();
$id = int_param('id') ?: (int)$me['id'];
$own = ($id === (int)$me['id']);

$p = q_one("SELECT u.id, u.full_name, u.email, u.phone, u.role, u.status, u.is_mentor, u.created_at, p.photo, p.bio, p.interests, p.skills, p.location
            FROM users u LEFT JOIN profiles p ON p.user_id = u.id WHERE u.id = ?", [$id]);
if (!$p || ($p['status'] !== 'active' && !is_admin() && !$own)) {
    http_response_code(404); $pageTitle = 'Not found'; $layout = 'app'; $active = 'profile';
    require 'includes/header.php'; echo '<div class="empty"><h2>Member not found</h2><a class="btn" href="community.php">Back to community</a></div>'; require 'includes/footer.php'; exit;
}
$showPrivate = $own || is_admin();

$history = q_all("SELECT e.id, e.title, e.event_date, r.status, r.attended FROM event_registrations r JOIN events e ON e.id = r.event_id
                  WHERE r.user_id = ? AND e.status <> 'draft' ORDER BY e.event_date DESC LIMIT 10", [$id]);
$counts = [
    'events'   => (int)q_val("SELECT COUNT(*) FROM event_registrations WHERE user_id=? AND status='registered'", [$id]),
    'attended' => (int)q_val("SELECT COUNT(*) FROM event_registrations WHERE user_id=? AND attended=1", [$id]),
    'posts'    => (int)q_val("SELECT COUNT(*) FROM discussions WHERE user_id=? AND status='visible'", [$id]),
    'comments' => (int)q_val("SELECT COUNT(*) FROM discussion_comments WHERE user_id=? AND status='visible'", [$id]),
];
$pageTitle = $own ? 'My Profile' : $p['full_name']; $layout = 'app'; $active = $own ? 'profile' : 'community';
require 'includes/header.php';
?>
<div class="page-head"><div><h1><?= $own ? 'My profile' : e($p['full_name']) ?></h1></div>
    <?php if ($own): ?><a class="btn btn-sm" href="edit-profile.php">Edit profile</a><?php endif; ?></div>

<section class="panel">
    <div class="profile-head">
        <?= avatar($p['full_name'], $p['photo'], 'xl') ?>
        <div>
            <h2 style="margin-bottom:4px"><?= e($p['full_name']) ?></h2>
            <p class="muted" style="margin:0 0 8px"><?= $p['role'] === 'admin' ? 'Administrator' : 'Member' ?><?= $p['location'] ? ' &middot; ' . e($p['location']) : '' ?></p>
            <?= $p['is_mentor'] ? badge('Mentor', 'blue') : '' ?> <?= badge(ucfirst($p['status']), $p['status'] === 'active' ? 'green' : 'red') ?>
        </div>
    </div>
</section>

<div class="two-col">
<section class="panel">
    <h3>About</h3>
    <p><?= $p['bio'] ? text_block($p['bio']) : '<span class="muted">No biography added yet.</span>' ?></p>
    <h3>Interests</h3>
    <div class="tags"><?php foreach (array_filter(array_map('trim', explode(',', (string)$p['interests']))) as $t): ?><span><?= e($t) ?></span><?php endforeach; ?>
        <?php if (!trim((string)$p['interests'])): ?><span class="muted">None listed</span><?php endif; ?></div>
    <h3>Skills</h3>
    <div class="tags"><?php foreach (array_filter(array_map('trim', explode(',', (string)$p['skills']))) as $t): ?><span><?= e($t) ?></span><?php endforeach; ?>
        <?php if (!trim((string)$p['skills'])): ?><span class="muted">None listed</span><?php endif; ?></div>
</section>
<section class="panel">
    <h3>Membership</h3>
    <dl class="kv">
        <dt>Member since</dt><dd><?= e(fmt_date($p['created_at'], 'd M Y')) ?></dd>
        <dt>Account status</dt><dd><?= e(ucfirst($p['status'])) ?></dd>
        <?php if ($showPrivate): ?>
        <dt>Email</dt><dd><?= e($p['email']) ?></dd>
        <dt>Phone</dt><dd><?= $p['phone'] ? e($p['phone']) : '<span class="muted">Not provided</span>' ?></dd>
        <?php endif; ?>
        <dt>Events registered</dt><dd><?= $counts['events'] ?></dd>
        <dt>Events attended</dt><dd><?= $counts['attended'] ?></dd>
        <dt>Forum posts</dt><dd><?= $counts['posts'] ?> posts, <?= $counts['comments'] ?> comments</dd>
    </dl>
    <?php if (!$own && $p['is_mentor']): ?><a class="btn btn-sm" href="mentorship.php#mentor-<?= (int)$p['id'] ?>">Request mentorship</a><?php endif; ?>
</section>
</div>

<section class="panel">
    <h3>Participation history</h3>
    <?php if (!$history): ?><p class="muted">No event participation yet.</p><?php else: ?>
    <div class="table-wrap"><table><thead><tr><th>Event</th><th>Date</th><th>Registration</th><th>Attendance</th></tr></thead><tbody>
    <?php foreach ($history as $h): ?>
        <tr><td><a href="event-details.php?id=<?= (int)$h['id'] ?>"><?= e($h['title']) ?></a></td><td><?= e(fmt_date($h['event_date'], 'd M Y')) ?></td>
            <td><?= badge(ucfirst($h['status']), $h['status'] === 'registered' ? 'green' : 'grey') ?></td>
            <td><?= $h['attended'] ? badge('Attended', 'green') : badge(strtotime($h['event_date']) < strtotime('today') ? 'Not recorded' : 'Upcoming', 'grey') ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php require 'includes/footer.php'; ?>
