<?php
// app/Helpers/I18n.php
// Merges optional administrator-edited DB overrides (tp_translations) over lang/{code}.php.

class I18n {
    public const LANGS = ['en' => 'English', 'fr' => 'Français', 'rw' => 'Kinyarwanda', 'sw' => 'Kiswahili'];

    public static function load(PDO $db, string $langCode, array $base): array {
        if (!array_key_exists($langCode, self::LANGS)) $langCode = 'en';
        try {
            $s = $db->prepare("SELECT trans_key, trans_value FROM tp_translations WHERE lang_code = ?");
            $s->execute([$langCode]);
            foreach ($s->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
                if ($v !== '') $base[$k] = $v;
            }
        } catch (Throwable $e) {
            // Safe fallback before migration
        }
        return $base;
    }
}
