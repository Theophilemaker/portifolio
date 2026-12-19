<?php
// app/Helpers/Backup.php - creates a full .sql copy of the database

class Backup {
    // Tables whose rows are temporary and not worth saving (structure is still saved)
    const SKIP_DATA = ['tp_rate_limits', 'tp_login_attempts'];

    public static function dir() {
        $dir = __DIR__ . '/../backups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        // Make sure the web can never open the backups
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }
        if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
        return $dir;
    }

    public static function tables(PDO $db) {
        $out = [];
        foreach ($db->query("SHOW FULL TABLES")->fetchAll(PDO::FETCH_NUM) as $row) {
            if (strtoupper($row[1]) === 'BASE TABLE') $out[] = $row[0];
        }
        return $out;
    }

    /** Writes the whole database as SQL to an open stream (file or browser) */
    public static function dump(PDO $db, $out) {
        $w = fn($s) => fwrite($out, $s);
        $dbName = $db->query("SELECT DATABASE()")->fetchColumn();
        $w("-- Portfolio database backup\n-- Database: {$dbName}\n-- Created: " . date('Y-m-d H:i:s') . "\n-- Restore: phpMyAdmin > select your database > Import > choose this file\n\n");
        $w("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        foreach (self::tables($db) as $table) {
            $q = '`' . str_replace('`', '``', $table) . '`';
            $create = $db->query("SHOW CREATE TABLE $q")->fetch(PDO::FETCH_NUM)[1];
            $w("-- --------------------------------------------\n-- Table $q\n-- --------------------------------------------\nDROP TABLE IF EXISTS $q;\n$create;\n\n");

            if (in_array($table, self::SKIP_DATA, true)) continue;

            $stmt = $db->query("SELECT * FROM $q");
            $columns = null; $batch = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if ($columns === null) {
                    $columns = '(' . implode(', ', array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row))) . ')';
                }
                $batch[] = '(' . implode(', ', array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string)$v), array_values($row))) . ')';
                if (count($batch) >= 100) {
                    $w("INSERT INTO $q $columns VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) $w("INSERT INTO $q $columns VALUES\n" . implode(",\n", $batch) . ";\n");
            $w("\n");
        }
        $w("SET FOREIGN_KEY_CHECKS = 1;\n-- End of backup\n");
    }

    public static function fileName() {
        return 'backup-' . date('Y-m-d-His') . '.sql';
    }

    /** Only names this class created are accepted (no folder tricks) */
    public static function validName($name) {
        return is_string($name) && preg_match('/^backup-\d{4}-\d{2}-\d{2}-\d{6}\.sql$/', $name);
    }

    public static function saved() {
        $files = glob(self::dir() . '/backup-*.sql') ?: [];
        rsort($files);
        return array_map(fn($f) => ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)], $files);
    }
}
