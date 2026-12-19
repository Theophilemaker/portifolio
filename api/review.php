<?php
// api/review.php - "Leave a review" form (called through public/index.php)
require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Helpers/Mailer.php';

Security::startSession();
header('Content-Type: application/json');

function respond($ok, $text) {
    echo json_encode($ok ? ['success' => true, 'message' => $text] : ['success' => false, 'error' => $text]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(false, 'Invalid request.');
if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) respond(false, 'Security token expired. Please refresh the page.');
if (!empty($_POST['website'])) respond(true, 'Thank you! Your review will appear after approval.'); // bot trap

$name    = trim((string)($_POST['name'] ?? ''));
$role    = trim((string)($_POST['role'] ?? ''));
$content = trim((string)($_POST['content'] ?? ''));
$rating  = (int)($_POST['rating'] ?? 5);

if (mb_strlen($name) < 2 || mb_strlen($name) > 100) respond(false, 'Please enter your name.');
if (mb_strlen($role) > 150) respond(false, 'Role / company is too long.');
if (mb_strlen($content) < 20) respond(false, 'Please write at least 20 characters.');
if (mb_strlen($content) > 1000) respond(false, 'Your review cannot exceed 1000 characters.');
if ($rating < 1 || $rating > 5) respond(false, 'Please choose a rating from 1 to 5 stars.');

try {
    $db = (new Database())->getConnection();
    if (!Security::rateLimit($db, 'review', 2, 86400)) respond(false, 'You have already sent a review today. Thank you!');

    $db->prepare("INSERT INTO tp_testimonials (name, role, content, rating, is_approved, is_published) VALUES (?, ?, ?, ?, 0, 1)")
       ->execute([$name, $role, $content, $rating]);

    Mailer::notify($db, 'reviews', "New review from $name (" . str_repeat('★', $rating) . ")",
        "A visitor left a review on your portfolio. It is waiting for your approval.\n\nName: $name\nRole: " . ($role ?: '-') . "\nRating: $rating / 5\n\n$content\n\n---\nApprove it here: " . Mailer::adminUrl('testimonials.php'));

    respond(true, 'Thank you! Your review will appear after approval.');
} catch (PDOException $e) {
    error_log('Review error: ' . $e->getMessage());
    respond(false, 'Something went wrong. Please try again later.');
}
