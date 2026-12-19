-- =====================================================================
-- Theophile Niragire Portfolio - FULL DATABASE SCHEMA (v2)
-- Rebuilt from every table and column the code uses.
--
-- HOW TO USE
--  * NEW / EMPTY database : import this whole file in phpMyAdmin.
--  * EXISTING live database: you do NOT need to import anything.
--    Your current tables already work with the new code. New settings
--    are created automatically the first time you save them in
--    Admin > Settings, and the rate-limit table creates itself.
--
-- Default admin login after a fresh import:
--   username: admin   password: Admin@123
--   -> Log in and change it immediately in Admin > Change Password.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- 1. Admins & roles ----------
CREATE TABLE IF NOT EXISTS `tp_roles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_admins` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `email` VARCHAR(100) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role_id` INT DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`role_id`) REFERENCES `tp_roles`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_login_attempts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `ip_address` VARCHAR(45) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Used by the contact form, booking form and AI chat to stop spam.
CREATE TABLE IF NOT EXISTS `tp_rate_limits` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `action` VARCHAR(30) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (`action`, `ip_address`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 2. Profile & settings ----------
CREATE TABLE IF NOT EXISTS `tp_profile` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(100) NOT NULL,
  `headline` VARCHAR(150) NOT NULL,
  `bio` TEXT NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(20),
  `location` VARCHAR(100),
  `profile_image` VARCHAR(255),
  `about_image` VARCHAR(255),
  `cv_path` VARCHAR(255),
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_site_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(50) NOT NULL UNIQUE,
  `setting_value` TEXT,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_ai_settings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(50) NOT NULL UNIQUE,
  `setting_value` TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 3. Portfolio content ----------
CREATE TABLE IF NOT EXISTS `tp_project_categories` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_projects` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `category_id` INT,
  `title` VARCHAR(150) NOT NULL,
  `short_description` TEXT NOT NULL,
  `detailed_description` LONGTEXT,
  `image_path` VARCHAR(255),
  `technologies` VARCHAR(255),
  `live_url` VARCHAR(255),
  `github_url` VARCHAR(255),
  `status` ENUM('completed', 'ongoing', 'planned') DEFAULT 'completed',
  `is_featured` BOOLEAN DEFAULT FALSE,
  `is_published` BOOLEAN DEFAULT TRUE,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`category_id`) REFERENCES `tp_project_categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_skills` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `category` VARCHAR(50) NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `proficiency_label` ENUM('Beginner', 'Intermediate', 'Advanced', 'Expert') NOT NULL,
  `percentage` INT DEFAULT 0,
  `display_order` INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_experience` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `position` VARCHAR(150) NOT NULL,
  `organization` VARCHAR(150) NOT NULL,
  `start_date` VARCHAR(50) NOT NULL,
  `end_date` VARCHAR(50) NOT NULL,
  `description` TEXT,
  `technologies` VARCHAR(255),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_education` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `qualification` VARCHAR(150) NOT NULL,
  `program` VARCHAR(150) NOT NULL,
  `institution` VARCHAR(150) NOT NULL,
  `start_date` VARCHAR(50) NOT NULL,
  `end_date` VARCHAR(50) NOT NULL,
  `description` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_certificates` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(150) NOT NULL,
  `issuer` VARCHAR(150) NOT NULL,
  `issue_date` VARCHAR(50) NOT NULL,
  `credential_id` VARCHAR(100),
  `verification_url` VARCHAR(255),
  `description` TEXT,
  `image_path` VARCHAR(255),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_services` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(150) NOT NULL,
  `description` TEXT NOT NULL,
  `icon` VARCHAR(50) DEFAULT 'fa-code',
  `display_order` INT DEFAULT 0,
  `is_published` BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_packages` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `price` VARCHAR(50) NOT NULL,
  `description` TEXT,
  `features` TEXT,
  `is_popular` BOOLEAN DEFAULT FALSE,
  `is_published` BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_labs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(150) NOT NULL,
  `description` TEXT,
  `category` VARCHAR(50),
  `demo_url` VARCHAR(255),
  `github_url` VARCHAR(255),
  `image_path` VARCHAR(255),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_testimonials` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `role` VARCHAR(150),
  `content` TEXT NOT NULL,
  `image_path` VARCHAR(255),
  `is_approved` BOOLEAN DEFAULT FALSE,
  `is_published` BOOLEAN DEFAULT TRUE,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_about_carousel` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `image_path` VARCHAR(255) NOT NULL,
  `caption_text` VARCHAR(255),
  `display_order` INT DEFAULT 0,
  `is_active` BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 4. Visitor submissions ----------
CREATE TABLE IF NOT EXISTS `tp_contact_messages` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `subject` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `is_read` BOOLEAN DEFAULT FALSE,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_bookings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `phone` VARCHAR(30),
  `service` VARCHAR(150),
  `preferred_date` DATE NOT NULL,
  `preferred_time` VARCHAR(20) NOT NULL,
  `message` TEXT,
  `status` ENUM('pending', 'confirmed', 'cancelled') DEFAULT 'pending',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 5. About facts, statistics, AI chat history ----------
-- (These are also created automatically the first time they are used.)
CREATE TABLE IF NOT EXISTS `tp_about_facts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `icon` VARCHAR(50) NOT NULL DEFAULT 'fa-check-circle',
  `color` VARCHAR(20) NOT NULL DEFAULT '#3b82f6',
  `text` VARCHAR(150) NOT NULL,
  `display_order` INT DEFAULT 0,
  `is_active` TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_visits` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `visit_date` DATE NOT NULL,
  `page` VARCHAR(30) NOT NULL DEFAULT 'home',
  `country` VARCHAR(60),
  `referrer` VARCHAR(100),
  `visitor_hash` CHAR(40) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (`visit_date`), INDEX (`visitor_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_events` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `event` VARCHAR(30) NOT NULL,
  `ref_id` INT NULL,
  `label` VARCHAR(150),
  `country` VARCHAR(60),
  `visitor_hash` CHAR(40),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (`event`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_ai_chats` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `question` TEXT NOT NULL,
  `answer` TEXT,
  `success` TINYINT(1) DEFAULT 1,
  `language` VARCHAR(5),
  `country` VARCHAR(60),
  `visitor_hash` CHAR(40),
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 6. v3: project screenshots, articles, invoices ----------
-- (Also created automatically by app/Helpers/Migrate.php.)
CREATE TABLE IF NOT EXISTS `tp_project_images` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `project_id` INT NOT NULL,
  `image_path` VARCHAR(255) NOT NULL,
  `display_order` INT DEFAULT 0,
  INDEX (`project_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_articles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(200) NOT NULL,
  `excerpt` VARCHAR(300),
  `content` LONGTEXT,
  `cover_image` VARCHAR(255),
  `is_published` TINYINT(1) DEFAULT 0,
  `published_at` DATETIME NULL,
  `views` INT DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_invoices` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT NOT NULL UNIQUE,
  `invoice_no` VARCHAR(30) NOT NULL UNIQUE,
  `items` TEXT,
  `currency` VARCHAR(10) DEFAULT 'RWF',
  `tax_percent` DECIMAL(5,2) DEFAULT 0,
  `notes` TEXT,
  `issue_date` DATE,
  `due_date` DATE,
  `status` VARCHAR(10) DEFAULT 'unpaid',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Extra columns (v3)
ALTER TABLE `tp_testimonials` ADD COLUMN IF NOT EXISTS `rating` TINYINT DEFAULT 5;
ALTER TABLE `tp_admins` ADD COLUMN IF NOT EXISTS `tfa_secret` VARCHAR(64) NULL;
ALTER TABLE `tp_admins` ADD COLUMN IF NOT EXISTS `tfa_enabled` TINYINT(1) DEFAULT 0;
ALTER TABLE `tp_admins` ADD COLUMN IF NOT EXISTS `tfa_recovery` TEXT NULL;

-- ---------- v4: snippets, quotes, client portal, newsletter, likes, comments, guestbook, days off ----------
CREATE TABLE IF NOT EXISTS `tp_snippets` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  language VARCHAR(30) DEFAULT 'php',
  code MEDIUMTEXT,
  description VARCHAR(300),
  display_order INT DEFAULT 0,
  is_published TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_quotes` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(40),
  project_type VARCHAR(100),
  pages INT DEFAULT 1,
  extras TEXT,
  timeline VARCHAR(30),
  budget VARCHAR(60),
  estimate DECIMAL(14,2) DEFAULT 0,
  currency VARCHAR(10) DEFAULT 'RWF',
  details TEXT,
  status VARCHAR(15) DEFAULT 'new',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_clients` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  client_name VARCHAR(120) NOT NULL,
  client_email VARCHAR(150),
  client_phone VARCHAR(40),
  booking_id INT NULL,
  project_title VARCHAR(200),
  status VARCHAR(20) DEFAULT 'planning',
  progress TINYINT DEFAULT 0,
  notes TEXT,
  token CHAR(32) NOT NULL UNIQUE,
  is_active TINYINT(1) DEFAULT 1,
  last_seen DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_client_updates` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  client_id INT NOT NULL,
  message TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_client_files` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  client_id INT NOT NULL,
  label VARCHAR(150),
  file_path VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_subscribers` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(150) NOT NULL UNIQUE,
  name VARCHAR(100),
  token CHAR(32) NOT NULL,
  is_active TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_likes` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_type VARCHAR(10) NOT NULL,
  item_id INT NOT NULL,
  visitor CHAR(40) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY one_like (item_type, item_id, visitor),
  INDEX (item_type, item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_comments` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  article_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150),
  content TEXT,
  is_approved TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (article_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_guestbook` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  message VARCHAR(400),
  country VARCHAR(80),
  country_code CHAR(2),
  is_approved TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `tp_days_off` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  day DATE NOT NULL UNIQUE,
  note VARCHAR(150)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `tp_projects` ADD COLUMN IF NOT EXISTS `video_url` VARCHAR(255) NULL;
ALTER TABLE `tp_projects` ADD COLUMN IF NOT EXISTS `before_image` VARCHAR(255) NULL;
ALTER TABLE `tp_projects` ADD COLUMN IF NOT EXISTS `after_image` VARCHAR(255) NULL;
ALTER TABLE `tp_projects` ADD COLUMN IF NOT EXISTS `views` INT DEFAULT 0;
ALTER TABLE `tp_articles` ADD COLUMN IF NOT EXISTS `newsletter_last_id` INT DEFAULT 0;

-- ---------- v5: skills with proof, richer labs ----------
ALTER TABLE `tp_skills` ADD COLUMN IF NOT EXISTS `since_year` SMALLINT NULL;
ALTER TABLE `tp_skills` ADD COLUMN IF NOT EXISTS `last_used` VARCHAR(10) NULL;
ALTER TABLE `tp_skills` ADD COLUMN IF NOT EXISTS `is_learning` TINYINT(1) DEFAULT 0;
ALTER TABLE `tp_skills` ADD COLUMN IF NOT EXISTS `certificate_id` INT NULL;
ALTER TABLE `tp_skills` ADD COLUMN IF NOT EXISTS `keywords` VARCHAR(200) NULL;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `content` MEDIUMTEXT NULL;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `technologies` VARCHAR(255) NULL;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `status` VARCHAR(20) DEFAULT 'stable';
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `difficulty` VARCHAR(20) NULL;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `code` MEDIUMTEXT NULL;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `code_language` VARCHAR(30) NULL;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `is_featured` TINYINT(1) DEFAULT 0;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `display_order` INT DEFAULT 0;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `views` INT DEFAULT 0;

-- ---------- v6: runnable code ----------
ALTER TABLE `tp_snippets` ADD COLUMN IF NOT EXISTS `is_runnable` TINYINT(1) DEFAULT 0;
ALTER TABLE `tp_snippets` ADD COLUMN IF NOT EXISTS `run_setup` MEDIUMTEXT NULL;
ALTER TABLE `tp_snippets` ADD COLUMN IF NOT EXISTS `run_output` TEXT NULL;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `code_runnable` TINYINT(1) DEFAULT 0;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `code_setup` MEDIUMTEXT NULL;
ALTER TABLE `tp_labs` ADD COLUMN IF NOT EXISTS `code_output` TEXT NULL;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- DEFAULT DATA (safe to re-run: uses INSERT IGNORE)
-- =====================================================================
INSERT IGNORE INTO `tp_roles` (`id`, `name`) VALUES (1, 'Super Admin');

-- Valid bcrypt hash for "Admin@123" - CHANGE THIS PASSWORD AFTER FIRST LOGIN
INSERT IGNORE INTO `tp_admins` (`username`, `email`, `password_hash`, `role_id`)
VALUES ('admin', 'admin@theophile.com', '$2y$10$xFFyDOTMYaXCmL5EhTKL9ej.43xkbJlNx9VbVlyxlmS8xq239icda', 1);

INSERT IGNORE INTO `tp_profile` (`id`, `full_name`, `headline`, `bio`, `email`, `location`)
VALUES (1, 'Theophile Niragire', 'Software Developer | IT Specialist',
 'I am a passionate Software Developer and IT professional with expertise in modern web technologies, artificial intelligence, and innovative digital solutions. I love turning complex problems into elegant, user-friendly applications.',
 'theophilen298@gmail.com', 'Kigali, Rwanda');

INSERT IGNORE INTO `tp_site_settings` (`setting_key`, `setting_value`) VALUES
('site_logo', 'TN'),
('site_name', 'Theophile Niragire'),
('site_title', 'Software Developer | IT Specialist'),
('meta_description', 'Professional portfolio of Theophile Niragire - Software Developer and IT Specialist in Kigali, Rwanda.'),
('contact_email', 'theophilen298@gmail.com'),
('contact_phone', '+250 738 084 659'),
('contact_whatsapp', '250793473101'),
('contact_address', 'P.O. Box 485, Kigali, Rwanda (Rulindo District)'),
('social_github', 'https://github.com/Theophilemaker'),
('home_limit_skills', '6'),
('home_limit_services', '6'),
('home_limit_projects', '6'),
('home_limit_experience', '3'),
('home_limit_education', '3'),
('home_limit_certificates', '6'),
('home_limit_testimonials', '3');

INSERT IGNORE INTO `tp_ai_settings` (`setting_key`, `setting_value`) VALUES ('ai_enabled', '1');

INSERT IGNORE INTO `tp_project_categories` (`id`, `name`) VALUES
(1, 'Full Stack'), (2, 'Data Science'), (3, 'Websites');
