# Testing

**Environment:** Ubuntu Linux, PHP 8.3, MariaDB 10.11, tested twice: PHP built-in server and Apache 2.4 + mod_php (site running in a sub-folder, like XAMPP's `htdocs`). Windows/XAMPP itself was **not** available to me, so please repeat the quick checks in the checklist below on your own computer.
**Automated run:** `2026-11-19T14:57:23` against `http://127.0.0.1:8081/project` - **151/151 passed**. Reproduce with `python tests/run_tests.py <url>` (it resets the database). Results below come straight from `tests/results.json`; nothing was typed in by hand.

## Additional verified checks (actual outputs)
| ID | Check | Result |
|---|---|---|
| X-01 | Apache: direct request for a file in `uploads/resources/` | 403 Forbidden (PASS) |
| X-02 | Apache: directory listing of `uploads/profiles/` | 403 (PASS) |
| X-03 | Apache: planted `probe.php` / `probe.phtml` in uploads | 403, not executed (PASS) |
| X-04 | Apache: planted `probe.png` containing PHP code | served as plain text, **not executed** (PASS) |
| X-05 | Apache: uploaded (re-encoded) profile image | 200 `image/png` (PASS) |
| X-06 | Apache: `config.php` requested over the web | empty output, no source leak (PASS) |
| X-07 | Migration run on an Assignment 1 database containing a user, then run twice | user row + hash kept, second run no error (PASS) |
| X-08 | Fresh `database.sql` import | 15 tables created (PASS) |
| X-09 | Horizontal overflow at 390 px width on 25 pages (`tests/screenshots.py`) | none (PASS) |
| X-10 | PHP error log during the full run | no warnings, notices or fatals (PASS) |

## Manual checklist for you (not performed by me)
- [ ] Repeat registration -> login -> dashboard -> logout in your own browser on XAMPP, then press the browser Back button after logout.
- [ ] Open the site on your phone via your computer's IP address.
- [ ] Try keyboard-only navigation (Tab, Enter) through one form.

## Test table
| Test ID | Test description | Input / action | Expected result | Actual result | Status |
|---|---|---|---|---|---|
| REG-01 | Registration page loads | GET signup.php | 200 + form | 200 | PASS |
| REG-02 | Valid registration | POST valid form | 302 -> login.php; user stored | 302 login.php | PASS |
| REG-03 | Password is stored hashed (bcrypt), never plaintext | Read users.password_hash | starts with $2y$, != password | $2y$10$e1b... | PASS |
| REG-04 | Registration creates profile row + welcome notification | Query profiles/notifications | 1 profile, 1 notification | ok | PASS |
| REG-05 | Duplicate email rejected | POST same email again | Error message, no 2nd row | 200 | PASS |
| REG-06 | Invalid email rejected | email=not-an-email | Error message | 200 | PASS |
| REG-07 | Empty fields rejected | POST empty form | Errors shown, no user | 200 | PASS |
| REG-08 | Short password rejected | password=Ab1 | Error 'at least 8' | 200 | PASS |
| REG-09 | Password mismatch rejected | confirm differs | Error 'do not match' | 200 | PASS |
| REG-10 | Password without a number rejected | password=abcdefgh | Error about letter+number | 200 | PASS |
| REG-11 | Terms must be accepted | no terms checkbox | Error message | 200 | PASS |
| REG-12 | Invalid phone rejected | phone=abc<script> | Error message | 200 | PASS |
| REG-13 | Missing CSRF token rejected | POST without csrf | Error, no user | 200 | PASS |
| REG-14 | Name with HTML accepted but stored as text | full_name=<script> | 302; stored literally | 302 | PASS |
| AUTH-01 | Wrong password shows generic message | wrong password | 'Incorrect email or password.' | Incorrect email or password. | PASS |
| AUTH-02 | Unknown email shows the SAME message (no user enumeration) | unknown email | identical message | Incorrect email or password. | PASS |
| AUTH-03 | Empty credentials rejected | empty form | Error message | 200 | PASS |
| AUTH-04 | Login without CSRF token rejected | no csrf | Error | 200 | PASS |
| AUTH-05 | Correct login redirects to dashboard | valid login | 302 -> dashboard.php | 302 dashboard.php | PASS |
| AUTH-06 | Session ID is regenerated at login (fixation protection) | compare cookie before/after | different ids | egbihu.. -> 2dnaho.. | PASS |
| AUTH-07 | Session cookie is HttpOnly + SameSite | inspect Set-Cookie | HttpOnly; SameSite=Lax | PHPSESSID=tqd6okco78m51j8seu5dkpa06s; path=/; HttpOnly; SameSite=Lax | PASS |
| AUTH-08 | last_login is recorded | query users.last_login | not NULL | ok | PASS |
| AUTH-09 | Dashboard loads for logged-in member | GET dashboard.php | 200 + welcome | 200 | PASS |
| AUTH-10 | Protected pages send no-store cache header | inspect headers | Cache-Control: no-store | no-store, no-cache, must-revalidate | PASS |
| AUTH-11 | Logged-in user visiting login is redirected | GET login.php | 302 -> dashboard | 302 | PASS |
| AUTH-12 | Logout redirects to login | GET logout.php | 302 -> login.php | login.php | PASS |
| AUTH-13 | Dashboard inaccessible after logout | GET dashboard.php | 302 -> login.php | 302 | PASS |
| AUTH-14 | Old session cookie is dead on the server (session destroyed) | replay old cookie | 302 -> login.php | 302 | PASS |
| AUTH-15 | Every member and admin page redirects anonymous visitors to login | GET 22 pages anonymously | all 302 -> login | all redirected | PASS |
| AUTH-16 | Login throttling after 5 failures | 6th wrong attempt | 'Too many failed attempts' | blocked | PASS |
| AUTH-17 | Throttling does not lock out correct login after window cleared | valid login | 302 | 302 | PASS |
| ADM-01 | Administrator login redirects to admin dashboard | admin login | 302 -> admin/index.php | admin/index.php | PASS |
| ADM-02 | All admin pages render without PHP errors | GET 11 admin pages as admin | 200, no warnings | all 200 | PASS |
| ADM-03 | Admin dashboard shows database statistics | inspect admin/index.php | Total members = 4 | matches DB | PASS |
| EVT-01 | Admin creates & publishes event | POST admin/events.php | 302; row in DB | 302 | PASS |
| EVT-02 | Publishing a new event notifies members | count notifications | >=1 'New event' | ok | PASS |
| EVT-03 | End time before start time rejected | end<start | No event saved | rejected | PASS |
| EVT-04 | Empty title/description rejected | empty | No event saved | rejected | PASS |
| EVT-05 | Member sees published events, not drafts | GET events.php | Intro to Python present; Draft absent | 200 | PASS |
| EVT-06 | Draft event detail is 404 for members | GET draft event | 404 | 404 | PASS |
| EVT-07 | Event search works | q=Python | finds event | 200 | PASS |
| EVT-08 | SQL injection string in event search is harmless | q=' OR '1'='1 | 200, no results, no SQL error | 200 | PASS |
| EVT-09 | Member registers for event | POST register | 302; registration row | 302 | PASS |
| EVT-10 | Registration creates confirmation notification | query notifications | 'Event registration confirmed' | ok | PASS |
| EVT-11 | Duplicate registration blocked | register twice | 'already registered'; still 1 row | blocked | PASS |
| EVT-12 | Member cancels registration | POST cancel | status=cancelled | cancelled | PASS |
| EVT-13 | Member can re-register after cancelling (still one row) | register again | registered, 1 row | ok | PASS |
| EVT-14 | Full event rejects registration | capacity 1, 2nd member | 'event is full' | blocked | PASS |
| EVT-15 | Registration after deadline rejected | deadline passed | 'registration has closed' | blocked | PASS |
| EVT-16 | Registration for cancelled event rejected | cancelled event | 'has been cancelled' | blocked | PASS |
| EVT-17 | Event registration without CSRF token does nothing | POST no csrf | no row for Binta | 302 | PASS |
| EVT-18 | My Events lists registrations | GET my-events.php | shows event | 200 | PASS |
| EVT-19 | Admin sees registered members | GET attendees | Aminata listed | 200 | PASS |
| EVT-20 | Admin records attendance | tick attended | attended=1 | 302 | PASS |
| EVT-21 | Dashboard training progress reflects attendance (100%) | event in the past + attended | progress 100% | 100% | PASS |
| EVT-22 | Admin edits event; registered members are notified | edit date/venue | title changed + 'Event updated' notification | ok | PASS |
| EVT-23 | Admin unpublishes event | toggle | status=draft | draft | PASS |
| EVT-24 | Admin deletes event | delete | row removed | 302 | PASS |
| EVT-25 | Attendee CSV export | export=csv | text/csv | text/csv; charset=utf-8 | PASS |
| PRF-01 | Member views own profile | GET profile.php | 200, own details | 200 | PASS |
| PRF-02 | Member updates profile | POST edit-profile | DB updated | 302 | PASS |
| PRF-03 | Valid profile photo upload (random server-chosen filename) | upload PNG | profiles/<32 hex>.png | profiles/5e737b5b36f765849dbfc27e6b85ed75.png | PASS |
| PRF-04 | Uploaded photo is served as an image | GET uploads/..png | image/png | image/png | PASS |
| PRF-05 | PHP file rejected as profile photo | upload shell.php | 'not allowed', nothing saved | rejected | PASS |
| PRF-06 | PHP code disguised as .png (fake MIME) rejected | shell.png with image/png header | rejected by content check | rejected | PASS |
| PRF-07 | GIF header + PHP payload rejected | GIF89a<?php... | rejected | rejected | PASS |
| PRF-08 | Valid PNG with PHP appended is re-encoded: payload is stripped | PNG + <?php appended | stored file has no '<?php' | payload removed | PASS |
| PRF-09 | File over 2 MB rejected | 3 MB file | 'too large' | rejected | PASS |
| PRF-10 | Executable (.exe) rejected | upload .exe | 'not allowed' | rejected | PASS |
| PRF-11 | Directory traversal in filename has no effect | filename ../../evil.png | saved inside uploads/profiles with random name only | ['aae7d4006afae3cb4e66005ac85bc74b.png'] | PASS |
| PRF-12 | Member removes photo (file deleted, DB cleared) | photo_action=remove | photo NULL | ok | PASS |
| PRF-13 | Viewing another member hides email/phone | GET profile.php?id=other | no email shown | 200 | PASS |
| PRF-14 | Profile form cannot change role/mentor flag or another member (privilege escalation attempt) | extra POST fields role=admin,user_id=other | role stays member; Binta unchanged | unchanged | PASS |
| PRF-15 | Member changes password (needs current password) | settings.php | new password verifies | 302 | PASS |
| PRF-16 | Wrong current password rejected | settings.php | error | 200 | PASS |
| RES-01 | Admin uploads a PDF resource | POST pdf | row + file saved | 302 | PASS |
| RES-02 | Admin adds a text tutorial (no file) | POST content | row saved | 302 | PASS |
| RES-03 | Admin adds an external link | POST url | row saved | 302 | PASS |
| RES-04 | javascript: URL rejected | external_url=javascript: | not saved | rejected | PASS |
| RES-05 | PHP uploaded as resource rejected (content check) | evil.php labelled pdf | not saved | rejected | PASS |
| RES-06 | Resource with no file/link/text rejected | empty | not saved | rejected | PASS |
| RES-07 | Member sees published resources only | GET resources.php | listed; draft hidden | 200 | PASS |
| RES-08 | Resource search | q=Tutorial | finds Python Tutorial | 200 | PASS |
| RES-09 | Resource category filter | category=3 | only that category | 200 | PASS |
| RES-10 | Member downloads published file via download.php | GET download.php | 200 application/pdf attachment | application/pdf | PASS |
| RES-11 | Download counter increments | query downloads | 1 | 1 | PASS |
| RES-12 | Unpublished resource file not downloadable by members | GET download unpublished | 404 | 404 | PASS |
| RES-13 | Unpublished resource page is 404 for members | GET resource.php | 404 | 404 | PASS |
| RES-14 | Path traversal via id parameter has no effect | id=../../config.php | 404 (id becomes 0) | 404 | PASS |
| RES-15 | Text tutorial is readable on the page | GET resource.php | content shown | 200 | PASS |
| RES-16 | Admin unpublishes resource | toggle | is_published=0 | 302 | PASS |
| RES-17 | Admin adds a category | cat_add | row exists | 302 | PASS |
| COM-01 | Member creates a discussion | POST community.php | 302 -> discussion | /project/discussion.php?id=1 | PASS |
| COM-02 | Stored XSS is escaped on output | title/body contain <script> | &lt;script&gt; in HTML, no live tag | escaped | PASS |
| COM-03 | Too-short discussion rejected | short title/body | errors | 200 | PASS |
| COM-04 | Member comments on a discussion | POST comment | row saved | 302 | PASS |
| COM-05 | Member replies to a comment | parent_id set | reply row with parent | 302 | PASS |
| COM-06 | Comment/reply notify the other member | query notifications | Binta notified of reply | ok | PASS |
| COM-07 | Member cannot edit ANOTHER member's post (ownership) | Binta edits Aminata's post | unchanged | unchanged | PASS |
| COM-08 | Member cannot delete ANOTHER member's post | Binta deletes Aminata's post | still exists | exists | PASS |
| COM-09 | Member cannot edit/delete another member's comment | Binta vs Aminata's comment | unchanged | unchanged | PASS |
| COM-10 | Author edits own post | edit_post | title updated | 302 | PASS |
| COM-11 | Member reports a post | report | report row open | 302 | PASS |
| COM-12 | Duplicate report prevented | report twice | still 1 report | 1 | PASS |
| COM-13 | Discussion search | q=Help | finds post | 200 | PASS |
| COM-14 | SQL injection in forum search harmless | q='; DROP TABLE users; -- | 200 and users table intact | 200 | PASS |
| COM-15 | Admin sees reported content | GET admin/community.php | report visible | 200 | PASS |
| COM-16 | Admin removes discussion; hidden from members; report resolved | remove | status removed, member 404 | ok | PASS |
| COM-17 | Admin restores content | restore | status visible | visible | PASS |
| MEN-01 | Admin designates a mentor | set_mentor | is_mentor=1 | 302 | PASS |
| MEN-02 | Member sees available mentors | GET mentorship.php | Binta listed | 200 | PASS |
| MEN-03 | Member requests mentorship | request | pending row | 302 | PASS |
| MEN-04 | Duplicate open request blocked | request again | still 1 row | 1 | PASS |
| MEN-05 | A non-mentor cannot accept someone else's request | Cara accepts request | still pending | pending | PASS |
| MEN-06 | Mentor sees incoming request | GET as mentor | topic shown | 200 | PASS |
| MEN-07 | Mentor accepts request; mentee notified | accept | accepted + notification | ok | PASS |
| MEN-08 | Mentor marks mentorship completed | complete | completed | completed | PASS |
| MEN-09 | Admin can manage mentorship status | set_status | cancelled | 302 | PASS |
| ANN-01 | Admin publishes announcement | POST | row published | 302 | PASS |
| ANN-02 | Announcement appears on member dashboard | GET dashboard | 'Welcome Day' present | 200 | PASS |
| ANN-03 | Mentor-only announcement hidden from non-mentors, visible to mentors | dashboard as member vs mentor | member no, mentor yes | ok | PASS |
| NOT-01 | Notification list with unread count | GET notifications.php | N unread > 0 | 19 unread | PASS |
| NOT-02 | Mark one notification as read | POST read | is_read=1 | 1 | PASS |
| NOT-03 | Member cannot mark ANOTHER member's notification | POST id of Binta's notification | still unread | 0 | PASS |
| NOT-04 | Mark all as read | read_all | 0 unread for member | 0 | PASS |
| NOT-05 | Mark all did not touch other members | Binta unread | >0 | ok | PASS |
| DASH-01 | Dashboard statistics come from the database | compare tiles with SQL | events/resources/discussions match DB | matches | PASS |
| DASH-02 | Personalised recommendations use profile interests | interests: python | Python workshop / tutorial suggested | ok | PASS |
| SEC-01 | Member gets 403 on every admin page | GET 8 admin pages as member | all 403 | all 403 | PASS |
| SEC-02 | 403 page reveals no admin data | inspect body | no 'Total members' | 403 | PASS |
| SEC-03 | Member cannot promote themselves via admin endpoint | POST set_role as member | 403; role unchanged | 403 | PASS |
| SEC-04 | Member cannot delete events via admin endpoint | POST delete as member | 403; event exists | 403 | PASS |
| SEC-05 | Admin action without CSRF token rejected | POST no csrf | role unchanged | 302 | PASS |
| SEC-06 | Admin cannot demote or suspend themselves (no lock-out) | self set_role/set_status | unchanged | unchanged | PASS |
| SEC-07 | SQL injection in login email fails | email=' OR '1'='1' -- | Incorrect email or password | 200 | PASS |
| SEC-08 | SQL injection in admin search harmless | q=' OR 1=1 -- | 200, no SQL error | 200 | PASS |
| SEC-09 | XSS in member name is escaped on dashboard/pages | login as <script> user | no live <script>alert | escaped | PASS |
| SEC-10 | Password hashes never appear in any page | grep for $2y$ | none | none found | PASS |
| SEC-11 | Suspended member is kicked out on next request | admin suspends Binta; Binta reloads | 302 (logout) | 302 | PASS |
| SEC-12 | Suspended member cannot log in | login while suspended | error 'suspended' | 200 | PASS |
| SEC-13 | Admin reactivates member who can log in again | set active | login ok | ok | PASS |
| SEC-14 | Non-numeric id handled gracefully | id=abc | 404, no PHP error | 404 | PASS |
| SEC-15 | Notification 'go' only works for the owner | go=<other's id> | redirect to list; other still unread | 302 | PASS |
| ADM-04 | Member list CSV export (formula-injection safe) | export=csv | text/csv | text/csv; charset=utf-8 | PASS |
| ADM-05 | Admin member search + filter | q=Aminata | only Aminata's row listed | 200 | PASS |
| ADM-06 | Admin deactivates member | inactive | status inactive | 302 | PASS |
| ADM-07 | Reports page renders with live data | GET reports | 200, shows event + attendance | 200 | PASS |
| ADM-08 | Event participation CSV export | export=events | text/csv | text/csv; charset=utf-8 | PASS |
| ADM-09 | setup-admin.php is disabled once an admin exists | GET setup-admin.php | 'already exists' | 200 | PASS |
| PUB-01 | Public homepage shows live data & logo | GET index.php | 200, logo + events | 200 | PASS |
| PUB-02 | Stylesheet served | GET style.css | 200 | 200 | PASS |
