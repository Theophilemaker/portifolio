<?php
// admin/email_templates.php - Editable Email Notification Templates & Delivery Controls
// SMTP passwords are NEVER displayed or editable here.
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'settings', 'view');
$canEdit = Rbac::can($db, 'settings', 'edit');
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    Rbac::requirePermission($db, 'settings', 'edit');
    $key = preg_replace('/[^a-z0-9_]/', '', (string)($_POST['template_key'] ?? ''));
    $subj = trim((string)($_POST['subject'] ?? ''));
    $body = trim((string)($_POST['body_text'] ?? ''));
    $en   = !empty($_POST['is_enabled']) ? 1 : 0;
    if ($key !== '' && $subj !== '' && $body !== '') {
        $db->prepare("UPDATE tp_email_templates SET subject=?, body_text=?, is_enabled=? WHERE template_key=?")
           ->execute([$subj, $body, $en, $key]);
        Security::logEvent($db, 'config_change', 'info', "Updated email template '{$key}'");
        $message = "<div class='alert alert-success'><i class='fas fa-check'></i> Template <code>" . Security::escape($key) . "</code> saved!</div>";
    }
}

$templates = [];
try { $templates = $db->query("SELECT * FROM tp_email_templates ORDER BY template_key ASC")->fetchAll(); } catch (Throwable $e) {}
$csrf = Security::generateCSRF();
$pageTitle = 'Email Templates';
$activePage = 'email_templates.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-envelope-open"></i> Email Notification Templates</h3>
        <div class="quick-links">
            <a href="privacy_requests.php" class="btn btn-light btn-sm"><i class="fas fa-stream"></i> Delivery Logs</a>
            <a href="settings.php" class="btn btn-light btn-sm"><i class="fas fa-cog"></i> SMTP Settings</a>
        </div>
    </header>
    <?= $message ?>

    <div class="data-card" style="border-left:4px solid var(--primary-blue);">
        <p class="form-hint" style="margin:0;">Available placeholders: <code>{name}</code>, <code>{url}</code>, <code>{service}</code>, <code>{date}</code>, <code>{time}</code>, <code>{status}</code>, <code>{invoice_no}</code>, <code>{amount}</code>, <code>{project}</code>, <code>{ticket_no}</code>, <code>{subject}</code>. SMTP credentials remain strictly protected and are never shown here.</p>
    </div>

    <?php foreach ($templates as $tpl): ?>
    <div class="form-card" style="max-width:100%;">
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="template_key" value="<?= Security::escape($tpl['template_key']) ?>">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:10px;">
                <div>
                    <strong style="font-size:1.05rem;"><?= Security::escape($tpl['label']) ?></strong>
                    <code style="margin-left:8px;"><?= Security::escape($tpl['template_key']) ?></code>
                </div>
                <label style="margin:0; cursor:pointer;">
                    <input type="checkbox" name="is_enabled" value="1" <?= !empty($tpl['is_enabled']) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> Enabled
                </label>
            </div>
            <div class="form-group">
                <label>Subject</label>
                <input type="text" name="subject" class="form-control" required maxlength="220" value="<?= Security::escape($tpl['subject']) ?>" <?= $canEdit ? '' : 'disabled' ?>>
            </div>
            <div class="form-group">
                <label>Message Body (Plain Text)</label>
                <textarea name="body_text" class="form-control" rows="4" required <?= $canEdit ? '' : 'disabled' ?>><?= Security::escape($tpl['body_text']) ?></textarea>
            </div>
            <?php if ($canEdit): ?>
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Save Template</button>
            <?php endif; ?>
        </form>
    </div>
    <?php endforeach; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
