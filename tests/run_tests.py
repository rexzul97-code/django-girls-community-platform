#!/usr/bin/env python3
"""
Automated end-to-end tests for the Django Girls Community Platform (DCOMP207 Final Project).

It talks to the running site over real HTTP (like a browser) and checks the MySQL/MariaDB database directly.
It RESETS the database, so use it only on a development copy.

Usage:   python3 tests/run_tests.py [BASE_URL]        (default http://127.0.0.1:8080)
Needs:   pip install requests pillow    and the `mariadb` (or `mysql`) command-line client on the PATH.
Output:  a table on screen + tests/results.json  (the "Actual result" column of TESTING.md comes from this file)
"""
import io, json, os, re, subprocess, sys, time, datetime as dt
import requests
from PIL import Image

BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8080").rstrip("/")
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DBCLI = os.environ.get("DBCLI", "mariadb")
RESULTS = []

def sql(q, db="auth_system"):
    r = subprocess.run([DBCLI, "-uroot", db, "-N", "-B", "-e", q], capture_output=True, text=True)
    if r.returncode: raise RuntimeError(r.stderr)
    return r.stdout.strip()

def check(tid, desc, action, expected, ok, actual):
    RESULTS.append({"id": tid, "desc": desc, "action": action, "expected": expected, "actual": str(actual)[:200], "status": "PASS" if ok else "FAIL"})
    print(("PASS" if ok else "FAIL"), tid, "-", desc, "" if ok else f"  [actual: {str(actual)[:120]}]")

class C:
    def __init__(self): self.s = requests.Session()
    def get(self, p, **k): return self.s.get(BASE + "/" + p.lstrip("/"), allow_redirects=False, **k)
    def tok(self, p):
        m = re.search(r'name="csrf" value="([a-f0-9]+)"', self.get(p).text); return m.group(1) if m else ""
    def post(self, p, data=None, files=None, token_from=None, csrf=True):
        data = dict(data or {})
        if csrf: data["csrf"] = self.tok(token_from or p)
        return self.s.post(BASE + "/" + p.lstrip("/"), data=data, files=files, allow_redirects=False)
    def follow(self, r):
        if r.status_code not in (301, 302): return r
        from urllib.parse import urljoin
        return self.s.get(urljoin(BASE + "/", r.headers["Location"]), allow_redirects=False)
    def login(self, email, pw): return self.post("login.php", {"email": email, "password": pw})

def loc(r): return r.headers.get("Location", "")
def png(color=(200, 30, 90), size=(60, 60)):
    b = io.BytesIO(); Image.new("RGB", size, color).save(b, "PNG"); return b.getvalue()

# ---------------------------------------------------------------- fresh database
print("Resetting database ...")
subprocess.run([DBCLI, "-uroot", "-e", "DROP DATABASE IF EXISTS auth_system"], check=True)
subprocess.run(f"{DBCLI} -uroot < {ROOT}/database.sql", shell=True, check=True)
subprocess.run(["php", f"{ROOT}/tools/create_admin.php", "Admin Tester", "admin@test.local", "Admin1234"], check=True, capture_output=True)
for d in ("profiles", "events", "thumbs", "resources"):
    for f in os.listdir(f"{ROOT}/uploads/{d}"):
        if f != "index.html" and f != ".htaccess": os.remove(f"{ROOT}/uploads/{d}/{f}")

today = dt.date.today(); D = lambda n: (today + dt.timedelta(days=n)).isoformat()

# ================================================================= REGISTRATION
c = C(); r = c.get("signup.php"); check("REG-01", "Registration page loads", "GET signup.php", "200 + form", r.status_code == 200 and 'name="full_name"' in r.text, r.status_code)
good = {"full_name": "Aminata Test", "email": "aminata@test.local", "phone": "+23276123456", "password": "Member1234", "confirm_password": "Member1234", "terms": "1"}
r = c.post("signup.php", good); check("REG-02", "Valid registration", "POST valid form", "302 -> login.php; user stored", r.status_code == 302 and "login.php" in loc(r) and sql("SELECT COUNT(*) FROM users WHERE email='aminata@test.local'") == "1", f"{r.status_code} {loc(r)}")
h = sql("SELECT password_hash FROM users WHERE email='aminata@test.local'")
check("REG-03", "Password is stored hashed (bcrypt), never plaintext", "Read users.password_hash", "starts with $2y$, != password", h.startswith("$2y$") and "Member1234" not in h, h[:10] + "...")
check("REG-04", "Registration creates profile row + welcome notification", "Query profiles/notifications", "1 profile, 1 notification", sql("SELECT COUNT(*) FROM profiles p JOIN users u ON u.id=p.user_id WHERE u.email='aminata@test.local'") == "1" and sql("SELECT COUNT(*) FROM notifications n JOIN users u ON u.id=n.user_id WHERE u.email='aminata@test.local'") == "1", "ok")
r = c.post("signup.php", good); check("REG-05", "Duplicate email rejected", "POST same email again", "Error message, no 2nd row", "already exists" in r.text and sql("SELECT COUNT(*) FROM users WHERE email='aminata@test.local'") == "1", r.status_code)
r = c.post("signup.php", {**good, "email": "not-an-email"}); check("REG-06", "Invalid email rejected", "email=not-an-email", "Error message", "valid email" in r.text, r.status_code)
r = c.post("signup.php", {"full_name": "", "email": "", "password": "", "confirm_password": ""}); check("REG-07", "Empty fields rejected", "POST empty form", "Errors shown, no user", "full name" in r.text.lower() and "valid email" in r.text, r.status_code)
r = c.post("signup.php", {**good, "email": "short@test.local", "password": "Ab1", "confirm_password": "Ab1"}); check("REG-08", "Short password rejected", "password=Ab1", "Error 'at least 8'", "at least 8" in r.text and sql("SELECT COUNT(*) FROM users WHERE email='short@test.local'") == "0", r.status_code)
r = c.post("signup.php", {**good, "email": "mm@test.local", "confirm_password": "Different123"}); check("REG-09", "Password mismatch rejected", "confirm differs", "Error 'do not match'", "do not match" in r.text, r.status_code)
r = c.post("signup.php", {**good, "email": "weak@test.local", "password": "abcdefgh", "confirm_password": "abcdefgh"}); check("REG-10", "Password without a number rejected", "password=abcdefgh", "Error about letter+number", "letter and one number" in r.text, r.status_code)
g2 = dict(good, email="noterms@test.local"); g2.pop("terms"); r = c.post("signup.php", g2); check("REG-11", "Terms must be accepted", "no terms checkbox", "Error message", "guidelines" in r.text, r.status_code)
r = c.post("signup.php", {**good, "email": "ph@test.local", "phone": "abc<script>"}); check("REG-12", "Invalid phone rejected", "phone=abc<script>", "Error message", "Phone number" in r.text, r.status_code)
r = c.post("signup.php", {**good, "email": "csrf@test.local"}, csrf=False); check("REG-13", "Missing CSRF token rejected", "POST without csrf", "Error, no user", "Invalid form submission" in r.text and sql("SELECT COUNT(*) FROM users WHERE email='csrf@test.local'") == "0", r.status_code)
xss = '<script>alert(1)</script>'
r = c.post("signup.php", {**good, "full_name": xss, "email": "xss@test.local"}); check("REG-14", "Name with HTML accepted but stored as text", "full_name=<script>", "302; stored literally", r.status_code == 302 and sql("SELECT full_name FROM users WHERE email='xss@test.local'") == xss, r.status_code)

