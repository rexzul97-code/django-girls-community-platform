<?php
require_once 'config.php';

if (is_logged_in()) { log_activity('logout', 'Logged out'); }
$_SESSION = [];                                   // clear session data
if (ini_get('session.use_cookies')) {             // delete the session cookie
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();                                // destroy the session on the server
header('Cache-Control: no-store');

header('Location: login.php');
exit;
