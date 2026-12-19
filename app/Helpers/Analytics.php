<?php
// app/Helpers/Analytics.php
// Privacy-friendly visitor statistics + AI chat history (no outside services).

class Analytics {
    private static $ready = false;

    /** Creates the tables the first time they are needed */
    public static function ensure(PDO $db) {
        if (self::$ready) return;
        $db->exec("CREATE TABLE IF NOT EXISTS tp_visits (
            id INT AUTO_INCREMENT PRIMARY KEY,
            visit_date DATE NOT NULL,
            page VARCHAR(30) NOT NULL DEFAULT 'home',
            country VARCHAR(60),
            referrer VARCHAR(100),
            visitor_hash CHAR(40) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (visit_date), INDEX (visitor_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS tp_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event VARCHAR(30) NOT NULL,
            ref_id INT NULL,
            label VARCHAR(150),
            country VARCHAR(60),
            visitor_hash CHAR(40),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (event, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS tp_ai_chats (
            id INT AUTO_INCREMENT PRIMARY KEY,
            question TEXT NOT NULL,
            answer TEXT,
            success TINYINT(1) DEFAULT 1,
            language VARCHAR(5),
            country VARCHAR(60),
            visitor_hash CHAR(40),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    /** Anonymous id: changes every day, the real IP is never stored */
    public static function visitorHash() {
        $salt = (string)(Database::config()['db_pass'] ?? 'portfolio');
        return sha1(Security::clientIp() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '') . '|' . date('Y-m-d') . '|' . $salt);
    }

    public static function isBot() {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        return $ua === '' || preg_match('~bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|curl|wget|python|httpclient|headless|lighthouse~i', $ua);
    }

    /** Country from the visitor's time zone (sent by the browser) */
    public static function country($tz) {
        $tz = trim((string)$tz);
        if ($tz === '') return 'Unknown';
        $map = [
            'Africa/Kigali' => 'Rwanda', 'Africa/Kampala' => 'Uganda', 'Africa/Nairobi' => 'Kenya', 'Africa/Dar_es_Salaam' => 'Tanzania',
            'Africa/Bujumbura' => 'Burundi', 'Africa/Lubumbashi' => 'DR Congo', 'Africa/Kinshasa' => 'DR Congo', 'Africa/Addis_Ababa' => 'Ethiopia',
            'Africa/Johannesburg' => 'South Africa', 'Africa/Lagos' => 'Nigeria', 'Africa/Accra' => 'Ghana', 'Africa/Cairo' => 'Egypt',
            'Africa/Casablanca' => 'Morocco', 'Africa/Algiers' => 'Algeria', 'Africa/Tunis' => 'Tunisia', 'Africa/Khartoum' => 'Sudan',
            'Africa/Juba' => 'South Sudan', 'Africa/Mogadishu' => 'Somalia', 'Africa/Lusaka' => 'Zambia', 'Africa/Harare' => 'Zimbabwe',
            'Africa/Maputo' => 'Mozambique', 'Africa/Blantyre' => 'Malawi', 'Africa/Gaborone' => 'Botswana', 'Africa/Windhoek' => 'Namibia',
            'Africa/Luanda' => 'Angola', 'Africa/Douala' => 'Cameroon', 'Africa/Dakar' => 'Senegal', 'Africa/Abidjan' => "Côte d'Ivoire",
            'Africa/Brazzaville' => 'Congo', 'Africa/Libreville' => 'Gabon', 'Africa/Djibouti' => 'Djibouti',
            'Europe/London' => 'United Kingdom', 'Europe/Paris' => 'France', 'Europe/Brussels' => 'Belgium', 'Europe/Berlin' => 'Germany',
            'Europe/Amsterdam' => 'Netherlands', 'Europe/Madrid' => 'Spain', 'Europe/Rome' => 'Italy', 'Europe/Zurich' => 'Switzerland',
            'Europe/Stockholm' => 'Sweden', 'Europe/Oslo' => 'Norway', 'Europe/Copenhagen' => 'Denmark', 'Europe/Dublin' => 'Ireland',
            'Europe/Warsaw' => 'Poland', 'Europe/Lisbon' => 'Portugal', 'Europe/Vienna' => 'Austria', 'Europe/Istanbul' => 'Turkey',
            'Europe/Moscow' => 'Russia', 'Europe/Kiev' => 'Ukraine', 'Europe/Kyiv' => 'Ukraine', 'Europe/Helsinki' => 'Finland',
            'America/New_York' => 'United States', 'America/Chicago' => 'United States', 'America/Denver' => 'United States',
            'America/Los_Angeles' => 'United States', 'America/Phoenix' => 'United States', 'America/Anchorage' => 'United States',
            'America/Toronto' => 'Canada', 'America/Vancouver' => 'Canada', 'America/Montreal' => 'Canada', 'America/Edmonton' => 'Canada',
            'America/Mexico_City' => 'Mexico', 'America/Sao_Paulo' => 'Brazil', 'America/Bogota' => 'Colombia', 'America/Lima' => 'Peru',
            'America/Argentina/Buenos_Aires' => 'Argentina', 'America/Santiago' => 'Chile',
            'Asia/Dubai' => 'United Arab Emirates', 'Asia/Riyadh' => 'Saudi Arabia', 'Asia/Qatar' => 'Qatar', 'Asia/Kolkata' => 'India',
            'Asia/Calcutta' => 'India', 'Asia/Shanghai' => 'China', 'Asia/Hong_Kong' => 'Hong Kong', 'Asia/Tokyo' => 'Japan',
            'Asia/Seoul' => 'South Korea', 'Asia/Singapore' => 'Singapore', 'Asia/Jakarta' => 'Indonesia', 'Asia/Manila' => 'Philippines',
            'Asia/Karachi' => 'Pakistan', 'Asia/Dhaka' => 'Bangladesh', 'Asia/Jerusalem' => 'Israel', 'Asia/Bangkok' => 'Thailand',
            'Australia/Sydney' => 'Australia', 'Australia/Melbourne' => 'Australia', 'Australia/Perth' => 'Australia', 'Pacific/Auckland' => 'New Zealand',
        ];
        if (isset($map[$tz])) return $map[$tz];
        // Unknown zone: show the city part, e.g. "Europe/Prague" -> "Prague (Europe)"
        $parts = explode('/', $tz);
        return count($parts) > 1 ? str_replace('_', ' ', end($parts)) . ' (' . $parts[0] . ')' : mb_substr($tz, 0, 60);
    }

    /** Website name a visitor came from, e.g. "google.com" ('' = direct / own site) */
    public static function referrerHost($ref) {
        $host = strtolower((string) parse_url((string)$ref, PHP_URL_HOST));
        $own  = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $host);
        if ($host === '' || $host === $own || $host === preg_replace('/^www\./', '', $own)) return '';
        return mb_substr($host, 0, 100);
    }

    /** Saves one AI chat question + answer */
    public static function logChat(PDO $db, $question, $answer, $success, $language, $tz) {
        try {
            self::ensure($db);
            $db->prepare("INSERT INTO tp_ai_chats (question, answer, success, language, country, visitor_hash) VALUES (?,?,?,?,?,?)")
               ->execute([mb_substr($question, 0, 1000), mb_substr((string)$answer, 0, 5000), $success ? 1 : 0, substr($language, 0, 5), self::country($tz), self::visitorHash()]);
        } catch (Throwable $e) {
            error_log('Chat log error: ' . $e->getMessage());
        }
    }
}
