<?php
// admin/finance.php - income (paid invoices) vs expenses, month by month
require_once 'includes/auth_check.php';
require_once '../app/Helpers/InvoicePdf.php';

$db = (new Database())->getConnection();
require_once '../app/Helpers/Rbac.php';
Rbac::requirePermission($db, 'finance', 'view');
if ($_SERVER['REQUEST_METHOD'] === 'POST') Rbac::requirePermission($db, 'finance', 'edit');
$message = '';
$cats = ['Hosting & domain', 'Internet & data', 'Equipment', 'Software & tools', 'Transport', 'Training & courses', 'Marketing', 'Other'];
$year = max(2000, min((int)date('Y') + 1, (int)($_GET['year'] ?? date('Y'))));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_expenses WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Expense deleted.</div>";
    } else {
        $amount = (float)str_replace([',', ' '], '', $_POST['amount'] ?? 0);
        $date = strtotime($_POST['spent_on'] ?? '') ?: time();
        $cat = in_array($_POST['category'] ?? '', $cats, true) ? $_POST['category'] : 'Other';
        if ($amount <= 0) $message = "<div class='alert alert-error'>Enter an amount above 0.</div>";
        else {
            $db->prepare("INSERT INTO tp_expenses (spent_on, category, description, amount, currency) VALUES (?, ?, ?, ?, 'RWF')")
               ->execute([date('Y-m-d', $date), $cat, mb_substr(trim($_POST['description'] ?? ''), 0, 255), $amount]);
            $message = "<div class='alert alert-success'>Expense added.</div>";
        }
    }
}

// Income: paid invoices (by the day they were paid). Only RWF is added up; other currencies are listed apart.
$income = array_fill(1, 12, 0.0); $expense = array_fill(1, 12, 0.0); $other = [];
foreach ($db->query("SELECT i.*, b.full_name FROM tp_invoices i LEFT JOIN tp_bookings b ON b.id = i.booking_id WHERE i.status = 'paid'")->fetchAll() as $inv) {
    $d = $inv['paid_at'] ?: $inv['issue_date'];
    if (!$d || (int)date('Y', strtotime($d)) !== $year) continue;
    $total = InvoicePdf::total($inv);
    if ($inv['currency'] === 'RWF') $income[(int)date('n', strtotime($d))] += $total;
    else $other[$inv['currency']] = ($other[$inv['currency']] ?? 0) + $total;
}
$ex = $db->prepare("SELECT * FROM tp_expenses WHERE YEAR(spent_on) = ? ORDER BY spent_on DESC, id DESC");
$ex->execute([$year]);
$expenses = $ex->fetchAll();
$byCat = [];
foreach ($expenses as $e) { $expense[(int)date('n', strtotime($e['spent_on']))] += (float)$e['amount']; $byCat[$e['category']] = ($byCat[$e['category']] ?? 0) + (float)$e['amount']; }
arsort($byCat);
$unpaid = 0;
foreach ($db->query("SELECT * FROM tp_invoices WHERE status <> 'paid' AND currency = 'RWF'")->fetchAll() as $inv) $unpaid += InvoicePdf::total($inv);

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="income-expenses-' . $year . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['Month', 'Income (RWF)', 'Expenses (RWF)', 'Profit (RWF)']);
    for ($m = 1; $m <= 12; $m++) fputcsv($o, [date('F', mktime(0, 0, 0, $m, 1)) . " $year", round($income[$m]), round($expense[$m]), round($income[$m] - $expense[$m])]);
    fputcsv($o, []); fputcsv($o, ['Date', 'Category', 'Description', 'Amount (RWF)']);
    foreach ($expenses as $e) fputcsv($o, [$e['spent_on'], $e['category'], preg_match('/^[=+\-@]/', (string)$e['description']) ? "'" . $e['description'] : $e['description'], $e['amount']]);
    exit;
}

