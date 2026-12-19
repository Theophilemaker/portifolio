<?php
// admin/password.php - change the admin password / username / email
require_once 'includes/auth_check.php';

$database = new Database();
$db = $database->getConnection();
$message = '';

$stmt = $db->prepare("SELECT id, username, email, password_hash FROM tp_admins WHERE id = ?");
$stmt->execute([$_SESSION['admin_id']]);
$admin = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current  = $_POST['current_password'] ?? '';
    $new      = $_POST['new_password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');

    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (!$admin || !password_verify($current, $admin['password_hash'])) {
        $message = "<div class='alert alert-error'>Your current password is incorrect.</div>";
    } elseif ($username === '' || !preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
        $message = "<div class='alert alert-error'>Username must be 3-50 letters, numbers, dots, dashes or underscores.</div>";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "<div class='alert alert-error'>Please enter a valid email.</div>";
    } elseif ($new !== '' && (strlen($new) < 10 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new))) {
        $message = "<div class='alert alert-error'>New password must be at least 10 characters and include letters and numbers.</div>";
    } elseif ($new !== $confirm) {
        $message = "<div class='alert alert-error'>The new passwords do not match.</div>";
    } elseif ($new !== '' && strcasecmp($new, 'Admin@123') === 0) {
        $message = "<div class='alert alert-error'>Please choose a different password from the default one.</div>";
    } else {
        try {
            if ($new !== '') {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $db->prepare("UPDATE tp_admins SET username = ?, email = ?, password_hash = ? WHERE id = ?")->execute([$username, $email, $hash, $admin['id']]);
                session_regenerate_id(true);
            } else {
                $db->prepare("UPDATE tp_admins SET username = ?, email = ? WHERE id = ?")->execute([$username, $email, $admin['id']]);
            }
            $_SESSION['admin_username'] = $username;
            $stmt->execute([$_SESSION['admin_id']]);
            $admin = $stmt->fetch();
            $message = "<div class='alert alert-success'>Account updated successfully.</div>";
        } catch (PDOException $e) {
            $message = "<div class='alert alert-error'>That username or email is already used.</div>";
        }
    }
}

$csrf_token = Security::generateCSRF();
$pageTitle = 'Change Password';
$activePage = 'password.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2><i class="fas fa-key"></i> Account & Password</h2>
        <div class="form-card" style="max-width: 560px;">
            <?= $message ?>
            <form method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" class="form-control" value="<?= Security::escape($admin['username'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" class="form-control" value="<?= Security::escape($admin['email'] ?? '') ?>" required>
                </div>
                <h3 class="form-section-title">Change password</h3>
                <div class="form-group">
                    <label>New Password <small style="font-weight: 400;">(leave empty to keep the current one)</small></label>
                    <input type="password" name="new_password" class="form-control" autocomplete="new-password" minlength="10">
                    <p class="form-hint">At least 10 characters with letters and numbers.</p>
                </div>
                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control" autocomplete="new-password">
                </div>
                <h3 class="form-section-title">Confirm it's you</h3>
                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" class="form-control" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save Changes</button>
            </form>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
