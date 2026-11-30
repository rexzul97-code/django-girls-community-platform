<?php
// admin/index.php - administrator dashboard (all figures come from the database)
require_once __DIR__ . '/../config.php';
$me = admin_page('Admin Dashboard', 'admin-home');

$s = [
  ['users',   'Total members',         q_val('SELECT COUNT(*) FROM users')],
  ['check',   'Active members',        q_val("SELECT COUNT(*) FROM users WHERE status='active'")],
  ['plus',    'New (last 30 days)',    q_val('SELECT COUNT(*) FROM users WHERE created_at >= (NOW() - INTERVAL 30 DAY)')],
  ['calendar','Total events',          q_val('SELECT COUNT(*) FROM events')],
  ['calendar','Upcoming events',       q_val("SELECT COUNT(*) FROM events WHERE status='published' AND event_date >= CURDATE()")],
  ['check',   'Event registrations',   q_val("SELECT COUNT(*) FROM event_registrations WHERE status='registered'")],
  ['book',    'Resources',             q_val('SELECT COUNT(*) FROM resources')],
  ['message', 'Discussions',           q_val("SELECT COUNT(*) FROM discussions WHERE status='visible'")],
  ['award',   'Mentorship requests',   q_val('SELECT COUNT(*) FROM mentorship_requests')],
  ['flag',    'Open content reports',  q_val("SELECT COUNT(*) FROM content_reports WHERE status='open'")],
];
$recentUsers = q_all('SELECT id, full_name, email, created_at, status FROM users ORDER BY id DESC LIMIT 6');
$upcoming = q_all("SELECT e.id, e.title, e.event_date, e.capacity, (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='registered') AS regs
                   FROM events e WHERE e.status='published' AND e.event_date >= CURDATE() ORDER BY e.event_date LIMIT 5");
$logs = q_all('SELECT l.action, l.details, l.created_at, u.full_name FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 8');
$pendingMentor = (int)q_val("SELECT COUNT(*) FROM mentorship_requests WHERE status='pending'");
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Administrator dashboard</h1><p>Overview of members, events, content and engagement.</p></div>
  <div class="quick"><a class="btn btn-sm" href="events.php?action=new">New event</a><a class="btn btn-sm btn-outline" href="announcements.php?action=new">New announcement</a><a class="btn btn-sm btn-outline" href="resources.php?action=new">Add resource</a></div></div>
<section class="grid">
<?php foreach ($s as [$ic, $label, $val]): ?>
  <div class="stat"><div class="ico"><?= icon($ic) ?></div><div><strong><?= (int)$val ?></strong><span class="lbl"><?= e($label) ?></span></div></div>
<?php endforeach; ?></section>
<?php if ($s[9][2] > 0 || $pendingMentor > 0): ?>
<div class="alert alert-info"><?php if ($s[9][2] > 0): ?><a href="community.php">Review <?= (int)$s[9][2] ?> open report(s)</a>. <?php endif; ?><?php if ($pendingMentor > 0): ?><a href="mentorship.php?status=pending"><?= $pendingMentor ?> mentorship request(s) pending</a>.<?php endif; ?></div>
<?php endif; ?>
<div class="two-col">
<section class="panel"><div class="section-head"><h2>Newest members</h2><a href="users.php">Manage</a></div>
  <ul class="list"><?php foreach ($recentUsers as $u): ?><li><div><span class="t"><?= e($u['full_name']) ?></span><div class="s"><?= e($u['email']) ?> &middot; <?= e(time_ago($u['created_at'])) ?></div></div><?= badge(ucfirst($u['status']), $u['status'] === 'active' ? 'green' : 'red') ?></li><?php endforeach; ?></ul></section>
<section class="panel"><div class="section-head"><h2>Upcoming events</h2><a href="events.php">Manage</a></div>
  <?php if (!$upcoming): ?><p class="muted">No upcoming published events.</p><?php endif; ?>
  <ul class="list"><?php foreach ($upcoming as $ev): ?><li><div><span class="t"><a href="events.php?attendees=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a></span><div class="s"><?= e(fmt_date($ev['event_date'], 'd M Y')) ?></div></div><?= badge($ev['regs'] . ((int)$ev['capacity'] ? ' / ' . (int)$ev['capacity'] : '') . ' registered', 'blue') ?></li><?php endforeach; ?></ul></section>
</div>
<section class="panel"><h2>Recent system activity</h2>
  <ul class="list"><?php foreach ($logs as $l): ?><li><div><span class="t"><?= e($l['details'] ?: $l['action']) ?></span><div class="s"><?= e($l['full_name'] ?? 'System') ?> &middot; <?= e(time_ago($l['created_at'])) ?></div></div></li><?php endforeach; ?></ul></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
