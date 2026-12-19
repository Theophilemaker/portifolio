<?php
// admin/index.php
require_once '../app/Config/database.php';
require_once '../app/Helpers/Security.php';

Security::startSession();

// Redirect if already logged in
if (isset($_SESSION['admin_id'])) {
    header("Location: dashboard.php");
    exit;
}

$csrf_token = Security::generateCSRF();
$error = $_GET['error'] ?? '';
$msg = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Login | THEOPHILEMAKER</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?= @filemtime(__DIR__ . '/assets/admin.css') ?>">
</head>
<body class="admin-body login-body">
    <div class="login-container">
        <div class="login-card">
            <h2><i class="fas fa-lock" style="color: var(--primary-blue);"></i> THEOPHILEMAKER</h2>
            <p class="sub">Sign in to manage your portfolio &amp; business platform</p>
            <?php if ($error === 'invalid'): ?>
                <div class="error-msg">Invalid credentials. Please check your username and password.</div>
            <?php elseif ($error === 'locked'): ?>
                <div class="error-msg">Too many failed login attempts. Access is temporarily locked for 15 minutes.</div>
            <?php elseif ($error === 'csrf'): ?>
                <div class="error-msg">Security token expired. Try again.</div>
            <?php elseif ($error === 'timeout'): ?>
                <div class="info-msg">You were logged out after 30 minutes of inactivity.</div>
            <?php elseif ($msg === 'logged_out'): ?>
                <div class="info-msg">You have been logged out.</div>
            <?php endif; ?>
            <form action="process_login.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="form-group">
                    <label>Username or Email</label>
                    <input type="text" name="username" class="form-control" required autofocus autocomplete="username">
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" class="form-control" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn-login">Sign In <i class="fas fa-arrow-right"></i></button>
            </form>
            <p style="text-align: center; margin-top: 18px; font-size: .85rem;"><a href="../public/"><i class="fas fa-arrow-left"></i> Back to website</a></p>
        </div>
    </div>
</body>
</html>
