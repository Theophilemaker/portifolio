<?php
// admin/includes/auth_check.php
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Helpers/Security.php';

Security::startSession();

if (!isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit;
}

// Session Expiration (30 minutes of inactivity)
$timeout_duration = 1800;
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout_duration) {
    session_unset();
    session_destroy();
    header("Location: index.php?error=timeout");
    exit;
}
$_SESSION['last_activity'] = time();

// Activity log: every form sent in admin is recorded (without passwords or long texts)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../../app/Helpers/Activity.php';
    try { Activity::logPost((new Database())->getConnection()); } catch (Throwable $e) {}
}
?>