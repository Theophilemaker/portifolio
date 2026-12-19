-- database/migrations/2026_12_19_v9_business_rbac.sql
-- Safe, additive, idempotent migration for THEOPHILEMAKER v9 (Phase 3: Business Management & RBAC).
-- ZERO DROP TABLE statements. Preserves 100% of existing tables and records.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tp_client_users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NULL,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cu_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_project_tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NULL,
    client_id INT NULL,
    assigned_admin_id INT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    internal_notes TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'todo',
    priority VARCHAR(16) NOT NULL DEFAULT 'medium',
    due_date DATE NULL,
    client_visible TINYINT(1) NOT NULL DEFAULT 0,
    display_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_pt_status (status),
    INDEX idx_pt_due (due_date),
    INDEX idx_pt_project (project_id),
    INDEX idx_pt_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_project_milestones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NULL,
    client_id INT NULL,
    title VARCHAR(160) NOT NULL,
    due_date DATE NULL,
    progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    client_visible TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pm_project (project_id),
    INDEX idx_pm_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_support_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_no VARCHAR(32) NOT NULL UNIQUE,
    client_id INT NULL,
    requester_name VARCHAR(120) NOT NULL,
    requester_email VARCHAR(150) NOT NULL,
    subject VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    category VARCHAR(60) NOT NULL DEFAULT 'general',
    priority VARCHAR(16) NOT NULL DEFAULT 'medium',
    assigned_admin_id INT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'open',
    resolution_notes TEXT NULL,
    completed_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_st_status (status),
    INDEX idx_st_email (requester_email),
    INDEX idx_st_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_support_ticket_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    sender_type VARCHAR(16) NOT NULL DEFAULT 'client',
    sender_name VARCHAR(120) NOT NULL,
    body TEXT NOT NULL,
    is_internal TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_stm_ticket (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_client_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL,
    sender_type VARCHAR(16) NOT NULL DEFAULT 'client',
    sender_name VARCHAR(120) NOT NULL,
    subject VARCHAR(180) NULL,
    body TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cm_client (client_id),
    INDEX idx_cm_read (is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default RBAC permissions (Super Admin id=1 always has full access in Rbac.php)
INSERT IGNORE INTO tp_role_permissions (role_id, module_key, can_view, can_edit, can_delete) VALUES
    (2, 'portfolio', 1, 1, 1), (2, 'projects', 1, 1, 1), (2, 'clients', 1, 1, 1), (2, 'finance', 1, 1, 0), (2, 'tickets', 1, 1, 1), (2, 'messages', 1, 1, 1), (2, 'security', 1, 0, 0), (2, 'settings', 1, 1, 0), (2, 'staff', 1, 0, 0),
    (3, 'portfolio', 1, 1, 1), (3, 'projects', 1, 1, 0), (3, 'clients', 0, 0, 0), (3, 'finance', 0, 0, 0), (3, 'tickets', 0, 0, 0), (3, 'messages', 0, 0, 0), (3, 'security', 0, 0, 0), (3, 'settings', 0, 0, 0), (3, 'staff', 0, 0, 0),
    (4, 'portfolio', 1, 0, 0), (4, 'projects', 1, 0, 0), (4, 'clients', 1, 0, 0), (4, 'finance', 1, 1, 0), (4, 'tickets', 0, 0, 0), (4, 'messages', 0, 0, 0), (4, 'security', 0, 0, 0), (4, 'settings', 0, 0, 0), (4, 'staff', 0, 0, 0),
    (5, 'portfolio', 1, 0, 0), (5, 'projects', 1, 1, 1), (5, 'clients', 1, 1, 0), (5, 'finance', 0, 0, 0), (5, 'tickets', 1, 1, 0), (5, 'messages', 1, 1, 0), (5, 'security', 0, 0, 0), (5, 'settings', 0, 0, 0), (5, 'staff', 0, 0, 0),
    (6, 'portfolio', 1, 0, 0), (6, 'projects', 1, 0, 0), (6, 'clients', 1, 0, 0), (6, 'finance', 0, 0, 0), (6, 'tickets', 1, 1, 0), (6, 'messages', 1, 1, 0), (6, 'security', 0, 0, 0), (6, 'settings', 0, 0, 0), (6, 'staff', 0, 0, 0),
    (7, 'portfolio', 1, 0, 0), (7, 'projects', 1, 0, 0), (7, 'clients', 1, 0, 0), (7, 'finance', 1, 0, 0), (7, 'tickets', 1, 0, 0), (7, 'messages', 1, 0, 0), (7, 'security', 0, 0, 0), (7, 'settings', 0, 0, 0), (7, 'staff', 0, 0, 0);

INSERT INTO tp_site_settings (setting_key, setting_value) VALUES ('schema_version', '9')
ON DUPLICATE KEY UPDATE setting_value = '9';

-- =====================================================================
-- MANUAL ROLLBACK (ONLY if you ever want to revert v9 additive tables):
--   DROP TABLE IF EXISTS tp_client_messages;
--   DROP TABLE IF EXISTS tp_support_ticket_messages;
--   DROP TABLE IF EXISTS tp_support_tickets;
--   DROP TABLE IF EXISTS tp_project_milestones;
--   DROP TABLE IF EXISTS tp_project_tasks;
--   DROP TABLE IF EXISTS tp_client_users;
--   UPDATE tp_site_settings SET setting_value = '8' WHERE setting_key = 'schema_version';
-- =====================================================================