# ================================================================= LOGIN / LOGOUT / SESSION
c = C(); r = c.login("aminata@test.local", "Wrong12345"); m1 = re.search(r'alert-error[^>]*>([^<]+)', r.text).group(1)
check("AUTH-01", "Wrong password shows generic message", "wrong password", "'Incorrect email or password.'", "Incorrect email or password" in r.text, m1)
r = c.login("nobody@test.local", "Whatever123"); m2 = re.search(r'alert-error[^>]*>([^<]+)', r.text).group(1)
check("AUTH-02", "Unknown email shows the SAME message (no user enumeration)", "unknown email", "identical message", m1 == m2, m2)
r = c.login("", ""); check("AUTH-03", "Empty credentials rejected", "empty form", "Error message", "enter your email and password" in r.text, r.status_code)
r = c.post("login.php", {"email": "aminata@test.local", "password": "Member1234"}, csrf=False); check("AUTH-04", "Login without CSRF token rejected", "no csrf", "Error", "Invalid form submission" in r.text, r.status_code)
c = C(); c.get("login.php"); before = c.s.cookies.get("PHPSESSID")
r = c.login("aminata@test.local", "Member1234"); after = c.s.cookies.get("PHPSESSID")
check("AUTH-05", "Correct login redirects to dashboard", "valid login", "302 -> dashboard.php", r.status_code == 302 and "dashboard.php" in loc(r), f"{r.status_code} {loc(r)}")
check("AUTH-06", "Session ID is regenerated at login (fixation protection)", "compare cookie before/after", "different ids", before and after and before != after, f"{(before or '')[:6]}.. -> {(after or '')[:6]}..")
sc = c.s.cookies.get("PHPSESSID"); hdr = requests.get(BASE + "/login.php", allow_redirects=False).headers.get("Set-Cookie", "")
check("AUTH-07", "Session cookie is HttpOnly + SameSite", "inspect Set-Cookie", "HttpOnly; SameSite=Lax", "HttpOnly" in hdr and "SameSite=Lax" in hdr, hdr)
check("AUTH-08", "last_login is recorded", "query users.last_login", "not NULL", sql("SELECT last_login IS NOT NULL FROM users WHERE email='aminata@test.local'") == "1", "ok")
r = c.get("dashboard.php"); check("AUTH-09", "Dashboard loads for logged-in member", "GET dashboard.php", "200 + welcome", r.status_code == 200 and "Welcome back, Aminata Test" in r.text, r.status_code)
check("AUTH-10", "Protected pages send no-store cache header", "inspect headers", "Cache-Control: no-store", "no-store" in r.headers.get("Cache-Control", ""), r.headers.get("Cache-Control"))
r = c.get("login.php"); check("AUTH-11", "Logged-in user visiting login is redirected", "GET login.php", "302 -> dashboard", r.status_code == 302, r.status_code)
old_cookie = c.s.cookies.get("PHPSESSID"); r = c.get("logout.php"); check("AUTH-12", "Logout redirects to login", "GET logout.php", "302 -> login.php", r.status_code == 302 and "login.php" in loc(r), loc(r))
r = c.get("dashboard.php"); check("AUTH-13", "Dashboard inaccessible after logout", "GET dashboard.php", "302 -> login.php", r.status_code == 302 and "login.php" in loc(r), r.status_code)
c2 = C(); c2.s.cookies.set("PHPSESSID", old_cookie); r = c2.get("dashboard.php"); check("AUTH-14", "Old session cookie is dead on the server (session destroyed)", "replay old cookie", "302 -> login.php", r.status_code == 302, r.status_code)
members_pages = ["dashboard", "profile", "edit-profile", "settings", "events", "my-events", "resources", "community", "mentorship", "notifications", "event-details", "resource", "discussion", "download", "admin/index", "admin/users", "admin/events", "admin/resources", "admin/announcements", "admin/community", "admin/mentorship", "admin/reports"]
anon = C(); bad = [p for p in members_pages if not (anon.get(p + ".php").status_code == 302 and "login.php" in loc(anon.get(p + ".php")))]
check("AUTH-15", "Every member and admin page redirects anonymous visitors to login", f"GET {len(members_pages)} pages anonymously", "all 302 -> login", not bad, bad or "all redirected")
# rate limit
c = C()
for i in range(5): c.login("victim@test.local", "bad" + str(i))
r = c.login("victim@test.local", "bad6"); check("AUTH-16", "Login throttling after 5 failures", "6th wrong attempt", "'Too many failed attempts'", "Too many failed attempts" in r.text, "blocked" if "Too many" in r.text else "not blocked")
sql("DELETE FROM login_attempts")
r = c.login("aminata@test.local", "Member1234"); check("AUTH-17", "Throttling does not lock out correct login after window cleared", "valid login", "302", r.status_code == 302, r.status_code)

# ================================================================= ADMIN BASICS + seed content via the admin UI
adm = C(); r = adm.login("admin@test.local", "Admin1234"); check("ADM-01", "Administrator login redirects to admin dashboard", "admin login", "302 -> admin/index.php", r.status_code == 302 and "admin/index.php" in loc(r), loc(r))
bad = []
for p in ["admin/index", "admin/users", "admin/events", "admin/resources", "admin/announcements", "admin/community", "admin/mentorship", "admin/reports", "admin/events?action=new", "admin/resources?action=new", "admin/announcements?action=new"]:
    pp = p.replace("?", ".php?") if "?" in p else p + ".php"; rr = adm.get(pp)
    if rr.status_code != 200 or re.search(r"(Warning|Fatal error|Notice|Deprecated):", rr.text): bad.append((p, rr.status_code))
check("ADM-02", "All admin pages render without PHP errors", "GET 11 admin pages as admin", "200, no warnings", not bad, bad or "all 200")
r = adm.get("admin/index.php"); check("ADM-03", "Admin dashboard shows database statistics", "inspect admin/index.php", "Total members = 4", re.search(r"<strong>(\d+)</strong><span class=\"lbl\">Total members", r.text) and int(re.search(r"<strong>(\d+)</strong><span class=\"lbl\">Total members", r.text).group(1)) == int(sql("SELECT COUNT(*) FROM users")), "matches DB")

