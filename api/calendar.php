<?php
// api/calendar.php - availability for one month (index.php?calendar=2026-12)
require_once __DIR__ . '/../app/Config/database.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

$slots = ['09:00 AM', '11:00 AM', '02:00 PM', '04:00 PM'];
$month = (string)($_GET['calendar'] ?? '');
if (!preg_match('/^(\d{4})-(\d{2})$/', $month, $m) || !checkdate((int)$m[2], 1, (int)$m[1])) $month = date('Y-m');
$first = $month . '-01';
$last = date('Y-m-t', strtotime($first));
$today = date('Y-m-d');
$maxDay = date('Y-m-d', strtotime('+1 year'));

$booked = []; $off = [];
try {
    $db = (new Database())->getConnection();
    $s = $db->prepare("SELECT preferred_date, COUNT(DISTINCT preferred_time) n FROM tp_bookings WHERE status = 'confirmed' AND preferred_date BETWEEN ? AND ? GROUP BY preferred_date");
    $s->execute([$first, $last]);
    foreach ($s->fetchAll() as $r) $booked[$r['preferred_date']] = (int)$r['n'];
    $o = $db->prepare("SELECT day, note FROM tp_days_off WHERE day BETWEEN ? AND ?");
    $o->execute([$first, $last]);
    foreach ($o->fetchAll() as $r) $off[$r['day']] = (string)$r['note'];
} catch (Throwable $e) { error_log($e->getMessage()); }

$days = [];
for ($d = $first; $d <= $last; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
    $n = $booked[$d] ?? 0;
    if ($d < $today || $d > $maxDay) $st = 'past';
    elseif (isset($off[$d])) $st = 'off';
    elseif ($n >= count($slots)) $st = 'full';
    elseif ($n > 0) $st = 'partial';
    else $st = 'free';
    // Today: if every remaining time has passed, the day is over
    if ($d === $today && $st !== 'off') {
        $left = 0;
        foreach ($slots as $t) if (strtotime("$d $t") > time()) $left++;
        if ($left === 0) $st = 'past';
    }
    $days[] = ['date' => $d, 'status' => $st, 'free' => in_array($st, ['free', 'partial'], true) ? count($slots) - $n : 0];
}
echo json_encode(['month' => $month, 'prev' => date('Y-m', strtotime($first . ' -1 month')), 'next' => date('Y-m', strtotime($first . ' +1 month')),
    'can_prev' => $month > date('Y-m'), 'can_next' => $month < date('Y-m', strtotime('+11 months')), 'days' => $days]);
