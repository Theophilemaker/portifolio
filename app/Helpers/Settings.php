<?php
// app/Helpers/Settings.php
// Reads/writes key-value settings stored in tp_site_settings.

class Settings {
    private static $cache = null;

    // Used when a setting has never been saved in the admin panel
    public static $defaults = [
        'site_logo'        => 'TN',
        'site_name'        => 'Theophile Niragire',
        'site_title'       => 'Software Developer | IT Specialist',
        'meta_description' => 'Professional portfolio of Theophile Niragire.',

        'contact_email'    => 'theophilen298@gmail.com',
        'contact_phone'    => '+250 738 084 659',
        'contact_whatsapp' => '250793473101',
        'contact_address'  => 'P.O. Box 485, Kigali, Rwanda (Rulindo District)',

        'social_github'    => 'https://github.com/Theophilemaker',
        'social_linkedin'  => '',
        'social_twitter'   => '',
        'social_youtube'   => '',
        'social_instagram' => '',
        'social_facebook'  => '',
        'social_tiktok'    => '',

        'show_github'             => '1',
        'google_verification'     => '',
        'home_limit_skills'       => '6',
        'home_limit_services'     => '6',
        'home_limit_projects'     => '6',
        'home_limit_experience'   => '3',
        'home_limit_education'    => '3',
        'home_limit_certificates' => '6',
        'home_limit_testimonials' => '3',

        // "Now" section (what I'm doing these days)
        'now_enabled'      => '1',
        'now_working'      => '',
        'now_learning'     => '',
        'now_reading'      => '',
        'now_status'       => 'open',   // open | busy | closed  (for new projects)
        'now_updated'      => '',

        // Mobile Money payments (shown on invoices and the client portal)
        'momo_name'        => '',
        'momo_mtn'         => '',
        'momo_airtel'      => '',
        'momo_mtn_ussd'    => '*182*1*1*{number}*{amount}#',
        'momo_airtel_ussd' => '*182*1*1*{number}*{amount}#',

        // Price calculator (JSON, edited in admin > Quotes)
        'quote_pricing'    => '',

        // Homepage extras
        'show_stats'       => '1',
        'show_snippets'    => '1',
        'show_guestbook'   => '1',
        'show_calculator'  => '1',
        'show_skill_percent' => '0',  // skills show a level + proof instead of a percentage
        'show_labs_home'   => '1',
    ];

    /** Default prices for the price calculator */
    public static function defaultPricing() {
        return [
            'currency' => 'RWF',
            'per_page' => 25000,
            'included_pages' => 5,
            'rush_percent' => 30,
            'types' => [
                ['label' => 'Personal / portfolio website', 'base' => 150000],
                ['label' => 'Business website', 'base' => 300000],
                ['label' => 'Online shop (e-commerce)', 'base' => 600000],
                ['label' => 'Web system (school, stock, HR...)', 'base' => 900000],
                ['label' => 'Mobile app', 'base' => 1200000],
            ],
            'extras' => [
                ['label' => 'Admin panel', 'price' => 150000],
                ['label' => 'Online payments (MoMo / card)', 'price' => 120000],
                ['label' => 'Multi-language', 'price' => 80000],
                ['label' => 'Logo & branding', 'price' => 60000],
                ['label' => 'SEO setup', 'price' => 50000],
                ['label' => 'Hosting & domain (1 year)', 'price' => 70000],
            ],
        ];
    }

    /** Price calculator settings (saved ones, else the defaults) */
    public static function pricing(PDO $db) {
        $p = json_decode((string)self::get($db, 'quote_pricing', ''), true);
        $d = self::defaultPricing();
        if (!is_array($p) || empty($p['types'])) return $d;
        return array_merge($d, $p);
    }

    /** Server-side price estimate (never trust the number sent by the browser) */
    public static function estimate(array $p, $typeIndex, $pages, array $extraIndexes, $rush) {
        $type = $p['types'][(int)$typeIndex] ?? null;
        if (!$type) return null;
        $total = (float)$type['base'];
        $total += max(0, (int)$pages - (int)($p['included_pages'] ?? 5)) * (float)$p['per_page'];
        $chosen = [];
        foreach (array_unique(array_map('intval', $extraIndexes)) as $i) {
            if (isset($p['extras'][$i])) { $total += (float)$p['extras'][$i]['price']; $chosen[] = $p['extras'][$i]['label']; }
        }
        if ($rush) $total *= 1 + (float)$p['rush_percent'] / 100;
        return ['total' => round($total), 'type' => $type['label'], 'extras' => $chosen];
    }

    /** USSD code for a Mobile Money payment, e.g. *182*1*1*0788...*5000# */
    public static function momoUssd(PDO $db, $network, $amount) {
        $all = self::all($db);
        $number = preg_replace('/[^0-9]/', '', (string)($all['momo_' . $network] ?? ''));
        if ($number === '') return '';
        $tpl = (string)($all['momo_' . $network . '_ussd'] ?? '') ?: '*182*1*1*{number}*{amount}#';
        return str_replace(['{number}', '{amount}'], [$number, (string)(int)round($amount)], $tpl);
    }

    public static function all(PDO $db) {
        if (self::$cache === null) {
            self::$cache = self::$defaults;
            try {
                $stmt = $db->query("SELECT setting_key, setting_value FROM tp_site_settings");
                while ($row = $stmt->fetch()) {
                    self::$cache[$row['setting_key']] = $row['setting_value'];
                }
            } catch (PDOException $e) {
                error_log("Settings error: " . $e->getMessage());
            }
        }
        return self::$cache;
    }

