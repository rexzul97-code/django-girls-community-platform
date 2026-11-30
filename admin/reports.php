<?php
// admin/reports.php - reports and analytics. Every number comes from SQL queries; charts are plain CSS bars.
require_once __DIR__ . '/../config.php';
$me = admin_page('Reports & Analytics', 'admin-reports');

/** Last N months as ['2026-11' => 'Nov 2026'] so months with 0 still appear in the chart. */
function last_months(int $n): array { $m = []; for ($i = $n - 1; $i >= 0; $i--) { $t = strtotime("first day of -$i month"); $m[date('Y-m', $t)] = date('M Y', $t); } return $m; }
function monthly(string $sql): array { $o = []; foreach (q_all($sql) as $r) { $o[$r['ym']] = (int)$r['n']; } return $o; }
function bars(array $labels, array $vals, string $suffix = ''): void {
    $max = max(1, ...array_values($vals ?: [0]));
    foreach ($labels as $k => $label): $v = (int)($vals[$k] ?? 0); ?>
    <div class="bar-row"><span><?= e($label) ?></span><div class="bar" role="img" aria-label="<?= e($label) ?>: <?= $v . $suffix ?>"><div style="width:<?= round(100 * $v / $max) ?>%"></div></div><strong><?= $v ?></strong></div>
<?php endforeach; }

$months = last_months(12);
$reg    = monthly("SELECT DATE_FORMAT(created_at,'%Y-%m') ym, COUNT(*) n FROM users WHERE created_at >= (CURDATE() - INTERVAL 12 MONTH) GROUP BY ym");
$posts  = monthly("SELECT DATE_FORMAT(created_at,'%Y-%m') ym, COUNT(*) n FROM discussions WHERE created_at >= (CURDATE() - INTERVAL 12 MONTH) GROUP BY ym");
$comms  = monthly("SELECT DATE_FORMAT(created_at,'%Y-%m') ym, COUNT(*) n FROM discussion_comments WHERE created_at >= (CURDATE() - INTERVAL 12 MONTH) GROUP BY ym");
$engage = []; foreach ($months as $k => $_) { $engage[$k] = ($posts[$k] ?? 0) + ($comms[$k] ?? 0); }

