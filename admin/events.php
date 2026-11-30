<?php
// admin/events.php - create / edit / delete / publish events, view registrations and record attendance.
require_once __DIR__ . '/../config.php';
$me = admin_page('Manage Events', 'admin-events');
$myId = (int)$me['id'];

/** Validates the event form. Returns [cleanData, errors]. */
function event_input(): array {
    $d = ['title' => clean_line($_POST['title'] ?? '', 150), 'description' => trim($_POST['description'] ?? ''),
          'event_date' => $_POST['event_date'] ?? '', 'start_time' => $_POST['start_time'] ?? '', 'end_time' => $_POST['end_time'] ?? '',
          'venue' => clean_line($_POST['venue'] ?? '', 200), 'category' => $_POST['category'] ?? '',
          'registration_deadline' => trim($_POST['registration_deadline'] ?? ''), 'capacity' => int_param('capacity', 'POST')];
    $err = [];
    if (mb_strlen($d['title']) < 3)            $err[] = 'Title is required (at least 3 characters).';
    if (mb_strlen($d['description']) < 10)     $err[] = 'Description is required (at least 10 characters).';
    $dt = DateTime::createFromFormat('Y-m-d', $d['event_date']);
    if (!$dt || $dt->format('Y-m-d') !== $d['event_date']) $err[] = 'Enter a valid event date.';
    foreach (['start_time', 'end_time'] as $k) { if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $d[$k])) $err[] = 'Enter a valid ' . str_replace('_', ' ', $k) . '.'; }
    if (!$err && $d['end_time'] <= $d['start_time']) $err[] = 'The end time must be after the start time.';
    if ($d['venue'] === '')                    $err[] = 'Venue or online location is required.';
    if (!in_array($d['category'], EVENT_CATEGORIES, true)) $err[] = 'Choose a category.';
    if ($d['capacity'] > 100000)               $err[] = 'Capacity is too large.';
    if ($d['registration_deadline'] !== '') {
        $dl = DateTime::createFromFormat('Y-m-d\TH:i', $d['registration_deadline']);
        if (!$dl) $err[] = 'Enter a valid registration deadline.';
        else { $d['registration_deadline'] = $dl->format('Y-m-d H:i:00');
               if (!$err && strtotime($d['registration_deadline']) > strtotime($d['event_date'] . ' ' . $d['start_time'])) $err[] = 'The deadline must be before the event starts.'; }
    } else { $d['registration_deadline'] = null; }
    return [$d, $err];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? ''; $eid = int_param('event_id', 'POST');
    if (!csrf_check()) { flash('Invalid form submission. Please try again.', 'error'); redirect('admin/events.php'); }

    if ($action === 'save') {
        [$d, $errs] = event_input();
        $old = $eid ? q_one('SELECT * FROM events WHERE id = ?', [$eid]) : null;
        $img = null; $imgErr = null;
        if (!$errs && isset($_FILES['image'])) { [$img, $imgErr] = save_upload($_FILES['image'], 'events', IMAGE_TYPES, MAX_IMAGE_BYTES); if ($imgErr) $errs[] = $imgErr; }
        if ($eid && !$old) $errs[] = 'Event not found.';
        if ($errs) { $_SESSION['event_form'] = ['errors' => $errs, 'data' => $d, 'id' => $eid]; if ($img) delete_upload($img); redirect('admin/events.php?' . ($eid ? 'edit=' . $eid : 'action=new')); }
        $status = ($_POST['status'] ?? 'draft'); if (!in_array($status, ['draft', 'published', 'cancelled'], true)) $status = 'draft';
        if ($eid) {
            $image = $img ?: ($old['image']); if ($img && $old['image']) delete_upload($old['image']);
            if (!empty($_POST['remove_image']) && !$img) { delete_upload($old['image']); $image = null; }
            q_run('UPDATE events SET title=?, description=?, image=?, event_date=?, start_time=?, end_time=?, venue=?, category=?, registration_deadline=?, capacity=?, status=? WHERE id=?',
                  [$d['title'], $d['description'], $image, $d['event_date'], $d['start_time'], $d['end_time'], $d['venue'], $d['category'], $d['registration_deadline'], $d['capacity'], $status, $eid]);
            $changed = $old['event_date'] !== $d['event_date'] || substr($old['start_time'], 0, 5) !== $d['start_time'] || $old['venue'] !== $d['venue'] || $old['title'] !== $d['title'];
            foreach (q_all("SELECT user_id FROM event_registrations WHERE event_id = ? AND status = 'registered'", [$eid]) as $r) {
                if ($status === 'cancelled' && $old['status'] !== 'cancelled') notify((int)$r['user_id'], 'Event cancelled', '"' . $d['title'] . '" has been cancelled.', 'event-details.php?id=' . $eid);
                elseif ($status === 'published' && $changed) notify((int)$r['user_id'], 'Event updated', '"' . $d['title'] . '" details changed: ' . fmt_date($d['event_date'], 'd M Y') . ', ' . fmt_time($d['start_time']) . ', ' . $d['venue'], 'event-details.php?id=' . $eid);
            }
            if ($status === 'published' && $old['status'] === 'draft') notify_all('New event: ' . $d['title'], fmt_date($d['event_date'], 'd M Y') . ' at ' . $d['venue'], 'event-details.php?id=' . $eid);
            log_activity('admin_event_update', 'Updated event: ' . $d['title']); flash('Event updated.');
        } else {
            q_run('INSERT INTO events (title, description, image, event_date, start_time, end_time, venue, category, registration_deadline, capacity, status, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                  [$d['title'], $d['description'], $img, $d['event_date'], $d['start_time'], $d['end_time'], $d['venue'], $d['category'], $d['registration_deadline'], $d['capacity'], $status, $myId]);
            $eid = (int)db()->lastInsertId();
            if ($status === 'published') notify_all('New event: ' . $d['title'], fmt_date($d['event_date'], 'd M Y') . ' at ' . $d['venue'], 'event-details.php?id=' . $eid);
            log_activity('admin_event_create', 'Created event: ' . $d['title']); flash('Event created.');
        }
        unset($_SESSION['event_form']); redirect('admin/events.php');
    }
    if ($action === 'toggle') {
        $ev = q_one('SELECT title, status, event_date FROM events WHERE id = ?', [$eid]);
        if ($ev && $ev['status'] !== 'cancelled') {
            $new = $ev['status'] === 'published' ? 'draft' : 'published';
            q_run('UPDATE events SET status=? WHERE id=?', [$new, $eid]);
            if ($new === 'published') notify_all('New event: ' . $ev['title'], fmt_date($ev['event_date'], 'd M Y'), 'event-details.php?id=' . $eid);
            log_activity('admin_event_' . $new, ucfirst($new) . ' event: ' . $ev['title']); flash('Event is now ' . ($new === 'published' ? 'published' : 'unpublished (draft)') . '.');
        } else flash('Cancelled events cannot be published. Edit the event to change its status.', 'error');
        redirect('admin/events.php');
    }
    if ($action === 'delete') {
        $ev = q_one('SELECT title, image FROM events WHERE id = ?', [$eid]);
        if ($ev) { q_run('DELETE FROM events WHERE id = ?', [$eid]); delete_upload($ev['image']); log_activity('admin_event_delete', 'Deleted event: ' . $ev['title']); flash('Event deleted.'); }
        redirect('admin/events.php');
    }
    if ($action === 'attendance') {   // record attendance: checked boxes = attended
        $ev = q_one('SELECT id, title FROM events WHERE id = ?', [$eid]);
        if ($ev) {
            $present = array_map('intval', (array)($_POST['attended'] ?? []));
            foreach (q_all("SELECT user_id FROM event_registrations WHERE event_id = ? AND status = 'registered'", [$eid]) as $r) {
                q_run('UPDATE event_registrations SET attended = ? WHERE event_id = ? AND user_id = ?', [in_array((int)$r['user_id'], $present, true) ? 1 : 0, $eid, $r['user_id']]);
            }
            log_activity('admin_attendance', 'Recorded attendance: ' . $ev['title']); flash('Attendance saved.');
        }
        redirect('admin/events.php?attendees=' . $eid);
    }
    redirect('admin/events.php');
}