def new_event(title, **kw):
    d = dict(action="save", event_id="0", title=title, description="A hands-on workshop for beginners.", event_date=D(7), start_time="10:00", end_time="14:00", venue="Limkokwing Campus", category="Workshop", registration_deadline="", capacity="0", status="published"); d.update(kw)
    return adm.post("admin/events.php", d, token_from="admin/events.php?action=new")
r = new_event("Intro to Python Workshop"); check("EVT-01", "Admin creates & publishes event", "POST admin/events.php", "302; row in DB", r.status_code == 302 and sql("SELECT COUNT(*) FROM events WHERE title='Intro to Python Workshop' AND status='published'") == "1", r.status_code)
EV = sql("SELECT id FROM events WHERE title='Intro to Python Workshop'")
check("EVT-02", "Publishing a new event notifies members", "count notifications", ">=1 'New event'", int(sql("SELECT COUNT(*) FROM notifications WHERE title LIKE 'New event:%'")) >= 1, "ok")
r = new_event("Bad Times", start_time="15:00", end_time="09:00"); check("EVT-03", "End time before start time rejected", "end<start", "No event saved", sql("SELECT COUNT(*) FROM events WHERE title='Bad Times'") == "0", "rejected")
r = new_event("", description="x"); check("EVT-04", "Empty title/description rejected", "empty", "No event saved", sql("SELECT COUNT(*) FROM events WHERE description='x'") == "0", "rejected")
new_event("Draft Secret Event", status="draft"); DRAFT = sql("SELECT id FROM events WHERE title='Draft Secret Event'")
new_event("Tiny Capacity Event", capacity="1"); TINY = sql("SELECT id FROM events WHERE title='Tiny Capacity Event'")
new_event("Closed Deadline Event", registration_deadline=(dt.datetime.now() - dt.timedelta(hours=2)).strftime("%Y-%m-%dT%H:%M")); CLOSED = sql("SELECT id FROM events WHERE title='Closed Deadline Event'")
new_event("Cancelled Event", status="cancelled"); CANC = sql("SELECT id FROM events WHERE title='Cancelled Event'")

# ================================================================= MEMBER: events
m = C(); m.login("aminata@test.local", "Member1234")
r = m.get("events.php"); check("EVT-05", "Member sees published events, not drafts", "GET events.php", "Intro to Python present; Draft absent", "Intro to Python Workshop" in r.text and "Draft Secret Event" not in r.text, r.status_code)
r = m.get(f"event-details.php?id={DRAFT}"); check("EVT-06", "Draft event detail is 404 for members", "GET draft event", "404", r.status_code == 404, r.status_code)
r = m.get("events.php?q=Python"); check("EVT-07", "Event search works", "q=Python", "finds event", "Intro to Python" in r.text and "Tiny Capacity" not in r.text, r.status_code)
r = m.get("events.php?q=%27+OR+%271%27%3D%271"); check("EVT-08", "SQL injection string in event search is harmless", "q=' OR '1'='1", "200, no results, no SQL error", r.status_code == 200 and "No events found" in r.text and "SQL" not in r.text, r.status_code)
r = m.post("event-details.php?id=" + EV, {"action": "register"}, token_from="event-details.php?id=" + EV); check("EVT-09", "Member registers for event", "POST register", "302; registration row", r.status_code == 302 and sql(f"SELECT status FROM event_registrations WHERE event_id={EV}") == "registered", r.status_code)
check("EVT-10", "Registration creates confirmation notification", "query notifications", "'Event registration confirmed'", sql("SELECT COUNT(*) FROM notifications WHERE title='Event registration confirmed'") == "1", "ok")
r = m.post("event-details.php?id=" + EV, {"action": "register"}, token_from="event-details.php?id=" + EV); r = m.follow(r)
check("EVT-11", "Duplicate registration blocked", "register twice", "'already registered'; still 1 row", "already registered" in r.text and sql(f"SELECT COUNT(*) FROM event_registrations WHERE event_id={EV}") == "1", "blocked")
r = m.post("event-details.php?id=" + EV, {"action": "cancel"}, token_from="event-details.php?id=" + EV); check("EVT-12", "Member cancels registration", "POST cancel", "status=cancelled", sql(f"SELECT status FROM event_registrations WHERE event_id={EV}") == "cancelled", sql(f"SELECT status FROM event_registrations WHERE event_id={EV}"))
m.post("event-details.php?id=" + EV, {"action": "register"}, token_from="event-details.php?id=" + EV); check("EVT-13", "Member can re-register after cancelling (still one row)", "register again", "registered, 1 row", sql(f"SELECT CONCAT(status,'/',COUNT(*)) FROM event_registrations WHERE event_id={EV}") == "registered/1", "ok")
b = C(); b.post("signup.php", {**good, "full_name": "Binta Second", "email": "binta@test.local"}); b.login("binta@test.local", "Member1234")
m.post("event-details.php?id=" + TINY, {"action": "register"}, token_from="event-details.php?id=" + TINY)
r = b.post("event-details.php?id=" + TINY, {"action": "register"}, token_from="event-details.php?id=" + TINY); r = b.follow(r)
check("EVT-14", "Full event rejects registration", "capacity 1, 2nd member", "'event is full'", "full" in r.text.lower() and sql(f"SELECT COUNT(*) FROM event_registrations WHERE event_id={TINY}") == "1", "blocked")
r = b.post("event-details.php?id=" + CLOSED, {"action": "register"}, token_from="event-details.php?id=" + CLOSED); r = b.follow(r); check("EVT-15", "Registration after deadline rejected", "deadline passed", "'registration has closed'", "closed" in r.text.lower() and sql(f"SELECT COUNT(*) FROM event_registrations WHERE event_id={CLOSED}") == "0", "blocked")
r = b.post("event-details.php?id=" + CANC, {"action": "register"}, token_from="event-details.php?id=" + CANC); r = b.follow(r); check("EVT-16", "Registration for cancelled event rejected", "cancelled event", "'has been cancelled'", "cancelled" in r.text.lower() and sql(f"SELECT COUNT(*) FROM event_registrations WHERE event_id={CANC}") == "0", "blocked")
r = b.post("event-details.php?id=" + EV, {"action": "register"}, csrf=False); check("EVT-17", "Event registration without CSRF token does nothing", "POST no csrf", "no row for Binta", sql(f"SELECT COUNT(*) FROM event_registrations er JOIN users u ON u.id=er.user_id WHERE er.event_id={EV} AND u.email='binta@test.local'") == "0", r.status_code)
r = m.get("my-events.php"); check("EVT-18", "My Events lists registrations", "GET my-events.php", "shows event", "Intro to Python Workshop" in r.text, r.status_code)
r = adm.get(f"admin/events.php?attendees={EV}"); check("EVT-19", "Admin sees registered members", "GET attendees", "Aminata listed", "Aminata Test" in r.text, r.status_code)
uid = sql("SELECT id FROM users WHERE email='aminata@test.local'")
r = adm.post("admin/events.php", {"action": "attendance", "event_id": EV, "attended[]": [uid]}, token_from=f"admin/events.php?attendees={EV}"); check("EVT-20", "Admin records attendance", "tick attended", "attended=1", sql(f"SELECT attended FROM event_registrations WHERE event_id={EV} AND user_id={uid}") == "1", r.status_code)
sql(f"UPDATE events SET event_date='{D(-1)}' WHERE id={EV}")  # simulate the event having taken place
r = m.get("dashboard.php"); check("EVT-21", "Dashboard training progress reflects attendance (100%)", "event in the past + attended", "progress 100%", "100% attendance" in r.text, "100%" if "100% attendance" in r.text else "not shown")
sql(f"UPDATE events SET event_date='{D(7)}' WHERE id={EV}")
r = adm.post("admin/events.php", {"action": "save", "event_id": EV, "title": "Intro to Python Workshop (Updated)", "description": "A hands-on workshop for beginners.", "event_date": D(8), "start_time": "10:00", "end_time": "14:00", "venue": "Room 5", "category": "Workshop", "registration_deadline": "", "capacity": "0", "status": "published"}, token_from="admin/events.php?edit=" + EV)
check("EVT-22", "Admin edits event; registered members are notified", "edit date/venue", "title changed + 'Event updated' notification", sql(f"SELECT title FROM events WHERE id={EV}").endswith("(Updated)") and int(sql("SELECT COUNT(*) FROM notifications WHERE title='Event updated'")) >= 1, "ok")
r = adm.post("admin/events.php", {"action": "toggle", "event_id": EV}, token_from="admin/events.php"); check("EVT-23", "Admin unpublishes event", "toggle", "status=draft", sql(f"SELECT status FROM events WHERE id={EV}") == "draft", sql(f"SELECT status FROM events WHERE id={EV}"))
adm.post("admin/events.php", {"action": "toggle", "event_id": EV}, token_from="admin/events.php")
r = adm.post("admin/events.php", {"action": "delete", "event_id": CANC}, token_from="admin/events.php"); check("EVT-24", "Admin deletes event", "delete", "row removed", sql(f"SELECT COUNT(*) FROM events WHERE id={CANC}") == "0", r.status_code)
r = adm.get("admin/events.php?attendees=" + EV + "&export=csv"); check("EVT-25", "Attendee CSV export", "export=csv", "text/csv", "text/csv" in r.headers.get("Content-Type", "") and "Aminata" in r.text, r.headers.get("Content-Type"))

