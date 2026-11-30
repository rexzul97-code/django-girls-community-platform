# Installation guide (Windows + XAMPP)

## 1. Install XAMPP
Install XAMPP (PHP 8.x) or open it if already installed. Open the **XAMPP Control Panel**.
## 2. Start services
Click **Start** next to **Apache** and **MySQL** (both turn green).
## 3. Copy the project
Copy the project folder into `C:\xampp\htdocs\` - for example `C:\xampp\htdocs\django-girls`.
## 4. Create the database
Open `http://localhost/phpmyadmin`.
- **New installation:** click *Import* -> choose `database.sql` -> *Go*. This creates the `auth_system` database with all 15 tables.
- **Upgrading your Assignment 1 database:** select `auth_system` -> *SQL* tab -> paste/run `migration.sql`. Your existing users and password hashes are kept; nothing is dropped. (It is safe to run twice. It uses MariaDB syntax, which XAMPP ships with.)
## 5. Check the connection
Open `config.php`. XAMPP defaults are already set: host `localhost`, database `auth_system`, user `root`, empty password. Change them only if yours differ. Update the footer constants (name, programme, ID) if needed.
## 6. Upload folders
`uploads/` must be writable by Apache. On Windows/XAMPP this works by default. Do not delete the `.htaccess` files inside `uploads/` - they stop uploaded files from running as code.
## 7. Create the first administrator (no password is stored in the code)
Option A (recommended) - Command Prompt:
```
C:\xampp\php\php.exe C:\xampp\htdocs\django-girls\tools\create_admin.php "Your Name" you@example.com
```
type a password when asked (8+ characters, letter + number). If the email already exists it is promoted to admin.
Option B - browser: open `http://localhost/django-girls/setup-admin.php`, fill the form, then **delete `setup-admin.php`**. The page refuses to work once any admin exists.
## 8. Open the site
`http://localhost/django-girls/` - log in with your admin account (you are sent to the admin dashboard). Members register themselves at *Sign Up*.
## 9. Optional demo data
phpMyAdmin -> `auth_system` -> *Import* -> `sql/sample_data.sql`. Adds sample members (password `Demo1234`), events, resources, an announcement and a discussion, all labelled "sample". Delete them before real use.
## 10. Run the automated tests (optional)
Needs Python 3, `pip install requests pillow` and the `mysql`/`mariadb` command-line client: `python tests/run_tests.py http://localhost/django-girls`. **This resets the database.**

## Troubleshooting
| Problem | Fix |
|---|---|
| "The service is temporarily unavailable" | MySQL not running, or wrong settings in `config.php`, or the database was not imported. |
| Links/CSS broken | Open the site through `http://localhost/...`, never by double-clicking a file. |
| Photo/file upload fails | File larger than limit (photos 2 MB, resources 10 MB). Raise `upload_max_filesize` and `post_max_size` in `C:\xampp\php\php.ini`, restart Apache. |
| `Unknown column role` | You skipped `migration.sql` on the old database. |
| `#1064` syntax error on migration | Your server is MySQL (not MariaDB): run the `ALTER TABLE` columns one by one without `IF NOT EXISTS`. |
| Blank page | Set `APP_ENV` to `development` in `config.php`; check `C:\xampp\apache\logs\error.log`. |
| Locked out after failed logins | Wait 15 minutes, or in phpMyAdmin run `DELETE FROM login_attempts;`. |

## Preparing for hosting
Use a host with PHP 8+ and MySQL/MariaDB. Create a database + user with only that database's rights, import `database.sql`, set `DB_*` in `config.php` to the host's values and a **non-root user with a password**, set `APP_ENV` to `production`, serve over HTTPS (the session cookie becomes `Secure` automatically), create the admin with `setup-admin.php` and delete it, make sure `.htaccess` files are honoured (Apache `AllowOverride All`). Do not upload `tests/` or `sql/sample_data.sql`. Status: **not deployed**.
