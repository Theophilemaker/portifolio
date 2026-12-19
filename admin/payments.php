<?php
// admin/payments.php - MTN MoMo / Airtel Money numbers used on invoices and in the client portal
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('finance');
require_once '../app/Helpers/Settings.php';
require_once '../app/Helpers/Qr.php';

$db = (new Database())->getConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $errors = [];
        foreach (['momo_mtn' => 'MTN', 'momo_airtel' => 'Airtel'] as $k => $label) {
            $num = preg_replace('/[^0-9+ ]/', '', trim($_POST[$k] ?? ''));
            if ($num !== '' && strlen(preg_replace('/\D/', '', $num)) < 9) $errors[] = "The $label number looks too short.";
            Settings::set($db, $k, $num);
        }
        Settings::set($db, 'momo_name', mb_substr(trim($_POST['momo_name'] ?? ''), 0, 60));
        foreach (['momo_mtn_ussd', 'momo_airtel_ussd'] as $k) {
            $code = preg_replace('/[^0-9*#{}a-z]/', '', trim($_POST[$k] ?? ''));
            if ($code === '' || strpos($code, '{number}') === false || strpos($code, '{amount}') === false) $code = Settings::$defaults[$k];
            Settings::set($db, $k, $code);
        }
        $message = $errors ? "<div class='alert alert-error'>" . implode('<br>', $errors) . "</div>" : "<div class='alert alert-success'>Saved. Unpaid invoices now show a \"Pay now\" box with QR codes.</div>";
    }
}

$s = Settings::all($db);
$csrf_token = Security::generateCSRF();
$pageTitle = 'Mobile Money';
$activePage = 'payments.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar"><h3><i class="fas fa-mobile-alt"></i> Mobile Money Payments</h3></header>
        <div class="content-area">
            <?= $message ?>
            <div class="form-card">
                <p class="form-hint" style="margin-bottom: 16px;">Your numbers appear on <strong>unpaid invoices in RWF</strong> (PDF and client portal) with a QR code. When the client scans it with a phone camera, the phone opens the dialer with the payment code and the exact amount ready. They only enter their PIN. Leave a number empty to hide that network.</p>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <div class="form-group"><label>Name registered on the Mobile Money account</label>
                        <input type="text" name="momo_name" class="form-control" maxlength="60" value="<?= Security::escape($s['momo_name']) ?>" placeholder="e.g. Theophile Niragire"><p class="form-hint">Clients see this name to check they pay the right person.</p></div>
                    <div class="form-row">
                        <div class="form-group"><label>MTN MoMo number</label><input type="tel" name="momo_mtn" class="form-control" value="<?= Security::escape($s['momo_mtn']) ?>" placeholder="078..."></div>
                        <div class="form-group"><label>Airtel Money number</label><input type="tel" name="momo_airtel" class="form-control" value="<?= Security::escape($s['momo_airtel']) ?>" placeholder="073..."></div>
                    </div>
                    <details style="margin-bottom: 16px;">
                        <summary style="cursor: pointer; color: var(--primary-blue); font-weight: 600;">Advanced: payment codes (USSD)</summary>
                        <p class="form-hint" style="margin: 10px 0;">The code dialled when paying. <code>{number}</code> and <code>{amount}</code> are filled in automatically. The default <code>*182*1*1*{number}*{amount}#</code> is MTN Rwanda's "send money" shortcut. Dial it once yourself with a small amount to check it works on your network; if your provider uses another menu, change it here.</p>
                        <div class="form-row">
                            <div class="form-group"><label>MTN code</label><input type="text" name="momo_mtn_ussd" class="form-control" value="<?= Security::escape($s['momo_mtn_ussd']) ?>"></div>
                            <div class="form-group"><label>Airtel code</label><input type="text" name="momo_airtel_ussd" class="form-control" value="<?= Security::escape($s['momo_airtel_ussd']) ?>"></div>
                        </div>
                    </details>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save</button>
                </form>
            </div>

            <?php $preview = array_filter(['mtn' => 'MTN MoMo', 'airtel' => 'Airtel Money'], fn($k) => trim((string)$s['momo_' . $k]) !== '', ARRAY_FILTER_USE_KEY); ?>
            <?php if ($preview): ?>
            <div class="form-card">
                <h4 style="color: var(--primary-navy); margin-bottom: 10px;">Test it with your phone (example: 100 RWF)</h4>
                <div style="display: flex; gap: 24px; flex-wrap: wrap;">
                    <?php foreach ($preview as $k => $label): $u = Settings::momoUssd($db, $k, 100); ?>
                        <div style="text-align: center;">
                            <?= Qr::svg('tel:' . str_replace('#', '%23', $u), 4) ?>
                            <div style="font-weight: 700; margin-top: 6px;"><?= $label ?></div>
                            <code style="font-size: .8rem;"><?= Security::escape($u) ?></code>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="form-hint" style="margin-top: 12px;">Scanning only opens the dialer – nothing is paid until you press call and enter your PIN.</p>
            </div>
            <?php endif; ?>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
