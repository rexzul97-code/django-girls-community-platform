<?php
// admin/users.php - member management: search, filter, edit details, change status / role / mentor flag.
// Every state-changing action: POST + CSRF + admin role verified on the server. Admins cannot change their OWN role or status.
require_once __DIR__ . '/../config.php';
$me = admin_page('Manage Members', 'admin-users');
$myId = (int)$me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_csrf('admin/users.php');
    $uid = int_param('user_id', 'POST'); $action = $_POST['action'] ?? '';
    $target = q_one('SELECT id, full_name, role, status, is_mentor FROM users WHERE id = ?', [$uid]);
    if (!$target) { flash('Member not found.', 'error'); }
    elseif ($uid === $myId && in_array($action, ['set_status', 'set_role'], true)) { flash('You cannot change your own role or status.', 'error'); }
    elseif ($action === 'set_status' && in_array($_POST['status'] ?? '', ['active', 'suspended', 'inactive'], true)) {
        q_run('UPDATE users SET status = ? WHERE id = ?', [$_POST['status'], $uid]);
        log_activity('admin_status', $target['full_name'] . ' set to ' . $_POST['status']); flash($target['full_name'] . ' is now ' . $_POST['status'] . '.');
    } elseif ($action === 'set_role' && in_array($_POST['role'] ?? '', ['member', 'admin'], true)) {
        q_run('UPDATE users SET role = ? WHERE id = ?', [$_POST['role'], $uid]);
        log_activity('admin_role', $target['full_name'] . ' role set to ' . $_POST['role']); flash($target['full_name'] . ' is now a ' . $_POST['role'] . '.');
    } elseif ($action === 'set_mentor') {
        $v = !empty($_POST['is_mentor']) ? 1 : 0;
        q_run('UPDATE users SET is_mentor = ? WHERE id = ?', [$v, $uid]);
        if ($v) notify($uid, 'You are now a mentor', 'An administrator made you a mentor. New members can now request your guidance.', 'mentorship.php');
        log_activity('admin_mentor', $target['full_name'] . ($v ? ' made mentor' : ' removed as mentor')); flash('Mentor status updated.');
    } elseif ($action === 'edit') {
        $name = clean_line($_POST['full_name'] ?? '', 100); $phone = trim($_POST['phone'] ?? '');
        if ($name === '' || !valid_phone($phone)) flash('Enter a valid name and phone number.', 'error');
        else { q_run('UPDATE users SET full_name = ?, phone = ? WHERE id = ?', [$name, $phone !== '' ? $phone : null, $uid]); log_activity('admin_edit_user', 'Edited member #' . $uid); flash('Member details updated.'); }
    } else { flash('Invalid action.', 'error'); }
    redirect('admin/users.php' . (!empty($_POST['return']) && preg_match('/^[A-Za-z0-9=&_%.+-]*$/', $_POST['return']) ? '?' . $_POST['return'] : ''));
}

$q = trim($_GET['q'] ?? ''); $role = in_array($_GET['role'] ?? '', ['member', 'admin'], true) ? $_GET['role'] : '';
$status = in_array($_GET['status'] ?? '', ['active', 'suspended', 'inactive'], true) ? $_GET['status'] : ''; $mentor = ($_GET['mentor'] ?? '') === '1';
$where = ['1=1']; $params = [];
if ($q !== '')      { $where[] = '(u.full_name LIKE ? OR u.email LIKE ?)'; $l = '%' . like_escape($q) . '%'; array_push($params, $l, $l); }
if ($role)          { $where[] = 'u.role = ?'; $params[] = $role; }
if ($status)        { $where[] = 'u.status = ?'; $params[] = $status; }
if ($mentor)        { $where[] = 'u.is_mentor = 1'; }
$w = implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) FROM users u WHERE $w", $params);
[$off, $pages, $page] = paginate($total, 12);
$users = q_all("SELECT u.*, p.photo FROM users u LEFT JOIN profiles p ON p.user_id = u.id WHERE $w ORDER BY u.id DESC LIMIT 12 OFFSET " . (int)$off, $params);
$ret = http_build_query(array_filter(['q' => $q, 'role' => $role, 'status' => $status, 'mentor' => $mentor ? '1' : '', 'page' => $page > 1 ? $page : '']));

