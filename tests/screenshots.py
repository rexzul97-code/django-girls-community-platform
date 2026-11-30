#!/usr/bin/env python3
"""Takes screenshots of the running site for the portfolio and checks every page for horizontal overflow on a phone-size screen.
Usage: python3 tests/screenshots.py [BASE_URL]    Needs: pip install playwright (and Chrome/Chromium)."""
import sys, os, json
from playwright.sync_api import sync_playwright
BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8080").rstrip("/")
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "docs", "screenshots")
PUBLIC = [("home", "index.php"), ("register", "signup.php"), ("login", "login.php")]
MEMBER = [("dashboard", "dashboard.php"), ("profile", "profile.php"), ("edit-profile", "edit-profile.php"), ("events", "events.php"), ("event-details", "event-details.php?id=1"), ("my-events", "my-events.php"),
          ("resources", "resources.php"), ("resource", "resource.php?id=1"), ("community", "community.php"), ("discussion", "discussion.php?id=1"), ("mentorship", "mentorship.php"), ("notifications", "notifications.php"), ("settings", "settings.php")]
ADMIN = [("admin-dashboard", "admin/index.php"), ("admin-users", "admin/users.php"), ("admin-events", "admin/events.php"), ("admin-event-form", "admin/events.php?action=new"), ("admin-resources", "admin/resources.php"),
         ("admin-announcements", "admin/announcements.php"), ("admin-moderation", "admin/community.php"), ("admin-mentorship", "admin/mentorship.php"), ("admin-reports", "admin/reports.php")]
overflow = []
def login(page, email, pw):
    page.goto(f"{BASE}/login.php"); page.fill("#email", email); page.fill("#password", pw); page.click("button[type=submit]"); page.wait_for_load_state()
def shoot(page, name, path, mobile_check=True):
    page.goto(f"{BASE}/{path}"); page.wait_for_load_state("networkidle"); page.screenshot(path=f"{OUT}/{name}.png", full_page=False)
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    for who, creds, pages in [("public", None, PUBLIC), ("member", ("demo.member1@example.com", "Demo1234"), MEMBER), ("admin", ("admin@test.local", "Admin1234"), ADMIN)]:
        ctx = b.new_context(viewport={"width": 1366, "height": 860}); page = ctx.new_page()
        if creds: login(page, *creds)
        for name, path in pages: shoot(page, name, path)
        ctx.close()
        # phone-size overflow check
        ctx = b.new_context(viewport={"width": 390, "height": 800}, is_mobile=True); page = ctx.new_page()
        if creds: login(page, *creds)
        for name, path in pages:
            page.goto(f"{BASE}/{path}"); page.wait_for_load_state("networkidle")
            w = page.evaluate("[document.documentElement.scrollWidth, window.innerWidth]")
            if w[0] > w[1] + 1: overflow.append((name, w))
            if name in ("dashboard", "home", "admin-dashboard"): page.screenshot(path=f"{OUT}/mobile-{name}.png")
        ctx.close()
    b.close()
print("horizontal overflow at 390px:", overflow or "none")
json.dump({"overflow_390px": overflow}, open(f"{OUT}/overflow.json", "w"))
