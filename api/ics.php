<?php
// api/ics.php - calendar file for a booking (index.php?ics=ID-TOKEN, link sent by email)
require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Helpers/Calendar.php';

$raw = (string)($_GET['ics'] ?? '');
if (!preg_match('/^(\d+)-([a-f0-9]{24})$/', $raw, $m)) { http_response_code(404); exit('Not found'); }
try {
    $db = (new Database())->getConnection();
    $s = $db->prepare("SELECT * FROM tp_bookings WHERE id = ?");
    $s->execute([(int)$m[1]]);
    $b = $s->fetch();
} catch (Throwable $e) { http_response_code(500); exit('Error'); }
if (!$b || !hash_equals(Calendar::token($db, $b), $m[2]) || $b['status'] === 'cancelled') { http_response_code(404); exit('Not found'); }
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="booking-' . (int)$b['id'] . '.ics"');
echo Calendar::ics($db, $b);
