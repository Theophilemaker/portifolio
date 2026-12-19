<?php
// app/Helpers/Activity.php - who changed what in admin, and login alerts
require_once __DIR__ . '/Security.php';

class Activity {
    public static function log(PDO $db, $action, $details = '', $adminId = null, $username = null) {
        try {
            $db->prepare("INSERT INTO tp_activity (admin_id, username, action, details, ip) VALUES (?, ?, ?, ?, ?)")
               ->execute([$adminId ?? ($_SESSION['admin_id'] ?? null), mb_substr((string)($username ?? ($_SESSION['admin_username'] ?? '')), 0, 50),
                          mb_substr((string)$action, 0, 80), mb_substr((string)$details, 0, 500), Security::clientIp()]);
        } catch (PDOException $e) { error_log('activity: ' . $e->getMessage()); }
    }

    /** Called for every admin form sent: records the page and the action, never passwords or long texts */
    public static function logPost(PDO $db) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $page = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
        $skip = ['csrf_token', 'password', 'current_password', 'new_password', 'confirm_password', 'smtp_pass', 'groq_api_key', 'code', 'code_b64', 'content',
                 'run_setup_b64', 'run_output_b64', 'code_setup_b64', 'code_output_b64', 'totp', 'tfa_code', 'secret'];
        $action = ''; $parts = [];
        foreach ($_POST as $k => $v) {
            if (in_array($k, $skip, true) || stripos($k, 'pass') !== false || stripos($k, 'key') !== false || stripos($k, 'secret') !== false) continue;
            if ($action === '' && preg_match('/^(delete|save|add|toggle|upload|send|approve|status|feature|new|update|remove|reset|restore|create|mark)/i', $k)) $action = $k;
            if (is_scalar($v) && count($parts) < 4 && in_array($k, ['title', 'name', 'question', 'client_name', 'status', 'action', 'username', 'category'], true)) {
                $parts[] = $k . '=' . mb_substr(trim((string)$v), 0, 60);
            }
            if (preg_match('/_id$|^id$/', $k) && is_scalar($v) && count($parts) < 4) $parts[] = $k . '=' . (int)$v;
        }
        if (isset($_POST['action']) && is_scalar($_POST['action'])) $action = (string)$_POST['action'];
        self::log($db, $page . ($action !== '' ? ': ' . $action : ': save'), implode(', ', $parts));
    }

    /** Email the admin when someone logs in (setting "login_alert") */
    public static function loginAlert(PDO $db, array $admin) {
        try {
            require_once __DIR__ . '/Mailer.php';
            require_once __DIR__ . '/Settings.php';
            if (Settings::get($db, 'login_alert', '1') !== '1') return;
            $c = Mailer::config($db);
            if (!Mailer::isConfigured($c)) return;
            $to = $c['notify_email'] ?: ($admin['email'] ?? '');
            if (!$to) return;
            $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 200);
            $err = null;
            Mailer::send($db, $to, 'New login to your portfolio admin',
                "Someone just logged in to your admin panel.\n\nUser: {$admin['username']}\nTime: " . date('D j M Y, H:i') . " (Kigali time)\nIP address: " . Security::clientIp() .
                "\nBrowser: $ua\n\nIf this was you, you can ignore this email.\nIf it was NOT you: change your password now, turn on Two-Step Login, and check Admin → Activity Log.\n\n" . Mailer::adminUrl('activity.php'),
                null, $err);
        } catch (Throwable $e) { error_log('login alert: ' . $e->getMessage()); }
    }
}
