<?php
// admin/activity.php - who logged in and what was changed in admin
require_once 'includes/auth_check.php';
require_once '../app/Helpers/Settings.php';

$db = (new Database())->getConnection();
require_once '../app/Helpers/Rbac.php';
Rbac::requirePermission($db, 'security', 'view');
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    if (isset($_POST['clean_old'])) {
        // Only Super Admin (role_id = 1) may prune protected audit records
        if (Rbac::currentRoleId($db) !== 1) {
            Security::logEvent($db, 'audit_delete_blocked', 'high', 'Non-Super-Admin attempted to purge audit logs');
            $message = "<div class='alert alert-error'>Only Super Administrators can purge historical audit records.</div>";
        } else {
            $n = $db->exec("DELETE FROM tp_activity WHERE created_at < NOW() - INTERVAL 90 DAY");
            Security::logEvent($db, 'audit_purged', 'high', "Super Admin purged {$n} audit entries older than 90 days");
            $message = "<div class='alert alert-success'>Removed $n entries older than 90 days.</div>";
        }
    } elseif (isset($_POST['save_alert'])) {
        Rbac::requirePermission($db, 'security', 'edit');
        Settings::set($db, 'login_alert', isset($_POST['login_alert']) ? '1' : '0');
        $message = "<div class='alert alert-success'>Saved.</div>";
    }
}
$filter = $_GET['f'] ?? 'all';
$where = $filter === 'logins' ? "WHERE action LIKE 'login%'" : ($filter === 'failed' ? "WHERE action = 'login failed'" : '');
$rows = $db->query("SELECT * FROM tp_activity $where ORDER BY id DESC LIMIT 300")->fetchAll();
$failed24 = (int)$db->query("SELECT COUNT(*) FROM tp_activity WHERE action = 'login failed' AND created_at > NOW() - INTERVAL 1 DAY")->fetchColumn();
$lastLogins = $db->query("SELECT created_at, ip FROM tp_activity WHERE action = 'login' ORDER BY id DESC LIMIT 2")->fetchAll();
$csrf_token = Security::generateCSRF();
$pageTitle = 'Activity Log';
$activePage = 'activity.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-history"></i> Activity Log</h3>
            <div>
                <?php foreach (['all' => 'Everything', 'logins' => 'Logins', 'failed' => 'Failed logins'] as $k => $l): ?><a href="activity.php?f=<?= $k ?>" class="btn btn-sm <?= $filter === $k ? 'btn-primary' : 'btn-light' ?>"><?= $l ?></a> <?php endforeach; ?>
            </div>
        </header>
        <div class="content-area">
            <?= $message ?>
            <?php if ($failed24 >= 5): ?><div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?= $failed24 ?> failed login attempts in the last 24 hours. If that wasn't you, use a strong password and turn on <a href="two_step.php">Two-Step Login</a>.</div><?php endif; ?>
            <div class="form-card" style="max-width: none; display: flex; gap: 20px; flex-wrap: wrap; align-items: center; justify-content: space-between;">
                <form method="POST" style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <label style="font-weight: 600;"><input type="checkbox" name="login_alert" value="1" <?= Settings::get($db, 'login_alert', '1') === '1' ? 'checked' : '' ?>> Email me every time someone logs in</label>
                    <button class="btn btn-light btn-sm" name="save_alert" value="1">Save</button>
                </form>
                <div style="font-size: .9rem; color: var(--text-secondary);">
                    <?php if (isset($lastLogins[1])): ?>Previous login: <strong><?= date('M d, Y H:i', strtotime($lastLogins[1]['created_at'])) ?></strong> from <?= Security::escape($lastLogins[1]['ip']) ?><?php endif; ?>
                </div>
                <form method="POST" onsubmit="return confirm('Remove entries older than 90 days?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button class="btn btn-light btn-sm" name="clean_old" value="1"><i class="fas fa-broom"></i> Clean old entries</button></form>
            </div>
            <div class="data-card">
                <table>
                    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th><th>IP address</th></tr></thead>
                    <tbody>
                    <?php if (!$rows): ?><tr><td colspan="5" class="empty-row">Nothing recorded yet. Every login and every change in admin will appear here.</td></tr><?php endif; ?>
                    <?php foreach ($rows as $r): $bad = $r['action'] === 'login failed'; $login = str_starts_with($r['action'], 'login'); ?>
                        <tr>
                            <td style="white-space: nowrap;"><?= date('M d, H:i', strtotime($r['created_at'])) ?></td>
                            <td><?= Security::escape($r['username'] ?: '—') ?></td>
                            <td><span class="badge <?= $bad ? 'badge-danger' : ($login ? 'badge-success' : 'badge-muted') ?>"><?= Security::escape($r['action']) ?></span></td>
                            <td><small><?= Security::escape($r['details']) ?></small></td>
                            <td><small><?= Security::escape($r['ip']) ?></small></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
