<?php
// app/Helpers/Cron.php
// Free hosting has no scheduled jobs, so small background tasks run after a visitor's page
// has been sent (at most once every 10 minutes): booking reminders and the weekly report.
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/Calendar.php';

class Cron {
    const EVERY = 600; // seconds

    /** Call at the end of a public page */
    public static function schedule(PDO $db) {
        register_shutdown_function(function () use ($db) {
            if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); // the visitor doesn't wait
            try { self::run($db); } catch (Throwable $e) { error_log('cron: ' . $e->getMessage()); }
        });
    }

    public static function run(PDO $db, $force = false) {
        $now = time();
        $last = (string)Settings::get($db, 'cron_last', '');
        if (!$force && $last !== '' && $now - (int)$last < self::EVERY) return;
        // Claim this run (only one visitor runs it)
        if ($last === '') {
            $db->prepare("INSERT IGNORE INTO tp_site_settings (setting_key, setting_value) VALUES ('cron_last', ?)")->execute([(string)$now]);
        } else {
            $u = $db->prepare("UPDATE tp_site_settings SET setting_value = ? WHERE setting_key = 'cron_last' AND setting_value = ?");
            $u->execute([(string)$now, $last]);
            if (!$u->rowCount() && !$force) return;
        }
        @set_time_limit(25);
        if (!Mailer::isConfigured(Mailer::config($db))) return;
        self::reminders($db);
        if (date('N') === '1' && (int)date('G') >= 7) self::weeklyReport($db);
    }

    /** Email clients about tomorrow's confirmed calls */
    public static function reminders(PDO $db) {
        $rows = $db->query("SELECT * FROM tp_bookings WHERE status = 'confirmed' AND reminder_sent = 0 AND preferred_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 2 DAY LIMIT 20")->fetchAll();
        $site = Settings::get($db, 'site_name', 'Portfolio');
        $sent = 0;
        foreach ($rows as $b) {
            [$start] = Calendar::times($b);
            $hours = ($start - time()) / 3600;
            if ($hours < 1 || $hours > 30) { if ($hours < 1) $db->prepare("UPDATE tp_bookings SET reminder_sent = 1 WHERE id = ?")->execute([$b['id']]); continue; }
            if (!filter_var($b['email'], FILTER_VALIDATE_EMAIL)) continue;
            $err = null;
            $ok = Mailer::send($db, $b['email'], "Reminder: our call " . (date('Y-m-d', $start) === date('Y-m-d') ? 'today' : 'tomorrow') . " at " . date('H:i', $start) . " – $site",
                "Hello {$b['full_name']},\n\nA friendly reminder of our call:\n\nTopic: {$b['service']}\nDate: " . date('l j F Y', $start) . "\nTime: " . date('H:i', $start) .
                " (Kigali time)\n\n" . Calendar::emailLinks($db, $b) . "\n\nCan't make it? Just reply to this email and we'll find another time.\n\nSee you soon,\n$site");
            if ($ok) { $db->prepare("UPDATE tp_bookings SET reminder_sent = 1 WHERE id = ?")->execute([$b['id']]); $sent++; }
            if ($sent >= 5) break;
        }
        return $sent;
    }

    /** Monday summary for the admin. $force = send now (button in admin) */
    public static function weeklyReport(PDO $db, $force = false, &$error = null) {
        if (Settings::get($db, 'weekly_report', '1') !== '1' && !$force) return false;
        $week = date('o-W');
        if (!$force && Settings::get($db, 'weekly_report_week', '') === $week) return false;
        $c = Mailer::config($db);
        $to = $c['notify_email'] ?? '';
        if (!$to) { $error = 'No "send alerts to" email in Settings → Email Alerts.'; return false; }

        $one = function ($sql, $p = []) use ($db) { try { $s = $db->prepare($sql); $s->execute($p); return $s->fetchColumn(); } catch (PDOException $e) { return 0; } };
        $all = function ($sql, $p = []) use ($db) { try { $s = $db->prepare($sql); $s->execute($p); return $s->fetchAll(); } catch (PDOException $e) { return []; } };
        $since = date('Y-m-d', strtotime('-7 days'));
        $prev = date('Y-m-d', strtotime('-14 days'));
        $visitors = (int)$one("SELECT COUNT(DISTINCT visitor_hash) FROM tp_visits WHERE visit_date >= ?", [$since]);
        $visitorsPrev = (int)$one("SELECT COUNT(DISTINCT visitor_hash) FROM tp_visits WHERE visit_date >= ? AND visit_date < ?", [$prev, $since]);
        $views = (int)$one("SELECT COUNT(*) FROM tp_visits WHERE visit_date >= ?", [$since]);
        $change = $visitorsPrev ? round(($visitors - $visitorsPrev) / $visitorsPrev * 100) : null;
        $countries = $all("SELECT country, COUNT(DISTINCT visitor_hash) n FROM tp_visits WHERE visit_date >= ? AND country <> '' GROUP BY country ORDER BY n DESC LIMIT 3", [$since]);
        $topProject = $all("SELECT label, COUNT(*) n FROM tp_events WHERE event = 'project_view' AND created_at >= ? GROUP BY label ORDER BY n DESC LIMIT 1", [$since]);
        $topArticle = $all("SELECT label, COUNT(*) n FROM tp_events WHERE event = 'article_view' AND created_at >= ? GROUP BY label ORDER BY n DESC LIMIT 1", [$since]);
        $msgs = (int)$one("SELECT COUNT(*) FROM tp_contact_messages WHERE created_at >= ?", [$since]);
        $unread = (int)$one("SELECT COUNT(*) FROM tp_contact_messages WHERE is_read = 0");
        $bookings = (int)$one("SELECT COUNT(*) FROM tp_bookings WHERE created_at >= ?", [$since]);
        $upcoming = (int)$one("SELECT COUNT(*) FROM tp_bookings WHERE status = 'confirmed' AND preferred_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY");
        $quotes = (int)$one("SELECT COUNT(*) FROM tp_quotes WHERE created_at >= ?", [$since]);
        $subs = (int)$one("SELECT COUNT(*) FROM tp_subscribers WHERE created_at >= ?", [$since]);
        $pending = (int)$one("SELECT COUNT(*) FROM tp_comments WHERE is_approved = 0") + (int)$one("SELECT COUNT(*) FROM tp_guestbook WHERE is_approved = 0") + (int)$one("SELECT COUNT(*) FROM tp_testimonials WHERE is_approved = 0");
        require_once __DIR__ . '/InvoicePdf.php';
        $income = 0;
        foreach ($all("SELECT * FROM tp_invoices WHERE status = 'paid' AND COALESCE(paid_at, issue_date) >= ?", [$since]) as $inv) if ($inv['currency'] === 'RWF') $income += InvoicePdf::total($inv);
        $accepted = (int)$one("SELECT COUNT(*) FROM tp_proposals WHERE accepted_at >= ?", [$since]);

        $site = Settings::get($db, 'site_name', 'Portfolio');
        $n = fn($v) => number_format((float)$v);
        $body = "Your week on $site (" . date('j M', strtotime('-7 days')) . " – " . date('j M Y') . ")\n\n"
              . "VISITORS\n- $visitors visitors" . ($change !== null ? ' (' . ($change >= 0 ? '+' : '') . "$change% vs last week)" : '') . ", $views page views\n"
              . ($countries ? '- Top countries: ' . implode(', ', array_map(fn($r) => $r['country'] . ' (' . $r['n'] . ')', $countries)) . "\n" : '')
              . ($topProject ? "- Most viewed project: {$topProject[0]['label']} ({$topProject[0]['n']} views)\n" : '')
              . ($topArticle ? "- Most read article: {$topArticle[0]['label']} ({$topArticle[0]['n']} views)\n" : '')
              . "\nWORK\n- $msgs new messages ($unread unread in total)\n- $bookings new bookings, $upcoming confirmed calls in the next 7 days\n- $quotes quote requests, $accepted proposals accepted\n- $subs new newsletter subscribers\n"
              . "- Paid invoices this week: " . $n($income) . " RWF\n"
              . ($pending ? "\nWAITING FOR YOU\n- $pending comments / guestbook messages / reviews to approve\n" : '')
              . "\nOpen your dashboard: " . Mailer::adminUrl('dashboard.php') . "\n\n(Turn this email off in Admin → Site Settings → Email Alerts.)";
        $ok = Mailer::send($db, $to, "Weekly report: $visitors visitors, $msgs messages, $quotes quotes – $site", $body, null, $error);
        if ($ok && !$force) Settings::set($db, 'weekly_report_week', $week);
        return $ok;
    }
}
