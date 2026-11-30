<?php
// dashboard.php - Assignment 1 dashboard (name, email, member since, last login) upgraded into the member dashboard.
require_once 'config.php';
$me  = require_login();                       // protect the page (same idea as the A1 is_logged_in() check)
$uid = (int)$me['id'];

// ---- statistics: all come from the database ----
$stat = [
    'upcoming'   => (int)q_val("SELECT COUNT(*) FROM events WHERE status='published' AND event_date >= CURDATE()"),
    'registered' => (int)q_val("SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id=r.event_id
                                WHERE r.user_id=? AND r.status='registered' AND e.status<>'cancelled' AND e.event_date >= CURDATE()", [$uid]),
    'resources'  => (int)q_val("SELECT COUNT(*) FROM resources WHERE is_published=1"),
    'discussions'=> (int)q_val("SELECT COUNT(*) FROM discussions WHERE status='visible'"),
    'attended'   => (int)q_val("SELECT COUNT(*) FROM event_registrations WHERE user_id=? AND attended=1", [$uid]),
    'posts'      => (int)q_val("SELECT (SELECT COUNT(*) FROM discussions WHERE user_id=? AND status='visible')
                                     + (SELECT COUNT(*) FROM discussion_comments WHERE user_id=? AND status='visible')", [$uid, $uid]),
];
// training progress = attended workshops out of the workshops that already finished and the member registered for
$finished = (int)q_val("SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id=r.event_id
                        WHERE r.user_id=? AND r.status='registered' AND TIMESTAMP(e.event_date, e.end_time) < NOW()", [$uid]);
$progress = $finished > 0 ? (int)round(100 * min($stat['attended'], $finished) / $finished) : 0;

$upcoming = q_all("SELECT e.*, (SELECT COUNT(*) FROM event_registrations x WHERE x.event_id=e.id AND x.status='registered') AS regs,
                          (SELECT COUNT(*) FROM event_registrations x WHERE x.event_id=e.id AND x.user_id=? AND x.status='registered') AS mine
                   FROM events e WHERE e.status='published' AND e.event_date >= CURDATE()
                   ORDER BY e.event_date, e.start_time LIMIT 4", [$uid]);
$myEvents = q_all("SELECT e.id, e.title, e.event_date, e.start_time, e.venue FROM event_registrations r JOIN events e ON e.id=r.event_id
                   WHERE r.user_id=? AND r.status='registered' AND e.status<>'cancelled' AND e.event_date >= CURDATE()
                   ORDER BY e.event_date, e.start_time LIMIT 4", [$uid]);
$announcements = q_all("SELECT id, title, body, created_at FROM announcements
                        WHERE is_published=1 AND (audience='everyone' OR (audience='mentors' AND ?=1)) ORDER BY created_at DESC LIMIT 3", [(int)$me['is_mentor']]);
$notifs = q_all('SELECT id, title, is_read, created_at, link FROM notifications WHERE user_id=? ORDER BY created_at DESC, id DESC LIMIT 5', [$uid]);
$unread = unread_count($uid);
$latestRes = q_all("SELECT r.id, r.title, r.type, c.name AS category FROM resources r LEFT JOIN resource_categories c ON c.id=r.category_id
                    WHERE r.is_published=1 ORDER BY r.created_at DESC LIMIT 4");
$discs = q_all("SELECT d.id, d.title, d.created_at, u.full_name, (SELECT COUNT(*) FROM discussion_comments c WHERE c.discussion_id=d.id AND c.status='visible') AS replies
                FROM discussions d JOIN users u ON u.id=d.user_id WHERE d.status='visible' ORDER BY d.created_at DESC LIMIT 4");
$activity = q_all('SELECT action, details, created_at FROM activity_logs WHERE user_id=? AND action NOT IN (\'login\',\'logout\') ORDER BY id DESC LIMIT 6', [$uid]);

// ---- personalised content from the member's interests ----
$kw = keywords(($me['interests'] ?? '') . ' ' . ($me['skills'] ?? ''));
$recEvents = $recRes = [];
if ($kw) {
    $likes = []; $params = [];
    foreach ($kw as $k) { $likes[] = '(e.title LIKE ? OR e.description LIKE ? OR e.category LIKE ?)'; array_push($params, ...array_fill(0, 3, '%' . like_escape($k) . '%')); }
    $recEvents = q_all("SELECT e.id, e.title, e.event_date FROM events e WHERE e.status='published' AND e.event_date >= CURDATE() AND (" . implode(' OR ', $likes) . ") ORDER BY e.event_date LIMIT 3", $params);
    $likes = []; $params = [];
    foreach ($kw as $k) { $likes[] = '(r.title LIKE ? OR r.description LIKE ?)'; array_push($params, ...array_fill(0, 2, '%' . like_escape($k) . '%')); }
    $recRes = q_all("SELECT r.id, r.title FROM resources r WHERE r.is_published=1 AND (" . implode(' OR ', $likes) . ") ORDER BY r.created_at DESC LIMIT 3", $params);
}

// ---- mentorship summary ----
if ($me['is_mentor']) {
    $mentorInfo = ['pending' => (int)q_val("SELECT COUNT(*) FROM mentorship_requests WHERE mentor_id=? AND status='pending'", [$uid]),
                   'mentees' => (int)q_val("SELECT COUNT(*) FROM mentorship_requests WHERE mentor_id=? AND status='accepted'", [$uid])];
} else {
    $mentorInfo = q_one("SELECT m.status, u.full_name FROM mentorship_requests m JOIN users u ON u.id=m.mentor_id
                         WHERE m.mentee_id=? ORDER BY m.id DESC LIMIT 1", [$uid]);
}

$pageTitle = 'Dashboard'; $layout = 'app'; $active = 'dashboard';
require 'includes/header.php';
?>
<section class="welcome">
    <?= avatar($me['full_name'], $me['photo']) ?>
    <div class="grow">
        <h1>Welcome back, <?= e($me['full_name']) ?>!</h1>
        <p>Member since <?= e(fmt_date($me['created_at'], 'd M Y')) ?> &middot;
           Last login: <?= $me['last_login'] ? e(date('d M Y, H:i', strtotime($me['last_login']))) : 'First login' ?> &middot;
           <?= e($me['email']) ?></p>
    </div>
    <div class="quick">
        <a class="btn btn-sm btn-light" href="events.php">Find events</a>
        <a class="btn btn-sm btn-light" href="resources.php">Resources</a>
        <a class="btn btn-sm btn-light" href="community.php?new=1">New discussion</a>
        <a class="btn btn-sm btn-light" href="profile.php">My profile</a>
    </div>
</section>

<section class="grid">
    <div class="stat"><div class="ico"><?= icon('calendar') ?></div><div><strong><?= $stat['upcoming'] ?></strong><span class="lbl">Upcoming events</span></div></div>
    <div class="stat"><div class="ico"><?= icon('check') ?></div><div><strong><?= $stat['registered'] ?></strong><span class="lbl">Events I registered for</span></div></div>
    <div class="stat"><div class="ico"><?= icon('book') ?></div><div><strong><?= $stat['resources'] ?></strong><span class="lbl">Resources available</span></div></div>
    <div class="stat"><div class="ico"><?= icon('message') ?></div><div><strong><?= $stat['discussions'] ?></strong><span class="lbl">Community discussions</span></div></div>
    <div class="stat"><div class="ico"><?= icon('award') ?></div><div><strong><?= $stat['attended'] ?></strong><span class="lbl">Events attended</span></div></div>
    <div class="stat"><div class="ico"><?= icon('bell') ?></div><div><strong><?= $unread ?></strong><span class="lbl">Unread notifications</span></div></div>
</section>

<div class="dash-grid">
<div>
    <section class="panel">
        <h2>My training progress</h2>
        <?php if ($finished > 0): ?>
            <p>You attended <strong><?= min($stat['attended'], $finished) ?></strong> of <strong><?= $finished ?></strong> workshops you registered for that have finished.</p>
            <div class="progress" role="progressbar" aria-valuenow="<?= $progress ?>" aria-valuemin="0" aria-valuemax="100"><div style="width:<?= $progress ?>%"></div></div>
            <p class="hint"><?= $progress ?>% attendance. Attendance is recorded by an administrator after each event.</p>
        <?php else: ?>
            <p class="muted">Your progress starts once you register for a workshop and it takes place. <a href="events.php">Browse events</a>.</p>
        <?php endif; ?>
        <p class="hint">Community contributions so far: <?= $stat['posts'] ?> post(s)/comment(s).</p>
    </section>

    <section class="panel">
        <div class="section-head"><h2>Upcoming events</h2><a href="events.php">View all</a></div>
        <?php if (!$upcoming): ?><div class="empty"><h3>No upcoming events</h3><p>Check back soon.</p></div><?php else: ?>
        <ul class="list">
        <?php foreach ($upcoming as $ev): ?>
            <li><div><span class="t"><a href="event-details.php?id=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a></span>
                <div class="s"><?= e(fmt_date($ev['event_date'])) ?>, <?= e(fmt_time($ev['start_time'])) ?> &middot; <?= e($ev['venue']) ?></div></div>
                <?= $ev['mine'] ? badge('Registered', 'green') : badge(ucfirst(event_state($ev, (int)$ev['regs'])), event_state($ev, (int)$ev['regs']) === 'open' ? 'blue' : 'amber') ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>

    <section class="panel">
        <h2>Recommended for you</h2>
        <?php if (!$kw): ?>
            <p class="muted">Add your interests and skills to your profile to get personalised suggestions. <a href="edit-profile.php">Update profile</a></p>
        <?php elseif (!$recEvents && !$recRes): ?>
            <p class="muted">Nothing matches your interests (<?= e(implode(', ', $kw)) ?>) yet. New content will appear here.</p>
        <?php else: ?>
            <ul class="list">
            <?php foreach ($recEvents as $r): ?><li><span><?= icon('calendar', 16) ?> <a href="event-details.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></span><span class="s"><?= e(fmt_date($r['event_date'], 'd M')) ?></span></li><?php endforeach; ?>
            <?php foreach ($recRes as $r): ?><li><span><?= icon('book', 16) ?> <a href="resource.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></span></li><?php endforeach; ?>
            </ul>
            <p class="hint">Based on your interests: <?= e(implode(', ', $kw)) ?></p>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="section-head"><h2>Learning resources</h2><a href="resources.php">Open library</a></div>
        <?php if (!$latestRes): ?><p class="muted">No resources have been published yet.</p><?php else: ?>
        <ul class="list"><?php foreach ($latestRes as $r): ?>
            <li><span class="t"><a href="resource.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></span><?= badge(RESOURCE_TYPES[$r['type']] ?? $r['type'], 'green') ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>

    <section class="panel">
        <div class="section-head"><h2>Community activity</h2><a href="community.php">Open forum</a></div>
        <?php if (!$discs): ?><p class="muted">No discussions yet. <a href="community.php?new=1">Start the first one.</a></p><?php else: ?>
        <ul class="list"><?php foreach ($discs as $d): ?>
            <li><div><span class="t"><a href="discussion.php?id=<?= (int)$d['id'] ?>"><?= e($d['title']) ?></a></span>
                <div class="s">by <?= e($d['full_name']) ?> &middot; <?= e(time_ago($d['created_at'])) ?></div></div><?= badge($d['replies'] . ' replies', 'grey') ?></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
</div>

<div>
    <section class="panel">
        <h2>Announcements</h2>
        <?php if (!$announcements): ?><p class="muted">No announcements right now.</p><?php endif; ?>
        <?php foreach ($announcements as $a): ?>
            <div class="alert alert-info"><strong><?= e($a['title']) ?></strong><br><?= e(excerpt($a['body'], 160)) ?><br><small><?= e(time_ago($a['created_at'])) ?></small></div>
        <?php endforeach; ?>
    </section>

    <section class="panel">
        <div class="section-head"><h2>Notifications</h2><a href="notifications.php">All</a></div>
        <?php if (!$notifs): ?><p class="muted">You have no notifications.</p><?php else: ?>
        <ul class="list"><?php foreach ($notifs as $n): ?>
            <li class="notif <?= $n['is_read'] ? '' : 'unread' ?>"><div><span class="t"><?= e($n['title']) ?></span><div class="s"><?= e(time_ago($n['created_at'])) ?></div></div></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>

    <section class="panel">
        <h2>My registered events</h2>
        <?php if (!$myEvents): ?><p class="muted">You have not registered for an upcoming event. <a href="events.php">Find one</a>.</p><?php else: ?>
        <ul class="list"><?php foreach ($myEvents as $ev): ?>
            <li><div><span class="t"><a href="event-details.php?id=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a></span>
                <div class="s"><?= e(fmt_date($ev['event_date'], 'd M Y')) ?>, <?= e(fmt_time($ev['start_time'])) ?></div></div></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>

    <section class="panel">
        <h2>Mentorship</h2>
        <?php if ($me['is_mentor']): ?>
            <p>You are a mentor. Pending requests: <strong><?= $mentorInfo['pending'] ?></strong> &middot; Active mentees: <strong><?= $mentorInfo['mentees'] ?></strong></p>
            <a class="btn btn-sm" href="mentorship.php">Manage requests</a>
        <?php elseif ($mentorInfo): ?>
            <p>Your latest request to <strong><?= e($mentorInfo['full_name']) ?></strong> is <?= badge(ucfirst($mentorInfo['status']), $mentorInfo['status'] === 'accepted' ? 'green' : 'amber') ?></p>
            <a class="btn btn-sm btn-outline" href="mentorship.php">View mentorship</a>
        <?php else: ?>
            <p class="muted">Want guidance from an experienced member?</p><a class="btn btn-sm" href="mentorship.php">Find a mentor</a>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Recent activity</h2>
        <?php if (!$activity): ?><p class="muted">Your activity will appear here.</p><?php else: ?>
        <ul class="list"><?php foreach ($activity as $a): ?>
            <li><div><span class="t"><?= e($a['details'] ?: $a['action']) ?></span><div class="s"><?= e(time_ago($a['created_at'])) ?></div></div></li>
        <?php endforeach; ?></ul><?php endif; ?>
    </section>
</div>
</div>
<?php require 'includes/footer.php'; ?>