$events = q_all("SELECT e.id, e.title, e.event_date, e.capacity,
     (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='registered') AS regs,
     (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='cancelled') AS cancelled,
     (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='registered' AND r.attended=1) AS att
     FROM events e WHERE e.status <> 'draft' ORDER BY e.event_date DESC LIMIT 15");
$topRes = q_all('SELECT title, views, downloads FROM resources ORDER BY views + downloads DESC LIMIT 6');
$byType = q_all('SELECT type, COUNT(*) n, SUM(views) v, SUM(downloads) d FROM resources GROUP BY type ORDER BY n DESC');
$topUsers = q_all("SELECT u.id, u.full_name, (SELECT COUNT(*) FROM discussions d WHERE d.user_id=u.id AND d.status='visible') + (SELECT COUNT(*) FROM discussion_comments c WHERE c.user_id=u.id AND c.status='visible') AS n
                   FROM users u ORDER BY n DESC LIMIT 5");
$userStat = q_all('SELECT status, COUNT(*) n FROM users GROUP BY status');
$tot = ['members' => (int)q_val('SELECT COUNT(*) FROM users'), 'regs' => (int)q_val("SELECT COUNT(*) FROM event_registrations WHERE status='registered'"),
        'att' => (int)q_val("SELECT COUNT(*) FROM event_registrations WHERE status='registered' AND attended=1"),
        'rate' => (int)q_val("SELECT COALESCE(ROUND(100*SUM(r.attended)/NULLIF(COUNT(*),0)),0) FROM event_registrations r JOIN events e ON e.id=r.event_id WHERE r.status='registered' AND TIMESTAMP(e.event_date,e.end_time) < NOW()"),
        'disc' => (int)q_val("SELECT COUNT(*) FROM discussions WHERE status='visible'"), 'comm' => (int)q_val("SELECT COUNT(*) FROM discussion_comments WHERE status='visible'")];

if (($_GET['export'] ?? '') === 'events') {
    csv_download('event-participation.csv', ['Event', 'Date', 'Capacity', 'Registered', 'Cancelled', 'Attended', 'Attendance %'],
        array_map(fn($e) => [$e['title'], $e['event_date'], $e['capacity'], $e['regs'], $e['cancelled'], $e['att'], $e['regs'] ? round(100 * $e['att'] / $e['regs']) : 0], $events));
}
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Reports &amp; analytics</h1><p>Member engagement and participation, calculated live from the database.</p></div><a class="btn btn-sm btn-outline" href="?export=events">Export event participation (CSV)</a></div>
<section class="grid">
  <div class="stat"><div class="ico"><?= icon('users') ?></div><div><strong><?= $tot['members'] ?></strong><span class="lbl">Members</span></div></div>
  <div class="stat"><div class="ico"><?= icon('check') ?></div><div><strong><?= $tot['regs'] ?></strong><span class="lbl">Active event registrations</span></div></div>
  <div class="stat"><div class="ico"><?= icon('award') ?></div><div><strong><?= $tot['att'] ?></strong><span class="lbl">Attendances recorded</span></div></div>
  <div class="stat"><div class="ico"><?= icon('chart') ?></div><div><strong><?= $tot['rate'] ?>%</strong><span class="lbl">Attendance rate (finished events)</span></div></div>
  <div class="stat"><div class="ico"><?= icon('message') ?></div><div><strong><?= $tot['disc'] + $tot['comm'] ?></strong><span class="lbl">Forum posts + comments</span></div></div>
</section>
<div class="two-col">
<section class="panel"><h2>Monthly member registrations</h2><?php bars($months, $reg); ?><p class="hint">Last 12 months.</p></section>
<section class="panel"><h2>Community engagement (posts + comments)</h2><?php bars($months, $engage); ?><p class="hint">Discussions: <?= $tot['disc'] ?> &middot; Comments: <?= $tot['comm'] ?></p></section>
</div>
<section class="panel"><h2>Event participation and attendance</h2>
<?php if (!$events): ?><p class="muted">No published events yet.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Event</th><th>Date</th><th>Registered</th><th>Cancelled</th><th>Attended</th><th>Attendance</th></tr></thead><tbody>
<?php foreach ($events as $ev): $pct = $ev['regs'] ? round(100 * $ev['att'] / $ev['regs']) : 0; ?>
<tr><td><a href="events.php?attendees=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a></td><td><?= e(fmt_date($ev['event_date'], 'd M Y')) ?></td><td><?= (int)$ev['regs'] ?><?= (int)$ev['capacity'] ? ' / ' . (int)$ev['capacity'] : '' ?></td><td><?= (int)$ev['cancelled'] ?></td><td><?= (int)$ev['att'] ?></td>
  <td style="min-width:140px"><div class="progress" role="img" aria-label="<?= $pct ?>% attendance"><div style="width:<?= $pct ?>%"></div></div><span class="hint"><?= $pct ?>%</span></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<div class="two-col">
<section class="panel"><h2>Resource activity</h2>
  <?php if (!$topRes): ?><p class="muted">No resources yet.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Most used resources</th><th>Views</th><th>Downloads</th></tr></thead><tbody><?php foreach ($topRes as $r): ?><tr><td><?= e($r['title']) ?></td><td><?= (int)$r['views'] ?></td><td><?= (int)$r['downloads'] ?></td></tr><?php endforeach; ?></tbody></table></div>
  <h3 style="margin-top:16px">By type</h3><ul class="list"><?php foreach ($byType as $t): ?><li><span><?= e(RESOURCE_TYPES[$t['type']]) ?></span><span><?= (int)$t['n'] ?> item(s), <?= (int)$t['v'] ?> views, <?= (int)$t['d'] ?> downloads</span></li><?php endforeach; ?></ul><?php endif; ?></section>
<section class="panel"><h2>Members</h2>
  <h3>Most active contributors</h3><ul class="list"><?php foreach ($topUsers as $u): ?><li><span><?= e($u['full_name']) ?></span><?= badge((int)$u['n'] . ' posts/comments', 'grey') ?></li><?php endforeach; ?></ul>
  <h3 style="margin-top:16px">Accounts by status</h3><ul class="list"><?php foreach ($userStat as $u): ?><li><span><?= e(ucfirst($u['status'])) ?></span><strong><?= (int)$u['n'] ?></strong></li><?php endforeach; ?></ul></section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
