<?php
// app/Helpers/Api.php
// Small shared tools for the background (AJAX) requests in /api.
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/Security.php';

class Api {
    public static function json($ok, $text = '', array $extra = []) {
        if (!headers_sent()) { header('Content-Type: application/json'); header('Cache-Control: no-store'); }
        echo json_encode(array_merge($ok ? ['success' => true, 'message' => $text] : ['success' => false, 'error' => $text], $extra), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** POST data, from a normal form or from JSON */
    public static function input() {
        if (!empty($_POST)) return $_POST;
        $raw = json_decode((string)file_get_contents('php://input'), true);
        return is_array($raw) ? $raw : [];
    }

    /** Checks method + security token; returns the input */
    public static function post() {
        Security::startSession();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') self::json(false, 'Invalid request.');
        $in = self::input();
        if (!Security::verifyCSRF($in['csrf_token'] ?? '')) self::json(false, 'Security token expired. Please refresh the page.');
        return $in;
    }

    public static function db() {
        try { return (new Database())->getConnection(); }
        catch (Throwable $e) { error_log($e->getMessage()); self::json(false, 'Service unavailable. Please try again later.'); }
    }

    /** Anonymous, long-lived browser id (a random cookie, stored only as a hash) */
    public static function visitor() {
        $id = $_COOKIE['tp_vid'] ?? '';
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            $id = bin2hex(random_bytes(16));
            if (!headers_sent()) setcookie('tp_vid', $id, ['expires' => time() + 63072000, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true, 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
            $_COOKIE['tp_vid'] = $id;
        }
        return sha1('v|' . $id);
    }

    public static function clean($s, $max) {
        $s = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$s));
        return mb_substr($s, 0, $max);
    }

    /** Two-letter country code from a country name (for flags) */
    public static function countryCode($country) {
        static $codes = [
            'Rwanda'=>'RW','Uganda'=>'UG','Kenya'=>'KE','Tanzania'=>'TZ','Burundi'=>'BI','DR Congo'=>'CD','Ethiopia'=>'ET','South Africa'=>'ZA',
            'Nigeria'=>'NG','Ghana'=>'GH','Egypt'=>'EG','Morocco'=>'MA','Algeria'=>'DZ','Tunisia'=>'TN','Sudan'=>'SD','South Sudan'=>'SS',
            'Somalia'=>'SO','Zambia'=>'ZM','Zimbabwe'=>'ZW','Mozambique'=>'MZ','Malawi'=>'MW','Botswana'=>'BW','Namibia'=>'NA','Angola'=>'AO',
            'Cameroon'=>'CM','Senegal'=>'SN',"Côte d'Ivoire"=>'CI','Congo'=>'CG','Gabon'=>'GA','Djibouti'=>'DJ','United Kingdom'=>'GB',
            'France'=>'FR','Belgium'=>'BE','Germany'=>'DE','Netherlands'=>'NL','Spain'=>'ES','Italy'=>'IT','Switzerland'=>'CH','Sweden'=>'SE',
            'Norway'=>'NO','Denmark'=>'DK','Ireland'=>'IE','Poland'=>'PL','Portugal'=>'PT','Austria'=>'AT','Turkey'=>'TR','Russia'=>'RU',
            'Ukraine'=>'UA','Finland'=>'FI','United States'=>'US','Canada'=>'CA','Mexico'=>'MX','Brazil'=>'BR','Colombia'=>'CO','Peru'=>'PE',
            'Argentina'=>'AR','Chile'=>'CL','United Arab Emirates'=>'AE','Saudi Arabia'=>'SA','Qatar'=>'QA','India'=>'IN','China'=>'CN',
            'Hong Kong'=>'HK','Japan'=>'JP','South Korea'=>'KR','Singapore'=>'SG','Indonesia'=>'ID','Philippines'=>'PH','Pakistan'=>'PK',
            'Bangladesh'=>'BD','Israel'=>'IL','Thailand'=>'TH','Australia'=>'AU','New Zealand'=>'NZ',
        ];
        return $codes[$country] ?? '';
    }

    /** Flag emoji from a two-letter code ("RW" -> 🇷🇼) */
    public static function flag($code) {
        $code = strtoupper((string)$code);
        if (!preg_match('/^[A-Z]{2}$/', $code)) return '🌍';
        return mb_chr(0x1F1E6 + ord($code[0]) - 65) . mb_chr(0x1F1E6 + ord($code[1]) - 65);
    }
}