    public static function get(PDO $db, $key, $fallback = '') {
        $all = self::all($db);
        return (isset($all[$key]) && $all[$key] !== null) ? $all[$key] : $fallback;
    }

    // Insert or update a setting (table name strictly allow-listed)
    public static function set(PDO $db, $key, $value, $table = 'tp_site_settings') {
        $allowed = ['tp_site_settings', 'tp_ai_settings'];
        if (!in_array($table, $allowed, true)) {
            throw new InvalidArgumentException('Invalid settings table.');
        }
        $stmt = $db->prepare("SELECT COUNT(*) FROM `$table` WHERE setting_key = ?");
        $stmt->execute([$key]);
        if ($stmt->fetchColumn() > 0) {
            $db->prepare("UPDATE `$table` SET setting_value = ? WHERE setting_key = ?")->execute([$value, $key]);
        } else {
            $db->prepare("INSERT INTO `$table` (setting_key, setting_value) VALUES (?, ?)")->execute([$key, $value]);
        }
        self::$cache = null;
    }

    // Social links that have a value, in display order
    public static function socials(PDO $db) {
        $map = [
            'social_github'    => ['GitHub', 'fab fa-github'],
            'social_linkedin'  => ['LinkedIn', 'fab fa-linkedin-in'],
            'social_twitter'   => ['X (Twitter)', 'fab fa-x-twitter'],
            'social_youtube'   => ['YouTube', 'fab fa-youtube'],
            'social_instagram' => ['Instagram', 'fab fa-instagram'],
            'social_facebook'  => ['Facebook', 'fab fa-facebook-f'],
            'social_tiktok'    => ['TikTok', 'fab fa-tiktok'],
        ];
        $out = [];
        foreach ($map as $key => [$label, $icon]) {
            $url = trim(self::get($db, $key));
            if ($url !== '' && preg_match('~^https?://~i', $url)) {
                $out[] = ['label' => $label, 'icon' => $icon, 'url' => $url];
            }
        }
        return $out;
    }

    // Default text the AI Assistant knows (editable in Admin > Site Settings)
    const DEFAULT_AI_KNOWLEDGE = 'Theophile Niragire is a Rwandan Business Information Technology (BIT) student at the University of Rwanda, an aspiring software developer and a technology enthusiast who uses digital innovation to solve real-world problems.

He is developing his skills in software engineering, web development, databases, artificial intelligence and information systems. He works on technology projects for education, employment, business management and digital collaboration.

PROJECTS AND INITIATIVES
- Ubumenyi AI: an AI-powered academic learning, research and productivity platform.
- Kigali Connect: a platform connecting job seekers, employers, students and skills-development opportunities.
- EduSmart: an e-learning and e-commerce platform.
- TM NexaCore Enterprise System: an enterprise management system covering HR, finance, payroll, sales and inventory.
- Imari Yange: a personal financial management system.

SKILLS AND PROFESSIONAL INTERESTS
- Full-stack web development
- PHP, JavaScript, Java, Python, C++, HTML and CSS
- MySQL, PostgreSQL and database management
- Artificial intelligence and machine learning
- Software engineering and system architecture
- IT support, networking and cybersecurity
- Educational technology and digital entrepreneurship

ONLINE PRESENCE
- GitHub: https://github.com/Theophilemaker
- Portfolio: https://nirathena.kesug.com

SHORT PROFESSIONAL BIOGRAPHY
Theophile Niragire is a Rwandan technology enthusiast, Business Information Technology student and aspiring software engineer passionate about transforming ideas into practical digital solutions. He focuses on software development, artificial intelligence, database systems and digital innovation. Through projects such as Ubumenyi AI, Kigali Connect and EduSmart, he aims to contribute to Rwanda\'s digital transformation and expand access to education, employment and technology-driven opportunities.

IMPORTANT
Other people share the name Theophile Niragire (for example a former Karongi District Vice Mayor and an academic in agricultural engineering). They are different people. Never mix their information with this Theophile Niragire.';

    /** Extra knowledge for the AI Assistant: saved text, or the default above */
    public static function aiKnowledge(PDO $db) {
        try {
            $stmt = $db->prepare("SELECT setting_value FROM tp_ai_settings WHERE setting_key = 'ai_knowledge'");
            $stmt->execute();
            $v = $stmt->fetchColumn();
            if ($v !== false) return (string)$v;
        } catch (PDOException $e) {}
        return self::DEFAULT_AI_KNOWLEDGE;
    }

    /** Groq key + model: what the admin saved in Settings, otherwise app/Config/secrets.php */
    public static function ai(PDO $db) {
        $cfg = Database::config();
        $key = trim($cfg['groq_api_key'] ?? '');
        $model = trim($cfg['groq_model'] ?? '');
        try {
            $rows = $db->query("SELECT setting_key, setting_value FROM tp_ai_settings WHERE setting_key IN ('groq_api_key', 'groq_model')")->fetchAll(PDO::FETCH_KEY_PAIR);
            if (!empty(trim($rows['groq_api_key'] ?? ''))) $key = trim($rows['groq_api_key']);
            if (!empty(trim($rows['groq_model'] ?? '')))   $model = trim($rows['groq_model']);
        } catch (PDOException $e) {}
        if (stripos($key, 'PUT_YOUR') === 0) $key = '';
        return ['key' => $key, 'model' => $model !== '' ? $model : 'openai/gpt-oss-20b'];
    }

    public static function limit(PDO $db, $section, $default = 6) {
        $v = (int) self::get($db, 'home_limit_' . $section, $default);
        return $v > 0 ? $v : $default;
    }
}
