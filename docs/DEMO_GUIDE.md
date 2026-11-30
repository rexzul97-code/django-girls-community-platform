# Demonstration guide (about 12-15 minutes)

**Before you start:** XAMPP running, `sample_data.sql` imported, admin created. Open two browsers (or one normal + one private window): **A = member**, **B = administrator**. Member login: `demo.member1@example.com` / `Demo1234`.

| # | Show | Say (short explanation) |
|---|---|---|
| 1 | Homepage `/` | "This is my Assignment 1 home page, upgraded: Django Girls logo from the shared header, live counts and event/resource previews read from the database." |
| 2 | Sign Up (use a new email; try a short password first) | "Server-side validation, duplicate check, `password_hash`, CSRF token. After success it redirects with a flash message (Post/Redirect/Get)." |
| 3 | Login (try a wrong password) | "Same message for wrong email or wrong password so attackers cannot discover accounts; `password_verify`; `session_regenerate_id` stops session fixation; 5 failures block for 15 minutes." |
| 4 | Dashboard | "Every number is a SQL query. Training progress = attended finished workshops. Recommendations match the interests in my profile." |
| 5-6 | Profile -> Edit profile, upload a photo; try uploading a `.php` file | "Photo is checked by content, renamed randomly and re-encoded, so a PHP file is rejected." |
| 7-8 | Events -> open one -> Register -> Cancel -> Register | "Capacity, deadline and duplicates are checked inside a transaction. Notification created." |
| 9 | Resources: search, category filter, open a tutorial, download a file (admin uploads one first if needed) | "Files are only reachable through `download.php`, which checks login and publication." |
| 10 | Community: new discussion with `<b>test</b>`, comment, reply, report in the other browser | "Output is escaped, so HTML shows as text. Members can only edit their own posts - enforced in SQL." |
| 11 | Mentorship: request from member A; accept in mentor account (`demo.mentor@example.com`) | "An accepted request is the relationship." |
| 12 | Notifications: unread badge, mark read | "Created by registration, replies, mentorship and announcements." |
| 13 | Logout, then press Back | "Session destroyed on the server; protected pages redirect to login." |
| 14 | **Browser B**: admin login | "Admins go to the admin dashboard." |
| 15 | Admin dashboard | "Real statistics from the database." |
| 16 | Members: search, suspend a member (then show they cannot log in), mark a mentor | "I cannot change my own role. A member visiting /admin gets 403 - checked on the server." |
| 17 | Events: create/publish an event, Attendees -> tick attendance | "This updates the member's training progress and the reports." |
| 18 | Resources: add a text article and a PDF; unpublish | "Publish/unpublish, categories, delete." |
| 19 | Moderation: Reports -> remove content | "Soft delete: restorable; author is notified; I can suspend the author." |
| 20 | Reports: charts and CSV export | "Monthly registrations, attendance, resource use, engagement - all SQL aggregates." |

**Also say:** "I tested it with 151 automated tests including SQL injection, XSS, CSRF and malicious uploads - see TESTING.md." Mention honestly the limits (no e-mail verification, not deployed yet).
Show on a phone-size window (browser dev tools, 390 px) that the sidebar becomes a menu.