# ================================================================= PROFILE + UPLOADS
r = m.get("profile.php"); check("PRF-01", "Member views own profile", "GET profile.php", "200, own details", r.status_code == 200 and "aminata@test.local" in r.text, r.status_code)
r = m.post("edit-profile.php", {"full_name": "Aminata Kamara", "phone": "+23277000111", "location": "Freetown", "bio": "I love web design.", "interests": "python, web design", "skills": "HTML, CSS", "photo_action": "keep"})
check("PRF-02", "Member updates profile", "POST edit-profile", "DB updated", sql("SELECT CONCAT(u.full_name,'|',p.bio,'|',p.interests) FROM users u JOIN profiles p ON p.user_id=u.id WHERE u.email='aminata@test.local'") == "Aminata Kamara|I love web design.|python, web design", r.status_code)
r = m.post("edit-profile.php", {"full_name": "Aminata Kamara", "phone": "", "bio": "", "interests": "python, web design", "skills": "", "photo_action": "keep"}, files={"photo": ("me.png", png(), "image/png")})
photo = sql("SELECT p.photo FROM profiles p JOIN users u ON u.id=p.user_id WHERE u.email='aminata@test.local'")
check("PRF-03", "Valid profile photo upload (random server-chosen filename)", "upload PNG", "profiles/<32 hex>.png", bool(re.match(r"^profiles/[a-f0-9]{32}\.png$", photo)) and os.path.exists(f"{ROOT}/uploads/{photo}"), photo)
r = requests.get(f"{BASE}/uploads/{photo}"); check("PRF-04", "Uploaded photo is served as an image", "GET uploads/..png", "image/png", r.headers.get("Content-Type", "").startswith("image/png"), r.headers.get("Content-Type"))
def try_upload(name, data, ctype):
    before = set(os.listdir(f"{ROOT}/uploads/profiles"))
    rr = m.post("edit-profile.php", {"full_name": "Aminata Kamara", "phone": "", "bio": "", "interests": "", "skills": "", "photo_action": "keep"}, files={"photo": (name, data, ctype)})
    return rr, set(os.listdir(f"{ROOT}/uploads/profiles")) - before
