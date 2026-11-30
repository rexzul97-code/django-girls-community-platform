<?php
// setup-admin.php - ONE-TIME page to create the first administrator in the browser.
// It refuses to work as soon as ANY administrator exists. Delete this file after use.
require_once 'config.php';

$hasAdmin = (int)q_val("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0;
$errors = []; $done = false; $name = $email = '';

if (!$hasAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { $errors[] = 'Invalid form submission. Please try again.'; }
    else {
        $name = trim($_POST['full_name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
        $pw = $_POST['password'] ?? '';
        if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Enter a full name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
        foreach (password_errors($pw) as $pe) $errors[] = $pe;
        if ($pw !== ($_POST['confirm_password'] ?? '')) $errors[] = 'Passwords do not match.';
        if (!$errors && q_one('SELECT id FROM users WHERE email = ?', [$email])) $errors[] = 'That email is already registered. Use tools/create_admin.php to promote it.';
        if (!$errors) {
            db()->beginTransaction();
            q_run("INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?,?,?,'admin','active')", [$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
            q_run('INSERT INTO profiles (user_id) VALUES (?)', [db()->lastInsertId()]);
            db()->commit();
            $done = true; $hasAdmin = true;
        }
    }
}
$pageTitle = 'First administrator';
require 'includes/header.php';
?>
<div class="card">
<h2>First administrator setup</h2>
<?php if ($done): ?>
    <div class="alert alert-success">Administrator created. <strong>Now delete setup-admin.php</strong> from the project folder, then <a href="login.php">log in</a>.</div>
<?php elseif ($hasAdmin): ?>
    <div class="alert alert-info">An administrator already exists, so this page is disabled. You can delete this file.</div>
<?php else: ?>
    <p class="muted">No administrator exists yet. Create one below.</p>
    <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" novalidate><?= csrf_field() ?>
        <label for="full_name">Full name</label><input id="full_name" name="full_name" value="<?= e($name) ?>" required>
        <label for="email">Email</label><input type="email" id="email" name="email" value="<?= e($email) ?>" required>
        <label for="password">Password</label><input type="password" id="password" name="password" autocomplete="new-password" required>
        <label for="confirm_password">Confirm password</label><input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
        <button class="btn" type="submit">Create administrator</button>
    </form>
<?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>
