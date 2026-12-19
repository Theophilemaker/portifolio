<?php
// admin/bi.php - Business Intelligence Dashboard & Safe CSV Export Center
// Clearly distinguishes verified paid invoice totals from unverified/estimated records.
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'finance', 'view');

$days = in_array((int)($_GET['days'] ?? 30), [7, 30, 90, 365], true) ? (int)($_GET['days'] ?? 30) : 30;
$scalar = function ($sql, $params = []) use ($db) {
    try { $s = $db->prepare($sql); $s->execute($params); return $s->fetchColumn(); } catch (Throwable $e) { return 0; }
};

// Safe CSV export neutralizing spreadsheet formula injection (=, +, -, @)
if (($_GET['export'] ?? '') === 'csv') {
    $safeCell = function ($v) {
        $s = (string)($v ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) $s = "'" . $s;
        return $s;
    };
    $rows = [];
    try {
        $s = $db->prepare("SELECT invoice_no, currency, status, issue_date, due_date, paid_at FROM tp_invoices WHERE issue_date >= DATE_SUB(CURDATE(), INTERVAL {$days} DAY) ORDER BY issue_date DESC");
        $s->execute();
        $rows = $s->fetchAll(PDO::FETCH_NUM);
    } catch (Throwable $e) {}
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="theophilemaker-invoices-' . $days . 'd.csv"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Invoice No', 'Currency', 'Status', 'Issue Date', 'Due Date', 'Paid At']);
    foreach ($rows as $r) fputcsv($out, array_map($safeCell, $r));
    fclose($out);
    exit;
}

$visits      = (int)$scalar("SELECT COUNT(*) FROM tp_visits WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL {$days} DAY)");
$visitors    = (int)$scalar("SELECT COUNT(DISTINCT visitor_hash) FROM tp_visits WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL {$days} DAY)");
$inquiries   = (int)$scalar("SELECT COUNT(*) FROM tp_contact_messages WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)");
$bookings    = (int)$scalar("SELECT COUNT(*) FROM tp_bookings WHERE created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)");
$activeCli   = (int)$scalar("SELECT COUNT(*) FROM tp_clients WHERE is_active = 1");
$projTotal   = (int)$scalar("SELECT COUNT(*) FROM tp_projects");
$projPub     = (int)$scalar("SELECT COUNT(*) FROM tp_projects WHERE is_published = 1");
$openTickets = (int)$scalar("SELECT COUNT(*) FROM tp_support_tickets WHERE status IN ('open','assigned','in_progress','waiting_client')");
$outstanding = (int)$scalar("SELECT COUNT(*) FROM tp_invoices WHERE status IN ('unpaid','sent','overdue')");
$paidInv     = (int)$scalar("SELECT COUNT(*) FROM tp_invoices WHERE status = 'paid' AND paid_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)");

// Calculate verified paid revenue vs expenses from JSON items (strictly labeled!)
$paidRev = [];
try {
    $ps = $db->query("SELECT items, currency, tax_percent FROM tp_invoices WHERE status = 'paid' AND paid_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)")->fetchAll();
    foreach ($ps as $inv) {
        $sum = 0.0;
        $items = json_decode((string)$inv['items'], true) ?: [];
        foreach ($items as $it) $sum += (float)($it['qty'] ?? 1) * (float)($it['price'] ?? $it['unit_price'] ?? 0);
        $tax = (float)($inv['tax_percent'] ?? 0);
        $tot = $sum * (1 + $tax / 100);
        $c = strtoupper((string)($inv['currency'] ?: 'RWF'));
        $paidRev[$c] = ($paidRev[$c] ?? 0) + $tot;
    }
} catch (Throwable $e) {}

$popularServices = [];
try {
    $popularServices = $db->query("SELECT service, COUNT(*) AS n FROM tp_bookings WHERE service <> '' GROUP BY service ORDER BY n DESC LIMIT 6")->fetchAll();
} catch (Throwable $e) {}

$visitTrend = [];
try {
    $visitTrend = $db->query("SELECT visit_date, COUNT(*) AS n FROM tp_visits WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 14 DAY) GROUP BY visit_date ORDER BY visit_date ASC")->fetchAll();
} catch (Throwable $e) {}
$maxVisit = max(1, ...array_map(fn($r) => (int)$r['n'], $visitTrend ?: [['n' => 1]]));