// ---------- attendee view ----------
if (isset($_GET['attendees'])) {
    $ev = q_one('SELECT * FROM events WHERE id = ?', [int_param('attendees')]);
    if (!$ev) { flash('Event not found.', 'error'); redirect('admin/events.php'); }
    $rows = q_all("SELECT r.user_id, r.status, r.attended, r.registered_at, u.full_name, u.email, u.phone FROM event_registrations r JOIN users u ON u.id = r.user_id WHERE r.event_id = ? ORDER BY r.status, u.full_name", [$ev['id']]);
    if (($_GET['export'] ?? '') === 'csv') csv_download('attendees-' . $ev['id'] . '.csv', ['Name', 'Email', 'Phone', 'Registration', 'Attended', 'Registered at'],
        array_map(fn($r) => [$r['full_name'], $r['email'], $r['phone'], $r['status'], $r['attended'] ? 'yes' : 'no', $r['registered_at']], $rows));
    $active_n = count(array_filter($rows, fn($r) => $r['status'] === 'registered')); $att = count(array_filter($rows, fn($r) => $r['status'] === 'registered' && $r['attended']));
    require __DIR__ . '/../includes/header.php'; ?>
<p><a href="events.php">&larr; All events</a></p>
<div class="page-head"><div><h1><?= e($ev['title']) ?></h1><p><?= e(fmt_date($ev['event_date'], 'd M Y')) ?> &middot; <?= $active_n ?> registered<?= (int)$ev['capacity'] ? ' of ' . (int)$ev['capacity'] : '' ?> &middot; <?= $att ?> attended (<?= $active_n ? round(100 * $att / $active_n) : 0 ?>%)</p></div>
  <a class="btn btn-sm btn-outline" href="?attendees=<?= (int)$ev['id'] ?>&amp;export=csv">Export CSV</a></div>
<?php if (!$rows): ?><div class="empty"><h3>No registrations yet</h3></div><?php else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="attendance"><input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
<div class="table-wrap"><table><thead><tr><th>Attended</th><th>Member</th><th>Contact</th><th>Registration</th><th>Registered on</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?php if ($r['status'] === 'registered'): ?><input type="checkbox" name="attended[]" value="<?= (int)$r['user_id'] ?>" <?= $r['attended'] ? 'checked' : '' ?> aria-label="Attended: <?= e($r['full_name']) ?>"><?php else: ?>-<?php endif; ?></td>
  <td><a href="../profile.php?id=<?= (int)$r['user_id'] ?>"><?= e($r['full_name']) ?></a></td><td><?= e($r['email']) ?><?= $r['phone'] ? '<br>' . e($r['phone']) : '' ?></td>
  <td><?= badge(ucfirst($r['status']), $r['status'] === 'registered' ? 'green' : 'grey') ?></td><td><?= e(fmt_date($r['registered_at'], 'd M Y H:i')) ?></td></tr><?php endforeach; ?></tbody></table></div>
<div class="actions"><button class="btn" type="submit">Save attendance</button></div></form><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; exit; }

