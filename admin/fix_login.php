<?php
// admin/fix_login.php
require_once '../app/Config/database.php';

$database = new Database();
$db = $database->getConnection();

// 1. Clear all login rate limits (Unlocks your IP)
$db->query("TRUNCATE TABLE tp_login_attempts");

// 2. Generate a real, secure hash for "Admin@123"
$password = 'Admin@123';
$hashed_password = password_hash($password, PASSWORD_BCRYPT);

// 3. Force update the admin account
$stmt = $db->prepare("
    INSERT INTO tp_admins (username, email, password_hash) 
    VALUES ('admin', 'admin@theophile.com', ?) 
    ON DUPLICATE KEY UPDATE password_hash = ?
");
$stmt->execute([$hashed_password, $hashed_password]);

echo "<h2 style='color:green;'>✅ Success!</h2>";
echo "<p>Login lock cleared and password reset.</p>";
echo "<p><strong>Username:</strong> admin</p>";
echo "<p><strong>Password:</strong> Admin@123</p>";
echo "<a href='index.php' style='padding:10px; background:blue; color:white; text-decoration:none; border-radius:5px;'>Go to Login Page</a>";
?>