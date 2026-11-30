<?php
// signup.php - registration (Assignment 1 logic kept; adds phone, terms, stronger password rule, profile row, welcome notification)
require_once 'config.php';

if (is_logged_in()) { header('Location: dashboard.php'); exit; }

$errors = [];
$name = $email = $phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors[] = 'Invalid form submission. Please try again.';
    } else {
        $name     = trim($_POST['full_name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $phone    = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';
        $terms    = !empty($_POST['terms']);

        if ($name === '' || mb_strlen($name) > 100)          $errors[] = 'Please enter your full name (max 100 characters).';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) $errors[] = 'Please enter a valid email address.';
        if (!valid_phone($phone))                            $errors[] = 'Phone number may only contain digits, spaces, "-" and a leading "+".';
        foreach (password_errors($password) as $pe)          $errors[] = $pe;
        if ($password !== $confirm)                          $errors[] = 'Passwords do not match.';
        if (!$terms)                                         $errors[] = 'You must accept the community guidelines to register.';

        if (!$errors) {
            $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = 'An account with that email already exists.';
            } else {
                try {
                    $pdo = db();
                    $pdo->beginTransaction();
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $ins = $pdo->prepare('INSERT INTO users (full_name, email, phone, password_hash) VALUES (?, ?, ?, ?)');
                    $ins->execute([$name, $email, $phone !== '' ? $phone : null, $hash]);
                    $uid = (int)$pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$uid]);
                    $pdo->commit();
                    notify($uid, 'Welcome to ' . ORG_NAME . '!', 'Your account is ready. Complete your profile and browse upcoming events.', 'profile.php');
                    log_activity('register', 'New member registered', $uid);
                    $_SESSION['flash'] = 'Account created successfully. Please log in.';
                    header('Location: login.php');
                    exit;
                } catch (PDOException $ex) {
                    if (db()->inTransaction()) { db()->rollBack(); }
                    error_log('Signup failed: ' . $ex->getMessage());
                    $errors[] = ($ex->getCode() === '23000') ? 'An account with that email already exists.' : 'Sorry, we could not create your account. Please try again.';
                }
            }
        }
    }
}

$pageTitle = 'Sign Up';
require 'includes/header.php';
?>
<div class="card">
    <h2>Create Account</h2>
    <p class="muted">Join the <?= e(ORG_NAME) ?> community.</p>
    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error" role="alert"><?= e($err) ?></div>
    <?php endforeach; ?>
    <form method="post" action="signup.php" novalidate>
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" value="<?= e($name) ?>" maxlength="100" autocomplete="name" required>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="150" autocomplete="email" required>

        <label for="phone">Phone number <span class="opt">(optional)</span></label>
        <input type="tel" id="phone" name="phone" value="<?= e($phone) ?>" maxlength="20" autocomplete="tel">

        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="new-password" required>
        <p class="hint" id="pwHint">At least 8 characters, with a letter and a number.</p>

        <label for="confirm_password">Confirm password</label>
        <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>

        <label class="check"><input type="checkbox" name="terms" value="1" required>
            <span>I agree to be respectful to other members and follow the community guidelines.</span></label>

        <button type="submit" class="btn">Sign Up</button>
    </form>
    <p class="small">Already registered? <a href="login.php">Login here</a></p>
</div>
<?php require 'includes/footer.php'; ?>
