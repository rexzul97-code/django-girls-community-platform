# How Assignment 1 was upgraded (continuity)

Backup of the untouched original project: delivered separately as `Assignment1_ORIGINAL_BACKUP.zip` (your submitted files and Word document).

| A1 file | Status | What changed / what was preserved |
|---|---|---|
| config.php | extended | All original code kept (DB constants, footer constants, session, `db()`, `e()`, `csrf_token()`, `csrf_check()`, `is_logged_in()`). Added: `Secure` cookie flag + strict mode, BASE_URL, error handling, friendly DB failure, organisation constants; loads `includes/functions.php`. |
| signup.php | extended | Same flow and validation order, same duplicate check, `password_hash`, flash + redirect. Added phone, terms, letter+number rule, transaction creating the profile row, welcome notification, activity log. |
| login.php | extended | Same prepared query, `password_verify`, `session_regenerate_id(true)`, rehash, `last_login`, generic error. Added throttling, status check, role-based redirect. |
| logout.php | kept | Original logic unchanged (clear, cookie delete, destroy, redirect); added activity log + no-store header. |
| dashboard.php | upgraded | The four A1 tiles (name, email, member since, last login) are still shown in the welcome banner; the rest is new database-driven content. |
| index.php | upgraded | A1 hero retained; added mission, benefits, live events/resources preview. |
| includes/header.php, footer.php | extended | Same logo with the same `onerror` text fallback, same footer constants/format. Added role-aware navigation, sidebar shell, notification bell. |
| assets/css/style.css | refined | Originally green `#0c4b33`, now navy `#0b1f3a`, Tahoma, `.card/.btn/.alert/.tile/.grid/.hero` class names; added CSS variables and components. `app.css` added for the dashboard shell. |
| Joshua.sql | kept + extended | Preserved as `sql/assignment1_original.sql`; `database.sql` begins with it, then the migration. |
