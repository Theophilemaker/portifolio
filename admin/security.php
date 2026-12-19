<?php
// admin/security.php - Administrator Security Monitoring Center
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('security');

$db = (new Database())->getConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    if (($_POST['action'] ?? '') === 'clear_lockouts') {
        $db->exec("DELETE FROM tp_login_attempts");
        Security::logEvent($db, 'lockout_cleared', 'medium', 'Administrator cleared active login lockouts');
        $message = "<div class='alert alert-success'><i class='fas fa-unlock'></i> Active login lockouts cleared.</div>";
    }
}

$safeCount = function ($sql) use ($db) {
    try { return (int)$db->query($sql)->fetchColumn(); } catch (Throwable $e) { return 0; }
};

$failed24h  = $safeCount("SELECT COUNT(*) FROM tp_security_events WHERE event_type = 'login_failed' AND created_at > (NOW() - INTERVAL 24 HOUR)");
$lockouts   = $safeCount("SELECT COUNT(*) FROM tp_security_events WHERE event_type = 'account_lockout' AND created_at > (NOW() - INTERVAL 24 HOUR)");
$highAlerts = $safeCount("SELECT COUNT(*) FROM tp_security_events WHERE severity IN ('high','critical') AND created_at > (NOW() - INTERVAL 7 DAY)");
$adminOk    = $safeCount("SELECT COUNT(*) FROM tp_security_events WHERE event_type = 'login_success' AND created_at > (NOW() - INTERVAL 7 DAY)");

$sevFilter = trim((string)($_GET['severity'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));
$where = [];
$params = [];
if (in_array($sevFilter, ['info', 'low', 'medium', 'high', 'critical'], true)) {
    $where[] = 'severity = ?';
    $params[] = $sevFilter;
}
if ($q !== '') {
    $where[] = '(event_type LIKE ? OR username LIKE ? OR message LIKE ? OR ip_address LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$events = [];
try {
    $sql = "SELECT * FROM tp_security_events" . ($where ? " WHERE " . implode(' AND ', $where) : '') . " ORDER BY id DESC LIMIT 150";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll();
} catch (Throwable $e) {}

$activeLocks = [];
try {
    $activeLocks = $db->query("SELECT ip_address, username, COUNT(*) AS attempts, MAX(attempted_at) AS last_try
                               FROM tp_login_attempts WHERE attempted_at > (NOW() - INTERVAL 15 MINUTE)
                               GROUP BY ip_address, username ORDER BY last_try DESC")->fetchAll();
} catch (Throwable $e) {}

$csrf = Security::generateCSRF();
$pageTitle = 'Security Center';
$activePage = 'security.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-shield-alt"></i> Security Monitoring Center</h3>
        <div class="quick-links">
            <a href="two_step.php" class="btn btn-light btn-sm"><i class="fas fa-mobile-alt"></i> 2FA Settings</a>
            <a href="password.php" class="btn btn-light btn-sm"><i class="fas fa-key"></i> Change Password</a>
            <a href="activity.php" class="btn btn-light btn-sm"><i class="fas fa-history"></i> Audit Log</a>
        </div>
    </header>

    <?= $message ?>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon red"><i class="fas fa-exclamation-triangle"></i></div>
            <div class="stat-info"><h4>Failed Logins (24h)</h4><h2><?= $failed24h ?></h2></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon orange"><i class="fas fa-lock"></i></div>
            <div class="stat-info"><h4>Account Lockouts (24h)</h4><h2><?= $lockouts ?></h2></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon purple"><i class="fas fa-bell"></i></div>
            <div class="stat-info"><h4>High/Critical (7d)</h4><h2><?= $highAlerts ?></h2></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green"><i class="fas fa-user-check"></i></div>
            <div class="stat-info"><h4>Admin Logins (7d)</h4><h2><?= $adminOk ?></h2></div>
        </div>
    </div>

    <!-- Active Lockouts -->
    <div class="data-card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
            <h3 style="margin:0;"><i class="fas fa-user-lock"></i> Active Lockout Watch (Last 15 min)</h3>
            <?php if ($activeLocks): ?>
            <form method="POST" onsubmit="return confirm('Clear all temporary login attempt counters?');">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="clear_lockouts">
                <button type="submit" class="btn btn-light btn-sm"><i class="fas fa-unlock"></i> Clear Attempts</button>
            </form>
            <?php endif; ?>
        </div>
        <?php if (!$activeLocks): ?>
            <p class="form-hint">No active failed-login bursts in the last 15 minutes.</p>
        <?php else: ?>
        <table>
            <thead><tr><th>IP Address</th><th>Username</th><th>Attempts</th><th>Last Attempt</th></tr></thead>
            <tbody>
            <?php foreach ($activeLocks as $lk): ?>
                <tr>
                    <td><code><?= Security::escape($lk['ip_address']) ?></code></td>
                    <td><?= Security::escape($lk['username']) ?></td>
                    <td><span class="badge <?= (int)$lk['attempts'] >= 5 ? 'badge-danger' : 'badge-warning' ?>"><?= (int)$lk['attempts'] ?></span></td>
                    <td><?= Security::escape($lk['last_try']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- Searchable Event Log -->
    <div class="data-card">
        <div class="table-controls">
            <h3 style="margin:0;"><i class="fas fa-stream"></i> Security Event Logs</h3>
            <form method="GET" class="search-form">
                <select name="severity" class="form-control">
                    <option value="">All Severities</option>
                    <?php foreach (['info', 'low', 'medium', 'high', 'critical'] as $sv): ?>
                        <option value="<?= $sv ?>" <?= $sevFilter === $sv ? 'selected' : '' ?>><?= ucfirst($sv) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="q" class="form-control" placeholder="Search IP, event, user..." value="<?= Security::escape($q) ?>">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            </form>
        </div>
        <table>
            <thead><tr><th>Time</th><th>Severity</th><th>Event</th><th>User</th><th>IP</th><th>Details</th></tr></thead>
            <tbody>
            <?php if (!$events): ?>
                <tr><td colspan="6" class="empty-row">No security events recorded yet.</td></tr>
            <?php else: foreach ($events as $ev):
                $bClass = match ($ev['severity']) {
                    'critical', 'high' => 'badge-danger',
                    'medium'           => 'badge-warning',
                    default            => 'badge-muted',
                };
            ?>
                <tr>
                    <td><small><?= Security::escape($ev['created_at']) ?></small></td>
                    <td><span class="badge <?= $bClass ?>"><?= Security::escape(strtoupper($ev['severity'])) ?></span></td>
                    <td><strong><?= Security::escape($ev['event_type']) ?></strong></td>
                    <td><?= Security::escape($ev['username'] ?? '—') ?></td>
                    <td><code><?= Security::escape($ev['ip_address'] ?? '') ?></code></td>
                    <td><?= Security::escape($ev['message'] ?? '') ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
