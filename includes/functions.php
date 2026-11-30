<?php
// ============================================================================
// includes/functions.php - shared helper functions (NEW in Final Project)
// ============================================================================

// ---------- URLs, redirects, flash messages ----------
function url(string $path = ''): string { return BASE_URL . '/' . ltrim($path, '/'); }

function redirect(string $path): never {
    header('Location: ' . url($path));
    exit;
}

function flash(string $msg, string $type = 'success'): void {
    if ($type === 'success') { $_SESSION['flash'] = $msg; }          // same key as Assignment 1
    else                     { $_SESSION['flash_error'] = $msg; }
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Verify CSRF for any POST; stop with a friendly message if it fails. */
function require_post_csrf(string $backTo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect($backTo); }
    if (!csrf_check()) { flash('Invalid form submission. Please try again.', 'error'); redirect($backTo); }
}

// ---------- Current user, roles and access control ----------
function current_user(bool $refresh = false): ?array {
    static $user = false;
    if ($user === false || $refresh) {
        if (!is_logged_in()) { return $user = null; }
        $st = db()->prepare('SELECT u.id, u.full_name, u.email, u.phone, u.role, u.status, u.is_mentor,
                                    u.created_at, u.last_login, p.photo, p.bio, p.interests, p.skills, p.location
                             FROM users u LEFT JOIN profiles p ON p.user_id = u.id WHERE u.id = ?');
        $st->execute([$_SESSION['user_id']]);
        $user = $st->fetch() ?: null;
    }
    return $user;
}

function is_admin(): bool { $u = current_user(); return $u && $u['role'] === 'admin'; }

/** Every member page calls this first. Role/status are re-read from the DB on every request. */
function require_login(): array {
    header('Cache-Control: no-store, no-cache, must-revalidate');   // back button after logout shows nothing sensitive
    header('Pragma: no-cache');
    if (!is_logged_in()) { redirect('login.php'); }
    $u = current_user();
    if (!$u || $u['status'] !== 'active') { redirect('logout.php'); }   // deleted or suspended
    return $u;
}

/** Every admin page calls this first - the role check happens on the SERVER, not by hiding links. */
function require_admin(): array {
    $u = require_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        $pageTitle = 'Access denied'; $layout = 'app';
        require __DIR__ . '/header.php';
        echo '<div class="empty"><h2>403 - Access denied</h2><p>This area is for administrators only.</p><a class="btn" href="' . e(url('dashboard.php')) . '">Back to my dashboard</a></div>';
        require __DIR__ . '/footer.php';
        exit;
    }
    return $u;
}

// ---------- Logging and notifications ----------
function log_activity(string $action, string $details = '', ?int $userId = null): void {
    $userId = $userId ?? ($_SESSION['user_id'] ?? null);
    $st = db()->prepare('INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES (?,?,?,?)');
    $st->execute([$userId, $action, mb_substr($details, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
}

function notify(int $userId, string $title, string $body = '', string $link = ''): void {
    $st = db()->prepare('INSERT INTO notifications (user_id, title, body, link) VALUES (?,?,?,?)');
    $st->execute([$userId, mb_substr($title, 0, 150), mb_substr($body, 0, 500), $link !== '' ? $link : null]);
}

function notify_all(string $title, string $body = '', string $link = '', bool $mentorsOnly = false): int {
    $sql = "SELECT id FROM users WHERE status='active'" . ($mentorsOnly ? ' AND is_mentor = 1' : '');
    $n = 0;
    foreach (db()->query($sql)->fetchAll() as $row) { notify((int)$row['id'], $title, $body, $link); $n++; }
    return $n;
}

function unread_count(int $userId): int {
    $st = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $st->execute([$userId]);
    return (int)$st->fetchColumn();
}

// ---------- Login throttling (basic rate limiting) ----------
function login_blocked(string $email): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > (NOW() - INTERVAL ' . (int)LOGIN_WINDOW_MIN . ' MINUTE)');
    $st->execute([$email]);
    if ((int)$st->fetchColumn() >= LOGIN_MAX_ATTEMPTS) { return true; }
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at > (NOW() - INTERVAL ' . (int)LOGIN_WINDOW_MIN . ' MINUTE)');
    $st->execute([$ip]);
    return (int)$st->fetchColumn() >= LOGIN_MAX_ATTEMPTS * 4;
}
function login_failed(string $email): void {
    db()->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?,?)')->execute([$email, $_SERVER['REMOTE_ADDR'] ?? '']);
}
function login_cleared(string $email): void {
    db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$email]);
}

