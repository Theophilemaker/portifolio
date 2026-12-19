<?php
// admin/logout.php
require_once '../app/Helpers/Security.php';
Security::startSession();

// Only log out when the link carries this session's token
// (stops other websites from logging you out with a hidden link).
if (!isset($_GET['token']) || !Security::verifyCSRF($_GET['token'])) {
    header("Location: dashboard.php");
    exit;
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
header("Location: index.php?msg=logged_out");
exit;
