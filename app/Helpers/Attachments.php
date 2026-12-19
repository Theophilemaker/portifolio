<?php
// app/Helpers/Attachments.php
// Secure private file attachments for client messages and support tickets.
// Files are stored OUTSIDE public/ inside app/storage/attachments/ (blocked by .htaccess)
// and served only through authenticated ownership-checked PHP endpoints.
require_once __DIR__ . '/Upload.php';

class Attachments {
    public const ALLOWED_EXT = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'zip', 'txt', 'docx', 'xlsx', 'csv'];
    public const MAX_BYTES   = 5242880; // 5 MB

    public static function storageDir(): string {
        $dir = __DIR__ . '/../storage/attachments';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }
        return $dir . '/';
    }

    public static function saveUpload(PDO $db, array $file, string $ownerType, int $ownerId, ?int $clientId, string $uploadedBy): ?array {
        if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
        if (!in_array($ownerType, ['client_message', 'ticket', 'ticket_message'], true)) return null;

        $dir = self::storageDir();
        $stored = Upload::file($file, $dir, self::ALLOWED_EXT, self::MAX_BYTES, false);
        if (!$stored) return null;

        $orig = mb_substr(preg_replace('/[^\w.\- ()]/u', '_', basename((string)$file['name'])), 0, 160);
        $size = (int)($file['size'] ?? 0);
        $mime = null;
        $full = $dir . $stored;
        if (function_exists('finfo_open') && is_file($full)) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($fi, $full) ?: null;
            finfo_close($fi);
        }

        $stmt = $db->prepare("INSERT INTO tp_message_attachments (owner_type, owner_id, client_id, original_name, stored_name, mime_type, file_size, uploaded_by)
                              VALUES (?,?,?,?,?,?,?,?)");
        $stmt->execute([$ownerType, $ownerId, $clientId, $orig, $stored, $mime, $size, mb_substr($uploadedBy, 0, 120)]);
        return ['id' => (int)$db->lastInsertId(), 'original_name' => $orig, 'stored_name' => $stored];
    }

    public static function forOwners(PDO $db, string $ownerType, array $ownerIds): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ownerIds))));
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $s = $db->prepare("SELECT * FROM tp_message_attachments WHERE owner_type = ? AND owner_id IN ($ph) ORDER BY id ASC");
        $s->execute(array_merge([$ownerType], $ids));
        $map = [];
        foreach ($s->fetchAll() as $row) {
            $map[(int)$row['owner_id']][] = $row;
        }
        return $map;
    }

    public static function stream(array $row): void {
        $base = realpath(self::storageDir());
        $full = realpath(self::storageDir() . basename((string)$row['stored_name']));
        if (!$base || !$full || !str_starts_with($full, $base) || !is_file($full)) {
            http_response_code(404);
            exit('Attachment file missing.');
        }
        $safeName = preg_replace('/[^\w.\- ()]/', '_', (string)($row['original_name'] ?: 'attachment'));
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . filesize($full));
        readfile($full);
        exit;
    }
}
