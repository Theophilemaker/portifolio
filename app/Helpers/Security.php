<?php
// app/Helpers/Security.php

class Security {
    // Start secure session + send basic security headers
    public static function startSession() {
        if (session_status() === PHP_SESSION_NONE) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            ini_set('session.use_strict_mode', 1);
            ini_set('session.cookie_httponly', 1);
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax', // Lax works on localhost and blocks cross-site form posts
            ]);
            session_start();
        }
        self::sendHeaders();
    }

    public static function sendHeaders() {
        if (headers_sent()) return;
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), geolocation=(), payment=(), microphone=(self)');
        header('X-XSS-Protection: 0');
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    /**
     * Record a structured security event (failed logins, lockouts, suspicious requests,
     * config changes, session events). Safe no-op if the table isn't migrated yet.
     */
    public static function logEvent(PDO $db, string $eventType, string $severity = 'info', string $message = '', array $meta = [], ?string $username = null): void {
        try {
            $sev = in_array($severity, ['info', 'low', 'medium', 'high', 'critical'], true) ? $severity : 'info';
            $ip = self::clientIp();
            $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
            $metaJson = $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
            $stmt = $db->prepare("INSERT INTO tp_security_events (event_type, severity, username, ip_address, user_agent, message, meta_json) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                substr($eventType, 0, 60),
                $sev,
                $username !== null ? substr($username, 0, 100) : (isset($_SESSION['admin_username']) ? substr((string)$_SESSION['admin_username'], 0, 100) : null),
                $ip,
                $ua,
                substr($message, 0, 500),
                $metaJson,
            ]);
        } catch (Throwable $e) {
            error_log("Security::logEvent error: " . $e->getMessage());
        }
    }

    /** Enforce HTTPS redirect helper (only when explicitly enabled in settings & not localhost). */
    public static function isLocalhost(): bool {
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        return str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1') || str_starts_with($host, '[::1]');
    }

    // Generate CSRF Token
    public static function generateCSRF() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    // Hidden input with the CSRF token, ready to drop into any form
    public static function csrfField() {
        return '<input type="hidden" name="csrf_token" value="' . self::generateCSRF() . '">';
    }

    // Verify CSRF Token (returns false instead of dying)
    public static function verifyCSRF($token) {
        if (!is_string($token) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            return false;
        }
        return true;
    }

    // Sanitize Output
    public static function escape($data) {
        return htmlspecialchars((string)($data ?? ''), ENT_QUOTES, 'UTF-8');
    }

    // Visitor IP address
    public static function clientIp() {
        return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
    }

    /**
     * Database-backed rate limit (works even if a bot ignores cookies).
     * Returns true if the action is allowed, false if the limit is reached.
     */
    public static function rateLimit(PDO $db, $action, $max, $windowSeconds) {
        static $tableReady = false;
        try {
            if (!$tableReady) {
                $db->exec("CREATE TABLE IF NOT EXISTS tp_rate_limits (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    action VARCHAR(30) NOT NULL,
                    ip_address VARCHAR(45) NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX (action, ip_address, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                $tableReady = true;
            }
            $ip = self::clientIp();
            $win = max(1, (int)$windowSeconds);
            $stmt = $db->prepare("SELECT COUNT(*) FROM tp_rate_limits WHERE action = ? AND ip_address = ? AND created_at > (NOW() - INTERVAL {$win} SECOND)");
            $stmt->execute([substr((string)$action, 0, 30), $ip]);
            if ((int)$stmt->fetchColumn() >= $max) {
                return false;
            }
            $db->prepare("INSERT INTO tp_rate_limits (action, ip_address) VALUES (?, ?)")->execute([substr((string)$action, 0, 30), $ip]);

            // Occasional clean-up of old rows
            if (random_int(1, 50) === 1) {
                $db->exec("DELETE FROM tp_rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)");
            }
        } catch (PDOException $e) {
            error_log("Rate limit error: " . $e->getMessage());
        }
        return true;
    }
}
