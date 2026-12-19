<?php
// app/Helpers/AboutFacts.php
// The small "fact" pills in the About section (editable in Admin > About Facts).

class AboutFacts {
    // Used once, the first time the table is created
    const DEFAULTS = [
        ['fa-map-marker-alt', '#ef4444', '{location}'],
        ['fa-graduation-cap', '#3b82f6', 'BIT Student, University of Rwanda'],
        ['fa-laptop-code',    '#f59e0b', 'Aspiring Software Engineer'],
        ['fa-folder-open',    '#10b981', '{projects}+ Projects'],
    ];

    // Words in {braces} are replaced automatically on the website
    const PLACEHOLDERS = [
        '{location}'     => 'your location from Profile',
        '{projects}'     => 'number of published projects',
        '{certificates}' => 'number of certificates',
        '{skills}'       => 'number of skills',
    ];

    public static function ensure(PDO $db) {
        static $done = false;
        if ($done) return;
        $db->exec("CREATE TABLE IF NOT EXISTS tp_about_facts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            icon VARCHAR(50) NOT NULL DEFAULT 'fa-check-circle',
            color VARCHAR(20) NOT NULL DEFAULT '#3b82f6',
            text VARCHAR(150) NOT NULL,
            display_order INT DEFAULT 0,
            is_active TINYINT(1) DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // First time only: add the starting facts (deleting them all later does not bring them back)
        $seeded = $db->query("SELECT COUNT(*) FROM tp_site_settings WHERE setting_key = 'about_facts_seeded'")->fetchColumn();
        if (!$seeded) {
            if ((int)$db->query("SELECT COUNT(*) FROM tp_about_facts")->fetchColumn() === 0) {
                $stmt = $db->prepare("INSERT INTO tp_about_facts (icon, color, text, display_order) VALUES (?,?,?,?)");
                foreach (self::DEFAULTS as $i => [$icon, $color, $text]) $stmt->execute([$icon, $color, $text, $i + 1]);
            }
            $db->prepare("INSERT INTO tp_site_settings (setting_key, setting_value) VALUES ('about_facts_seeded', '1')")->execute();
        }
        $done = true;
    }

    public static function active(PDO $db) {
        try {
            self::ensure($db);
            return $db->query("SELECT * FROM tp_about_facts WHERE is_active = 1 ORDER BY display_order ASC, id ASC")->fetchAll();
        } catch (PDOException $e) {
            error_log('About facts error: ' . $e->getMessage());
            return [];
        }
    }

    public static function render($text, array $vars) {
        return strtr($text, $vars);
    }

    public static function cleanIcon($icon) {
        $icon = trim(preg_replace('/^(fas|far|fab|fa-solid|fa-brands)\s+/', '', trim($icon)));
        return preg_match('/^fa-[a-z0-9-]{1,40}$/', $icon) ? $icon : 'fa-check-circle';
    }

    public static function cleanColor($color) {
        return preg_match('/^#[0-9a-fA-F]{6}$/', trim($color)) ? trim($color) : '#3b82f6';
    }
}
