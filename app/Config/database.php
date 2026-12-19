<?php
// app/Config/database.php

date_default_timezone_set('Africa/Kigali');

class Database {
    public $conn;
    private static $shared = null;
    private static $config = null;

    /** Loads private settings from env vars, secrets.local.php (if present), or secrets.php */
    public static function config(): array {
        if (self::$config === null) {
            $local = __DIR__ . '/secrets.local.php';
            $main  = __DIR__ . '/secrets.php';
            $file  = is_file($local) ? $local : $main;
            $base  = is_file($file) ? (require $file) : [];
            if (!is_array($base)) $base = [];
            // Environment variables always override file values (zero hardcoded secrets needed)
            foreach ([
                'db_host'      => 'DB_HOST',
                'db_name'      => 'DB_NAME',
                'db_user'      => 'DB_USER',
                'db_pass'      => 'DB_PASS',
                'groq_api_key' => 'GROQ_API_KEY',
                'groq_model'   => 'GROQ_MODEL',
            ] as $cfgKey => $envKey) {
                $val = getenv($envKey);
                if ($val !== false && $val !== '') $base[$cfgKey] = $val;
            }
            self::$config = $base;
        }
        return self::$config;
    }

    public function getConnection() {
        // Re-use one connection per request
        if (self::$shared instanceof PDO) {
            return $this->conn = self::$shared;
        }

        $cfg = self::config();
        try {
            $this->conn = new PDO(
                "mysql:host=" . ($cfg['db_host'] ?? 'localhost') . ";dbname=" . ($cfg['db_name'] ?? '') . ";charset=utf8mb4",
                $cfg['db_user'] ?? '',
                $cfg['db_pass'] ?? '',
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
            self::$shared = $this->conn;
            // Same clock for PHP and MySQL (Rwanda time, UTC+2)
            try { $this->conn->exec("SET time_zone = '+02:00'"); } catch (PDOException $e) {}
            // New tables/columns are added automatically, once
            require_once __DIR__ . '/../Helpers/Migrate.php';
            Migrate::run($this->conn);
        } catch (PDOException $exception) {
            // Log the real error privately, never show it to visitors
            error_log("Connection error: " . $exception->getMessage());
            http_response_code(503);
            die("A database connection error occurred. Please try again later.");
        }
        return $this->conn;
    }
}