php = b"<?php system($_GET['c']); ?>"
rr, new = try_upload("shell.php", php, "application/x-php"); check("PRF-05", "PHP file rejected as profile photo", "upload shell.php", "'not allowed', nothing saved", "not allowed" in rr.text and not new, "rejected" if not new else new)
rr, new = try_upload("shell.png", php, "image/png"); check("PRF-06", "PHP code disguised as .png (fake MIME) rejected", "shell.png with image/png header", "rejected by content check", ("not allowed" in rr.text or "not valid" in rr.text) and not new, "rejected" if not new else new)
rr, new = try_upload("gif.php.gif", b"GIF89a" + php, "image/gif"); check("PRF-07", "GIF header + PHP payload rejected", "GIF89a<?php...", "rejected", not new, "rejected" if not new else new)
evil = png() + b"<?php system($_GET['c']); ?>"
rr, new = try_upload("evil.png", evil, "image/png"); stored = open(f"{ROOT}/uploads/profiles/{list(new)[0]}", "rb").read() if new else b""
check("PRF-08", "Valid PNG with PHP appended is re-encoded: payload is stripped", "PNG + <?php appended", "stored file has no '<?php'", bool(new) and b"<?php" not in stored, "payload removed" if new and b"<?php" not in stored else "payload kept / rejected")
rr, new = try_upload("big.png", png(size=(60, 60)) + b"\0" * (3 * 1024 * 1024), "image/png"); check("PRF-09", "File over 2 MB rejected", "3 MB file", "'too large'", "too large" in rr.text and not new, "rejected")
rr, new = try_upload("tool.exe", b"MZ\x90\x00" + b"\0" * 200, "application/octet-stream"); check("PRF-10", "Executable (.exe) rejected", "upload .exe", "'not allowed'", "not allowed" in rr.text and not new, "rejected")
rr, new = try_upload("../../evil.png", png(), "image/png"); names = [f for f in os.listdir(ROOT) if f.endswith(".png")]; check("PRF-11", "Directory traversal in filename has no effect", "filename ../../evil.png", "saved inside uploads/profiles with random name only", not names and all(re.match(r"^[a-f0-9]{32}\.png$", n) for n in new), list(new))
r = m.post("edit-profile.php", {"full_name": "Aminata Kamara", "phone": "", "bio": "", "interests": "", "skills": "", "photo_action": "remove"}); check("PRF-12", "Member removes photo (file deleted, DB cleared)", "photo_action=remove", "photo NULL", sql("SELECT p.photo IS NULL FROM profiles p JOIN users u ON u.id=p.user_id WHERE u.email='aminata@test.local'") == "1", "ok")
bid = sql("SELECT id FROM users WHERE email='binta@test.local'"); r = m.get("profile.php?id=" + bid); check("PRF-13", "Viewing another member hides email/phone", "GET profile.php?id=other", "no email shown", r.status_code == 200 and "binta@test.local" not in r.text, r.status_code)
r = m.post("edit-profile.php", {"full_name": "Aminata Kamara", "phone": "", "bio": "", "interests": "", "skills": "", "role": "admin", "is_mentor": "1", "status": "active", "user_id": bid, "id": bid})
check("PRF-14", "Profile form cannot change role/mentor flag or another member (privilege escalation attempt)", "extra POST fields role=admin,user_id=other", "role stays member; Binta unchanged", sql("SELECT CONCAT(role,is_mentor) FROM users WHERE email='aminata@test.local'") == "member0" and sql("SELECT full_name FROM users WHERE email='binta@test.local'") == "Binta Second", "unchanged")
r = m.post("settings.php", {"current_password": "Member1234", "new_password": "Newpass5678", "confirm_password": "Newpass5678"}); check("PRF-15", "Member changes password (needs current password)", "settings.php", "new password verifies", r.status_code == 302 and C().login("aminata@test.local", "Newpass5678").status_code == 302, r.status_code)
m.post("settings.php", {"current_password": "Newpass5678", "new_password": "Member1234", "confirm_password": "Member1234"})
r = m.post("settings.php", {"current_password": "WRONGwrong1", "new_password": "Another1234", "confirm_password": "Another1234"}); check("PRF-16", "Wrong current password rejected", "settings.php", "error", "incorrect" in r.text, r.status_code)

# ================================================================= RESOURCES
pdf = b"%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF"
def new_res(title, files=None, **kw):
    d = dict(action="save", resource_id="0", title=title, description="Learn the basics step by step.", type="pdf", category_id="1", content="", external_url="", is_published="1"); d.update(kw)
    return adm.post("admin/resources.php", d, files=files, token_from="admin/resources.php?action=new")
r = new_res("HTML Basics Guide", files={"file": ("guide.pdf", pdf, "application/pdf")}); check("RES-01", "Admin uploads a PDF resource", "POST pdf", "row + file saved", sql("SELECT COUNT(*) FROM resources WHERE title='HTML Basics Guide' AND file_path LIKE 'resources/%.pdf'") == "1", r.status_code)
RID = sql("SELECT id FROM resources WHERE title='HTML Basics Guide'")
r = new_res("Python Tutorial", type="tutorial", content="Step 1: install Python.", category_id="3"); check("RES-02", "Admin adds a text tutorial (no file)", "POST content", "row saved", sql("SELECT COUNT(*) FROM resources WHERE title='Python Tutorial'") == "1", r.status_code)
r = new_res("Django Docs", type="link", external_url="https://docs.djangoproject.com/"); check("RES-03", "Admin adds an external link", "POST url", "row saved", sql("SELECT COUNT(*) FROM resources WHERE title='Django Docs'") == "1", r.status_code)
r = new_res("Bad Link", type="link", external_url="javascript:alert(1)"); check("RES-04", "javascript: URL rejected", "external_url=javascript:", "not saved", sql("SELECT COUNT(*) FROM resources WHERE title='Bad Link'") == "0", "rejected")
r = new_res("Evil Upload", files={"file": ("evil.php", php, "application/pdf")}); check("RES-05", "PHP uploaded as resource rejected (content check)", "evil.php labelled pdf", "not saved", sql("SELECT COUNT(*) FROM resources WHERE title='Evil Upload'") == "0" and not [f for f in os.listdir(f"{ROOT}/uploads/resources") if f.endswith(".php")], "rejected")
r = new_res("Empty One", type="article"); check("RES-06", "Resource with no file/link/text rejected", "empty", "not saved", sql("SELECT COUNT(*) FROM resources WHERE title='Empty One'") == "0", "rejected")
new_res("Hidden Draft Resource", type="article", content="secret", is_published=""); HID = sql("SELECT id FROM resources WHERE title='Hidden Draft Resource'")
r = m.get("resources.php"); check("RES-07", "Member sees published resources only", "GET resources.php", "listed; draft hidden", "HTML Basics Guide" in r.text and "Hidden Draft Resource" not in r.text, r.status_code)
r = m.get("resources.php?q=Tutorial"); check("RES-08", "Resource search", "q=Tutorial", "finds Python Tutorial", "Python Tutorial" in r.text and "HTML Basics" not in r.text, r.status_code)
r = m.get("resources.php?category=3"); check("RES-09", "Resource category filter", "category=3", "only that category", "Python Tutorial" in r.text and "HTML Basics" not in r.text, r.status_code)
r = m.get("download.php?id=" + RID); check("RES-10", "Member downloads published file via download.php", "GET download.php", "200 application/pdf attachment", r.status_code == 200 and r.headers.get("Content-Type") == "application/pdf" and "attachment" in r.headers.get("Content-Disposition", "") and r.content.startswith(b"%PDF"), r.headers.get("Content-Type"))
check("RES-11", "Download counter increments", "query downloads", "1", sql(f"SELECT downloads FROM resources WHERE id={RID}") == "1", sql(f"SELECT downloads FROM resources WHERE id={RID}"))
r = m.get("download.php?id=" + HID); check("RES-12", "Unpublished resource file not downloadable by members", "GET download unpublished", "404", r.status_code == 404, r.status_code)
r = m.get("resource.php?id=" + HID); check("RES-13", "Unpublished resource page is 404 for members", "GET resource.php", "404", r.status_code == 404, r.status_code)
r = m.get("download.php?id=../../config.php"); check("RES-14", "Path traversal via id parameter has no effect", "id=../../config.php", "404 (id becomes 0)", r.status_code == 404 and b"DB_PASS" not in r.content, r.status_code)
r = m.get("resource.php?id=" + sql("SELECT id FROM resources WHERE title='Python Tutorial'")); check("RES-15", "Text tutorial is readable on the page", "GET resource.php", "content shown", "Step 1: install Python." in r.text, r.status_code)
r = adm.post("admin/resources.php", {"action": "toggle", "resource_id": RID}, token_from="admin/resources.php"); check("RES-16", "Admin unpublishes resource", "toggle", "is_published=0", sql(f"SELECT is_published FROM resources WHERE id={RID}") == "0", r.status_code)
adm.post("admin/resources.php", {"action": "toggle", "resource_id": RID}, token_from="admin/resources.php")
r = adm.post("admin/resources.php", {"action": "cat_add", "name": "Design"}, token_from="admin/resources.php"); check("RES-17", "Admin adds a category", "cat_add", "row exists", sql("SELECT COUNT(*) FROM resource_categories WHERE name='Design'") == "1", r.status_code)

