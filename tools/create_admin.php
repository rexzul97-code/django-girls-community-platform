<?php
// tools/create_admin.php - safe way to create (or promote) the FIRST administrator from the command line.
// Usage (XAMPP on Windows):  C:\xampp\php\php.exe tools\create_admin.php "Full Name" you@example.com
// The password is typed when asked, so no credentials are ever stored in source code.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Command line only.'); }
require __DIR__ . '/../config.php';

$name  = $argv[1] ?? '';
$email = strtolower(trim($argv[2] ?? ''));
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { exit("Usage: php tools/create_admin.php \"Full Name\" email@example.com\n"); }
$pw = $argv[3] ?? '';
if ($pw === '') { echo 'Password (min 8 chars, letter + number): '; $pw = trim((string)fgets(STDIN)); }
if ($errs = password_errors($pw)) { exit(implode("\n", $errs) . "\n"); }

$ex = q_one('SELECT id FROM users WHERE email = ?', [$email]);
if ($ex) {
    q_run("UPDATE users SET role='admin', status='active', password_hash=? WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), $ex['id']]);
    echo "Existing user promoted to administrator and password reset.\n";
} else {
    db()->beginTransaction();
    q_run("INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?,?,?,'admin','active')", [$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
    q_run('INSERT INTO profiles (user_id) VALUES (?)', [db()->lastInsertId()]);
    db()->commit();
    echo "Administrator created.\n";
}
