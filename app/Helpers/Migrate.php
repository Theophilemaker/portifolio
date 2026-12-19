<?php
// app/Helpers/Migrate.php
// Adds new tables/columns automatically, once. No manual database import needed.

class Migrate {
    const VERSION = '12';

    public static function run(PDO $db) {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $v = $db->query("SELECT setting_value FROM tp_site_settings WHERE setting_key = 'schema_version'")->fetchColumn();
            if ($v === self::VERSION) return;

            $db->exec("CREATE TABLE IF NOT EXISTS tp_project_images (
                id INT AUTO_INCREMENT PRIMARY KEY,
                project_id INT NOT NULL,
                image_path VARCHAR(255) NOT NULL,
                display_order INT DEFAULT 0,
                INDEX (project_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $db->exec("CREATE TABLE IF NOT EXISTS tp_articles (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(200) NOT NULL,
                excerpt VARCHAR(300),
                content LONGTEXT,
                cover_image VARCHAR(255),
                is_published TINYINT(1) DEFAULT 0,
                published_at DATETIME NULL,
                views INT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $db->exec("CREATE TABLE IF NOT EXISTS tp_invoices (
                id INT AUTO_INCREMENT PRIMARY KEY,
                booking_id INT NOT NULL UNIQUE,
                invoice_no VARCHAR(30) NOT NULL UNIQUE,
                items TEXT,
                currency VARCHAR(10) DEFAULT 'RWF',
                tax_percent DECIMAL(5,2) DEFAULT 0,
                notes TEXT,
                issue_date DATE,
                due_date DATE,
                status VARCHAR(10) DEFAULT 'unpaid',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            self::addColumn($db, 'tp_testimonials', 'rating', "TINYINT DEFAULT 5");
            self::addColumn($db, 'tp_admins', 'tfa_secret', "VARCHAR(64) NULL");
            self::addColumn($db, 'tp_admins', 'tfa_enabled', "TINYINT(1) DEFAULT 0");
            self::addColumn($db, 'tp_admins', 'tfa_recovery', "TEXT NULL");

            // ---- v4 ----
            $t = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            $db->exec("CREATE TABLE IF NOT EXISTS tp_snippets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(150) NOT NULL,
                language VARCHAR(30) DEFAULT 'php',
                code MEDIUMTEXT,
                description VARCHAR(300),
                display_order INT DEFAULT 0,
                is_published TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_quotes (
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
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_clients (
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
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_client_updates (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NOT NULL,
                message TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (client_id)
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_client_files (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NOT NULL,
                label VARCHAR(150),
                file_path VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (client_id)
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_subscribers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                email VARCHAR(150) NOT NULL UNIQUE,
                name VARCHAR(100),
                token CHAR(32) NOT NULL,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_likes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                item_type VARCHAR(10) NOT NULL,
                item_id INT NOT NULL,
                visitor CHAR(40) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY one_like (item_type, item_id, visitor),
                INDEX (item_type, item_id)
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_comments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                article_id INT NOT NULL,
                name VARCHAR(100) NOT NULL,
                email VARCHAR(150),
                content TEXT,
                is_approved TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (article_id)
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_guestbook (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(80) NOT NULL,
                message VARCHAR(400),
                country VARCHAR(80),
                country_code CHAR(2),
                is_approved TINYINT(1) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_days_off (
                id INT AUTO_INCREMENT PRIMARY KEY,
                day DATE NOT NULL UNIQUE,
                note VARCHAR(150)
            ) $t");
            self::addColumn($db, 'tp_projects', 'video_url', "VARCHAR(255) NULL");
            self::addColumn($db, 'tp_projects', 'before_image', "VARCHAR(255) NULL");
            self::addColumn($db, 'tp_projects', 'after_image', "VARCHAR(255) NULL");
            self::addColumn($db, 'tp_projects', 'views', "INT DEFAULT 0");
            self::addColumn($db, 'tp_articles', 'newsletter_last_id', "INT DEFAULT 0");

            // ---- v5: skills with proof, richer labs ----
            self::addColumn($db, 'tp_skills', 'since_year', "SMALLINT NULL");
            self::addColumn($db, 'tp_skills', 'last_used', "VARCHAR(10) NULL");
            self::addColumn($db, 'tp_skills', 'is_learning', "TINYINT(1) DEFAULT 0");
            self::addColumn($db, 'tp_skills', 'certificate_id', "INT NULL");
            self::addColumn($db, 'tp_skills', 'keywords', "VARCHAR(200) NULL");
            self::addColumn($db, 'tp_labs', 'content', "MEDIUMTEXT NULL");
            self::addColumn($db, 'tp_labs', 'technologies', "VARCHAR(255) NULL");
            self::addColumn($db, 'tp_labs', 'status', "VARCHAR(20) DEFAULT 'stable'");
            self::addColumn($db, 'tp_labs', 'difficulty', "VARCHAR(20) NULL");
            self::addColumn($db, 'tp_labs', 'code', "MEDIUMTEXT NULL");
            self::addColumn($db, 'tp_labs', 'code_language', "VARCHAR(30) NULL");
            self::addColumn($db, 'tp_labs', 'is_featured', "TINYINT(1) DEFAULT 0");
            self::addColumn($db, 'tp_labs', 'display_order', "INT DEFAULT 0");
            self::addColumn($db, 'tp_labs', 'views', "INT DEFAULT 0");

            // ---- v6: runnable code (snippets + lab key code) ----
            self::addColumn($db, 'tp_snippets', 'is_runnable', "TINYINT(1) DEFAULT 0");
            self::addColumn($db, 'tp_snippets', 'run_setup', "MEDIUMTEXT NULL");
            self::addColumn($db, 'tp_snippets', 'run_output', "TEXT NULL");
            self::addColumn($db, 'tp_labs', 'code_runnable', "TINYINT(1) DEFAULT 0");
            self::addColumn($db, 'tp_labs', 'code_setup', "MEDIUMTEXT NULL");
            self::addColumn($db, 'tp_labs', 'code_output', "TEXT NULL");

            // ---- v7: case studies, uses, FAQ, proposals, finance, activity log, reminders ----
            $t7 = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            foreach (['cs_role' => 'VARCHAR(150) NULL', 'cs_duration' => 'VARCHAR(80) NULL', 'cs_client' => 'VARCHAR(150) NULL',
                      'cs_problem' => 'TEXT NULL', 'cs_solution' => 'TEXT NULL', 'cs_results' => 'TEXT NULL', 'cs_metrics' => 'TEXT NULL'] as $c => $def) {
                self::addColumn($db, 'tp_projects', $c, $def);
            }
            self::addColumn($db, 'tp_bookings', 'reminder_sent', "TINYINT(1) DEFAULT 0");
            self::addColumn($db, 'tp_bookings', 'confirm_sent', "TINYINT(1) DEFAULT 0");
            self::addColumn($db, 'tp_invoices', 'paid_at', "DATE NULL");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_uses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                category VARCHAR(60) NOT NULL,
                name VARCHAR(120) NOT NULL,
                description VARCHAR(300),
                url VARCHAR(255),
                display_order INT DEFAULT 0
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_faqs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                question VARCHAR(255) NOT NULL,
                answer TEXT,
                display_order INT DEFAULT 0,
                is_published TINYINT(1) DEFAULT 1
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_proposals (
                id INT AUTO_INCREMENT PRIMARY KEY,
                quote_id INT NULL,
                client_name VARCHAR(120) NOT NULL,
                client_email VARCHAR(150),
                title VARCHAR(200) NOT NULL,
                intro TEXT,
                scope TEXT,
                timeline VARCHAR(150),
                price DECIMAL(14,2) DEFAULT 0,
                currency VARCHAR(10) DEFAULT 'RWF',
                payment_terms TEXT,
                valid_until DATE NULL,
                status VARCHAR(12) DEFAULT 'draft',
                token CHAR(32) NOT NULL UNIQUE,
                accepted_name VARCHAR(120) NULL,
                accepted_at DATETIME NULL,
                accepted_ip VARCHAR(45) NULL,
                declined_reason VARCHAR(500) NULL,
                viewed_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_expenses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                spent_on DATE NOT NULL,
                category VARCHAR(60) NOT NULL,
                description VARCHAR(255),
                amount DECIMAL(14,2) NOT NULL,
                currency VARCHAR(10) DEFAULT 'RWF',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (spent_on)
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_activity (
                id INT AUTO_INCREMENT PRIMARY KEY,
                admin_id INT NULL,
                username VARCHAR(50),
                action VARCHAR(80) NOT NULL,
                details VARCHAR(500),
                ip VARCHAR(45),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (created_at)
            ) $t7");
            // Starter FAQ (edit or delete them in admin)
            if (!(int)$db->query("SELECT COUNT(*) FROM tp_faqs")->fetchColumn()) {
                $ins = $db->prepare("INSERT INTO tp_faqs (question, answer, display_order) VALUES (?, ?, ?)");
                foreach ([
                    ['How long does it take to build a website?', 'A simple website usually takes 1 to 2 weeks. A business website or a web system takes 3 to 8 weeks, depending on the features. You get a clear timeline in the proposal before we start.'],
                    ['How much does a website cost?', 'It depends on what you need. Use the price calculator on this page for an instant estimate, then request a quote and I will send a detailed proposal.'],
                    ['Do you also do hosting and the domain name?', 'Yes. I can register your domain, set up hosting and email, and keep everything running for you.'],
                    ['How can I pay?', 'You can pay with MTN MoMo, Airtel Money or a bank transfer. Usually 50% is paid at the start and 50% at delivery.'],
                    ['Will I be able to update the website myself?', 'Yes. Your website comes with an easy admin panel, and I show you how to use it.'],
                    ['Do you offer support after delivery?', 'Yes. Every project includes free support for the first month, and monthly maintenance is available after that.'],
                ] as $i => [$q, $a]) $ins->execute([$q, $a, $i + 1]);
            }
            $sec = $db->prepare("SELECT COUNT(*) FROM tp_site_settings WHERE setting_key = 'app_secret'");
            $sec->execute();
            if (!$sec->fetchColumn()) $db->prepare("INSERT INTO tp_site_settings (setting_key, setting_value) VALUES ('app_secret', ?)")->execute([bin2hex(random_bytes(24))]);

            // ---------- v8: THEOPHILEMAKER Theme, Visibility, Animation, Security, Achievements & RBAC ----------
            $db->exec("CREATE TABLE IF NOT EXISTS tp_theme_settings (
                setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
                setting_value MEDIUMTEXT,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_visibility_settings (
                setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
                setting_value VARCHAR(2000),
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_animation_settings (
                setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
                setting_value MEDIUMTEXT,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_security_events (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_achievements (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_role_permissions (
                role_id INT NOT NULL,
                module_key VARCHAR(60) NOT NULL,
                can_view TINYINT(1) NOT NULL DEFAULT 0,
                can_edit TINYINT(1) NOT NULL DEFAULT 0,
                can_delete TINYINT(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (role_id, module_key)
            ) $t7");
            $db->exec("INSERT IGNORE INTO tp_roles (id, name) VALUES
                (1, 'Super Admin'),
                (2, 'Administrator'),
                (3, 'Content Manager'),
                (4, 'Finance Manager'),
                (5, 'Project Manager'),
                (6, 'Support Technician'),
                (7, 'Read-only Staff')");
            // Additive verification_code column for certificate QR verification
            self::addColumn($db, 'tp_certificates', 'verification_code', 'VARCHAR(40) NULL');
            $missingCodes = $db->query("SELECT id FROM tp_certificates WHERE verification_code IS NULL OR verification_code = ''")->fetchAll(PDO::FETCH_COLUMN);
            if ($missingCodes) {
                $upd = $db->prepare("UPDATE tp_certificates SET verification_code = ? WHERE id = ?");
                foreach ($missingCodes as $cid) {
                    $code = 'TM-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
                    $upd->execute([$code, (int)$cid]);
                }
            }

            // ---------- v9: Client Portal v2, Project Kanban, Support Tickets, Messaging & RBAC ----------
            $db->exec("CREATE TABLE IF NOT EXISTS tp_client_users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                client_id INT NULL,
                full_name VARCHAR(120) NOT NULL,
                email VARCHAR(150) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                last_login DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_cu_client (client_id)
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_project_tasks (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_project_milestones (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_support_tickets (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_support_ticket_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ticket_id INT NOT NULL,
                sender_type VARCHAR(16) NOT NULL DEFAULT 'client',
                sender_name VARCHAR(120) NOT NULL,
                body TEXT NOT NULL,
                is_internal TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_stm_ticket (ticket_id)
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_client_messages (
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
            ) $t7");
            $db->exec("INSERT IGNORE INTO tp_role_permissions (role_id, module_key, can_view, can_edit, can_delete) VALUES
                (2, 'portfolio', 1, 1, 1), (2, 'projects', 1, 1, 1), (2, 'clients', 1, 1, 1), (2, 'finance', 1, 1, 0), (2, 'tickets', 1, 1, 1), (2, 'messages', 1, 1, 1), (2, 'security', 1, 0, 0), (2, 'settings', 1, 1, 0), (2, 'staff', 1, 0, 0),
                (3, 'portfolio', 1, 1, 1), (3, 'projects', 1, 1, 0), (3, 'clients', 0, 0, 0), (3, 'finance', 0, 0, 0), (3, 'tickets', 0, 0, 0), (3, 'messages', 0, 0, 0), (3, 'security', 0, 0, 0), (3, 'settings', 0, 0, 0), (3, 'staff', 0, 0, 0),
                (4, 'portfolio', 1, 0, 0), (4, 'projects', 1, 0, 0), (4, 'clients', 1, 0, 0), (4, 'finance', 1, 1, 0), (4, 'tickets', 0, 0, 0), (4, 'messages', 0, 0, 0), (4, 'security', 0, 0, 0), (4, 'settings', 0, 0, 0), (4, 'staff', 0, 0, 0),
                (5, 'portfolio', 1, 0, 0), (5, 'projects', 1, 1, 1), (5, 'clients', 1, 1, 0), (5, 'finance', 0, 0, 0), (5, 'tickets', 1, 1, 0), (5, 'messages', 1, 1, 0), (5, 'security', 0, 0, 0), (5, 'settings', 0, 0, 0), (5, 'staff', 0, 0, 0),
                (6, 'portfolio', 1, 0, 0), (6, 'projects', 1, 0, 0), (6, 'clients', 1, 0, 0), (6, 'finance', 0, 0, 0), (6, 'tickets', 1, 1, 0), (6, 'messages', 1, 1, 0), (6, 'security', 0, 0, 0), (6, 'settings', 0, 0, 0), (6, 'staff', 0, 0, 0),
                (7, 'portfolio', 1, 0, 0), (7, 'projects', 1, 0, 0), (7, 'clients', 1, 0, 0), (7, 'finance', 1, 0, 0), (7, 'tickets', 1, 0, 0), (7, 'messages', 1, 0, 0), (7, 'security', 0, 0, 0), (7, 'settings', 0, 0, 0), (7, 'staff', 0, 0, 0)");

            // ---------- v10: Innovation, Privacy, Store, Careers, Downloads, Status & Password Resets ----------
            $db->exec("CREATE TABLE IF NOT EXISTS tp_translations (
                lang_code VARCHAR(8) NOT NULL,
                trans_key VARCHAR(100) NOT NULL,
                trans_value TEXT NOT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (lang_code, trans_key)
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_data_deletion_requests (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_email_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                recipient VARCHAR(180) NOT NULL,
                subject VARCHAR(220) NOT NULL,
                template_key VARCHAR(60) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'sent',
                error_message VARCHAR(400) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_el_created (created_at),
                INDEX idx_el_status (status)
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_digital_products (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_careers (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_downloads (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_feedback_surveys (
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
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_system_status (
                id INT AUTO_INCREMENT PRIMARY KEY,
                service_name VARCHAR(120) NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'operational',
                uptime_label VARCHAR(40) NOT NULL DEFAULT '99.9%',
                note VARCHAR(255) NULL,
                display_order INT NOT NULL DEFAULT 0,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_password_resets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_type VARCHAR(20) NOT NULL DEFAULT 'client',
                email VARCHAR(150) NOT NULL,
                token_hash CHAR(64) NOT NULL UNIQUE,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_pr_email (email)
            ) $t7");
            if (!(int)$db->query("SELECT COUNT(*) FROM tp_system_status")->fetchColumn()) {
                $insS = $db->prepare("INSERT INTO tp_system_status (service_name, status, uptime_label, note, display_order) VALUES (?,?,?,?,?)");
                foreach ([
                    ['Portfolio Website', 'operational', '99.9%', 'Public web pages responding normally', 1],
                    ['MySQL Database', 'operational', '99.9%', 'Primary database healthy', 2],
                    ['Client Portal & Tickets', 'operational', '99.8%', 'Portal and support desk available', 3],
                    ['AI Assistant API', 'operational', '99.5%', 'Rate-limited server-side gateway active', 4],
                ] as $sr) $insS->execute($sr);
            }

            // ---------- v11: Task Subtasks & Private Message/Ticket Attachments ----------
            $db->exec("CREATE TABLE IF NOT EXISTS tp_task_subtasks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                task_id INT NOT NULL,
                title VARCHAR(180) NOT NULL,
                is_done TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ts_task (task_id)
            ) $t7");
            $db->exec("CREATE TABLE IF NOT EXISTS tp_message_attachments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                owner_type VARCHAR(24) NOT NULL,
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
            ) $t7");

            // ---------- v12: Email Notification Templates Automation ----------
            $db->exec("CREATE TABLE IF NOT EXISTS tp_email_templates (
                template_key VARCHAR(60) NOT NULL PRIMARY KEY,
                label VARCHAR(120) NOT NULL,
                subject VARCHAR(220) NOT NULL,
                body_text TEXT NOT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) $t7");
            $db->exec("INSERT IGNORE INTO tp_email_templates (template_key, label, subject, body_text, is_enabled) VALUES
                ('registration', 'Client Registration Welcome', 'Welcome to THEOPHILEMAKER', 'Hello {name},\n\nYour client portal account has been created successfully.\nSign in anytime at {url}.\n\nBest regards,\nTHEOPHILEMAKER', 1),
                ('password_recovery', 'Password Recovery', 'Password Reset - THEOPHILEMAKER', 'Hello {name},\n\nClick the link below to reset your password (valid for 60 minutes):\n{url}\n\nIf you did not request this, safely ignore this email.', 1),
                ('appointment_confirmation', 'Appointment Confirmation', 'Booking Confirmed: {service}', 'Hello {name},\n\nYour appointment for {service} is confirmed for {date} at {time}.\n\nBest regards,\nTHEOPHILEMAKER', 1),
                ('booking_update', 'Booking Status Update', 'Booking Update: {service}', 'Hello {name},\n\nYour booking status has been updated to: {status}.\nDate: {date} {time}\n\nBest regards,\nTHEOPHILEMAKER', 1),
                ('invoice_created', 'Invoice Created', 'Invoice {invoice_no} from THEOPHILEMAKER', 'Hello {name},\n\nA new invoice ({invoice_no}) has been issued for {amount}.\nDue date: {date}\n\nPlease note payments are marked received only after verification.\n\nBest regards,\nTHEOPHILEMAKER', 1),
                ('payment_confirmed', 'Payment Confirmed', 'Payment Verified: Invoice {invoice_no}', 'Hello {name},\n\nThank you! Your payment for invoice {invoice_no} ({amount}) has been verified.\n\nBest regards,\nTHEOPHILEMAKER', 1),
                ('project_update', 'Project Progress Update', 'Project Update: {project}', 'Hello {name},\n\nThere is a new update on your project {project}: {status}.\n\nView details inside your client portal: {url}', 1),
                ('support_ticket', 'Support Ticket Notification', 'Ticket {ticket_no}: {subject}', 'Hello {name},\n\nYour IT support ticket ({ticket_no}) has been updated to status: {status}.\nTrack it at: {url}', 1),
                ('contact_request', 'Contact Inquiry Acknowledgement', 'We received your message - THEOPHILEMAKER', 'Hello {name},\n\nThank you for contacting THEOPHILEMAKER. I have received your message regarding \"{subject}\" and will respond shortly.\n\nBest regards,\nTHEOPHILEMAKER', 1)");

            $stmt = $db->prepare("SELECT COUNT(*) FROM tp_site_settings WHERE setting_key = 'schema_version'");
            $stmt->execute();
            if ($stmt->fetchColumn()) {
                $db->prepare("UPDATE tp_site_settings SET setting_value = ? WHERE setting_key = 'schema_version'")->execute([self::VERSION]);
            } else {
                $db->prepare("INSERT INTO tp_site_settings (setting_key, setting_value) VALUES ('schema_version', ?)")->execute([self::VERSION]);
            }
        } catch (PDOException $e) {
            error_log('Migration error: ' . $e->getMessage());
        }
    }

    private static function addColumn(PDO $db, $table, $column, $definition) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $stmt->execute([$table, $column]);
        if (!(int)$stmt->fetchColumn()) {
            $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }
}
