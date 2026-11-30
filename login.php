<?php
// login.php - Assignment 1 login kept; adds rate limiting, account status check, last_login and role-based redirect
require_once 'config.php';

if (is_logged_in()) { header('Location: dashboard.php'); exit; }

$errors = [];
$email = '';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Invalid form submission. Please try again.';
    } else {
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            $errors[] = 'Please enter your email and password.';
        } elseif (login_blocked($email)) {
            $errors[] = 'Too many failed attempts. Please wait ' . LOGIN_WINDOW_MIN . ' minutes and try again.';
        } else {
            $stmt = db()->prepare('SELECT id, full_name, password_hash, role, status FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                if ($user['status'] !== 'active') {
                    // shown only AFTER a correct password, so it does not reveal whether an email exists
                    $errors[] = 'This account is ' . $user['status'] . '. Please contact an administrator.';
                    log_activity('login_blocked', 'Login refused: account ' . $user['status'], (int)$user['id']);
                } else {
                    session_regenerate_id(true);           // prevents session fixation
                    $_SESSION['user_id']   = (int)$user['id'];
                    $_SESSION['user_name'] = $user['full_name'];
                    login_cleared($email);

                    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                        $up = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                        $up->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                    }
                    db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
                    log_activity('login', 'Logged in', (int)$user['id']);

                    header('Location: ' . ($user['role'] === 'admin' ? 'admin/index.php' : 'dashboard.php'));
                    exit;
                }
            } else {
                login_failed($email);
                $errors[] = 'Incorrect email or password.';  // same message for both cases
            }
        }
    }
}

$pageTitle = 'Login';
require 'includes/header.php';
?>
<div class="card">
    <h2>Login</h2>
    <?php if ($flash): ?><div class="alert alert-success" role="status"><?= e($flash) ?></div><?php endif; ?>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error" role="alert"><?= e($err) ?></div>
    <?php endforeach; ?>
    <form method="post" action="login.php" novalidate>
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>

        <button type="submit" class="btn">Login</button>
    </form>
    <p class="small">No account yet? <a href="signup.php">Sign up</a></p>
</div>
<?php require 'includes/footer.php'; ?>
