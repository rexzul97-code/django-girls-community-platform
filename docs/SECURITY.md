# Security

| Area | Control | Where |
|---|---|---|
| Passwords | `password_hash()` (bcrypt), `password_verify()`, rehash on login; 8-72 chars with letter + number; hashes never rendered (tested) | signup.php, login.php, settings.php |
| SQL injection | PDO with `ATTR_EMULATE_PREPARES=false`; every query uses bound parameters; `LIKE` wildcards escaped; ORDER/identifiers never come from users | config.php `db()`, `q_*()` helpers |
| XSS | all output through `e()` = `htmlspecialchars(ENT_QUOTES)`; multi-line text uses escape-then-`nl2br`; `javascript:` URLs rejected; external links `rel="noopener noreferrer"` | every page |
| CSRF | random per-session token in every state-changing form, checked with `hash_equals` on all POSTs, including admin | `csrf_field()`, `csrf_check()` |
| Sessions | HttpOnly, SameSite=Lax, `Secure` on HTTPS, strict mode, cookies only; ID regenerated at login and password change; logout clears data, cookie and server session; `Cache-Control: no-store` on protected pages | config.php, login.php, logout.php |
| Access control | `require_login()` / `require_admin()` at the top of every protected page re-read role + status from the DB per request (403 for non-admins; suspended users are logged out on their next request); no reliance on hidden links | includes/functions.php |
| Ownership | edits/deletes are `WHERE id=? AND user_id=<session user>`; ids of the acting member always come from the session, never from forms | discussion.php, notifications.php, mentorship.php, edit-profile.php |
| Privilege escalation | profile form has no role field; role/mentor/status only in admin pages; admins cannot change their own role/status | admin/users.php |
| File upload | size limit; real MIME detected from content (finfo), not the client's claim; whitelist of types; extension chosen by the server; random 32-hex filename; images re-encoded with GD (strips hidden payloads); paths validated by regex; `uploads/.htaccess` disables script execution; `uploads/resources` is denied to direct access and served by `download.php` (login + published check, attachment, nosniff) | save_upload(), download.php, .htaccess |
| Brute force | 5 failed logins / 15 min per email (and 20 per IP) -> temporary block; same message for wrong email/password | login.php |
| Errors | DB failures logged, generic message shown; `display_errors` off in production | config.php |
| Data | CSV exports neutralise spreadsheet formulas | csv_cell() |
| Destructive actions | confirmation dialogs; POST only | main.js |

## Known limitations (honest list)
- Not a replacement for a professional audit; "secure" is not claimed.
- No email verification or password-reset-by-email (needs a mail server).
- No two-factor authentication.
- `root` with an empty password is the XAMPP default: change it before hosting.
- Throttling is per email/IP in the database; it does not stop a distributed attack.
- Logout is a GET link (as in Assignment 1); a forged logout is a nuisance only.
- Image re-encoding drops GIF animation. Uploaded videos/Office files are only type-checked, not virus-scanned.
- `.htaccess` protections need Apache with `AllowOverride All`; on Nginx the equivalent rules must be added.
