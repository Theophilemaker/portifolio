<?php
// admin/two_step.php - switch two-step login on/off
require_once 'includes/auth_check.php';
require_once '../app/Helpers/Totp.php';
require_once '../app/Helpers/Settings.php';

$db = (new Database())->getConnection();
$message = '';
$newCodes = [];

$load = function () use ($db) {
    $s = $db->prepare("SELECT * FROM tp_admins WHERE id = ?");
    $s->execute([$_SESSION['admin_id']]);
    return $s->fetch();
};
$admin = $load();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['enable'])) {
        $secret = $_SESSION['tfa_setup_secret'] ?? '';
        if ($secret && Totp::verify($secret, $_POST['code'] ?? '')) {
            $newCodes = Totp::recoveryCodes();
            $db->prepare("UPDATE tp_admins SET tfa_secret = ?, tfa_enabled = 1, tfa_recovery = ? WHERE id = ?")
               ->execute([$secret, json_encode(array_map([Totp::class, 'hashCode'], $newCodes)), $admin['id']]);
            unset($_SESSION['tfa_setup_secret']);
            $message = "<div class='alert alert-success'><i class='fas fa-shield-alt'></i> Two-step login is ON. Save your recovery codes below.</div>";
        } else {
            $message = "<div class='alert alert-error'>That code is not correct. Make sure your phone's time is set automatically, then try the newest code.</div>";
        }
    } elseif (isset($_POST['disable'])) {
        if (Totp::verify($admin['tfa_secret'], $_POST['code'] ?? '') || password_verify($_POST['password'] ?? '', $admin['password_hash'])) {
            $db->prepare("UPDATE tp_admins SET tfa_secret = NULL, tfa_enabled = 0, tfa_recovery = NULL WHERE id = ?")->execute([$admin['id']]);
            $message = "<div class='alert alert-success'>Two-step login is OFF.</div>";
        } else {
            $message = "<div class='alert alert-error'>Enter a current code from your app or your password to switch it off.</div>";
        }
    } elseif (isset($_POST['new_codes'])) {
        if (Totp::verify($admin['tfa_secret'], $_POST['code'] ?? '')) {
            $newCodes = Totp::recoveryCodes();
            $db->prepare("UPDATE tp_admins SET tfa_recovery = ? WHERE id = ?")->execute([json_encode(array_map([Totp::class, 'hashCode'], $newCodes)), $admin['id']]);
            $message = "<div class='alert alert-success'>New recovery codes created. The old ones no longer work.</div>";
        } else {
            $message = "<div class='alert alert-error'>That code is not correct.</div>";
        }
    }
    $admin = $load();
}

$enabled = !empty($admin['tfa_enabled']);
if (!$enabled && empty($_SESSION['tfa_setup_secret'])) $_SESSION['tfa_setup_secret'] = Totp::newSecret();
$secret = $_SESSION['tfa_setup_secret'] ?? '';
$issuer = Settings::get($db, 'site_name', 'Portfolio') . ' Admin';
$uri = $secret ? Totp::uri($secret, $admin['username'], $issuer) : '';
$codesLeft = count(json_decode((string)$admin['tfa_recovery'], true) ?: []);
$csrf_token = Security::generateCSRF();

