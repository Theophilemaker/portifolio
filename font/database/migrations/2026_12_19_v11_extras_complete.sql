-- database/migrations/2026_12_19_v11_extras_complete.sql
-- Safe, additive, idempotent migration for THEOPHILEMAKER v11 (Subtasks & Private Attachments).
-- ZERO DROP TABLE statements. Preserves 100% of existing tables and records.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tp_task_subtasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    title VARCHAR(180) NOT NULL,
    is_done TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ts_task (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tp_message_attachments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_type VARCHAR(24) NOT NULL, -- 'client_message' | 'ticket' | 'ticket_message'
    owner_id INT NOT NULL,
    client_id INT NULL,
    original_name VARCHAR(180) NOT NULL,
    stored_name VARCHAR(120) NOT NULL,
    mime_type VARCHAR(100) NULL,
    file_size INT NOT NULL DEFAULT 0,
    uploaded_by VARCHAR(120) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ma_owner (owner_type, owner_id),
    INDEX idx_ma_client (client_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO tp_site_settings (setting_key, setting_value) VALUES ('schema_version', '11')
ON DUPLICATE KEY UPDATE setting_value = '11';

-- =====================================================================
-- MANUAL ROLLBACK (ONLY if you ever want to revert v11 additive tables):
--   DROP TABLE IF EXISTS tp_message_attachments;
--   DROP TABLE IF EXISTS tp_task_subtasks;
--   UPDATE tp_site_settings SET setting_value = '10' WHERE setting_key = 'schema_version';
-- =====================================================================
