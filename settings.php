<?php
// settings.php - change password (requires the current password).
require_once 'config.php';
$me = require_login();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $errors[] = 'Invalid form submission. Please try again.'; }
    else {
        $cur = $_POST['current_password'] ?? ''; $new = $_POST['new_password'] ?? '';
        $hash = q_val('SELECT password_hash FROM users WHERE id = ?', [$me['id']]);
        if (!password_verify($cur, (string)$hash))       $errors[] = 'Your current password is incorrect.';
        foreach (password_errors($new) as $pe)           $errors[] = $pe;
        if ($new !== ($_POST['confirm_password'] ?? '')) $errors[] = 'New passwords do not match.';
        if (!$errors) {
            q_run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            session_regenerate_id(true);
            log_activity('password_change', 'Changed password');
            notify((int)$me['id'], 'Password changed', 'Your password was changed. If this was not you, contact an administrator.');
            flash('Password updated.'); redirect('settings.php');
        }
    }
}
$pageTitle = 'Settings'; $layout = 'app'; $active = 'settings';
require 'includes/header.php';
?>
<div class="page-head"><div><h1>Account settings</h1></div></div>
<div class="two-col">
<section class="panel"><h2>Change password</h2>
<?php foreach ($errors as $err): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" novalidate><?= csrf_field() ?>
    <label for="current_password">Current password</label><input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
    <label for="new_password">New password</label><input type="password" id="new_password" name="new_password" autocomplete="new-password" required>
    <p class="hint">At least 8 characters, with a letter and a number.</p>
    <label for="confirm_password">Confirm new password</label><input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
    <button class="btn" type="submit">Update password</button>
</form></section>
<section class="panel"><h2>Account</h2>
<dl class="kv"><dt>Name</dt><dd><?= e($me['full_name']) ?></dd><dt>Email</dt><dd><?= e($me['email']) ?></dd>
<dt>Role</dt><dd><?= $me['role'] === 'admin' ? 'Administrator' : ($me['is_mentor'] ? 'Member (mentor)' : 'Member') ?></dd>
<dt>Status</dt><dd><?= e(ucfirst($me['status'])) ?></dd><dt>Member since</dt><dd><?= e(fmt_date($me['created_at'], 'd M Y')) ?></dd></dl>
<a class="btn btn-outline btn-sm" href="edit-profile.php">Edit profile details</a></section>
</div>
<?php require 'includes/footer.php'; ?>
