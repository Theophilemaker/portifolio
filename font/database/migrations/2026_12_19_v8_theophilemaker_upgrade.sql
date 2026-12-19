-- database/migrations/2026_12_19_v8_theophilemaker_upgrade.sql
-- Safe, additive, idempotent migration for THEOPHILEMAKER v8 upgrade.
-- ZERO DROP TABLE statements. Preserves 100% of existing tables and records.
-- Rollback instructions are documented at the bottom of this file.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tp_theme_settings (
    setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
    setting_value MEDIUMTEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_visibility_settings (
    setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
    setting_value VARCHAR(2000),
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_animation_settings (
    setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
    setting_value MEDIUMTEXT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_security_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_type VARCHAR(60) NOT NULL,
    severity VARCHAR(16) NOT NULL DEFAULT 'info',
    username VARCHAR(100) NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    message VARCHAR(500) NULL,
    meta_json TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sec_type (event_type),
    INDEX idx_sec_sev (severity),
    INDEX idx_sec_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_achievements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(160) NOT NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'milestone',
    description TEXT NULL,
    icon VARCHAR(60) NOT NULL DEFAULT 'fa-trophy',
    badge_color VARCHAR(16) NOT NULL DEFAULT '#7C3AED',
    achieved_date DATE NULL,
    display_order INT NOT NULL DEFAULT 0,
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ach_pub (is_published, display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed safe default roles in existing tp_roles without overwriting existing Super Admin (id=1)
INSERT IGNORE INTO tp_roles (id, name) VALUES
    (1, 'Super Admin'),
    (2, 'Administrator'),
    (3, 'Content Manager'),
    (4, 'Finance Manager'),
    (5, 'Project Manager'),
    (6, 'Support Technician'),
    (7, 'Read-only Staff');

-- Additive permission matrix referencing existing tp_roles
CREATE TABLE IF NOT EXISTS tp_role_permissions (
    role_id INT NOT NULL,
    module_key VARCHAR(60) NOT NULL,
    can_view TINYINT(1) NOT NULL DEFAULT 0,
    can_edit TINYINT(1) NOT NULL DEFAULT 0,
    can_delete TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (role_id, module_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NOTE: Additive column tp_certificates.verification_code is added automatically by
-- app/Helpers/Migrate.php (VERSION = '8') using information_schema existence check
-- to remain compatible with both MariaDB 11.x and MySQL 8.0+.

-- Update schema_version cleanly
INSERT INTO tp_site_settings (setting_key, setting_value) VALUES ('schema_version', '8')
ON DUPLICATE KEY UPDATE setting_value = '8';

-- =====================================================================
-- MANUAL ROLLBACK (ONLY if you ever want to revert v8 additive tables):
--   DROP TABLE IF EXISTS tp_role_permissions;
--   DROP TABLE IF EXISTS tp_achievements;
--   DROP TABLE IF EXISTS tp_security_events;
--   DROP TABLE IF EXISTS tp_animation_settings;
--   DROP TABLE IF EXISTS tp_visibility_settings;
--   DROP TABLE IF EXISTS tp_theme_settings;
--   ALTER TABLE tp_certificates DROP COLUMN verification_code;
--   UPDATE tp_site_settings SET setting_value = '7' WHERE setting_key = 'schema_version';
-- =====================================================================
