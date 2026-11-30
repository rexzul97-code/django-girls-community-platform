-- ============================================================================
-- OPTIONAL DEMO DATA - for the lecturer demonstration only.
-- Everything here is clearly fictional placeholder content. Delete these rows before real use.
-- Demo member password for all sample members: Demo1234   (no administrator is created here -
-- create yours with tools/create_admin.php or setup-admin.php).
-- Import AFTER database.sql / migration.sql:  USE auth_system; then run this file.
-- ============================================================================
USE auth_system;

INSERT IGNORE INTO users (full_name, email, phone, password_hash, is_mentor) VALUES
 ('Demo Member One',   'demo.member1@example.com', NULL, '$2y$10$5DTAImI7b/peiDFFiXuds.aMSuLWZZUmAMiRTqYfbG7NubaN6BwIK', 0),
 ('Demo Member Two',   'demo.member2@example.com', NULL, '$2y$10$5DTAImI7b/peiDFFiXuds.aMSuLWZZUmAMiRTqYfbG7NubaN6BwIK', 0),
 ('Demo Mentor',       'demo.mentor@example.com',  NULL, '$2y$10$5DTAImI7b/peiDFFiXuds.aMSuLWZZUmAMiRTqYfbG7NubaN6BwIK', 1);
INSERT IGNORE INTO profiles (user_id) SELECT id FROM users;
UPDATE profiles p JOIN users u ON u.id = p.user_id SET p.bio='Sample mentor profile: enjoys helping beginners with Python and web basics.', p.skills='Python, Django, HTML, CSS', p.interests='mentoring, web development', p.location='Freetown'
 WHERE u.email='demo.mentor@example.com';
UPDATE profiles p JOIN users u ON u.id = p.user_id SET p.bio='Sample member profile: learning web development.', p.interests='python, web design', p.skills='HTML' WHERE u.email='demo.member1@example.com';

INSERT INTO events (title, description, event_date, start_time, end_time, venue, category, registration_deadline, capacity, status) VALUES
 ('Introduction to Python (sample event)',  'Sample event for demonstration. A beginner-friendly Python workshop.', CURDATE() + INTERVAL 10 DAY, '10:00', '14:00', 'Campus Lab 1 (sample venue)', 'Workshop', NULL, 30, 'published'),
 ('HTML & CSS Basics (sample event)',       'Sample event for demonstration. Build your first web page.',          CURDATE() + INTERVAL 17 DAY, '09:00', '12:00', 'Online (sample link)',       'Training', NULL, 0,  'published'),
 ('Community Meetup (sample event)',        'Sample event for demonstration. Meet other members and mentors.',     CURDATE() + INTERVAL 24 DAY, '15:00', '17:00', 'Campus Hall (sample venue)', 'Meetup',   NULL, 50, 'published'),
 ('Django Tutorial Night (sample event)',   'Sample event for demonstration. Follow a Django tutorial together.',  CURDATE() - INTERVAL 14 DAY, '17:00', '19:00', 'Campus Lab 2 (sample venue)', 'Workshop', NULL, 20, 'published');

INSERT INTO resources (title, description, content, category_id, type, external_url, is_published) VALUES
 ('How the web works (sample article)', 'Sample article for demonstration.', 'A website is a set of files stored on a server. When you type an address, your browser asks the server for those files and shows them to you.\n\nHTML describes the content, CSS describes the look, and JavaScript adds behaviour.', 2, 'article', NULL, 1),
 ('Python first steps (sample tutorial)', 'Sample tutorial for demonstration.', 'Step 1: Install Python.\nStep 2: Open a terminal and type python.\nStep 3: Try print("Hello") and press Enter.', 3, 'tutorial', NULL, 1),
 ('Django documentation', 'The official Django documentation (external website).', NULL, 3, 'link', 'https://docs.djangoproject.com/', 1),
 ('MDN Web Docs: HTML basics', 'Mozilla Developer Network guide to HTML (external website).', NULL, 2, 'link', 'https://developer.mozilla.org/en-US/docs/Learn_web_development', 1);

INSERT INTO announcements (title, body, audience, is_published) VALUES
 ('Welcome to the platform (sample)', 'This is a sample announcement. Administrators can publish announcements that appear on every member dashboard.', 'everyone', 1);

INSERT INTO discussions (category_id, user_id, title, body)
 SELECT 1, u.id, 'Say hello! (sample discussion)', 'Introduce yourself and tell us what you would like to learn.' FROM users u WHERE u.email='demo.member1@example.com';
INSERT INTO discussion_comments (discussion_id, user_id, body)
 SELECT d.id, u.id, 'Welcome! Happy to help if you have questions.' FROM discussions d, users u WHERE u.email='demo.mentor@example.com' AND d.title LIKE 'Say hello!%' LIMIT 1;
