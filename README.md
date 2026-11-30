# Django Girls Community Platform
**DCOMP207 Web Programming - Final Project** | Joshua Osangie Kamara, 905004108 | Limkokwing University of Creative Technology, Sierra Leone

A database-driven community/organisation management platform for **Django Girls**, built by upgrading my Assignment 1 authentication system (PHP + MySQL). Assignment 1's registration, login, session, CSRF, password-hashing, header/footer/logo code is preserved and extended.

## Features
| Module | What it does |
|---|---|
| Registration / Login / Logout | Validated sign-up (phone, terms, strong password), hashed passwords, CSRF, session regeneration, login throttling, secure logout |
| Member dashboard | Live stats, training progress, upcoming and registered events, personalised recommendations, announcements, notifications, mentorship summary |
| Profiles | View/edit profile, bio/interests/skills, secure profile-photo upload, participation history |
| Events & workshops | Browse/search, details, register/cancel, capacity + deadline rules, attendance tracking |
| Resource library | Articles, tutorials, PDFs, documents, links; search and filter; protected downloads |
| Community forum | Discussions, comments, replies, edit/delete own content, search, categories, reporting |
| Mentorship | Mentor directory, requests, accept/decline, complete |
| Notifications & announcements | Unread badge, mark read / all read, admin announcements |
| Admin panel | Dashboard, member management (status, role, mentor), events + attendance, resources + categories, announcements, moderation, mentorship, reports with charts and CSV export |

## Technology
PHP 8 (procedural, PDO), MySQL/MariaDB, HTML5, CSS3 (Grid/Flexbox), vanilla JavaScript. No frameworks. Runs on XAMPP.

## Quick start (Windows + XAMPP)
1. Copy this folder into `C:\xampp\htdocs\` (e.g. `htdocs\django-girls`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. In phpMyAdmin, import `database.sql` (new install) - or run `migration.sql` on your existing Assignment 1 database.
4. Create the first administrator: `C:\xampp\php\php.exe tools\create_admin.php "Your Name" you@example.com` (or open `http://localhost/django-girls/setup-admin.php`, then delete that file).
5. Open `http://localhost/django-girls/`.
6. Optional demo content: import `sql/sample_data.sql` (demo members use password `Demo1234`).

Full steps and troubleshooting: [docs/INSTALLATION.md](docs/INSTALLATION.md).

## Folder structure
```
config.php  index.php  signup.php  login.php  logout.php  dashboard.php      <- Assignment 1 files (upgraded)
profile.php edit-profile.php settings.php events.php event-details.php my-events.php
resources.php resource.php download.php community.php discussion.php mentorship.php notifications.php
setup-admin.php  database.sql  migration.sql
includes/   header.php footer.php functions.php
admin/      index users events resources announcements community mentorship reports
assets/     css/style.css css/app.css  js/main.js  images/logo.png
uploads/    profiles events thumbs resources (protected)
sql/        assignment1_original.sql  sample_data.sql
tools/      create_admin.php          tests/  run_tests.py screenshots.py
docs/       INSTALLATION USER_GUIDE DATABASE SECURITY TESTING PROJECT_REPORT DEMO_GUIDE CODE_EXPLAINED UPGRADE_NOTES PORTFOLIO_CONTENT
```
## Deployment
**Live site:** https://djangogirls-sl.great-site.net (free InfinityFree hosting, so it can be slow). GitHub repository: https://github.com/rexzul97-code/django-girls-community-platform See INSTALLATION.md, "Preparing for hosting".
