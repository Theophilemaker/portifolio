<?php
// api/subscribe.php - newsletter sign-up, and the unsubscribe link from emails
require_once __DIR__ . '/../app/Helpers/Api.php';
require_once __DIR__ . '/../app/Helpers/Mailer.php';
require_once __DIR__ . '/../app/Helpers/Settings.php';

// Unsubscribe link: index.php?unsubscribe=TOKEN (opened from an email)
if (isset($_GET['unsubscribe'])) {
    $token = (string)$_GET['unsubscribe'];
    $done = false;
    if (preg_match('/^[a-f0-9]{32}$/', $token)) {
        try {
            $db = (new Database())->getConnection();
            $s = $db->prepare("UPDATE tp_subscribers SET is_active = 0 WHERE token = ?");
            $s->execute([$token]);
            $done = $s->rowCount() > 0;
            if (!$done) { $c = $db->prepare("SELECT COUNT(*) FROM tp_subscribers WHERE token = ?"); $c->execute([$token]); $done = (bool)$c->fetchColumn(); }
        } catch (Throwable $e) { error_log($e->getMessage()); }
    }
    header('Content-Type: text/html; charset=utf-8');
    $msg = $done ? 'You have been unsubscribed. You will not receive new article emails any more.' : 'This unsubscribe link is not valid.';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Newsletter</title>'
       . '<style>body{font-family:system-ui,sans-serif;background:#0b1f3a;color:#e6edf5;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px}div{max-width:440px;text-align:center;background:#12294a;padding:32px;border-radius:16px}a{color:#20b8d5}</style></head>'
       . '<body><div><h2>' . ($done ? '👋 Unsubscribed' : 'Oops') . '</h2><p>' . htmlspecialchars($msg) . '</p><p><a href="index.php">Back to the website</a></p></div></body></html>';
    exit;
}

$in = Api::post();
if (!empty($in['website'])) Api::json(true, 'Thank you for subscribing!');
$email = strtolower(Api::clean($in['email'] ?? '', 150));
$name  = Api::clean($in['name'] ?? '', 100);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Api::json(false, 'Please enter a valid email address.');

$db = Api::db();
if (!Security::rateLimit($db, 'subscribe', 5, 3600)) Api::json(false, 'Please wait a little and try again.');

$s = $db->prepare("SELECT id, is_active, token FROM tp_subscribers WHERE email = ?");
$s->execute([$email]);
$row = $s->fetch();
if ($row && $row['is_active']) Api::json(true, 'You are already subscribed. Thank you!');
if ($row) {
    $db->prepare("UPDATE tp_subscribers SET is_active = 1, name = COALESCE(NULLIF(?, ''), name) WHERE id = ?")->execute([$name, $row['id']]);
    $token = $row['token'];
} else {
    $token = bin2hex(random_bytes(16));
    $db->prepare("INSERT INTO tp_subscribers (email, name, token) VALUES (?, ?, ?)")->execute([$email, $name ?: null, $token]);
}

// Welcome email (only if email sending is set up; never blocks the sign-up)
$site = Settings::get($db, 'site_name', 'Portfolio');
$base = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/public/';
$err = null;
@Mailer::send($db, $email, "Welcome to $site's newsletter",
    "Hello" . ($name ? " $name" : '') . ",\n\nThank you for subscribing! You will get an email when I publish a new article.\n\nRead the articles: {$base}articles.php\n\n---\nUnsubscribe: {$base}index.php?unsubscribe=$token", null, $err);

Api::json(true, 'Thank you for subscribing! You will get new articles by email.');