$pageTitle = 'Business Intelligence';
$activePage = 'bi.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-chart-line"></i> Business Intelligence Dashboard</h3>
        <div class="quick-links">
            <?php foreach ([7 => '7d', 30 => '30d', 90 => '90d', 365 => '1y'] as $d => $lbl): ?>
                <a href="?days=<?= $d ?>" class="btn <?= $days === $d ? 'btn-primary' : 'btn-light' ?> btn-sm"><?= $lbl ?></a>
            <?php endforeach; ?>
            <a href="?days=<?= $days ?>&export=csv" class="btn btn-light btn-sm"><i class="fas fa-file-csv"></i> Export Invoices CSV</a>
        </div>
    </header>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-icon blue"><i class="fas fa-eye"></i></div><div class="stat-info"><h4>Visits (<?= $days ?>d)</h4><h2><?= $visits ?></h2></div></div>
        <div class="stat-card"><div class="stat-icon cyan"><i class="fas fa-users"></i></div><div class="stat-info"><h4>Unique Visitors</h4><h2><?= $visitors ?></h2></div></div>
        <div class="stat-card"><div class="stat-icon purple"><i class="fas fa-envelope"></i></div><div class="stat-info"><h4>Contact Requests</h4><h2><?= $inquiries ?></h2></div></div>
        <div class="stat-card"><div class="stat-icon orange"><i class="fas fa-calendar-check"></i></div><div class="stat-info"><h4>Bookings</h4><h2><?= $bookings ?></h2></div></div>
        <div class="stat-card"><div class="stat-icon green"><i class="fas fa-user-tie"></i></div><div class="stat-info"><h4>Active Clients</h4><h2><?= $activeCli ?></h2></div></div>
        <div class="stat-card"><div class="stat-icon blue"><i class="fas fa-project-diagram"></i></div><div class="stat-info"><h4>Projects (Pub / Total)</h4><h2><?= $projPub ?> / <?= $projTotal ?></h2></div></div>
        <div class="stat-card"><div class="stat-icon red"><i class="fas fa-file-invoice-dollar"></i></div><div class="stat-info"><h4>Outstanding Invoices</h4><h2><?= $outstanding ?></h2></div></div>
        <div class="stat-card"><div class="stat-icon orange"><i class="fas fa-life-ring"></i></div><div class="stat-info"><h4>Open Support Tickets</h4><h2><?= $openTickets ?></h2></div></div>
    </div>

    <div class="dash-grid">
        <div class="data-card">
            <h3><i class="fas fa-coins"></i> Verified Paid Revenue (<?= $days ?>d)</h3>
            <p class="form-hint" style="margin-bottom:12px;">Includes <strong>only</strong> invoices explicitly marked <code>paid</code> (<?= $paidInv ?> invoice<?= $paidInv === 1 ? '' : 's' ?>). Estimates and unpaid quotes are excluded.</p>
            <?php if (!$paidRev): ?><p class="form-hint">No verified paid invoices in this range.</p>
            <?php else: foreach ($paidRev as $curr => $amt): ?>
                <div class="list-item"><strong><?= Security::escape($curr) ?></strong><strong style="color:var(--success);"><?= number_format($amt, 2) ?></strong></div>
            <?php endforeach; endif; ?>
        </div>

        <div class="data-card">
            <h3><i class="fas fa-fire"></i> Popular Services (by Bookings)</h3>
            <?php if (!$popularServices): ?><p class="form-hint">No bookings recorded yet.</p>
            <?php else:
                $maxSvc = max(1, (int)$popularServices[0]['n']);
                foreach ($popularServices as $ps):
                    $pct = (int)round(((int)$ps['n'] / $maxSvc) * 100);
            ?>
                <div style="margin-bottom:10px;">
                    <div style="display:flex; justify-content:space-between; font-size:.86rem;"><span><?= Security::escape($ps['service']) ?></span><strong><?= (int)$ps['n'] ?></strong></div>
                    <div style="height:8px; background:rgba(124,58,237,.12); border-radius:99px; overflow:hidden; margin-top:4px;">
                        <div style="height:100%; width:<?= $pct ?>%; background:linear-gradient(90deg, #7C3AED, #06B6D4);"></div>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <div class="data-card">
        <h3><i class="fas fa-chart-bar"></i> Daily Visit Trend (Last 14 Days)</h3>
        <?php if (!$visitTrend): ?><p class="form-hint">No visit rows recorded in the last 14 days.</p>
        <?php else: ?>
            <div style="display:flex; align-items:end; gap:8px; height:170px; padding:14px 6px 4px; border-bottom:1px solid var(--border); overflow-x:auto;">
                <?php foreach ($visitTrend as $vt):
                    $h = max(6, (int)round(((int)$vt['n'] / $maxVisit) * 130));
                ?>
                <div style="display:flex; flex-direction:column; align-items:center; flex:1; min-width:34px;" title="<?= Security::escape($vt['visit_date']) ?>: <?= (int)$vt['n'] ?> visits">
                    <small style="font-size:.72rem; margin-bottom:4px;"><?= (int)$vt['n'] ?></small>
                    <div style="width:100%; max-width:34px; height:<?= $h ?>px; border-radius:6px 6px 0 0; background:linear-gradient(180deg, #06B6D4, #7C3AED);"></div>
                    <small style="font-size:.66rem; color:var(--text-secondary); margin-top:4px;"><?= date('d/m', strtotime($vt['visit_date'])) ?></small>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