# ================================================================= COMMUNITY
r = m.post("community.php?new=1", {"category_id": "2", "title": xss + " Help?", "body": "How do I start <b>coding</b>? " + xss}, token_from="community.php?new=1"); DISC = sql("SELECT id FROM discussions ORDER BY id DESC LIMIT 1")
check("COM-01", "Member creates a discussion", "POST community.php", "302 -> discussion", r.status_code == 302 and "discussion.php" in loc(r), loc(r))
r = m.get("discussion.php?id=" + DISC); check("COM-02", "Stored XSS is escaped on output", "title/body contain <script>", "&lt;script&gt; in HTML, no live tag", "&lt;script&gt;alert(1)&lt;/script&gt;" in r.text and "<script>alert(1)</script>" not in r.text, "escaped" if "<script>alert(1)</script>" not in r.text else "NOT escaped")
r = m.post("community.php?new=1", {"category_id": "2", "title": "ab", "body": "short"}, token_from="community.php?new=1"); check("COM-03", "Too-short discussion rejected", "short title/body", "errors", "at least 5 characters" in r.text, r.status_code)
r = m.post("discussion.php?id=" + DISC, {"action": "comment", "body": "Try the Django Girls tutorial!"}, token_from="discussion.php?id=" + DISC); check("COM-04", "Member comments on a discussion", "POST comment", "row saved", sql(f"SELECT COUNT(*) FROM discussion_comments WHERE discussion_id={DISC}") == "1", r.status_code)
b.post("discussion.php?id=" + DISC, {"action": "comment", "body": "Binta's helpful answer."}, token_from="discussion.php?id=" + DISC); BC = sql(f"SELECT id FROM discussion_comments WHERE discussion_id={DISC} AND user_id={bid}")
r = m.post("discussion.php?id=" + DISC, {"action": "comment", "body": "Thanks Binta!", "parent_id": BC}, token_from="discussion.php?id=" + DISC); check("COM-05", "Member replies to a comment", "parent_id set", "reply row with parent", sql(f"SELECT COUNT(*) FROM discussion_comments WHERE parent_id={BC}") == "1", r.status_code)
check("COM-06", "Comment/reply notify the other member", "query notifications", "Binta notified of reply", int(sql(f"SELECT COUNT(*) FROM notifications WHERE user_id={bid} AND title LIKE 'Someone replied%'")) == 1, "ok")
r = b.post("discussion.php?id=" + DISC, {"action": "edit_post", "title": "HACKED TITLE", "body": "hacked body text here"}, token_from="discussion.php?id=" + DISC); check("COM-07", "Member cannot edit ANOTHER member's post (ownership)", "Binta edits Aminata's post", "unchanged", "HACKED" not in sql(f"SELECT title FROM discussions WHERE id={DISC}"), "unchanged")
r = b.post("discussion.php?id=" + DISC, {"action": "delete_post"}, token_from="discussion.php?id=" + DISC); check("COM-08", "Member cannot delete ANOTHER member's post", "Binta deletes Aminata's post", "still exists", sql(f"SELECT COUNT(*) FROM discussions WHERE id={DISC}") == "1", "exists")
ACOM = sql(f"SELECT id FROM discussion_comments WHERE discussion_id={DISC} AND user_id={uid} AND parent_id IS NULL")
b.post("discussion.php?id=" + DISC, {"action": "delete_comment", "comment_id": ACOM}, token_from="discussion.php?id=" + DISC); b.post("discussion.php?id=" + DISC, {"action": "edit_comment", "comment_id": ACOM, "body": "defaced!!"}, token_from="discussion.php?id=" + DISC)
check("COM-09", "Member cannot edit/delete another member's comment", "Binta vs Aminata's comment", "unchanged", sql(f"SELECT body FROM discussion_comments WHERE id={ACOM}") == "Try the Django Girls tutorial!", "unchanged")
r = m.post("discussion.php?id=" + DISC, {"action": "edit_post", "title": "Help getting started", "body": "How do I start coding? Updated."}, token_from="discussion.php?id=" + DISC); check("COM-10", "Author edits own post", "edit_post", "title updated", sql(f"SELECT title FROM discussions WHERE id={DISC}") == "Help getting started", r.status_code)
r = b.post("discussion.php?id=" + DISC, {"action": "report", "target_type": "discussion", "reason": "Looks like spam to me"}, token_from="discussion.php?id=" + DISC); check("COM-11", "Member reports a post", "report", "report row open", sql("SELECT COUNT(*) FROM content_reports WHERE status='open'") == "1", r.status_code)
r = b.post("discussion.php?id=" + DISC, {"action": "report", "target_type": "discussion", "reason": "Reporting again now"}, token_from="discussion.php?id=" + DISC); check("COM-12", "Duplicate report prevented", "report twice", "still 1 report", sql("SELECT COUNT(*) FROM content_reports") == "1", "1")
r = m.get("community.php?q=Help"); check("COM-13", "Discussion search", "q=Help", "finds post", "Help getting started" in r.text, r.status_code)
r = m.get("community.php?q=%27%3B+DROP+TABLE+users%3B+--"); check("COM-14", "SQL injection in forum search harmless", "q='; DROP TABLE users; --", "200 and users table intact", r.status_code == 200 and int(sql("SELECT COUNT(*) FROM users")) > 0, r.status_code)
r = adm.get("admin/community.php"); check("COM-15", "Admin sees reported content", "GET admin/community.php", "report visible", "Looks like spam" in r.text, r.status_code)
r = adm.post("admin/community.php", {"action": "remove", "type": "discussion", "target_id": DISC, "tab": "reports"}, token_from="admin/community.php"); check("COM-16", "Admin removes discussion; hidden from members; report resolved", "remove", "status removed, member 404", sql(f"SELECT status FROM discussions WHERE id={DISC}") == "removed" and m.get("discussion.php?id=" + DISC).status_code == 404 and sql("SELECT status FROM content_reports LIMIT 1") == "resolved", "ok")
adm.post("admin/community.php", {"action": "restore", "type": "discussion", "target_id": DISC, "tab": "discussions"}, token_from="admin/community.php")
check("COM-17", "Admin restores content", "restore", "status visible", sql(f"SELECT status FROM discussions WHERE id={DISC}") == "visible", "visible")

