# Summary
This guide puts the Django Girls Community Platform online for free so your lecturer can open a **live link**. The recommended host is **InfinityFree**. According to current reviews its free plan includes PHP 8.3, MySQL/MariaDB databases, free SSL certificates, free subdomains, full `.htaccess` support and 5 GB of disk space, with no credit card required. These are the features our project needs.

**What free hosting can and cannot do.** Free hosts apply resource limits and do not guarantee uptime, and accounts can be suspended if limits are exceeded. That is fine for a course submission and demonstration, but it is not suitable for real members' data. The plan details above come from third-party reviews; check the host's own site when you sign up, because plans change.

**What I prepared for you:**

- `django-girls-hosting.zip`: the website files only (no tests, docs, sample data or Git files).
- `database_hosting.sql`: the database script for shared hosting (no `CREATE DATABASE`, because the host creates the database for you).
- `config.local.example.php`: a template where you type the host's database details, so no password is ever stored in the code or on GitHub. The site still works on XAMPP without it.

**What I could not do:** create the hosting account, and test on InfinityFree itself. I tested the hosting database script and the override file on a fresh database on my own server, and all 151 automated tests still pass. The exact wording of InfinityFree's buttons may differ slightly from the steps below.

# Step 1. Create the hosting account
1. Go to **infinityfree.com** and click **Sign Up**. Register with an email address and confirm it.
2. In the client area click **Create Account** (a new hosting account).
3. Choose the **free subdomain** option, type a name for your site (for example `djangogirls-sl`) and pick one of the free domain endings offered.
4. Choose a password, accept the terms and create the account. Wait until the account shows **Active** (a few minutes).
5. Write down your **hosting account username** and **password**.

# Step 2. Create the MySQL database
1. Open the account's **Control Panel** (the "Control Panel" button on the account page).
2. Find **MySQL Databases**. Type a database name and click **Create Database**.
3. Write down these four values exactly as shown on the page. Shared hosts add a prefix to names, so they will not look like the XAMPP ones:

   - MySQL **hostname** (it is *not* `localhost`; it looks like `sql123.something.com`)
   - Database **name**
   - Database **username**
   - Database **password** (on some hosts this is your hosting account password; use whatever the page shows)

# Step 3. Import the database
1. In **MySQL Databases** click **Admin** (or **phpMyAdmin**) next to your database.
2. In phpMyAdmin click your database name in the left list **so it is selected**.
3. Click **Import**, choose `database_hosting.sql` and click **Go**.
4. You should now see **15 tables**: `users`, `profiles`, `events`, `event_registrations`, `resource_categories`, `resources`, `discussion_categories`, `discussions`, `discussion_comments`, `content_reports`, `mentorship_requests`, `notifications`, `announcements`, `activity_logs`, `login_attempts`.
5. Do **not** import `sample_data.sql` on the live site unless you want demo members visible; they would need deleting afterwards.

# Step 3b. Fill in the database details
1. Unzip `django-girls-hosting.zip` on your computer.
2. Rename `config.local.example.php` to **`config.local.php`**.
3. Open it in a text editor and replace the four values with those from Step 2 (host, name, user, password). Keep `APP_ENV` as `'production'`.
4. Save. **Never put this file on GitHub.** It is already listed in `.gitignore`.

# Step 4. Upload the website files
1. In the control panel find **FTP details** (hostname, username, password and port). Install the free **FileZilla** program and connect with those details.
2. On the server open the **`htdocs`** folder. Delete the default files that are there (for example `index2.html`).
3. Upload **everything inside the unzipped project folder** into `htdocs`, so that `index.php` and `config.php` sit directly in `htdocs`.
4. In FileZilla choose **Server, Force showing hidden files**, then check that `.htaccess` files exist in `htdocs/uploads/` and `htdocs/uploads/resources/`. They stop uploaded files from running as code and keep resource files private. If they are missing, upload them again.
5. Wait for the transfer to finish; a few hundred small files can take several minutes on a free host.

