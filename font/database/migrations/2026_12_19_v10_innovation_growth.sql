-- database/migrations/2026_12_19_v10_innovation_growth.sql
-- Safe, additive, idempotent migration for THEOPHILEMAKER v10 (Phases 4 & 5).
-- ZERO DROP TABLE statements. Preserves 100% of existing tables and records.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tp_translations (
    lang_code VARCHAR(8) NOT NULL,
    trans_key VARCHAR(100) NOT NULL,
    trans_value TEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (lang_code, trans_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_data_deletion_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL,
    scope VARCHAR(120) NOT NULL DEFAULT 'all_personal_data',
    reason TEXT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'pending',
    admin_notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME NULL,
    INDEX idx_ddr_status (status),
    INDEX idx_ddr_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_email_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recipient VARCHAR(180) NOT NULL,
    subject VARCHAR(220) NOT NULL,
    template_key VARCHAR(60) NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'sent',
    error_message VARCHAR(400) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_el_created (created_at),
    INDEX idx_el_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_digital_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    slug VARCHAR(180) NOT NULL UNIQUE,
    category VARCHAR(60) NOT NULL DEFAULT 'template',
    description TEXT NULL,
    price DECIMAL(14,2) NOT NULL DEFAULT 0,
    currency VARCHAR(10) NOT NULL DEFAULT 'RWF',
    download_url VARCHAR(255) NULL,
    preview_url VARCHAR(255) NULL,
    downloads_count INT NOT NULL DEFAULT 0,
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dp_pub (is_published, category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_careers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    type VARCHAR(40) NOT NULL DEFAULT 'internship',
    location VARCHAR(120) NOT NULL DEFAULT 'Kigali / Remote',
    description TEXT NULL,
    requirements TEXT NULL,
    apply_url VARCHAR(255) NULL,
    deadline DATE NULL,
    is_open TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_car_open (is_open)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_downloads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'documentation',
    description TEXT NULL,
    file_path VARCHAR(255) NOT NULL,
    file_version VARCHAR(32) NULL,
    downloads_count INT NOT NULL DEFAULT 0,
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dl_pub (is_published)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_feedback_surveys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_name VARCHAR(120) NOT NULL,
    client_email VARCHAR(150) NULL,
    project_name VARCHAR(160) NULL,
    rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
    communication_rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
    quality_rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
    comments TEXT NULL,
    is_approved TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_fs_app (is_approved)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_system_status (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_name VARCHAR(120) NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'operational',
    uptime_label VARCHAR(40) NOT NULL DEFAULT '99.9%',
    note VARCHAR(255) NULL,
    display_order INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_type VARCHAR(20) NOT NULL DEFAULT 'client',
    email VARCHAR(150) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pr_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tp_site_settings (setting_key, setting_value) VALUES ('schema_version', '10')
ON DUPLICATE KEY UPDATE setting_value = '10';

-- Seed starter public system status rows if empty (non-destructive)
INSERT INTO tp_system_status (service_name, status, uptime_label, note, display_order)
SELECT * FROM (
    SELECT 'Portfolio Website', 'operational', '99.9%', 'Public web pages responding normally', 1 UNION ALL
    SELECT 'MySQL Database', 'operational', '99.9%', 'Primary database healthy', 2 UNION ALL
    SELECT 'Client Portal & Tickets', 'operational', '99.8%', 'Portal and support desk available', 3 UNION ALL
    SELECT 'AI Assistant API', 'operational', '99.5%', 'Rate-limited server-side gateway active', 4
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM tp_system_status LIMIT 1);

-- =====================================================================
-- MANUAL ROLLBACK (ONLY if you ever want to revert v10 additive tables):
--   DROP TABLE IF EXISTS tp_password_resets;
--   DROP TABLE IF EXISTS tp_system_status;
--   DROP TABLE IF EXISTS tp_feedback_surveys;
--   DROP TABLE IF EXISTS tp_downloads;
--   DROP TABLE IF EXISTS tp_careers;
--   DROP TABLE IF EXISTS tp_digital_products;
--   DROP TABLE IF EXISTS tp_email_logs;
--   DROP TABLE IF EXISTS tp_data_deletion_requests;
--   DROP TABLE IF EXISTS tp_translations;
--   UPDATE tp_site_settings SET setting_value = '9' WHERE setting_key = 'schema_version';
-- =====================================================================
