# Database design

Database `auth_system` (name kept from Assignment 1), InnoDB, utf8mb4. ERD: `docs/diagrams/erd.png`.

![ERD](diagrams/erd.png)

## Upgrade from Assignment 1
Assignment 1 had one table, `users`. It was **extended, not recreated** (`migration.sql`): added `phone`, `role`, `status`, `is_mentor` with safe defaults (`member`, `active`, 0), so every old account stays valid with its password hash. A profile row is created for each existing user. `database.sql` = your original script + the same migration, so fresh and upgraded databases are identical. The original script is kept in `sql/assignment1_original.sql`. Tested: migrating a database that already held a user preserved the row and hash, and running the migration twice caused no error.

## Tables
| Table | Purpose | Key columns / constraints |
|---|---|---|
| users | accounts | PK id; UNIQUE email; role, status, is_mentor |
| profiles | extra member info | PK/FK user_id (1:1, cascade) |
| events | workshops/events | status draft/published/cancelled; capacity 0 = unlimited; INDEX (event_date,status); FK created_by -> users (set null) |
| event_registrations | member <-> event | **UNIQUE(event_id,user_id)** stops duplicates; status, attended; FKs cascade |
| resource_categories | resource groups | UNIQUE name |
| resources | learning materials | type, file_path, external_url, content, is_published, views, downloads; FULLTEXT(title,description); FK category (set null), uploaded_by |
| discussion_categories | forum groups | UNIQUE name |
| discussions | forum posts | FK category, user; status visible/removed (soft delete for moderation) |
| discussion_comments | comments + replies | FK discussion, user; **parent_id** self-FK for replies |
| content_reports | member reports | UNIQUE(reporter,target_type,target_id) |
| mentorship_requests | requests **and** relationships | mentee_id, mentor_id -> users; status pending/accepted/declined/completed/cancelled. A separate relationships table was merged into this one: an accepted request *is* the relationship, which avoids duplicate data. |
| notifications | per-user messages | FK user (cascade); INDEX (user_id,is_read) |
| announcements | admin messages | audience everyone/mentors, is_published |
| activity_logs | audit trail | user_id nullable (kept if user deleted) |
| login_attempts | throttling | email + ip + time (no FK so unknown emails are counted too) |

## Relationships
users 1-1 profiles; users 1-N events (creator), registrations, resources (uploader), discussions, comments, reports, notifications, announcements, logs; events 1-N event_registrations (so users and events are many-to-many through it); categories 1-N resources/discussions; discussions 1-N comments; comments 1-N comments (replies); users 1-N mentorship_requests twice (as mentee and as mentor).
`ON DELETE CASCADE` removes a member's dependent rows with the member; `SET NULL` keeps content when its creator is deleted.
