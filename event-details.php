<?php
// event-details.php - one event; also handles Register / Cancel (POST).
require_once 'config.php';
$me = require_login(); $uid = (int)$me['id'];
$id = int_param('id');

$loadEvent = fn() => q_one("SELECT e.*, u.full_name AS organiser FROM events e LEFT JOIN users u ON u.id = e.created_by WHERE e.id = ? AND e.status IN ('published','cancelled')", [$id]);
$ev = $loadEvent();
if (!$ev) {
    http_response_code(404); $pageTitle = 'Event not found'; $layout = 'app'; $active = 'events';
    require 'includes/header.php'; echo '<div class="empty"><h2>Event not found</h2><a class="btn" href="events.php">Back to events</a></div>'; require 'includes/footer.php'; exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('event-details.php?id=' . $id);
    $action = $_POST['action'] ?? '';
    $pdo = db();
    $pdo->beginTransaction();
    $row = q_one("SELECT * FROM events WHERE id = ? AND status IN ('published','cancelled') FOR UPDATE", [$id]);   // lock row: no overbooking
    $existing = q_one('SELECT * FROM event_registrations WHERE event_id = ? AND user_id = ?', [$id, $uid]);
    $msg = null; $type = 'success';
    if ($action === 'register') {
        $state = event_state($row, event_registered_count($id));
        if ($existing && $existing['status'] === 'registered')  { $msg = 'You are already registered for this event.'; $type = 'error'; }
        elseif ($state !== 'open') {
            $msg = ['cancelled' => 'This event has been cancelled.', 'past' => 'This event has already taken place.',
                    'closed' => 'Registration for this event has closed.', 'full' => 'Sorry, this event is full.'][$state]; $type = 'error';
        } else {
            if ($existing) { q_run("UPDATE event_registrations SET status='registered', attended=0, registered_at=NOW() WHERE id = ?", [$existing['id']]); }
            else           { q_run("INSERT INTO event_registrations (event_id, user_id) VALUES (?, ?)", [$id, $uid]); }
            $msg = 'You are registered for "' . $row['title'] . '".';
        }
    } elseif ($action === 'cancel') {
        if (!$existing || $existing['status'] !== 'registered') { $msg = 'You do not have an active registration.'; $type = 'error'; }
        elseif (strtotime($row['event_date'] . ' ' . $row['start_time']) < time()) { $msg = 'The event has started, so the registration can no longer be cancelled.'; $type = 'error'; }
        else { q_run("UPDATE event_registrations SET status='cancelled' WHERE id = ?", [$existing['id']]); $msg = 'Your registration was cancelled.'; }
    }
    $pdo->commit();
    if ($msg && $type === 'success') {
        $isReg = $action === 'register';
        notify($uid, $isReg ? 'Event registration confirmed' : 'Event registration cancelled', $row['title'] . ' on ' . fmt_date($row['event_date'], 'd M Y'), 'event-details.php?id=' . $id);
        log_activity($isReg ? 'event_register' : 'event_cancel', ($isReg ? 'Registered for ' : 'Cancelled registration for ') . $row['title']);
    }
    if ($msg) flash($msg, $type);
    redirect('event-details.php?id=' . $id);
}

$regs = event_registered_count($id);
$state = event_state($ev, $regs);
$mine = q_one('SELECT * FROM event_registrations WHERE event_id = ? AND user_id = ?', [$id, $uid]);
$isReg = $mine && $mine['status'] === 'registered';
$canCancel = $isReg && strtotime($ev['event_date'] . ' ' . $ev['start_time']) > time();

$pageTitle = $ev['title']; $layout = 'app'; $active = 'events';
require 'includes/header.php';
?>
<p><a href="events.php">&larr; All events</a></p>
<?php if ($ev['image']): ?><div class="detail-hero" role="img" aria-label="<?= e($ev['title']) ?>" style="background-image:url('<?= e(url('uploads/' . $ev['image'])) ?>')"></div><?php endif; ?>
<div class="page-head"><div><h1><?= e($ev['title']) ?></h1>
    <p><?= badge($ev['category'], 'blue') ?> <?= $state === 'open' ? badge('Open for registration', 'green') : badge(['cancelled' => 'Cancelled', 'past' => 'Ended', 'closed' => 'Registration closed', 'full' => 'Full'][$state], $state === 'cancelled' ? 'red' : 'amber') ?>
    <?= $isReg ? badge('You are registered', 'green') : '' ?></p></div></div>
<div class="dash-grid">
<section class="panel"><h2>About this event</h2><p class="post-body"><?= text_block($ev['description']) ?></p></section>
<section class="panel">
    <h3>Details</h3>
    <dl class="kv">
        <dt>Date</dt><dd><?= e(fmt_date($ev['event_date'], 'l, d F Y')) ?></dd>
        <dt>Time</dt><dd><?= e(fmt_time($ev['start_time'])) ?> - <?= e(fmt_time($ev['end_time'])) ?></dd>
        <dt>Venue</dt><dd><?= e($ev['venue']) ?></dd>
        <dt>Organiser</dt><dd><?= e($ev['organiser'] ?? ORG_NAME) ?></dd>
        <dt>Deadline</dt><dd><?= $ev['registration_deadline'] ? e(date('d M Y, H:i', strtotime($ev['registration_deadline']))) : 'None' ?></dd>
        <dt>Places</dt><dd><?= (int)$ev['capacity'] > 0 ? $regs . ' of ' . (int)$ev['capacity'] . ' taken' : $regs . ' registered (no limit)' ?></dd>
        <?php if ($isReg): ?><dt>My attendance</dt><dd><?= $mine['attended'] ? badge('Attended', 'green') : badge($state === 'past' ? 'Not recorded' : 'Not yet', 'grey') ?></dd><?php endif; ?>
    </dl>
    <?php if (!$isReg && $state === 'open'): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="register"><button class="btn" type="submit">Register for this event</button></form>
    <?php elseif ($canCancel): ?>
        <form method="post" data-confirm="Cancel your registration for this event?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-danger" type="submit">Cancel my registration</button></form>
    <?php elseif (!$isReg): ?><p class="alert alert-info">Registration is not available for this event.</p><?php endif; ?>
</section>
</div>
<?php require 'includes/footer.php'; ?>
