<?php
// api/proposal.php - the client accepts or declines a proposal (through public/index.php)
require_once __DIR__ . '/../app/Helpers/Api.php';
require_once __DIR__ . '/../app/Helpers/Mailer.php';
require_once __DIR__ . '/../app/Helpers/Settings.php';

$in = Api::post();
$token = (string)($in['t'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $token)) Api::json(false, 'Invalid link.');
$db = Api::db();
if (!Security::rateLimit($db, 'proposal', 10, 3600)) Api::json(false, 'Too many tries. Please wait a little.');
$s = $db->prepare("SELECT * FROM tp_proposals WHERE token = ?");
$s->execute([$token]);
$p = $s->fetch();
if (!$p) Api::json(false, 'Invalid link.');
if (!in_array($p['status'], ['draft', 'sent'], true)) Api::json(false, 'This proposal has already been answered.');
if ($p['valid_until'] && $p['valid_until'] < date('Y-m-d')) Api::json(false, 'This proposal has expired. Please contact me for an updated one.');

$site = Settings::get($db, 'site_name', 'Portfolio');
if (($in['decision'] ?? '') === 'decline') {
    $reason = Api::clean($in['reason'] ?? '', 500);
    $db->prepare("UPDATE tp_proposals SET status = 'declined', declined_reason = ? WHERE id = ?")->execute([$reason ?: null, $p['id']]);
    Mailer::notify($db, 'quotes', "Proposal declined: {$p['title']}", "{$p['client_name']} declined the proposal \"{$p['title']}\"." . ($reason ? "\n\nReason: $reason" : '') . "\n\n" . Mailer::adminUrl('proposals.php'), $p['client_email'] ?: null);
    Api::json(true, 'Thank you for your answer.');
}

$name = Api::clean($in['name'] ?? '', 120);
if (mb_strlen($name) < 3 || empty($in['agree'])) Api::json(false, 'Please type your full name and tick the box.');
$db->prepare("UPDATE tp_proposals SET status = 'accepted', accepted_name = ?, accepted_at = NOW(), accepted_ip = ? WHERE id = ? AND status IN ('draft','sent')")
   ->execute([$name, Security::clientIp(), $p['id']]);
$money = number_format((float)$p['price']) . ' ' . $p['currency'];
Mailer::notify($db, 'quotes', "🎉 Proposal accepted: {$p['title']} ($money)",
    "Great news! {$name} accepted the proposal \"{$p['title']}\" for $money on " . date('j F Y \a\t H:i') . ".\n\nNext steps: create the invoice for the deposit and a client portal.\n" . Mailer::adminUrl('proposal_edit.php?id=' . $p['id']), $p['client_email'] ?: null);
if ($p['client_email']) {
    $err = null;
    @Mailer::send($db, $p['client_email'], "Confirmed: you accepted \"{$p['title']}\"",
        "Hello {$p['client_name']},\n\nThank you! This confirms that $name accepted the proposal \"{$p['title']}\" ($money) on " . date('j F Y \a\t H:i') . ".\n\nI will contact you shortly with the next steps and the deposit invoice.\n\nBest regards,\n$site", null, $err);
}
Api::json(true, 'Thank you! The proposal is accepted. I will contact you shortly with the next steps.');
