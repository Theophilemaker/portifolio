<?php
// api/slots.php - which booking times are taken on a date (called through public/index.php)
require_once __DIR__ . '/../app/Config/database.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$date = (string)($_GET['slots'] ?? '');
$d = DateTime::createFromFormat('Y-m-d', $date);
if (!$d || $d->format('Y-m-d') !== $date) { echo json_encode(['booked' => [], 'past' => []]); exit; }

$all = ['09:00 AM', '11:00 AM', '02:00 PM', '04:00 PM'];
$booked = []; $dayOff = false;
try {
    $db = (new Database())->getConnection();
    $o = $db->prepare("SELECT COUNT(*) FROM tp_days_off WHERE day = ?");
    $o->execute([$date]);
    $dayOff = (bool)$o->fetchColumn();
    $stmt = $db->prepare("SELECT DISTINCT preferred_time FROM tp_bookings WHERE preferred_date = ? AND status = 'confirmed'");
    $stmt->execute([$date]);
    $booked = array_values(array_intersect($all, $stmt->fetchAll(PDO::FETCH_COLUMN)));
} catch (PDOException $e) {}

$past = [];
if ($dayOff) $past = $all;
elseif ($date < date('Y-m-d')) $past = $all;
elseif ($date === date('Y-m-d')) foreach ($all as $slot) if (strtotime("$date $slot") <= time()) $past[] = $slot;

echo json_encode(['booked' => $booked, 'past' => $past, 'off' => $dayOff]);
