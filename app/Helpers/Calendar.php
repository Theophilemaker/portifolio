<?php
// app/Helpers/Calendar.php - "Add to calendar" for bookings (Google link + .ics file for Outlook / Apple)
require_once __DIR__ . '/Settings.php';

class Calendar {
    const MINUTES = 60; // length of a call

    public static function token(PDO $db, array $b) {
        return substr(hash_hmac('sha256', 'booking|' . $b['id'] . '|' . $b['email'], (string)Settings::get($db, 'app_secret', 'portfolio')), 0, 24);
    }

    /** [start, end] as timestamps (Kigali time) */
    public static function times(array $b) {
        $start = strtotime($b['preferred_date'] . ' ' . $b['preferred_time']) ?: strtotime($b['preferred_date'] . ' 09:00');
        return [$start, $start + self::MINUTES * 60];
    }

    public static function publicBase() {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/public/';
    }

    public static function icsUrl(PDO $db, array $b) {
        return self::publicBase() . 'index.php?ics=' . (int)$b['id'] . '-' . self::token($db, $b);
    }

    public static function googleUrl(PDO $db, array $b) {
        [$s, $e] = self::times($b);
        $site = Settings::get($db, 'site_name', 'Portfolio');
        $fmt = fn($t) => gmdate('Ymd\THis\Z', $t);
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE', 'text' => $b['service'] . ' – ' . $site, 'dates' => $fmt($s) . '/' . $fmt($e),
            'details' => 'Call with ' . $site . ".\nTopic: " . $b['service'], 'ctz' => 'Africa/Kigali',
        ]);
    }

    public static function ics(PDO $db, array $b) {
        [$s, $e] = self::times($b);
        $site = Settings::get($db, 'site_name', 'Portfolio');
        $esc = fn($v) => str_replace(["\\", ";", ",", "\r", "\n"], ["\\\\", "\;", "\\,", '', "\\n"], (string)$v);
        $fmt = fn($t) => gmdate('Ymd\THis\Z', $t);
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Portfolio//Booking//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:booking-' . (int)$b['id'] . '@' . preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['HTTP_HOST'] ?? 'portfolio'),
            'DTSTAMP:' . $fmt(time()), 'DTSTART:' . $fmt($s), 'DTEND:' . $fmt($e),
            'SUMMARY:' . $esc($b['service'] . ' – ' . $site), 'DESCRIPTION:' . $esc('Call with ' . $site . '. Topic: ' . $b['service']),
            'STATUS:CONFIRMED', 'BEGIN:VALARM', 'TRIGGER:-PT30M', 'ACTION:DISPLAY', 'DESCRIPTION:' . $esc('Call in 30 minutes'), 'END:VALARM',
            'END:VEVENT', 'END:VCALENDAR'];
        return implode("\r\n", $lines) . "\r\n";
    }

    /** Email text with both calendar links */
    public static function emailLinks(PDO $db, array $b) {
        return "Add it to your calendar:\n- Google Calendar: " . self::googleUrl($db, $b) . "\n- Outlook / Apple (.ics file): " . self::icsUrl($db, $b);
    }
}
