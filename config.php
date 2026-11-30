<?php
// ============================================================================
// config.php  -  ORIGINAL Assignment 1 file, extended for the Final Project.
// Everything that was here in Assignment 1 is still here (DB settings, footer
// constants, secure session, db(), e(), CSRF helpers, is_logged_in()).
// New in the Final Project are marked with "NEW".
// ============================================================================

// ---------- NEW: optional local override (used when hosting online) ----------
// On a web host, copy config.local.example.php to config.local.php and put the host's
// database details there. config.local.php is ignored by Git, so no password is committed.
if (is_file(__DIR__ . '/config.local.php')) { require __DIR__ . '/config.local.php'; }

// ---------- Database settings (XAMPP defaults) ----------
if (!defined('DB_HOST')) define('DB_HOST', 'localhost');
if (!defined('DB_NAME')) define('DB_NAME', 'auth_system');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', '');

// ---------- Footer details: EDIT THESE ----------
define('STUDENT_FIRST', 'Joshua Osangie');
define('STUDENT_LAST',  'Kamara');
define('STUDENT_PROGRAM', 'BIT');
define('STUDENT_SEMESTER', 'Semester 05');
define('STUDENT_ID', '905004108');
define('COPYRIGHT_YEAR', '2026');

// ---------- NEW: organisation + application settings ----------
define('ORG_NAME', 'Django Girls');
if (!defined('APP_ENV')) define('APP_ENV', 'development');   // config.local.php sets 'production' when hosting
define('MAX_IMAGE_BYTES',    2 * 1024 * 1024);   // 2 MB for photos / event images
define('MAX_RESOURCE_BYTES', 10 * 1024 * 1024);  // 10 MB for learning materials
define('LOGIN_MAX_ATTEMPTS', 5);             // failed logins allowed ...
define('LOGIN_WINDOW_MIN',   15);            // ... within this many minutes

date_default_timezone_set('Africa/Freetown');

// NEW: never show technical errors to visitors; log them instead
ini_set('display_errors', APP_ENV === 'development' ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// NEW: BASE_URL lets links work whether the site is in /htdocs/mysite/ or at the web root
if (!defined('BASE_URL')) {
    $docRoot = rtrim(str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    $appRoot = rtrim(str_replace('\\', '/', __DIR__), '/');
    define('BASE_URL', ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) ? substr($appRoot, strlen($docRoot)) : '');
}

// ---------- Secure session ----------
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    ini_set('session.use_strict_mode', '1');         // NEW: refuse unknown session ids
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,                      // NEW: Secure flag when on HTTPS
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ---------- PDO connection ----------
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $ex) {                  // NEW: hide credentials/stack trace
            error_log('DB connection failed: ' . $ex->getMessage());
            http_response_code(500);
            exit('The service is temporarily unavailable. Please check the database settings in config.php.');
        }
    }
    return $pdo;
}

// ---------- Helpers ----------
function e(?string $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): bool {
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && is_string($_POST['csrf'])
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

function is_logged_in(): bool { return !empty($_SESSION['user_id']); }

// NEW: all the other helper functions live in includes/functions.php
require_once __DIR__ . '/includes/functions.php';
