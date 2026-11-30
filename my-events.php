<?php
// my-events.php - the logged-in member's registrations and attendance status
require_once 'config.php';
$me = require_login(); $uid = (int)$me['id'];
$tab = in_array($_GET['tab'] ?? '', ['past', 'cancelled'], true) ? $_GET['tab'] : 'upcoming';
$cond = ['upcoming' => "r.status='registered' AND TIMESTAMP(e.event_date, e.end_time) >= NOW()",
         'past'     => "r.status='registered' AND TIMESTAMP(e.event_date, e.end_time) < NOW()",
         'cancelled'=> "r.status='cancelled'"][$tab];
$rows = q_all("SELECT e.id, e.title, e.event_date, e.start_time, e.venue, e.status AS event_status, r.status, r.attended, r.registered_at
               FROM event_registrations r JOIN events e ON e.id = r.event_id WHERE r.user_id = ? AND $cond
               ORDER BY e.event_date " . ($tab === 'upcoming' ? 'ASC' : 'DESC'), [$uid]);
$pageTitle = 'My Events'; $layout = 'app'; $active = 'my-events';
require 'includes/header.php';
?>
<div class="page-head"><div><h1>My events</h1><p>Events you registered for and your attendance.</p></div><a class="btn btn-sm" href="events.php">Find events</a></div>
<p class="actions"><?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled'] as $k => $l): ?>
    <a class="btn btn-sm <?= $tab === $k ? '' : 'btn-outline' ?>" href="?tab=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></p>
<?php if (!$rows): ?><div class="empty"><h3>Nothing here yet</h3><p>No <?= e($tab) ?> registrations.</p></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Event</th><th>Date</th><th>Venue</th><th>Registered on</th><th>Status</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
    <tr><td><a href="event-details.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></td>
        <td><?= e(fmt_date($r['event_date'], 'd M Y')) ?>, <?= e(fmt_time($r['start_time'])) ?></td><td><?= e($r['venue']) ?></td>
        <td><?= e(fmt_date($r['registered_at'], 'd M Y')) ?></td>
        <td><?php if ($r['status'] === 'cancelled') echo badge('Cancelled', 'grey');
                  elseif ($r['event_status'] === 'cancelled') echo badge('Event cancelled', 'red');
                  elseif ($r['attended']) echo badge('Attended', 'green');
                  elseif ($tab === 'past') echo badge('Not recorded', 'amber');
                  else echo badge('Registered', 'blue'); ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php require 'includes/footer.php'; ?>
