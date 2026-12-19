<?php
// api/booking.php
header('Content-Type: application/json');
require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Helpers/Mailer.php';

Security::startSession();

function respond($ok, $text) {
    echo json_encode($ok ? ['success' => true, 'message' => $text] : ['success' => false, 'error' => $text]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Invalid request.');
}

$input = !empty($_POST) ? $_POST : json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || !isset($input['csrf_token']) || !Security::verifyCSRF($input['csrf_token'])) {
    respond(false, 'Security token expired. Refresh page.');
}

// Honeypot field for bots
if (!empty($input['website'])) {
    respond(true, 'Booking requested! I will confirm shortly.');
}

$name    = trim((string)($input['name'] ?? ''));
$email   = trim((string)($input['email'] ?? ''));
$phone   = trim((string)($input['phone'] ?? ''));
$service = trim((string)($input['service'] ?? ''));
$date    = trim((string)($input['date'] ?? ''));
$time    = trim((string)($input['time'] ?? ''));
$message = trim((string)($input['message'] ?? ''));

$allowedTimes = ['09:00 AM', '11:00 AM', '02:00 PM', '04:00 PM'];

if ($name === '' || $email === '' || $date === '' || $time === '') {
    respond(false, 'Please fill all required fields.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, 'Please enter a valid email address.');
}
if ($phone !== '' && !preg_match('/^[0-9 +()\-]{7,20}$/', $phone)) {
    respond(false, 'Please enter a valid phone number.');
}
if (mb_strlen($name) > 100 || mb_strlen($service) > 150 || mb_strlen($message) > 1000) {
    respond(false, 'Some fields are too long.');
}
if (!in_array($time, $allowedTimes, true)) {
    respond(false, 'Please choose one of the available time slots.');
}

// Date must be a real date, from today up to 1 year ahead
$d = DateTime::createFromFormat('Y-m-d', $date);
$today = new DateTime('today');
if (!$d || $d->format('Y-m-d') !== $date) {
    respond(false, 'Please choose a valid date.');
}
if ($d < $today) {
    respond(false, 'Please choose a date from today onwards.');
}
if ($date === date('Y-m-d') && strtotime($date . ' ' . $time) <= time()) {
    respond(false, 'That time has already passed today. Please choose a later time.');
}
if ($d > (clone $today)->modify('+1 year')) {
    respond(false, 'Please choose a date within the next 12 months.');
}

try {
    $database = new Database();
    $db = $database->getConnection();

    // Days off (set in admin > Bookings) cannot be booked
    try {
        $off = $db->prepare("SELECT COUNT(*) FROM tp_days_off WHERE day = ?");
        $off->execute([$date]);
        if ($off->fetchColumn()) respond(false, 'I am not available on that day. Please choose another date.');
    } catch (PDOException $e) {}

    // Max 3 booking requests per hour from the same IP
    if (!Security::rateLimit($db, 'booking', 3, 3600)) {
        respond(false, 'Too many booking requests. Please try again later.');
    }

    // Don't double-book a slot that is already confirmed
    $stmt = $db->prepare("SELECT COUNT(*) FROM tp_bookings WHERE preferred_date = ? AND preferred_time = ? AND status = 'confirmed'");
    $stmt->execute([$date, $time]);
    if ($stmt->fetchColumn() > 0) {
        respond(false, 'That time slot is already booked. Please choose another time.');
    }

    $stmt = $db->prepare("INSERT INTO tp_bookings (full_name, email, phone, service, preferred_date, preferred_time, message) VALUES (?,?,?,?,?,?,?)");
    $stmt->execute([$name, $email, $phone, $service, $date, $time, $message]);

    Mailer::notify($db, 'bookings', "New booking: $name on $date at $time",
        "Someone booked a call on your portfolio website.\n\nName: $name\nEmail: $email\nPhone: $phone\nService: $service\nDate: " . date('l, d F Y', strtotime($date)) . "\nTime: $time\n\nMessage:\n" . ($message ?: '(none)') . "\n\n---\nConfirm or cancel it here: " . Mailer::adminUrl('bookings.php'),
        $email);

    respond(true, 'Booking requested! I will confirm shortly.');
} catch (PDOException $e) {
    error_log("Booking error: " . $e->getMessage());
    respond(false, 'Database error. Please try again later.');
}