$pageTitle = 'Two-Step Login';
$activePage = 'two_step.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .qr-box { display: inline-block; padding: 14px; background: #fff; border: 1px solid var(--border); border-radius: 12px; }
        .secret { font-family: 'Fira Code', monospace; font-size: 1.05rem; letter-spacing: 2px; background: #f7f9fc; padding: 10px 14px; border-radius: 8px; border: 1px dashed #cbd5e1; word-break: break-all; }
        .steps li { margin: 0 0 12px 20px; }
        .codes { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; max-width: 360px; font-family: 'Fira Code', monospace; font-size: 1.05rem; }
        .codes span { background: #f7f9fc; border: 1px solid var(--border); padding: 8px; border-radius: 6px; text-align: center; }
        .code-input { max-width: 200px; font-size: 1.3rem; letter-spacing: 6px; text-align: center; font-weight: 700; }
    </style>
    <main class="main-content">
        <h2><i class="fas fa-shield-alt"></i> Two-Step Login</h2>
        <div class="form-card" style="max-width: 760px;">
            <?= $message ?>

            <?php if ($newCodes): ?>
                <h3><i class="fas fa-life-ring"></i> Your recovery codes</h3>
                <p class="form-hint" style="margin-bottom: 12px;">If you lose your phone, each code lets you log in <strong>once</strong>. Write them down or save them somewhere safe now - they won't be shown again.</p>
                <div class="codes"><?php foreach ($newCodes as $c): ?><span><?= Security::escape($c) ?></span><?php endforeach; ?></div>
                <p style="margin: 14px 0 24px;"><button type="button" class="btn btn-light btn-sm" onclick="navigator.clipboard.writeText(<?= Security::escape(json_encode(implode("\n", $newCodes))) ?>); this.textContent='Copied!'"><i class="far fa-copy"></i> Copy codes</button></p>
            <?php endif; ?>

            <?php if ($enabled): ?>
                <p><span class="badge badge-success" style="font-size: .9rem;"><i class="fas fa-check"></i> ON</span> Logging in needs your password <strong>and</strong> a code from your phone.</p>
                <p class="form-hint" style="margin: 8px 0 20px;">Recovery codes left: <strong><?= $codesLeft ?></strong> of 8.</p>

                <form method="POST" class="actions" style="margin-bottom: 14px;">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="text" name="code" class="form-control code-input" inputmode="numeric" maxlength="6" placeholder="123456" required>
                    <button type="submit" name="new_codes" value="1" class="btn btn-light"><i class="fas fa-sync"></i> New recovery codes</button>
                </form>

                <h3 class="form-section-title">Switch it off</h3>
                <form method="POST" class="actions" onsubmit="return confirm('Switch off two-step login? Your admin panel will be less protected.');">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="text" name="code" class="form-control" inputmode="numeric" maxlength="6" placeholder="Code from app" style="max-width: 170px; margin: 0;">
                    <span class="form-hint">or</span>
                    <input type="password" name="password" class="form-control" placeholder="Your password" style="max-width: 200px; margin: 0;" autocomplete="current-password">
                    <button type="submit" name="disable" value="1" class="btn-danger" style="padding: 9px 16px;">Switch off</button>
                </form>
            <?php else: ?>
                <p style="margin-bottom: 16px;">Protect your admin panel: even if someone learns your password, they can't log in without your phone.</p>
                <ol class="steps">
                    <li>Install a free authenticator app on your phone: <strong>Google Authenticator</strong>, <strong>Microsoft Authenticator</strong> or <strong>Authy</strong>.</li>
                    <li>In the app, tap <strong>+</strong> and scan this QR code:<br>
                        <div class="qr-box" style="margin-top: 10px;"><div id="qrcode"></div></div>
                        <p class="form-hint" style="margin-top: 8px;">Can't scan? Choose "Enter a setup key" and type:</p>
                        <div class="secret"><?= Security::escape(trim(chunk_split($secret, 4, ' '))) ?></div>
                    </li>
                    <li>Type the 6-digit code the app shows:
                        <form method="POST" class="actions" style="margin-top: 10px;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                            <input type="text" name="code" class="form-control code-input" inputmode="numeric" maxlength="6" placeholder="123456" required autocomplete="one-time-code">
                            <button type="submit" name="enable" value="1" class="btn-save"><i class="fas fa-shield-alt"></i> Switch on</button>
                        </form>
                    </li>
                </ol>
                <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
                <script>
                    try { new QRCode(document.getElementById('qrcode'), { text: <?= json_encode($uri, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>, width: 180, height: 180 }); }
                    catch (e) { document.getElementById('qrcode').textContent = 'QR code could not load - use the setup key below.'; }
                </script>
            <?php endif; ?>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
