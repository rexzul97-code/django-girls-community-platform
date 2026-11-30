# Code explained (for your viva)

## The request lifecycle (say this in the demo)
1. Browser requests e.g. `events.php`. 2. The file starts with `require_once 'config.php'` - this starts the **session**, defines `db()` (PDO) and loads the helpers. 3. `require_login()` checks the session **and re-reads the user's role/status from the database**. 4. The page runs **prepared SQL** (`q_all('... WHERE id = ?', [$id])`). 5. HTML is printed; every value passes through `e()`. 6. `header.php`/`footer.php` wrap the page.

## Key files
- **config.php** - settings + `db()`. PDO throws exceptions; `ATTR_EMULATE_PREPARES=false` means real prepared statements, so input can never become SQL.
- **includes/functions.php** - `require_login()`, `require_admin()` (access control), `notify()`, `log_activity()`, `save_upload()` (secure upload), `event_state()` (registration rules), `q_all/q_one/q_val/q_run` (short prepared-statement helpers), pagination, icons.
- **signup.php** - validate -> check duplicate -> transaction: INSERT user + INSERT profile -> flash message -> redirect (**Post/Redirect/Get**, so refresh does not resubmit).
- **login.php** - `password_verify()` compares with the bcrypt hash; on success `session_regenerate_id(true)` creates a new session ID so an attacker's pre-set ID is useless (session fixation).
- **event-details.php** - registration inside a **transaction** with `SELECT ... FOR UPDATE` so two members cannot take the last seat at the same time; the database `UNIQUE(event_id,user_id)` is a second safety net against duplicates.
- **discussion.php** - ownership enforced in SQL: `UPDATE ... WHERE id=? AND user_id=?`. If the row is not yours, 0 rows change.
- **download.php** - files live outside public reach; the path is read from the database (never from the URL) and checked with a regex + `realpath()`.
- **admin/*.php** - first line `admin_page()` -> `require_admin()`. Each action = POST + CSRF + role check + validation + SQL + flash + redirect.
- **assets/js/main.js** - optional extras only (mobile menu, confirm dialogs, counters); the site works without JavaScript.

## PHP concepts used
Procedural PHP, functions, arrays, `$_POST/$_GET/$_FILES/$_SESSION/$_SERVER`, sessions and cookies, PDO, prepared statements, transactions, `password_hash`, `filter_var`, regex (`preg_match`), `finfo` file inspection, GD image functions, output buffering is not used, `header()` redirects, `match`, arrow functions.

## Likely viva questions
- *Why prepared statements?* Parameters are sent separately from the query, so `' OR 1=1` is just text.
- *Why escape output if input is validated?* Validation checks format; escaping stops stored HTML becoming live code (XSS). I tested a `<script>` name/post.
- *How do you stop a member opening /admin?* `require_admin()` on the server; the test suite requests all 8 admin pages as a member and gets 403.
- *What is CSRF?* Another site making your browser submit a form while you are logged in. Every form carries a secret token that the attacker cannot read.
- *Why re-encode uploaded images?* A valid image can hide PHP code in its metadata; GD rebuilds the picture without it (tested).
- *Why is the mentorship relationship in the requests table?* An accepted request is the relationship; a second table would duplicate it.