if (($_GET['export'] ?? '') === 'csv') {
    $all = q_all("SELECT u.id, u.full_name, u.email, u.phone, u.role, u.status, u.is_mentor, u.created_at, u.last_login FROM users u WHERE $w ORDER BY u.id", $params);
    csv_download('members.csv', ['ID', 'Name', 'Email', 'Phone', 'Role', 'Status', 'Mentor', 'Joined', 'Last login'], array_map('array_values', $all));
}
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h1>Members</h1><p><?= $total ?> member(s) found</p></div><a class="btn btn-sm btn-outline" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>">Export CSV</a></div>
<form class="filters" method="get">
  <div><label for="q">Search name or email</label><input id="q" name="q" value="<?= e($q) ?>"></div>
  <div><label for="role">Role</label><select id="role" name="role"><option value="">Any</option><option value="member" <?= $role === 'member' ? 'selected' : '' ?>>Member</option><option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Administrator</option></select></div>
  <div><label for="status">Status</label><select id="status" name="status"><option value="">Any</option><?php foreach (['active', 'suspended', 'inactive'] as $st): ?><option <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select></div>
  <div><label for="mentor">Mentors</label><select id="mentor" name="mentor"><option value="">All</option><option value="1" <?= $mentor ? 'selected' : '' ?>>Mentors only</option></select></div>
  <button class="btn" type="submit" data-keep="1">Filter</button></form>
<?php if (!$users): ?><div class="empty"><h3>No members match</h3></div><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Member</th><th>Role</th><th>Status</th><th>Joined / last login</th><th>Manage</th></tr></thead><tbody>
<?php foreach ($users as $u): $self = (int)$u['id'] === $myId; ?>
<tr><td><div style="display:flex;gap:10px;align-items:center"><?= avatar($u['full_name'], $u['photo']) ?><div><a href="../profile.php?id=<?= (int)$u['id'] ?>"><strong><?= e($u['full_name']) ?></strong></a><div class="hint"><?= e($u['email']) ?><?= $u['phone'] ? ' &middot; ' . e($u['phone']) : '' ?></div></div></div></td>
  <td><?= badge($u['role'] === 'admin' ? 'Administrator' : 'Member', $u['role'] === 'admin' ? 'blue' : 'grey') ?> <?= $u['is_mentor'] ? badge('Mentor', 'green') : '' ?></td>
  <td><?= badge(ucfirst($u['status']), $u['status'] === 'active' ? 'green' : ($u['status'] === 'suspended' ? 'red' : 'amber')) ?></td>
  <td><?= e(fmt_date($u['created_at'], 'd M Y')) ?><div class="hint"><?= $u['last_login'] ? e(time_ago($u['last_login'])) : 'never logged in' ?></div></td>
  <td>
    <?php if ($self): ?><span class="hint">This is you</span><?php else: ?>
    <form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="return" value="<?= e($ret) ?>">
      <label class="hint" for="st<?= (int)$u['id'] ?>" style="margin:0">Status</label>
      <select id="st<?= (int)$u['id'] ?>" name="status" style="width:auto"><?php foreach (['active', 'suspended', 'inactive'] as $st): ?><option <?= $u['status'] === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm" name="action" value="set_status" type="submit" data-keep="1">Set</button></form>
    <form method="post" class="actions" data-confirm="Change this member's role?"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="return" value="<?= e($ret) ?>">
      <label class="hint" for="rl<?= (int)$u['id'] ?>" style="margin:0">Role</label>
      <select id="rl<?= (int)$u['id'] ?>" name="role" style="width:auto"><option value="member" <?= $u['role'] === 'member' ? 'selected' : '' ?>>member</option><option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>admin</option></select>
      <button class="btn btn-sm" name="action" value="set_role" type="submit" data-keep="1">Set</button></form>
    <?php endif; ?>
    <form method="post" class="actions"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="return" value="<?= e($ret) ?>"><input type="hidden" name="action" value="set_mentor">
      <label class="check" style="margin:0"><input type="checkbox" name="is_mentor" value="1" <?= $u['is_mentor'] ? 'checked' : '' ?>> Mentor</label><button class="btn btn-sm btn-outline" type="submit" data-keep="1">Save</button></form>
    <details class="edit"><summary>Edit details</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="return" value="<?= e($ret) ?>"><input type="hidden" name="action" value="edit">
      <label for="n<?= (int)$u['id'] ?>" class="hint">Full name</label><input id="n<?= (int)$u['id'] ?>" name="full_name" value="<?= e($u['full_name']) ?>" maxlength="100">
      <label for="p<?= (int)$u['id'] ?>" class="hint">Phone</label><input id="p<?= (int)$u['id'] ?>" name="phone" value="<?= e($u['phone']) ?>" maxlength="20"><button class="btn btn-sm" type="submit">Save</button></form></details>
  </td></tr>
<?php endforeach; ?></tbody></table></div>
<?= pagination_html($pages, $page) ?><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