$totIn = array_sum($income); $totEx = array_sum($expense); $profit = $totIn - $totEx;
$max = max(1, max($income), max($expense));
$f = fn($n) => number_format(round($n));
$csrf_token = Security::generateCSRF();
$pageTitle = 'Income & Expenses';
$activePage = 'finance.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .fin-tiles { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 18px; }
        .fin-tile { background: var(--card-bg); border: 1px solid var(--border); border-radius: 12px; padding: 16px; }
        .fin-tile small { color: var(--text-secondary); font-weight: 600; text-transform: uppercase; font-size: .72rem; letter-spacing: .05em; }
        .fin-tile strong { display: block; font-size: 1.45rem; margin-top: 4px; color: var(--primary-navy); font-variant-numeric: tabular-nums; }
        .fin-tile.pos strong { color: #15803d; } .fin-tile.neg strong { color: #b91c1c; }
        .fin-chart { display: grid; grid-template-columns: repeat(12, 1fr); gap: 8px; align-items: end; height: 220px; padding: 10px 4px 0; border-bottom: 1px solid var(--border); }
        .fin-month { display: flex; gap: 2px; align-items: flex-end; justify-content: center; height: 100%; position: relative; }
        .fin-bar { width: 42%; max-width: 18px; border-radius: 4px 4px 0 0; min-height: 0; }
        .fin-bar.in { background: #2563eb; } .fin-bar.ex { background: #d97706; }
        .fin-month:hover .fin-bar { filter: brightness(1.15); }
        .fin-labels { display: grid; grid-template-columns: repeat(12, 1fr); gap: 8px; text-align: center; font-size: .75rem; color: var(--text-secondary); padding-top: 6px; }
        .fin-legend { display: flex; gap: 18px; font-size: .85rem; margin: 6px 0 10px; color: var(--text-main); }
        .fin-legend i { display: inline-block; width: 12px; height: 12px; border-radius: 3px; margin-right: 6px; vertical-align: -1px; }
        .fin-tip { position: absolute; bottom: 100%; left: 50%; transform: translateX(-50%); background: #0f172a; color: #fff; font-size: .75rem; padding: 6px 8px; border-radius: 6px; white-space: nowrap; display: none; z-index: 2; }
        .fin-month:hover .fin-tip, .fin-month:focus .fin-tip { display: block; }
        @media (max-width: 900px) { .fin-tiles { grid-template-columns: 1fr 1fr; } }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-chart-bar"></i> Income &amp; Expenses</h3>
            <div style="display: flex; gap: 8px; align-items: center;">
                <a href="finance.php?year=<?= $year - 1 ?>" class="btn btn-light btn-sm"><i class="fas fa-chevron-left"></i></a><strong><?= $year ?></strong><a href="finance.php?year=<?= $year + 1 ?>" class="btn btn-light btn-sm"><i class="fas fa-chevron-right"></i></a>
                <a href="finance.php?year=<?= $year ?>&amp;export=1" class="btn btn-light btn-sm"><i class="fas fa-file-csv"></i> Export</a>
            </div>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="fin-tiles">
                <div class="fin-tile"><small>Income <?= $year ?></small><strong><?= $f($totIn) ?> RWF</strong></div>
                <div class="fin-tile"><small>Expenses <?= $year ?></small><strong><?= $f($totEx) ?> RWF</strong></div>
                <div class="fin-tile <?= $profit >= 0 ? 'pos' : 'neg' ?>"><small>Profit <?= $year ?></small><strong><?= $f($profit) ?> RWF</strong></div>
                <div class="fin-tile"><small>Unpaid invoices (all)</small><strong><?= $f($unpaid) ?> RWF</strong></div>
            </div>
            <div class="data-card">
                <h4 style="color: var(--primary-navy);">Month by month</h4>
                <div class="fin-legend"><span><i style="background: #2563eb;"></i>Income (paid invoices)</span><span><i style="background: #d97706;"></i>Expenses</span></div>
                <div class="fin-chart" role="img" aria-label="Income and expenses per month in <?= $year ?>">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <div class="fin-month" tabindex="0">
                            <span class="fin-bar in" style="height: <?= round($income[$m] / $max * 100, 1) ?>%"></span>
                            <span class="fin-bar ex" style="height: <?= round($expense[$m] / $max * 100, 1) ?>%"></span>
                            <span class="fin-tip"><?= date('M', mktime(0, 0, 0, $m, 1)) ?>: +<?= $f($income[$m]) ?> / -<?= $f($expense[$m]) ?> = <?= $f($income[$m] - $expense[$m]) ?></span>
                        </div>
                    <?php endfor; ?>
                </div>
                <div class="fin-labels"><?php for ($m = 1; $m <= 12; $m++): ?><span><?= date('M', mktime(0, 0, 0, $m, 1)) ?></span><?php endfor; ?></div>
                <details style="margin-top: 12px;"><summary style="cursor: pointer; color: var(--primary-blue);">Show as a table</summary>
                    <table style="margin-top: 8px;"><thead><tr><th>Month</th><th>Income</th><th>Expenses</th><th>Profit</th></tr></thead><tbody>
                    <?php for ($m = 1; $m <= 12; $m++): ?><tr><td><?= date('F', mktime(0, 0, 0, $m, 1)) ?></td><td><?= $f($income[$m]) ?></td><td><?= $f($expense[$m]) ?></td><td><?= $f($income[$m] - $expense[$m]) ?></td></tr><?php endfor; ?>
                    </tbody></table></details>
                <?php if ($other): ?><p class="form-hint" style="margin-top: 10px;">Also paid in other currencies (not in the chart): <?= implode(', ', array_map(fn($c, $v) => $f($v) . " $c", array_keys($other), $other)) ?>.</p><?php endif; ?>
                <p class="form-hint">Income comes from invoices marked <strong>Paid</strong> in Bookings → Invoice.</p>
            </div>

            <div class="content-area split" style="padding: 0;">
                <div class="form-card">
                    <h4 style="color: var(--primary-navy); margin-bottom: 12px;">Add an expense</h4>
                    <form method="POST" action="finance.php?year=<?= $year ?>">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <div class="form-row">
                            <div class="form-group"><label>Date</label><input type="date" name="spent_on" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                            <div class="form-group"><label>Amount (RWF)</label><input type="number" name="amount" class="form-control" min="1" step="any" required></div>
                        </div>
                        <div class="form-group"><label>Category</label><select name="category" class="form-control"><?php foreach ($cats as $c): ?><option><?= $c ?></option><?php endforeach; ?></select></div>
                        <div class="form-group"><label>Description</label><input type="text" name="description" class="form-control" maxlength="255" placeholder="e.g. Domain renewal"></div>
                        <button class="btn-save" name="add_expense" value="1"><i class="fas fa-plus"></i> Add</button>
                    </form>
                    <?php if ($byCat): ?>
                        <h4 style="color: var(--primary-navy); margin: 20px 0 8px;">Where the money went</h4>
                        <?php foreach ($byCat as $c => $v): ?>
                            <div style="margin-bottom: 8px;"><div style="display: flex; justify-content: space-between; font-size: .88rem;"><span><?= Security::escape($c) ?></span><strong><?= $f($v) ?></strong></div>
                                <div style="height: 8px; background: var(--border); border-radius: 4px;"><div style="height: 100%; width: <?= round($v / max(1, $totEx) * 100) ?>%; background: #d97706; border-radius: 4px;"></div></div></div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <div class="data-card" style="flex: 1;">
                    <h4 style="color: var(--primary-navy); margin-bottom: 8px;">Expenses in <?= $year ?></h4>
                    <table>
                        <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Amount</th><th></th></tr></thead>
                        <tbody>
                        <?php if (!$expenses): ?><tr><td colspan="5" class="empty-row">No expenses recorded for <?= $year ?>.</td></tr><?php endif; ?>
                        <?php foreach ($expenses as $e): ?>
                            <tr><td><?= date('M d', strtotime($e['spent_on'])) ?></td><td><?= Security::escape($e['category']) ?></td><td><?= Security::escape($e['description']) ?></td><td style="white-space: nowrap;"><?= $f($e['amount']) ?></td>
                                <td><form method="POST" onsubmit="return confirm('Delete?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$e['id'] ?>"><button class="btn-danger btn-sm"><i class="fas fa-trash"></i></button></form></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
