-- database/migrations/2026_12_19_v12_final_complete.sql
-- Safe, additive, idempotent migration for THEOPHILEMAKER v12 (Email Templates Automation).
-- ZERO DROP TABLE statements. Preserves 100% of existing tables and records.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tp_email_templates (
    template_key VARCHAR(60) NOT NULL PRIMARY KEY,
    label VARCHAR(120) NOT NULL,
    subject VARCHAR(220) NOT NULL,
    body_text TEXT NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO tp_email_templates (template_key, label, subject, body_text, is_enabled) VALUES
    ('registration', 'Client Registration Welcome', 'Welcome to THEOPHILEMAKER', 'Hello {name},\n\nYour client portal account has been created successfully.\nSign in anytime at {url}.\n\nBest regards,\nTHEOPHILEMAKER', 1),
    ('password_recovery', 'Password Recovery', 'Password Reset - THEOPHILEMAKER', 'Hello {name},\n\nClick the link below to reset your password (valid for 60 minutes):\n{url}\n\nIf you did not request this, safely ignore this email.', 1),
    ('appointment_confirmation', 'Appointment Confirmation', 'Booking Confirmed: {service}', 'Hello {name},\n\nYour appointment for {service} is confirmed for {date} at {time}.\n\nBest regards,\nTHEOPHILEMAKER', 1),
    ('booking_update', 'Booking Status Update', 'Booking Update: {service}', 'Hello {name},\n\nYour booking status has been updated to: {status}.\nDate: {date} {time}\n\nBest regards,\nTHEOPHILEMAKER', 1),
    ('invoice_created', 'Invoice Created', 'Invoice {invoice_no} from THEOPHILEMAKER', 'Hello {name},\n\nA new invoice ({invoice_no}) has been issued for {amount}.\nDue date: {date}\n\nPlease note payments are marked received only after verification.\n\nBest regards,\nTHEOPHILEMAKER', 1),
    ('payment_confirmed', 'Payment Confirmed', 'Payment Verified: Invoice {invoice_no}', 'Hello {name},\n\nThank you! Your payment for invoice {invoice_no} ({amount}) has been verified.\n\nBest regards,\nTHEOPHILEMAKER', 1),
    ('project_update', 'Project Progress Update', 'Project Update: {project}', 'Hello {name},\n\nThere is a new update on your project {project}: {status}.\n\nView details inside your client portal: {url}', 1),
    ('support_ticket', 'Support Ticket Notification', 'Ticket {ticket_no}: {subject}', 'Hello {name},\n\nYour IT support ticket ({ticket_no}) has been updated to status: {status}.\nTrack it at: {url}', 1),
    ('contact_request', 'Contact Inquiry Acknowledgement', 'We received your message - THEOPHILEMAKER', 'Hello {name},\n\nThank you for contacting THEOPHILEMAKER. I have received your message regarding "{subject}" and will respond shortly.\n\nBest regards,\nTHEOPHILEMAKER', 1);

INSERT INTO tp_site_settings (setting_key, setting_value) VALUES ('schema_version', '12')
ON DUPLICATE KEY UPDATE setting_value = '12';

-- =====================================================================
-- MANUAL ROLLBACK (ONLY if you ever want to revert v12 additive table):
--   DROP TABLE IF EXISTS tp_email_templates;
--   UPDATE tp_site_settings SET setting_value = '11' WHERE setting_key = 'schema_version';
-- =====================================================================
