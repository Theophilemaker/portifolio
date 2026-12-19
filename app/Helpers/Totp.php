<?php
// app/Helpers/Totp.php - 6-digit codes from an authenticator app (Google Authenticator, Microsoft Authenticator, Authy...)

class Totp {
    const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret() {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $b) $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 5) as $chunk) $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    public static function base32Decode($b32) {
        $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32));
        $bits = '';
        foreach (str_split($b32) as $ch) $bits .= str_pad(decbin(strpos(self::ALPHABET, $ch)), 5, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }

    public static function code($secret, $time = null, $step = 30) {
        $counter = intdiv($time ?? time(), $step);
        $bin = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $bin, self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0xf;
        $num = ((ord($hash[$offset]) & 0x7f) << 24) | ((ord($hash[$offset + 1]) & 0xff) << 16) | ((ord($hash[$offset + 2]) & 0xff) << 8) | (ord($hash[$offset + 3]) & 0xff);
        return str_pad((string)($num % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Accepts the current code and one step before/after (phone clocks drift a little) */
    public static function verify($secret, $code, $window = 1) {
        $code = preg_replace('/\D/', '', (string)$code);
        if (strlen($code) !== 6 || !$secret) return false;
        $now = time();
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(self::code($secret, $now + $i * 30), $code)) return true;
        }
        return false;
    }

    public static function uri($secret, $account, $issuer) {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&digits=6&period=30';
    }

    /** 8 one-time recovery codes like "A3F9-K2LM" (for a lost phone) */
    public static function recoveryCodes() {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $r = strtoupper(bin2hex(random_bytes(4)));
            $codes[] = substr($r, 0, 4) . '-' . substr($r, 4, 4);
        }
        return $codes;
    }

    public static function hashCode($code) {
        return hash('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)));
    }
}
