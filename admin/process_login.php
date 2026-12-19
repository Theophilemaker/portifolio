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

$username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
$ip_address = Security::clientIp();

if ($username === '' || $password === '') {
    header("Location: index.php?error=invalid");
    exit;
}

// 2. Rate Limiting — per IP (5 / 15m) AND per account (5 / 15m) to prevent brute-force & credential stuffing
$stmt = $db->prepare("SELECT COUNT(*) FROM tp_login_attempts WHERE (ip_address = ? OR LOWER(username) = LOWER(?)) AND attempted_at > (NOW() - INTERVAL 15 MINUTE)");
$stmt->execute([$ip_address, $username]);
if ((int)$stmt->fetchColumn() >= 5) {
    Security::logEvent($db, 'account_lockout', 'high', 'Login blocked due to too many failed attempts', ['scope' => 'ip_or_account'], $username);
    header("Location: index.php?error=locked");
    exit;
}

// 3. Fetch Admin
$stmt = $db->prepare("SELECT * FROM tp_admins WHERE username = ? OR email = ? LIMIT 1");
$stmt->execute([$username, $username]);
$admin = $stmt->fetch();

// 4. Verify Password
if ($admin && password_verify($password, $admin['password_hash'])) {
    // Success: Clear attempts, regenerate session
    $db->prepare("DELETE FROM tp_login_attempts WHERE ip_address = ? OR LOWER(username) = LOWER(?)")->execute([$ip_address, $username]);
    
    // Transparently upgrade hash if algorithm/cost changed
    if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $db->prepare("UPDATE tp_admins SET password_hash = ? WHERE id = ?")->execute([$newHash, $admin['id']]);
    }

    session_regenerate_id(true);

    // Two-step login switched on: ask for the code from the phone first
    if (!empty($admin['tfa_enabled']) && !empty($admin['tfa_secret'])) {
        $_SESSION['tfa_pending_id'] = $admin['id'];
        $_SESSION['tfa_pending_at'] = time();
        Security::logEvent($db, 'login_2fa_pending', 'info', 'Password verified; awaiting 2FA code', [], $admin['username']);
        header("Location: verify.php");
        exit;
    }

    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['admin_role_id'] = (int)($admin['role_id'] ?? 1);
    $_SESSION['last_activity'] = time();
    require_once '../app/Helpers/Activity.php';
    Activity::log($db, 'login', 'Password login');
    Security::logEvent($db, 'login_success', 'info', 'Administrator logged in successfully', ['method' => 'password'], $admin['username']);
    Activity::loginAlert($db, $admin);
    
    header("Location: dashboard.php");
    exit;
} else {
    // Failed: Log attempt
    require_once '../app/Helpers/Activity.php';
    Activity::log($db, 'login failed', 'Username tried: ' . mb_substr($username, 0, 40), null, '');
    Security::logEvent($db, 'login_failed', 'medium', 'Invalid administrator credentials supplied', ['tried' => mb_substr($username, 0, 60)], $username);
    $stmt = $db->prepare("INSERT INTO tp_login_attempts (ip_address, username) VALUES (?, ?)");
    $stmt->execute([$ip_address, substr($username, 0, 100)]);
    
    header("Location: index.php?error=invalid");
    exit;
}
?>