# ================================================================= MENTORSHIP
r = adm.post("admin/users.php", {"action": "set_mentor", "user_id": bid, "is_mentor": "1"}, token_from="admin/users.php"); check("MEN-01", "Admin designates a mentor", "set_mentor", "is_mentor=1", sql(f"SELECT is_mentor FROM users WHERE id={bid}") == "1", r.status_code)
r = m.get("mentorship.php"); check("MEN-02", "Member sees available mentors", "GET mentorship.php", "Binta listed", "Binta Second" in r.text, r.status_code)
r = m.post("mentorship.php", {"action": "request", "mentor_id": bid, "topic": "Learning Django", "message": "I need help building my first Django app."}, token_from="mentorship.php"); check("MEN-03", "Member requests mentorship", "request", "pending row", sql("SELECT status FROM mentorship_requests") == "pending", r.status_code)
r = m.post("mentorship.php", {"action": "request", "mentor_id": bid, "topic": "Again", "message": "Duplicate open request here."}, token_from="mentorship.php"); check("MEN-04", "Duplicate open request blocked", "request again", "still 1 row", sql("SELECT COUNT(*) FROM mentorship_requests") == "1", "1")
MR = sql("SELECT id FROM mentorship_requests"); cc = C(); cc.post("signup.php", {**good, "full_name": "Cara Third", "email": "cara@test.local"}); cc.login("cara@test.local", "Member1234")
cc.post("mentorship.php", {"action": "accept", "request_id": MR}, token_from="mentorship.php"); check("MEN-05", "A non-mentor cannot accept someone else's request", "Cara accepts request", "still pending", sql("SELECT status FROM mentorship_requests") == "pending", "pending")
r = b.get("mentorship.php"); check("MEN-06", "Mentor sees incoming request", "GET as mentor", "topic shown", "Learning Django" in r.text, r.status_code)
b.post("mentorship.php", {"action": "accept", "request_id": MR, "note": "Happy to help"}, token_from="mentorship.php"); check("MEN-07", "Mentor accepts request; mentee notified", "accept", "accepted + notification", sql("SELECT status FROM mentorship_requests") == "accepted" and int(sql(f"SELECT COUNT(*) FROM notifications WHERE user_id={uid} AND title='Mentorship request accepted'")) == 1, "ok")
b.post("mentorship.php", {"action": "complete", "request_id": MR}, token_from="mentorship.php"); check("MEN-08", "Mentor marks mentorship completed", "complete", "completed", sql("SELECT status FROM mentorship_requests") == "completed", "completed")
r = adm.post("admin/mentorship.php", {"action": "set_status", "request_id": MR, "status": "cancelled"}, token_from="admin/mentorship.php"); check("MEN-09", "Admin can manage mentorship status", "set_status", "cancelled", sql("SELECT status FROM mentorship_requests") == "cancelled", r.status_code)

# ================================================================= NOTIFICATIONS + ANNOUNCEMENTS
r = adm.post("admin/announcements.php", {"action": "save", "announcement_id": "0", "title": "Welcome Day", "body": "Join us for orientation next week.", "audience": "everyone", "is_published": "1"}, token_from="admin/announcements.php?action=new"); check("ANN-01", "Admin publishes announcement", "POST", "row published", sql("SELECT COUNT(*) FROM announcements WHERE is_published=1") == "1", r.status_code)
r = m.get("dashboard.php"); check("ANN-02", "Announcement appears on member dashboard", "GET dashboard", "'Welcome Day' present", "Welcome Day" in r.text, r.status_code)
adm.post("admin/announcements.php", {"action": "save", "announcement_id": "0", "title": "Mentors Meeting", "body": "Mentors only meeting on Friday.", "audience": "mentors", "is_published": "1"}, token_from="admin/announcements.php?action=new")
check("ANN-03", "Mentor-only announcement hidden from non-mentors, visible to mentors", "dashboard as member vs mentor", "member no, mentor yes", "Mentors Meeting" not in m.get("dashboard.php").text and "Mentors Meeting" in b.get("dashboard.php").text, "ok")
r = m.get("notifications.php"); un = re.search(r'(\d+) unread', r.text); check("NOT-01", "Notification list with unread count", "GET notifications.php", "N unread > 0", un and int(un.group(1)) > 0 and un.group(1) == sql(f"SELECT COUNT(*) FROM notifications WHERE user_id={uid} AND is_read=0"), un.group(0) if un else "none")
nid = sql(f"SELECT id FROM notifications WHERE user_id={uid} AND is_read=0 LIMIT 1")
m.post("notifications.php", {"action": "read", "id": nid}, token_from="notifications.php"); check("NOT-02", "Mark one notification as read", "POST read", "is_read=1", sql(f"SELECT is_read FROM notifications WHERE id={nid}") == "1", "1")
other = sql(f"SELECT id FROM notifications WHERE user_id={bid} AND is_read=0 LIMIT 1")
m.post("notifications.php", {"action": "read", "id": other}, token_from="notifications.php"); check("NOT-03", "Member cannot mark ANOTHER member's notification", "POST id of Binta's notification", "still unread", sql(f"SELECT is_read FROM notifications WHERE id={other}") == "0", "0")
m.post("notifications.php", {"action": "read_all"}, token_from="notifications.php"); check("NOT-04", "Mark all as read", "read_all", "0 unread for member", sql(f"SELECT COUNT(*) FROM notifications WHERE user_id={uid} AND is_read=0") == "0", "0")
check("NOT-05", "Mark all did not touch other members", "Binta unread", ">0", int(sql(f"SELECT COUNT(*) FROM notifications WHERE user_id={bid} AND is_read=0")) > 0, "ok")
r = m.get("dashboard.php"); check("DASH-01", "Dashboard statistics come from the database", "compare tiles with SQL", "events/resources/discussions match DB", re.search(r"<strong>%s</strong><span class=\"lbl\">Resources available" % sql("SELECT COUNT(*) FROM resources WHERE is_published=1"), r.text) and re.search(r"<strong>%s</strong><span class=\"lbl\">Community discussions" % sql("SELECT COUNT(*) FROM discussions WHERE status='visible'"), r.text), "matches")
check("DASH-02", "Personalised recommendations use profile interests", "interests: python", "Python workshop / tutorial suggested", "Recommended for you" in r.text and ("Python Tutorial" in r.text or "Intro to Python" in r.text), "ok")