// ---------- create / edit form ----------
$form = $_SESSION['event_form'] ?? null; unset($_SESSION['event_form']);
if (($_GET['action'] ?? '') === 'new' || isset($_GET['edit'])) {
    $editId = int_param('edit'); $ev = $editId ? q_one('SELECT * FROM events WHERE id = ?', [$editId]) : null;
    if ($editId && !$ev) { flash('Event not found.', 'error'); redirect('admin/events.php'); }
    $v = $ev ?: ['title' => '', 'description' => '', 'event_date' => '', 'start_time' => '', 'end_time' => '', 'venue' => '', 'category' => 'Workshop', 'registration_deadline' => null, 'capacity' => 0, 'status' => 'draft', 'image' => null];
    if ($form) $v = array_merge($v, $form['data']);
    $dl = $v['registration_deadline'] ? date('Y-m-d\TH:i', strtotime($v['registration_deadline'])) : '';
    require __DIR__ . '/../includes/header.php'; ?>
<p><a href="events.php">&larr; All events</a></p>
<div class="page-head"><div><h1><?= $ev ? 'Edit event' : 'New event' ?></h1></div></div>
<section class="panel">
<?php foreach (($form['errors'] ?? []) as $er): ?><div class="alert alert-error" role="alert"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data" novalidate><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="event_id" value="<?= (int)($ev['id'] ?? 0) ?>">
  <label for="title">Title</label><input id="title" name="title" value="<?= e($v['title']) ?>" maxlength="150" required>
  <label for="description">Description</label><textarea id="description" name="description" required><?= e($v['description']) ?></textarea>
  <div class="two-col">
    <div><label for="event_date">Date</label><input type="date" id="event_date" name="event_date" value="<?= e($v['event_date']) ?>" required></div>
    <div><label for="category">Category</label><select id="category" name="category"><?php foreach (EVENT_CATEGORIES as $c): ?><option <?= $v['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
    <div><label for="start_time">Start time</label><input type="time" id="start_time" name="start_time" value="<?= e(substr($v['start_time'], 0, 5)) ?>" required></div>
    <div><label for="end_time">End time</label><input type="time" id="end_time" name="end_time" value="<?= e(substr($v['end_time'], 0, 5)) ?>" required></div>
    <div><label for="venue">Venue or online link</label><input id="venue" name="venue" value="<?= e($v['venue']) ?>" maxlength="200" required></div>
    <div><label for="capacity">Capacity <span class="opt">(0 = unlimited)</span></label><input type="number" min="0" id="capacity" name="capacity" value="<?= (int)$v['capacity'] ?>"></div>
    <div><label for="registration_deadline">Registration deadline <span class="opt">(optional)</span></label><input type="datetime-local" id="registration_deadline" name="registration_deadline" value="<?= e($dl) ?>"></div>
    <div><label for="status">Status</label><select id="status" name="status"><?php foreach (['draft' => 'Draft (hidden)', 'published' => 'Published', 'cancelled' => 'Cancelled'] as $k => $l): ?><option value="<?= $k ?>" <?= $v['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  </div>
  <label for="image">Event image <span class="opt">(optional, JPG/PNG/WebP/GIF, max 2 MB)</span></label><input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
  <?php if (!empty($ev['image'])): ?><label class="check"><input type="checkbox" name="remove_image" value="1"> Remove current image</label><?php endif; ?>
  <div class="actions"><button class="btn" type="submit">Save event</button><a class="btn btn-outline" href="events.php">Cancel</a></div>
</form></section>
<?php require __DIR__ . '/../includes/footer.php'; exit; }

// ---------- list ----------
$status = in_array($_GET['status'] ?? '', ['draft', 'published', 'cancelled'], true) ? $_GET['status'] : '';
$events = q_all("SELECT e.*, (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='registered') AS regs,
                        (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id=e.id AND r.status='registered' AND r.attended=1) AS att
                 FROM events e " . ($status ? 'WHERE e.status = ?' : '') . ' ORDER BY e.event_date DESC, e.start_time', $status ? [$status] : []);
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Events &amp; workshops</h1><p><?= count($events) ?> event(s)</p></div><a class="btn btn-sm" href="?action=new"><?= icon('plus', 16) ?> New event</a></div>
<p class="actions"><?php foreach (['' => 'All', 'published' => 'Published', 'draft' => 'Drafts', 'cancelled' => 'Cancelled'] as $k => $l): ?><a class="btn btn-sm <?= $status === $k ? '' : 'btn-outline' ?>" href="?status=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></p>
<?php if (!$events): ?><div class="empty"><h3>No events yet</h3><p>Create your first event.</p><a class="btn" href="?action=new">New event</a></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Event</th><th>Date</th><th>Status</th><th>Registrations</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($events as $ev): ?>
<tr><td><strong><?= e($ev['title']) ?></strong><div class="hint"><?= e($ev['category']) ?> &middot; <?= e($ev['venue']) ?></div></td>
  <td><?= e(fmt_date($ev['event_date'], 'd M Y')) ?><div class="hint"><?= e(fmt_time($ev['start_time'])) ?> - <?= e(fmt_time($ev['end_time'])) ?></div></td>
  <td><?= badge(ucfirst($ev['status']), ['published' => 'green', 'draft' => 'grey', 'cancelled' => 'red'][$ev['status']]) ?></td>
  <td><?= (int)$ev['regs'] ?><?= (int)$ev['capacity'] ? ' / ' . (int)$ev['capacity'] : '' ?><div class="hint"><?= (int)$ev['att'] ?> attended</div></td>
  <td><div class="actions"><a class="btn btn-sm btn-outline" href="?attendees=<?= (int)$ev['id'] ?>">Attendees</a><a class="btn btn-sm btn-outline" href="?edit=<?= (int)$ev['id'] ?>">Edit</a>
    <?php if ($ev['status'] !== 'cancelled'): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>"><button class="btn btn-sm" type="submit" data-keep="1"><?= $ev['status'] === 'published' ? 'Unpublish' : 'Publish' ?></button></form><?php endif; ?>
    <form method="post" class="inline-form" data-confirm="Delete this event and all its registrations? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>"><button class="btn btn-sm btn-danger" type="submit" data-keep="1">Delete</button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