// ---------- Validation helpers ----------
function password_errors(string $pw): array {
    $errs = [];
    if (strlen($pw) < 8)               $errs[] = 'Password must be at least 8 characters.';
    if (strlen($pw) > 72)              $errs[] = 'Password must be at most 72 characters.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw))
                                       $errs[] = 'Password must contain at least one letter and one number.';
    return $errs;
}
function valid_phone(string $p): bool { return $p === '' || (bool)preg_match('/^\+?[0-9 \-]{6,20}$/', $p); }
function clean_line(string $s, int $max): string { return mb_substr(trim(preg_replace('/\s+/', ' ', $s)), 0, $max); }
function int_param(string $key, string $src = 'GET'): int {
    $v = $src === 'POST' ? ($_POST[$key] ?? 0) : ($_GET[$key] ?? 0);
    return is_scalar($v) ? max(0, (int)$v) : 0;
}

// ---------- Secure file upload ----------
/**
 * Validates and stores an uploaded file. The file's real type is detected from its CONTENT
 * (finfo), the extension is chosen by us (never taken from the user), and the name is random.
 * $allowed maps detected MIME type => extension we will store it with.
 * Returns [relativePath|null, errorMessage|null].
 */
function save_upload(array $file, string $subdir, array $allowed, int $maxBytes, array $zipExts = []): array {
    if (!isset($file['error']) || is_array($file['error'])) { return [null, 'Invalid upload.']; }
    if ($file['error'] === UPLOAD_ERR_NO_FILE)               { return [null, null]; }      // nothing uploaded
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) { return [null, 'File is too large (max ' . round($maxBytes / 1048576) . ' MB).']; }
    if ($file['error'] !== UPLOAD_ERR_OK)                    { return [null, 'The upload failed (error ' . (int)$file['error'] . ').']; }
    if ($file['size'] > $maxBytes)                           { return [null, 'File is too large (max ' . round($maxBytes / 1048576) . ' MB).']; }
    if (!is_uploaded_file($file['tmp_name'])) { return [null, 'Invalid upload.']; }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext  = $allowed[$mime] ?? null;
    if ($ext === null && $mime === 'application/zip') {          // docx/pptx/xlsx are zip files inside
        $claimed = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (in_array($claimed, $zipExts, true)) { $ext = $claimed; }
    }
    if ($ext === null) { return [null, 'This file type is not allowed.']; }
    if (str_starts_with($mime, 'image/') && @getimagesize($file['tmp_name']) === false) {
        return [null, 'The image is not valid.'];
    }
    $dir = __DIR__ . '/../uploads/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) { return [null, 'Upload folder is not writable.']; }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (str_starts_with($mime, 'image/') && function_exists('imagecreatefromstring')) {
        // Re-encode the picture with GD: this throws away anything hidden inside the file (e.g. PHP code in metadata).
        $img = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        if ($img === false) { return [null, 'The image is not valid.']; }
        $target = "$dir/$name";
        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($img, $target, 88),
            'image/png'  => (function () use ($img, $target) { imagealphablending($img, false); imagesavealpha($img, true); return imagepng($img, $target); })(),
            'image/webp' => function_exists('imagewebp') && imagewebp($img, $target, 88),
            'image/gif'  => imagegif($img, $target),
            default      => false,
        };
        imagedestroy($img);
        if (!$ok) { return [null, 'Could not process the image.']; }
        return [$subdir . '/' . $name, null];
    }
    if (!move_uploaded_file($file['tmp_name'], "$dir/$name")) {
        return [null, 'Could not save the file.'];
    }
    return [$subdir . '/' . $name, null];
}
const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
const DOC_TYPES   = ['application/pdf' => 'pdf', 'text/plain' => 'txt', 'video/mp4' => 'mp4',
                     'image/jpeg' => 'jpg', 'image/png' => 'png',
                     'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                     'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
                     'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx'];

function delete_upload(?string $rel): void {
    if (!$rel || !preg_match('#^(profiles|resources|events|thumbs)/[a-f0-9]{32}\.[a-z0-9]+$#', $rel)) { return; }  // no traversal
    $p = __DIR__ . '/../uploads/' . $rel;
    if (is_file($p)) { @unlink($p); }
}

// ---------- Display helpers ----------
function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $s = mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1));
    if (count($parts) > 1) { $s .= mb_strtoupper(mb_substr(end($parts), 0, 1)); }
    return $s;
}
function avatar(string $name, ?string $photo, string $size = ''): string {
    if ($photo && preg_match('#^profiles/[a-f0-9]{32}\.[a-z]+$#', $photo)) {
        return '<img class="avatar ' . e($size) . '" src="' . e(url('uploads/' . $photo)) . '" alt="Profile photo of ' . e($name) . '">';
    }
    return '<span class="avatar ' . e($size) . '" aria-hidden="true">' . e(initials($name)) . '</span>';
}
function fmt_date(?string $d, string $f = 'D, d M Y'): string { return $d ? date($f, strtotime($d)) : ''; }
function fmt_time(?string $t): string { return $t ? date('g:i A', strtotime($t)) : ''; }
function time_ago(string $ts): string {
    $d = time() - strtotime($ts);
    if ($d < 60)     return 'just now';
    if ($d < 3600)   return floor($d / 60) . ' min ago';
    if ($d < 86400)  return floor($d / 3600) . ' h ago';
    if ($d < 604800) return floor($d / 86400) . ' d ago';
    return date('d M Y', strtotime($ts));
}
function excerpt(?string $s, int $n = 120): string {
    $s = trim(preg_replace('/\s+/', ' ', (string)$s));
    return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1) . '…' : $s;
}
/** Safe multi-line text: escape first, then turn line breaks into <br>. */
function text_block(?string $s): string { return nl2br(e($s)); }
function badge(string $text, string $kind = 'grey'): string { return '<span class="badge badge-' . e($kind) . '">' . e($text) . '</span>'; }

