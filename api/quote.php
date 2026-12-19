<?php
// api/quote.php - step-by-step "Request a quote" form (with the price calculator)
require_once __DIR__ . '/../app/Helpers/Api.php';
require_once __DIR__ . '/../app/Helpers/Mailer.php';
require_once __DIR__ . '/../app/Helpers/Settings.php';

$in = Api::post();
if (!empty($in['website'])) Api::json(true, 'Thank you! I will send you a detailed quote soon.');

$name    = Api::clean($in['name'] ?? '', 100);
$email   = Api::clean($in['email'] ?? '', 150);
$phone   = Api::clean($in['phone'] ?? '', 40);
$details = Api::clean($in['details'] ?? '', 3000);
$budget  = Api::clean($in['budget'] ?? '', 60);
$pages   = max(1, min(200, (int)($in['pages'] ?? 1)));
$rush    = !empty($in['rush']);
$extras  = is_array($in['extras'] ?? null) ? $in['extras'] : [];
$deadline = Api::clean($in['deadline'] ?? '', 30);

if (mb_strlen($name) < 2) Api::json(false, 'Please enter your name.');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Api::json(false, 'Please enter a valid email address.');
if (mb_strlen($details) < 10) Api::json(false, 'Please describe your project in a few words.');

$db = Api::db();
$pricing = Settings::pricing($db);
$est = Settings::estimate($pricing, $in['type'] ?? -1, $pages, $extras, $rush);
if (!$est) Api::json(false, 'Please choose a project type.');
if (!Security::rateLimit($db, 'quote', 3, 3600)) Api::json(false, 'You have sent several requests. Please wait a little.');

$cur = $pricing['currency'];
$db->prepare("INSERT INTO tp_quotes (name, email, phone, project_type, pages, extras, timeline, budget, estimate, currency, details) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
   ->execute([$name, $email, $phone, $est['type'], $pages, implode(', ', $est['extras']), ($rush ? 'Urgent' : 'Normal') . ($deadline ? " - by $deadline" : ''), $budget, $est['total'], $cur, $details]);

$money = number_format($est['total']) . " $cur";
Mailer::notify($db, 'quotes', "Quote request: {$est['type']} (~$money)",
    "New quote request from your portfolio.\n\nName: $name\nEmail: $email\nPhone: " . ($phone ?: '-') . "\n\nProject: {$est['type']}\nPages/screens: $pages\nExtras: " . ($est['extras'] ? implode(', ', $est['extras']) : '-') .
    "\nTimeline: " . ($rush ? 'Urgent' : 'Normal') . ($deadline ? " (by $deadline)" : '') . "\nClient budget: " . ($budget ?: '-') . "\nCalculator estimate: $money\n\n$details\n\n---\n" . Mailer::adminUrl('quotes.php'),
    $email);

Api::json(true, 'Thank you! Your request was received. I will reply with a detailed quote within 24 hours.', ['estimate' => $money]);
