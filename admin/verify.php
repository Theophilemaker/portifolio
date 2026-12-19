<?php
// admin/verify.php - second step of the login: the 6-digit code from the authenticator app
require_once '../app/Config/database.php';
require_once '../app/Helpers/Security.php';
require_once '../app/Helpers/Totp.php';

Security::startSession();

// Only reachable right after a correct password (valid for 5 minutes)
if (empty($_SESSION['tfa_pending_id']) || time() - ($_SESSION['tfa_pending_at'] ?? 0) > 300) {
    unset($_SESSION['tfa_pending_id'], $_SESSION['tfa_pending_at']);
    header('Location: index.php?error=timeout');
    exit;
}

$db = (new Database())->getConnection();
$error = '';
$ip = Security::clientIp();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tries = $db->prepare("SELECT COUNT(*) FROM tp_login_attempts WHERE ip_address = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)");
    $tries->execute([$ip]);
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Security token expired. Please try again.';
    } elseif ($tries->fetchColumn() >= 5) {
        $error = 'Too many wrong codes. Wait 15 minutes and log in again.';
    } else {
        $stmt = $db->prepare("SELECT * FROM tp_admins WHERE id = ?");
        $stmt->execute([$_SESSION['tfa_pending_id']]);
        $admin = $stmt->fetch();
        $code = trim($_POST['code'] ?? '');
        $ok = false;

        if ($admin && preg_match('/^\d[\d ]{5,6}$/', $code)) {
            $ok = Totp::verify($admin['tfa_secret'], $code);
        } elseif ($admin && $code !== '') {
            // Recovery code (each works only once)
            $codes = json_decode((string)$admin['tfa_recovery'], true) ?: [];
            $h = Totp::hashCode($code);
            if (($k = array_search($h, $codes, true)) !== false) {
                unset($codes[$k]);
                $db->prepare("UPDATE tp_admins SET tfa_recovery = ? WHERE id = ?")->execute([json_encode(array_values($codes)), $admin['id']]);
                $ok = true;
            }
        }

        if ($ok) {
            $db->prepare("DELETE FROM tp_login_attempts WHERE ip_address = ?")->execute([$ip]);
            session_regenerate_id(true);
            unset($_SESSION['tfa_pending_id'], $_SESSION['tfa_pending_at']);
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_username'] = $admin['username'];
            $_SESSION['last_activity'] = time();
            require_once '../app/Helpers/Activity.php';
            Activity::log($db, 'login', 'Password + two-step code');
            Activity::loginAlert($db, $admin);
            header('Location: dashboard.php');
            exit;
        }
        $db->prepare("INSERT INTO tp_login_attempts (ip_address, username) VALUES (?, ?)")->execute([$ip, '2fa:' . ($admin['username'] ?? '')]);
        $error = 'That code is not correct. Check your app and try again.';
    }
}
$csrf_token = Security::generateCSRF();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Two-Step Login | Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?= @filemtime(__DIR__ . '/assets/admin.css') ?>">
</head>
<body class="admin-body login-body">
    <div class="login-container">
        <div class="login-card">
            <h2><i class="fas fa-mobile-alt" style="color: var(--primary-blue);"></i> Two-Step Login</h2>
            <p class="sub">Open your authenticator app and enter the 6-digit code for this website.</p>
            <?php if ($error): ?><div class="error-msg"><?= Security::escape($error) ?></div><?php endif; ?>
            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="form-group">
                    <input type="text" name="code" class="form-control" inputmode="numeric" autocomplete="one-time-code" maxlength="10" required autofocus
                           placeholder="123456" style="font-size: 1.6rem; text-align: center; letter-spacing: 8px; font-weight: 700;">
                </div>
                <button type="submit" class="btn-login">Verify <i class="fas fa-check"></i></button>
            </form>
            <p class="form-hint" style="text-align: center; margin-top: 16px;">Lost your phone? Type one of your recovery codes (like <code>A1B2-C3D4</code>) instead.</p>
            <p style="text-align: center; margin-top: 10px; font-size: .85rem;"><a href="index.php"><i class="fas fa-arrow-left"></i> Back to login</a></p>
        </div>
    </div>
</body>
</html>
