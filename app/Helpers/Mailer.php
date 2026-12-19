<?php
// app/Helpers/Mailer.php
// Sends email through an outside SMTP account (Gmail, Brevo...). Free hosting
// blocks PHP mail(), but SMTP connections to other servers are allowed.

class Mailer {
    const KEYS = ['smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_from_name',
                  'notify_email', 'notify_messages', 'notify_bookings', 'notify_reviews',
                  'notify_quotes', 'notify_comments', 'notify_guestbook'];

    /** Settings are kept in tp_ai_settings (never shown on the public website) */
    public static function config(PDO $db) {
        $c = array_fill_keys(self::KEYS, '');
        $c['smtp_port'] = '587'; $c['smtp_secure'] = 'tls';
        $c['notify_messages'] = '1'; $c['notify_bookings'] = '1'; $c['notify_reviews'] = '1';
        $c['notify_quotes'] = '1'; $c['notify_comments'] = '1'; $c['notify_guestbook'] = '1';
        try {
            $in = implode(',', array_fill(0, count(self::KEYS), '?'));
            $stmt = $db->prepare("SELECT setting_key, setting_value FROM tp_ai_settings WHERE setting_key IN ($in)");
            $stmt->execute(self::KEYS);
            foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) $c[$k] = (string)$v;
        } catch (PDOException $e) {}
        return $c;
    }

    public static function isConfigured(array $c) {
        return $c['smtp_host'] !== '' && $c['smtp_user'] !== '' && $c['smtp_pass'] !== '';
    }

    /** Email the site owner about something new (message, booking, review). Never throws. */
    public static function notify(PDO $db, $type, $subject, $body, $replyTo = null) {
        try {
            $c = self::config($db);
            if (!self::isConfigured($c) || ($c['notify_' . $type] ?? '1') !== '1') return false;
            $to = $c['notify_email'] ?: $c['smtp_user'];
            $err = null;
            $ok = self::send($db, $to, $subject, $body, $replyTo, $err, $c);
            if (!$ok) error_log("Email alert failed ($type): $err");
            return $ok;
        } catch (Throwable $e) {
            error_log('Email alert error: ' . $e->getMessage());
            return false;
        }
    }

    /** Admin panel link included at the bottom of alerts */
    public static function adminUrl($page = 'dashboard.php') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/admin/' . $page;
    }

    public static function send(PDO $db, $to, $subject, $body, $replyTo = null, &$error = null, $c = null) {
        $c = $c ?: self::config($db);
        if (!self::isConfigured($c)) { $error = 'Email (SMTP) is not set up yet.'; return false; }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $error = 'Invalid recipient address.'; return false; }

        $host = $c['smtp_host'];
        $port = (int)$c['smtp_port'] ?: 587;
        $secure = in_array($c['smtp_secure'], ['ssl', 'tls', 'none'], true) ? $c['smtp_secure'] : 'tls';
        $from = $c['smtp_user'];
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            // Some providers (e.g. Brevo) use a login that is not an email: send from the alert address
            $from = $c['notify_email'];
        }
        $fromName = str_replace(["\r", "\n", '"'], '', $c['smtp_from_name'] ?: 'Portfolio Website');

        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) { $error = "Could not connect to $host:$port ($errstr)"; return false; }
        stream_set_timeout($fp, 15);

        try {
            self::expect($fp, [220]);
            $ehloName = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
            self::cmd($fp, "EHLO $ehloName", [250]);
            if ($secure === 'tls') {
                self::cmd($fp, "STARTTLS", [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT : 0))) {
                    throw new RuntimeException('Could not start a secure (TLS) connection.');
                }
                self::cmd($fp, "EHLO $ehloName", [250]);
            }
            self::cmd($fp, "AUTH LOGIN", [334]);
            self::cmd($fp, base64_encode($c['smtp_user']), [334]);
            self::cmd($fp, base64_encode($c['smtp_pass']), [235], 'Login refused. For Gmail use an App Password, for Brevo use your SMTP key.');
            self::cmd($fp, "MAIL FROM:<$from>", [250]);
            self::cmd($fp, "RCPT TO:<$to>", [250, 251]);
            self::cmd($fp, "DATA", [354]);

            $enc = fn($s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
            $headers = [
                'Date: ' . date('r'),
                'From: ' . $enc($fromName) . " <$from>",
                "To: <$to>",
                'Subject: ' . $enc(str_replace(["\r", "\n"], ' ', $subject)),
                'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $ehloName . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers[] = "Reply-To: <$replyTo>";
            $data = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body)) . "\r\n.";
            self::cmd($fp, $data, [250]);
            @fwrite($fp, "QUIT\r\n");
            fclose($fp);
            return true;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            @fclose($fp);
            return false;
        }
    }

    private static function cmd($fp, $line, array $ok, $hint = '') {
        fwrite($fp, $line . "\r\n");
        self::expect($fp, $ok, $hint);
    }

    private static function expect($fp, array $ok, $hint = '') {
        $resp = '';
        while (($l = fgets($fp, 1024)) !== false) {
            $resp .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') break;
        }
        $code = (int)substr($resp, 0, 3);
        if (!in_array($code, $ok, true)) {
            throw new RuntimeException(($hint ? $hint . ' ' : '') . 'Server said: ' . trim($resp ?: 'no reply (timeout)'));
        }
        return $resp;
    }
}