# Step 5. Open the site
1. Browse to your site address (for example `http://djangogirls-sl.your-ending`). You should see the home page with the logo.
2. In the control panel look for **Free SSL Certificates** and request one for your domain. When it is issued, use the **https://** address. The site then marks its session cookie as `Secure` automatically.
3. If you see a database error message, go to the troubleshooting table at the end.

# Step 6. Create the administrator
1. Open `https://your-site/setup-admin.php`, enter your name, email and a strong password (8 or more characters with a letter and a number) and submit.
2. **Immediately delete `setup-admin.php`** from `htdocs` with FileZilla. (The page already refuses to work once an admin exists, but it should not stay on the server.)
3. Log in with that account; you are sent to the admin dashboard.

# Step 7. Test the live site
| Test | Expected result |
|---|---|
| Sign Up with a new test member, then log in | Member dashboard opens |
| Edit profile and upload a JPG or PNG under 2 MB | Photo appears on the profile |
| Admin: create and publish an event; member registers | Registration is confirmed and shows in My Events |
| Member opens `/admin/users.php` | "403 - Access denied" |
| Admin uploads a resource file; member downloads it | The download works |
| Open `/uploads/resources/` or a resource file's path directly in the browser | Blocked (403 or 404), not downloadable |
| Phone-sized window | No sideways scrolling |
Delete your test accounts afterwards, or keep them clearly labelled "test".

# Step 8. Give me the live link
Send me the live site address when it works. I will add it, with a QR code, to the report, the team guide, the presentation (PowerPoint, PDF, HTML and online deck) and the README, and I will only use a link I can see is working.

# Troubleshooting
| Problem | Fix |
|---|---|
| "The service is temporarily unavailable" | The database details in `config.local.php` are wrong, the file is missing, or the database was not imported. Check the hostname (not `localhost`), full database name, user and password. |
| Blank page or HTTP 500 | In `config.local.php` change `APP_ENV` to `'development'` to see the error, fix it, then change it back to `'production'`. |
| Page loads but CSS and images are missing | Files were uploaded into a sub-folder, or `assets/` was not uploaded. `index.php` and `assets/` must both be in `htdocs`. |
| `Unknown column role` or missing tables | The import did not finish. Select the database in phpMyAdmin and import `database_hosting.sql` again. |
| #1044 or #1049 during import | A database was not selected before importing, or the script was run against the wrong one. Select your database first. |
| Photo or resource upload fails | The file is over the project limit (photos 2 MB, resources 10 MB) or the host's PHP limit. Try a smaller file. |
| Logged out immediately or cannot log in | Browser cookies are blocked, or you switched between `http` and `https`. Use one address consistently. |
| Account suspended or "resource limit" message | Free hosting limits were reached. Wait for the limit to reset or contact the host's support. Keep a copy of your files and database so you can move host. |
| Locked out after failed logins | Wait 15 minutes, or run `DELETE FROM login_attempts;` in phpMyAdmin. |

# Security checklist for the live site
- Do not upload `tests/`, `docs/`, `sql/`, `.git` or `sample_data.sql`. The hosting zip already leaves them out.
- Delete `setup-admin.php` after creating the admin.
- Keep `APP_ENV` set to `'production'`.
- Use https once the SSL certificate is active.
- Back up regularly: in phpMyAdmin choose **Export** for the database, and download the `uploads/` folder with FTP.
- The limits stated in the project's security notes still apply: no e-mail verification, no two-factor sign-in.

# Moving to another host later
The same files and the same `database_hosting.sql` work on any PHP 8 host with MySQL or MariaDB and Apache `.htaccess` support. Only `config.local.php` needs new values.

**Sources checked:** reviews of the InfinityFree plan on TechRadar and Deploy HQ (2026) for the PHP version, database, SSL, subdomain and `.htaccess` features, and the host's own pages for current terms.
