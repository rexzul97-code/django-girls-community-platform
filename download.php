<?php
// download.php - the ONLY way to get a learning-material file (uploads/resources is blocked in Apache).
// The path comes from the database, never from the URL, so directory traversal is impossible.
require_once 'config.php';
$me = require_login();
$r = q_one('SELECT id, title, file_path, original_name, is_published FROM resources WHERE id = ? AND (is_published = 1 OR ? = 1)', [int_param('id'), is_admin() ? 1 : 0]);
if (!$r || !$r['file_path'] || !preg_match('#^resources/[a-f0-9]{32}\.[a-z0-9]+$#', $r['file_path'])) { http_response_code(404); exit('File not found.'); }
$full = realpath(__DIR__ . '/uploads/' . $r['file_path']);
$base = realpath(__DIR__ . '/uploads/resources');
if (!$full || !$base || strpos($full, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($full)) { http_response_code(404); exit('File not found.'); }

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($full) ?: 'application/octet-stream';
$inline = isset($_GET['inline']) && in_array($mime, ['image/jpeg', 'image/png'], true);   // only images may display inline
$ext = pathinfo($full, PATHINFO_EXTENSION);
$name = preg_replace('/[^A-Za-z0-9._ -]/', '_', pathinfo((string)$r['original_name'] ?: $r['title'], PATHINFO_FILENAME)) . '.' . $ext;
if (!$inline) { q_run('UPDATE resources SET downloads = downloads + 1 WHERE id = ?', [$r['id']]); log_activity('download', 'Downloaded ' . $r['title']); }
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($full));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($full);