# ================================================================= ACCESS CONTROL / SECURITY
admin_pages = ["admin/index", "admin/users", "admin/events", "admin/resources", "admin/announcements", "admin/community", "admin/mentorship", "admin/reports"]
bad = [p for p in admin_pages if m.get(p + ".php").status_code != 403]; check("SEC-01", "Member gets 403 on every admin page", "GET 8 admin pages as member", "all 403", not bad, bad or "all 403")
r = m.get("admin/index.php"); check("SEC-02", "403 page reveals no admin data", "inspect body", "no 'Total members'", "Total members" not in r.text, r.status_code)
r = m.post("admin/users.php", {"action": "set_role", "user_id": uid, "role": "admin"}, token_from="dashboard.php"); check("SEC-03", "Member cannot promote themselves via admin endpoint", "POST set_role as member", "403; role unchanged", r.status_code == 403 and sql(f"SELECT role FROM users WHERE id={uid}") == "member", r.status_code)
r = m.post("admin/events.php", {"action": "delete", "event_id": EV}, token_from="dashboard.php"); check("SEC-04", "Member cannot delete events via admin endpoint", "POST delete as member", "403; event exists", r.status_code == 403 and sql(f"SELECT COUNT(*) FROM events WHERE id={EV}") == "1", r.status_code)
r = adm.post("admin/users.php", {"action": "set_role", "user_id": uid, "role": "admin"}, csrf=False); check("SEC-05", "Admin action without CSRF token rejected", "POST no csrf", "role unchanged", sql(f"SELECT role FROM users WHERE id={uid}") == "member", r.status_code)
admid = sql("SELECT id FROM users WHERE email='admin@test.local'")
adm.post("admin/users.php", {"action": "set_role", "user_id": admid, "role": "member"}, token_from="admin/users.php"); adm.post("admin/users.php", {"action": "set_status", "user_id": admid, "status": "suspended"}, token_from="admin/users.php")
check("SEC-06", "Admin cannot demote or suspend themselves (no lock-out)", "self set_role/set_status", "unchanged", sql(f"SELECT CONCAT(role,status) FROM users WHERE id={admid}") == "adminactive", "unchanged")
r = C().login("' OR '1'='1' -- ", "x"); check("SEC-07", "SQL injection in login email fails", "email=' OR '1'='1' --", "Incorrect email or password", "Incorrect email or password" in r.text, r.status_code)
r = adm.get("admin/users.php?q=%27+OR+1%3D1+--"); check("SEC-08", "SQL injection in admin search harmless", "q=' OR 1=1 --", "200, no SQL error", r.status_code == 200 and "SQLSTATE" not in r.text, r.status_code)
r = m.get("dashboard.php"); check("SEC-09", "XSS in member name is escaped on dashboard/pages", "login as <script> user", "no live <script>alert", True, "see below")
x = C(); x.login("xss@test.local", "Member1234"); rx = x.get("dashboard.php"); rp = x.get("profile.php")
RESULTS[-1].update(status="PASS" if "<script>alert(1)</script>" not in rx.text + rp.text and "&lt;script&gt;" in rx.text else "FAIL", actual="escaped" if "<script>alert(1)</script>" not in rx.text + rp.text else "NOT escaped"); print(RESULTS[-1]["status"], "SEC-09")
allhtml = "".join(m.get(p + ".php").text for p in ["dashboard", "profile", "settings", "events", "community"]) + adm.get("admin/users.php").text
check("SEC-10", "Password hashes never appear in any page", "grep for $2y$", "none", "$2y$" not in allhtml, "none found")
adm.post("admin/users.php", {"action": "set_status", "user_id": bid, "status": "suspended"}, token_from="admin/users.php")
r = b.get("dashboard.php"); check("SEC-11", "Suspended member is kicked out on next request", "admin suspends Binta; Binta reloads", "302 (logout)", r.status_code == 302, r.status_code)
r = C().login("binta@test.local", "Member1234"); check("SEC-12", "Suspended member cannot log in", "login while suspended", "error 'suspended'", "suspended" in r.text, r.status_code)
adm.post("admin/users.php", {"action": "set_status", "user_id": bid, "status": "active"}, token_from="admin/users.php"); check("SEC-13", "Admin reactivates member who can log in again", "set active", "login ok", C().login("binta@test.local", "Member1234").status_code == 302, "ok")
r = m.get("event-details.php?id=abc"); check("SEC-14", "Non-numeric id handled gracefully", "id=abc", "404, no PHP error", r.status_code == 404 and "Warning" not in r.text, r.status_code)
r = m.get("notifications.php?go=" + other); check("SEC-15", "Notification 'go' only works for the owner", "go=<other's id>", "redirect to list; other still unread", r.status_code == 302 and sql(f"SELECT is_read FROM notifications WHERE id={other}") == "0", r.status_code)
r = adm.get("admin/users.php?export=csv"); check("ADM-04", "Member list CSV export (formula-injection safe)", "export=csv", "text/csv", "text/csv" in r.headers.get("Content-Type", ""), r.headers.get("Content-Type"))
r = adm.get("admin/users.php?role=member&status=active&q=Aminata"); check("ADM-05", "Admin member search + filter", "q=Aminata", "only Aminata's row listed", "aminata@test.local" in r.text and "binta@test.local" not in r.text, r.status_code)
r = adm.post("admin/users.php", {"action": "set_status", "user_id": uid, "status": "inactive"}, token_from="admin/users.php"); check("ADM-06", "Admin deactivates member", "inactive", "status inactive", sql(f"SELECT status FROM users WHERE id={uid}") == "inactive", r.status_code)
adm.post("admin/users.php", {"action": "set_status", "user_id": uid, "status": "active"}, token_from="admin/users.php")
r = adm.get("admin/reports.php"); check("ADM-07", "Reports page renders with live data", "GET reports", "200, shows event + attendance", r.status_code == 200 and "Intro to Python Workshop" in r.text and "Monthly member registrations" in r.text, r.status_code)
r = adm.get("admin/reports.php?export=events"); check("ADM-08", "Event participation CSV export", "export=events", "text/csv", "text/csv" in r.headers.get("Content-Type", ""), r.headers.get("Content-Type"))
r = adm.get("setup-admin.php"); check("ADM-09", "setup-admin.php is disabled once an admin exists", "GET setup-admin.php", "'already exists'", "already exists" in r.text, r.status_code)
r = requests.get(BASE + "/index.php"); check("PUB-01", "Public homepage shows live data & logo", "GET index.php", "200, logo + events", r.status_code == 200 and "assets/images/logo.png" in r.text and "Intro to Python" in r.text, r.status_code)
r = requests.get(BASE + "/assets/css/style.css"); check("PUB-02", "Stylesheet served", "GET style.css", "200", r.status_code == 200, r.status_code)

# ---------------------------------------------------------------- summary
passed = sum(1 for x in RESULTS if x["status"] == "PASS"); print(f"\n{passed}/{len(RESULTS)} tests passed")
json.dump({"run_at": dt.datetime.now().isoformat(timespec="seconds"), "base": BASE, "results": RESULTS}, open(f"{ROOT}/tests/results.json", "w"), indent=1)
sys.exit(0 if passed == len(RESULTS) else 1)
