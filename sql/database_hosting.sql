-- HOSTING VERSION of database.sql: no CREATE DATABASE / USE lines, because shared hosts create
-- the database for you. In phpMyAdmin, SELECT YOUR DATABASE first, then Import this file.
-- ============================================================================
-- FRESH INSTALLATION - Django Girls Community Platform (DCOMP207 Final Project)
-- Import this file in phpMyAdmin on a computer with no existing database.
-- (If you already have the Assignment 1 database, run migration.sql instead.)
-- The first section is your ORIGINAL Assignment 1 script, unchanged.
-- ============================================================================


CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB;

-- ============================================================================
-- Django Girls Community Platform - upgrade from Assignment 1
-- Safe to run on an existing Assignment 1 database (auth_system).
-- Existing users and their password hashes are PRESERVED: the users table is
-- only extended with ALTER TABLE ... ADD COLUMN IF NOT EXISTS (MariaDB/XAMPP).
-- ============================================================================

-- 1. Extend the original users table ---------------------------------------
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS phone     VARCHAR(30)  NULL AFTER email,
    ADD COLUMN IF NOT EXISTS role      ENUM('member','admin') NOT NULL DEFAULT 'member' AFTER password_hash,
    ADD COLUMN IF NOT EXISTS status    ENUM('active','suspended','inactive') NOT NULL DEFAULT 'active' AFTER role,
    ADD COLUMN IF NOT EXISTS is_mentor TINYINT(1)   NOT NULL DEFAULT 0 AFTER status;

