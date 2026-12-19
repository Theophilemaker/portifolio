<?php
// admin/privacy_requests.php - Data Deletion Requests & Email Delivery Logs
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'security', 'view');
$canEdit = Rbac::can($db, 'security', 'edit');
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    Rbac::requirePermission($db, 'security', 'edit');
    $id = (int)($_POST['id'] ?? 0);
    $status = in_array($_POST['status'] ?? '', ['pending', 'in_review', 'completed', 'rejected'], true) ? $_POST['status'] : 'pending';
    $notes = trim((string)($_POST['admin_notes'] ?? ''));
    if ($id > 0) {
        $done = in_array($status, ['completed', 'rejected'], true) ? date('Y-m-d H:i:s') : null;
        $db->prepare("UPDATE tp_data_deletion_requests SET status=?, admin_notes=?, processed_at=COALESCE(processed_at, ?) WHERE id=?")
           ->execute([$status, $notes, $done, $id]);
        Security::logEvent($db, 'privacy_request_updated', 'info', "Updated deletion request #{$id} to {$status}");
        $message = "<div class='alert alert-success'>Request updated!</div>";
    }
}

$reqs = [];
$emails = [];
try { $reqs = $db->query("SELECT * FROM tp_data_deletion_requests ORDER BY id DESC LIMIT 100")->fetchAll(); } catch (Throwable $e) {}
try { $emails = $db->query("SELECT * FROM tp_email_logs ORDER BY id DESC LIMIT 100")->fetchAll(); } catch (Throwable $e) {}

$csrf = Security::generateCSRF();
$pageTitle = 'Privacy & Email Logs';
$activePage = 'privacy_requests.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-user-shield"></i> Privacy Requests &amp; Email Delivery Logs</h3>
        <a href="../public/privacy.php" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-external-link-alt"></i> Public Privacy Center</a>
    </header>
    <?= $message ?>

    <div class="data-card">
        <h3><i class="fas fa-trash-alt"></i> User Data Deletion Requests (<?= count($reqs) ?>)</h3>
        <table>
            <thead><tr><th>Requester</th><th>Scope</th><th>Reason</th><th>Status</th><th>Date</th></tr></thead>
            <tbody>
            <?php if (!$reqs): ?><tr><td colspan="5" class="empty-row">No data deletion requests received.</td></tr>
            <?php else: foreach ($reqs as $r): ?>
                <tr>
                    <td><strong><?= Security::escape($r['full_name']) ?></strong><br><small><?= Security::escape($r['email']) ?></small></td>
                    <td><?= Security::escape(ucwords(str_replace('_', ' ', $r['scope']))) ?></td>
                    <td><?= Security::escape($r['reason'] ?? '—') ?></td>
                    <td>
                        <?php if ($canEdit): ?>
                        <form method="POST" style="display:flex; gap:6px; flex-wrap:wrap;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <select name="status" class="status-select">
                                <?php foreach (['pending', 'in_review', 'completed', 'rejected'] as $st): ?>
                                    <option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $st)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="admin_notes" class="form-control" style="width:150px; margin:0; padding:5px 8px;" placeholder="Notes" value="<?= Security::escape($r['admin_notes'] ?? '') ?>">
                            <button type="submit" class="btn btn-primary btn-sm">Save</button>
                        </form>
                        <?php else: ?>
                            <span class="badge badge-muted"><?= Security::escape($r['status']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><small><?= Security::escape($r['created_at']) ?></small></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <div class="data-card">
        <h3><i class="fas fa-envelope-open-text"></i> Email Notification Delivery Logs (<?= count($emails) ?>)</h3>
        <table>
            <thead><tr><th>Time</th><th>Recipient</th><th>Subject</th><th>Template</th><th>Status</th></tr></thead>
            <tbody>
            <?php if (!$emails): ?><tr><td colspan="5" class="empty-row">No email logs recorded yet.</td></tr>
            <?php else: foreach ($emails as $el): ?>
                <tr>
                    <td><small><?= Security::escape($el['created_at']) ?></small></td>
                    <td><?= Security::escape($el['recipient']) ?></td>
                    <td><?= Security::escape($el['subject']) ?></td>
                    <td><code><?= Security::escape($el['template_key'] ?? '—') ?></code></td>
                    <td><span class="badge <?= $el['status'] === 'sent' ? 'badge-success' : 'badge-warning' ?>"><?= Security::escape($el['status']) ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
