<?php
// api/contact.php
header('Content-Type: application/json');
require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Helpers/Mailer.php';

Security::startSession();

function respond($ok, $text) {
    echo json_encode($ok ? ['success' => true, 'message' => $text] : ['success' => false, 'error' => $text]);
    exit;
}

// 1. Verify Request Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Invalid request method.');
}

// 2. Verify CSRF
$input = !empty($_POST) ? $_POST : json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || !isset($input['csrf_token']) || !Security::verifyCSRF($input['csrf_token'])) {
    respond(false, 'Security token expired. Please refresh the page.');
}

// 3. Honeypot: real visitors never fill the hidden "website" field
if (!empty($input['website'])) {
    respond(true, 'Your message has been sent successfully!');
}

// 4. Validate Inputs
$name    = trim((string)($input['name'] ?? ''));
$email   = trim((string)($input['email'] ?? ''));
$subject = trim((string)($input['subject'] ?? ''));
$message = trim((string)($input['message'] ?? ''));

if ($name === '' || $email === '' || $subject === '' || $message === '') {
    respond(false, 'All fields are required.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, 'Please enter a valid email address.');
}
if (mb_strlen($name) > 100 || mb_strlen($email) > 100 || mb_strlen($subject) > 150) {
    respond(false, 'Name, email or subject is too long.');
}
if (mb_strlen($message) > 500) {
    respond(false, 'Message cannot exceed 500 characters.');
}

try {
    $database = new Database();
    $db = $database->getConnection();

    // 5. Rate limit by IP (3 messages per 15 minutes) - works even without cookies
    if (!Security::rateLimit($db, 'contact', 3, 900)) {
        respond(false, 'Too many messages sent. Please try again later.');
    }

    // 6. Store in Database
    $stmt = $db->prepare("INSERT INTO tp_contact_messages (full_name, email, subject, message) VALUES (?, ?, ?, ?)");
    $stmt->execute([$name, $email, $subject, $message]);

    Mailer::notify($db, 'messages', "New message: $subject",
        "You have a new message from your portfolio website.\n\nFrom: $name <$email>\nSubject: $subject\n\n$message\n\n---\nReply to this email to answer $name directly.\nOpen your inbox: " . Mailer::adminUrl('messages.php'),
        $email);

    respond(true, 'Your message has been sent successfully!');
} catch (PDOException $e) {
    error_log("Contact form error: " . $e->getMessage());
    respond(false, 'Database error. Please try again later.');
}