-- 2. Member profiles (1-to-1 with users) -----------------------------------
CREATE TABLE IF NOT EXISTS profiles (
    user_id    INT UNSIGNED PRIMARY KEY,
    photo      VARCHAR(255) NULL,
    bio        TEXT NULL,
    interests  VARCHAR(255) NULL,
    skills     VARCHAR(255) NULL,
    location   VARCHAR(100) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Events and registrations ----------------------------------------------
CREATE TABLE IF NOT EXISTS events (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title                 VARCHAR(150) NOT NULL,
    description           TEXT NOT NULL,
    image                 VARCHAR(255) NULL,
    event_date            DATE NOT NULL,
    start_time            TIME NOT NULL,
    end_time              TIME NOT NULL,
    venue                 VARCHAR(200) NOT NULL,
    category              VARCHAR(40)  NOT NULL DEFAULT 'Workshop',
    registration_deadline DATETIME NULL,
    capacity              INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = unlimited',
    status                ENUM('draft','published','cancelled') NOT NULL DEFAULT 'draft',
    created_by            INT UNSIGNED NULL,
    created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_events_date_status (event_date, status),
    CONSTRAINT fk_events_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS event_registrations (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id      INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    status        ENUM('registered','cancelled') NOT NULL DEFAULT 'registered',
    attended      TINYINT(1) NOT NULL DEFAULT 0,
    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_event_user (event_id, user_id),          -- blocks duplicate registration
    INDEX idx_reg_user (user_id),
    CONSTRAINT fk_reg_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    CONSTRAINT fk_reg_user  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. Learning resources -----------------------------------------------------
CREATE TABLE IF NOT EXISTS resource_categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80) NOT NULL UNIQUE,
    description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS resources (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title        VARCHAR(150) NOT NULL,
    description  TEXT NOT NULL,
    content      MEDIUMTEXT NULL COMMENT 'inline text for articles/tutorials',
    category_id  INT UNSIGNED NULL,
    type         ENUM('pdf','tutorial','article','guide','image','video','link','training') NOT NULL DEFAULT 'article',
    file_path    VARCHAR(255) NULL,
    original_name VARCHAR(255) NULL,
    external_url VARCHAR(500) NULL,
    thumbnail    VARCHAR(255) NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    uploaded_by  INT UNSIGNED NULL,
    views        INT UNSIGNED NOT NULL DEFAULT 0,
    downloads    INT UNSIGNED NOT NULL DEFAULT 0,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_res_cat (category_id),
    FULLTEXT KEY ft_res (title, description),
    CONSTRAINT fk_res_cat  FOREIGN KEY (category_id) REFERENCES resource_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_res_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 5. Community forum --------------------------------------------------------
CREATE TABLE IF NOT EXISTS discussion_categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80) NOT NULL UNIQUE,
    description VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discussions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    title       VARCHAR(200) NOT NULL,
    body        TEXT NOT NULL,
    status      ENUM('visible','removed') NOT NULL DEFAULT 'visible',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_disc_cat (category_id, status),
    CONSTRAINT fk_disc_cat  FOREIGN KEY (category_id) REFERENCES discussion_categories(id) ON DELETE CASCADE,
    CONSTRAINT fk_disc_user FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS discussion_comments (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    discussion_id INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NOT NULL,
    parent_id     INT UNSIGNED NULL COMMENT 'set when this comment replies to another comment',
    body          TEXT NOT NULL,
    status        ENUM('visible','removed') NOT NULL DEFAULT 'visible',
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_com_disc (discussion_id),
    CONSTRAINT fk_com_disc   FOREIGN KEY (discussion_id) REFERENCES discussions(id) ON DELETE CASCADE,
    CONSTRAINT fk_com_user   FOREIGN KEY (user_id)       REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_com_parent FOREIGN KEY (parent_id)     REFERENCES discussion_comments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS content_reports (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reporter_id INT UNSIGNED NOT NULL,
    target_type ENUM('discussion','comment') NOT NULL,
    target_id   INT UNSIGNED NOT NULL,
    reason      VARCHAR(255) NOT NULL,
    status      ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_report (reporter_id, target_type, target_id),
    CONSTRAINT fk_rep_user FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. Mentorship (a request row becomes the mentor-mentee relationship once accepted)
CREATE TABLE IF NOT EXISTS mentorship_requests (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mentee_id     INT UNSIGNED NOT NULL,
    mentor_id     INT UNSIGNED NOT NULL,
    topic         VARCHAR(150) NOT NULL,
    message       TEXT NOT NULL,
    status        ENUM('pending','accepted','declined','completed','cancelled') NOT NULL DEFAULT 'pending',
    response_note VARCHAR(255) NULL,
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ment_mentor (mentor_id, status),
    INDEX idx_ment_mentee (mentee_id, status),
    CONSTRAINT fk_ment_mentee FOREIGN KEY (mentee_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ment_mentor FOREIGN KEY (mentor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7. Notifications, announcements, logs, login throttling -------------------
CREATE TABLE IF NOT EXISTS notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    title      VARCHAR(150) NOT NULL,
    body       VARCHAR(500) NULL,
    link       VARCHAR(255) NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_user (user_id, is_read),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS announcements (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title        VARCHAR(150) NOT NULL,
    body         TEXT NOT NULL,
    audience     ENUM('everyone','mentors') NOT NULL DEFAULT 'everyone',
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    created_by   INT UNSIGNED NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_ann_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NULL,
    action     VARCHAR(60) NOT NULL,
    details    VARCHAR(255) NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_user (user_id),
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(150) NOT NULL,
    ip_address   VARCHAR(45)  NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_attempt (email, attempted_at)
) ENGINE=InnoDB;

-- Give every EXISTING Assignment 1 user an (empty) profile row
INSERT IGNORE INTO profiles (user_id) SELECT id FROM users;

-- 8. Starting categories (editable by admin; INSERT IGNORE keeps it re-runnable)
INSERT IGNORE INTO resource_categories (name, description) VALUES
 ('Getting Started',   'First steps for complete beginners'),
 ('Web Basics',        'HTML, CSS and how the web works'),
 ('Python & Django',   'Python programming and the Django framework'),
 ('Workshop Materials','Slides and guides used in workshops'),
 ('Career & Community','Careers in tech, mentoring and community');

INSERT IGNORE INTO discussion_categories (name, description) VALUES
 ('General Discussion',   'Introduce yourself and chat with the community'),
 ('Learning & Questions', 'Ask questions and help others learn'),
 ('Projects & Showcase',  'Share what you are building'),
 ('Events & Workshops',   'Talk about workshops and meetups'),
 ('Mentorship & Careers', 'Advice on careers and finding a mentor');
