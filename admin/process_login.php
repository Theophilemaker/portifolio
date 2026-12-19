<?php
// admin/process_login.php
require_once '../app/Config/database.php';
require_once '../app/Helpers/Security.php';

Security::startSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

// 1. Verify CSRF
if (!isset($_POST['csrf_token']) || !Security::verifyCSRF($_POST['csrf_token'])) {
    header("Location: index.php?error=csrf");
    exit;
}

$database = new Database();
$db = $database->getConnection();

$username = trim($_POST['username']);
$password = $_POST['password'];
$ip_address = $_SERVER['REMOTE_ADDR'];

// 2. Rate Limiting (Max 5 attempts in 15 minutes)
$stmt = $db->prepare("SELECT COUNT(*) FROM tp_login_attempts WHERE ip_address = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)");
$stmt->execute([$ip_address]);
if ($stmt->fetchColumn() >= 5) {
    header("Location: index.php?error=invalid"); // Rate limited
    exit;
}

// 3. Fetch Admin
$stmt = $db->prepare("SELECT * FROM tp_admins WHERE username = ? OR email = ?");
$stmt->execute([$username, $username]);
$admin = $stmt->fetch();

// 4. Verify Password
if ($admin && password_verify($password, $admin['password_hash'])) {
    // Success: Clear attempts, regenerate session
    $db->prepare("DELETE FROM tp_login_attempts WHERE ip_address = ?")->execute([$ip_address]);
    
    session_regenerate_id(true);

    // Two-step login switched on: ask for the code from the phone first
    if (!empty($admin['tfa_enabled']) && !empty($admin['tfa_secret'])) {
        $_SESSION['tfa_pending_id'] = $admin['id'];
        $_SESSION['tfa_pending_at'] = time();
        header("Location: verify.php");
        exit;
    }

    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['last_activity'] = time();
    require_once '../app/Helpers/Activity.php';
    Activity::log($db, 'login', 'Password login');
    Activity::loginAlert($db, $admin);
    
    header("Location: dashboard.php");
    exit;
} else {
    // Failed: Log attempt
    require_once '../app/Helpers/Activity.php';
    Activity::log($db, 'login failed', 'Username tried: ' . mb_substr((string)$username, 0, 40), null, '');
    $stmt = $db->prepare("INSERT INTO tp_login_attempts (ip_address, username) VALUES (?, ?)");
    $stmt->execute([$ip_address, $username]);
    
    header("Location: index.php?error=invalid");
    exit;
}
?>