const EVENT_CATEGORIES = ['Workshop', 'Training', 'Meetup', 'Webinar', 'Other'];
const RESOURCE_TYPES   = ['pdf' => 'PDF document', 'tutorial' => 'Tutorial', 'article' => 'Article', 'guide' => 'Learning guide',
                          'image' => 'Image', 'video' => 'Video', 'link' => 'External link', 'training' => 'Training material'];

// ---------- Events: availability rules ----------
function event_registered_count(int $eventId): int {
    $st = db()->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id = ? AND status = 'registered'");
    $st->execute([$eventId]);
    return (int)$st->fetchColumn();
}
/** Returns 'cancelled' | 'past' | 'closed' | 'full' | 'open' */
function event_state(array $ev, int $registered): string {
    if ($ev['status'] === 'cancelled') return 'cancelled';
    if (strtotime($ev['event_date'] . ' ' . $ev['end_time']) < time()) return 'past';
    if (!empty($ev['registration_deadline']) && strtotime($ev['registration_deadline']) < time()) return 'closed';
    if ((int)$ev['capacity'] > 0 && $registered >= (int)$ev['capacity']) return 'full';
    return 'open';
}

// ---------- Tiny SVG icon set (Feather-style, no external files needed) ----------
function icon(string $name, int $size = 18): string {
    static $p = [
        'home' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'message' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'speaker' => '<path d="M3 11v2a1 1 0 0 0 1 1h3l5 4V6L7 10H4a1 1 0 0 0-1 1z"/><path d="M16 8a5 5 0 0 1 0 8"/>',
        'chart' => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'menu' => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'plus' => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'flag' => '<path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/>',
        'award' => '<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
    ];
    return '<svg class="icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

// ---------- Short query helpers (all use prepared statements) ----------
function q_all(string $sql, array $params = []): array { $st = db()->prepare($sql); $st->execute($params); return $st->fetchAll(); }
function q_one(string $sql, array $params = []): ?array { $st = db()->prepare($sql); $st->execute($params); return $st->fetch() ?: null; }
function q_val(string $sql, array $params = []) { $st = db()->prepare($sql); $st->execute($params); return $st->fetchColumn(); }
function q_run(string $sql, array $params = []): int { $st = db()->prepare($sql); $st->execute($params); return $st->rowCount(); }

/** Turn "python, web design" into ['python','web','design'] (max 5 keywords) for personalised content. */
function keywords(?string $s): array {
    $out = [];
    foreach (preg_split('/[\s,;]+/', mb_strtolower((string)$s)) as $w) { if (mb_strlen($w) >= 3) { $out[$w] = true; } }
    return array_slice(array_keys($out), 0, 5);
}
function like_escape(string $s): string { return addcslashes($s, '%_\\'); }

/** Simple pagination: returns [offset, pages, page]. */
function paginate(int $total, int $perPage = 10): array {
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, int_param('page')), $pages);
    return [($page - 1) * $perPage, $pages, $page];
}
function pagination_html(int $pages, int $page): string {
    if ($pages <= 1) return '';
    $q = $_GET; $h = '<nav class="pagination" aria-label="Pages">';
    for ($i = 1; $i <= $pages; $i++) {
        $q['page'] = $i;
        $h .= $i === $page ? '<span class="cur" aria-current="page">' . $i . '</span>'
                           : '<a href="?' . e(http_build_query($q)) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}

/** CSV cell safe against spreadsheet formula injection (=, +, -, @ at the start). */
function csv_cell($v): string { $v = (string)$v; return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; }
function csv_download(string $filename, array $header, array $rows): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    $out = fopen('php://output', 'w'); fputcsv($out, $header);
    foreach ($rows as $r) { fputcsv($out, array_map('csv_cell', $r)); }
    exit;
}
/** Admin page bootstrap: verifies the role on the server and returns the admin's user row. */
function admin_page(string $title, string $active): array {
    global $pageTitle, $layout; $pageTitle = $title; $layout = 'admin';
    $GLOBALS['active'] = $active;
    return require_admin();
}
