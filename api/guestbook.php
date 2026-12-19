<?php
// api/guestbook.php - sign the visitor guestbook (shown after approval, with a country flag)
require_once __DIR__ . '/../app/Helpers/Api.php';
require_once __DIR__ . '/../app/Helpers/Analytics.php';
require_once __DIR__ . '/../app/Helpers/Mailer.php';

$in = Api::post();
if (!empty($in['website'])) Api::json(true, 'Thank you for signing! Your message will appear soon.');

$name    = Api::clean($in['name'] ?? '', 80);
$message = Api::clean($in['message'] ?? '', 400);
if (mb_strlen($name) < 2) Api::json(false, 'Please enter your name.');
if (mb_strlen($message) < 3) Api::json(false, 'Please write a short message.');
if (preg_match('~https?://|www\.~i', $message)) Api::json(false, 'Links are not allowed in the guestbook.');

$country = Analytics::country($in['tz'] ?? '');
$code = Api::countryCode($country);
if ($country === 'Unknown') $country = '';

$db = Api::db();
if (!Security::rateLimit($db, 'guestbook', 2, 86400)) Api::json(false, 'You have already signed today. Thank you!');
$db->prepare("INSERT INTO tp_guestbook (name, message, country, country_code) VALUES (?, ?, ?, ?)")->execute([$name, $message, $country ?: null, $code ?: null]);
Mailer::notify($db, 'guestbook', "Guestbook: $name" . ($country ? " from $country" : ''),
    "$name signed your guestbook" . ($country ? " from $country" : '') . ":\n\n$message\n\n---\nApprove it here: " . Mailer::adminUrl('guestbook.php'));
Api::json(true, 'Thank you for signing! Your message will appear after approval.');
