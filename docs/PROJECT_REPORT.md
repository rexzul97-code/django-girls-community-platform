# DCOMP207 Web Programming - Final Project Report
**Django Girls Community Platform** | Joshua Osangie Kamara (905004108) | BIT, Semester 05 | Limkokwing University of Creative Technology, Sierra Leone | November 2026

## 1. Introduction
This report documents the upgrade of my Assignment 1 PHP/MySQL authentication system into a complete web-based community management platform, as required by the Final Project brief. The system keeps the Assignment 1 foundation (registration, login, sessions, logout, CSRF protection, hashed passwords, header, footer and logo) and adds profiles, events, resources, a forum, mentorship, notifications and an administrative panel.

## 2. Organisation background
The organisation chosen in Assignment 1 is **Django Girls**, whose logo is shown in the header of every page. Django Girls is a non-profit community that supports women in learning programming through free workshops and learning materials (Django Girls, n.d.). The homepage mission/vision text is deliberately generic and editable in `index.php`; chapter-specific facts (e.g. Sierra Leone activities) were not invented and should be added by the student if desired.

## 3. Problem statement
A community that runs workshops needs one place to register members, announce and manage events, share learning materials, let members help one another and let organisers see participation. Assignment 1 only proved identity (register/login/dashboard); it offered members nothing to do and organisers nothing to manage.

## 4. Aim and objectives
**Aim:** deliver a secure, database-driven community platform for Django Girls.
Objectives: (1) keep and strengthen authentication; (2) member profiles with photo upload; (3) events with registration and attendance; (4) learning-resource library; (5) discussion forum; (6) mentorship; (7) notifications/announcements; (8) admin panel with reports; (9) role-based access control; (10) test and document the system.

## 5. Tools and technologies
PHP 8 (procedural, PDO), MySQL/MariaDB, HTML5, CSS3 (Grid, Flexbox, variables), JavaScript (progressive enhancement), XAMPP, phpMyAdmin, Visual Studio Code. No framework (PHP Group, n.d.; MDN Web Docs, n.d.). Test tooling: Python `requests`, Playwright, Apache 2.4.

## 6. System requirements
**Functional:** as listed in the brief (registration, login, dashboard with resources/events/training progress/personalised content, logout, profiles with picture, events and workshops, resources, forum, mentorship, admin panel with reports). **Non-functional:** security, responsiveness (no horizontal overflow on phones), accessibility (semantic HTML, labels, focus outlines, skip link), runs on XAMPP, understandable code.
Roles: **Member** (with optional *mentor* flag) and **Administrator**.

## 7. Design and architecture
Three-layer structure: browser -> PHP pages (public, member, `/admin`) sharing `config.php` and `includes/` -> MariaDB plus an `uploads/` folder (diagram: `docs/diagrams/architecture.png`; navigation: `navigation.png`; workflows: `workflow.png`). Design system: navy `#0b1f3a` (Assignment 1 used green `#0c4b33`; recoloured to black, white, navy and off-white), off-white backgrounds, white cards, rounded corners, subtle shadows, Tahoma typography, a single stylesheet with CSS variables, a sidebar dashboard shell that collapses to a menu button on phones.

## 8. Database design
15 tables with primary/foreign keys, unique constraints, indexes and cascade rules (see `DATABASE.md` and the ERD). The Assignment 1 `users` table was extended by migration, preserving existing accounts. Duplicate event registration is prevented by a composite UNIQUE key as well as by code.

## 9. System implementation
Each module is one or a few PHP files that follow the same pattern: guard (`require_login`/`require_admin`) -> handle POST (CSRF, validate, SQL, flash, redirect) -> query -> render. Highlights: transactional, capacity-safe event registration; attendance recorded by admins feeds the dashboard "training progress" and reports; interests in the profile drive recommended events/resources; publishing events/announcements notifies members; moderation uses soft deletion so content can be restored; reports use SQL aggregates with CSS bar charts and CSV export.

## 10. Security considerations
See `SECURITY.md`: bcrypt hashing, prepared statements, output escaping, CSRF tokens, hardened sessions, server-side role checks, ownership checks in SQL, login throttling, validated/re-encoded uploads in a non-executable directory, protected downloads (OWASP Foundation, n.d.). Limitations (no e-mail verification, no 2FA, default XAMPP root account) are listed there. The system is not claimed to be completely secure.

## 11. Testing
151 automated end-to-end tests (registration, authentication, events, profiles/uploads, resources, forum, mentorship, notifications, admin and security attacks such as SQL injection, XSS, CSRF, privilege escalation and malicious uploads) all passed on both PHP's built-in server and Apache; Apache-specific upload protections and a 390 px overflow check were verified separately. Details and the full table: `TESTING.md`. Not tested: Windows/XAMPP itself and real mobile devices.

## 12. Challenges encountered
- Keeping Assignment 1 code intact while changing the database: solved with an idempotent migration and by extending rather than rewriting files.
- Preventing overbooking when two people register simultaneously: row locking inside a transaction.
- Safe uploads: content-based type detection, server-chosen names, image re-encoding and a non-executable folder. A test showed a PNG with PHP appended would otherwise be accepted, which led to adding re-encoding.
- Testing found real defects during development (e.g. an unhelpful message for files over the PHP size limit, fixed).

## 13. Conclusion
The project meets the brief: Assignment 1 evolved into a working, tested community platform with a member area and an administrator panel, using only PHP, MySQL, HTML, CSS and JavaScript.

## 14. Recommendations and future improvements
E-mail verification and password reset; two-factor authentication for admins; a proper event calendar view; certificates for attended workshops; rich-text/markdown forum posts; automated database backups; deploy to a hosting provider with HTTPS (the system is now live at https://djangogirls-sl.great-site.net).

## 15. References
- Django Girls (n.d.) *Django Girls*. Available at: https://djangogirls.org/
- MDN Web Docs (n.d.) *Learn web development*. Mozilla. Available at: https://developer.mozilla.org/
- OWASP Foundation (n.d.) *OWASP Cheat Sheet Series*. Available at: https://cheatsheetseries.owasp.org/
- PHP Group (n.d.) *PHP Manual*. Available at: https://www.php.net/manual/
(Add the access date for each reference in your own report.)
