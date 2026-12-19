<?php
// admin/quotes.php - quote requests from the price calculator + the calculator's prices
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('finance');
require_once '../app/Helpers/Settings.php';

$db = (new Database())->getConnection();
$message = '';
$statuses = ['new' => ['New', 'badge-warning'], 'contacted' => ['Contacted', 'badge-muted'], 'won' => ['Won', 'badge-success'], 'lost' => ['Lost', 'badge-danger']];

// "Label | 150000" lines <-> arrays
$toLines = fn(array $rows, $key) => implode("\n", array_map(fn($r) => $r['label'] . ' | ' . (0 + $r[$key]), $rows));
$fromLines = function ($text, $key) {
    $out = [];
    foreach (preg_split('/\R/', (string)$text) as $line) {
        if (!preg_match('/^(.+?)\s*\|\s*([\d\s.,]+)\s*$/u', trim($line), $m)) continue;
        $out[] = ['label' => mb_substr(trim($m[1]), 0, 80), $key => (float)str_replace([' ', ','], '', $m[2])];
    }
    return array_slice($out, 0, 20);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_quotes WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Request deleted.</div>";
    } elseif (isset($_POST['status_id'])) {
        $st = array_key_exists($_POST['status'] ?? '', $statuses) ? $_POST['status'] : 'new';
        $db->prepare("UPDATE tp_quotes SET status = ? WHERE id = ?")->execute([$st, (int)$_POST['status_id']]);
        $message = "<div class='alert alert-success'>Status updated.</div>";
    } elseif (isset($_POST['save_pricing'])) {
        $types = $fromLines($_POST['types'] ?? '', 'base');
        $extras = $fromLines($_POST['extras'] ?? '', 'price');
        if (!$types) {
            $message = "<div class='alert alert-error'>Add at least one project type, one per line, like: <code>Business website | 300000</code></div>";
        } else {
            $p = [
                'currency' => preg_replace('/[^A-Z]/', '', strtoupper($_POST['currency'] ?? 'RWF')) ?: 'RWF',
                'per_page' => max(0, (float)str_replace(',', '', $_POST['per_page'] ?? 0)),
                'included_pages' => max(1, min(100, (int)($_POST['included_pages'] ?? 5))),
                'rush_percent' => max(0, min(200, (float)($_POST['rush_percent'] ?? 0))),
                'types' => $types,
                'extras' => $extras,
            ];
            Settings::set($db, 'quote_pricing', json_encode($p, JSON_UNESCAPED_UNICODE));
            $message = "<div class='alert alert-success'>Prices saved. The calculator on the homepage uses them now.</div>";
        }
    } elseif (isset($_POST['reset_pricing'])) {
        Settings::set($db, 'quote_pricing', '');
        $message = "<div class='alert alert-success'>Prices reset to the defaults.</div>";
    }
}

$filter = array_key_exists($_GET['status'] ?? '', $statuses) ? $_GET['status'] : '';
$stmt = $db->prepare("SELECT * FROM tp_quotes " . ($filter ? "WHERE status = ?" : "") . " ORDER BY id DESC LIMIT 300");
$stmt->execute($filter ? [$filter] : []);
$quotes = $stmt->fetchAll();
$counts = array_column($db->query("SELECT status, COUNT(*) n FROM tp_quotes GROUP BY status")->fetchAll(), 'n', 'status');
$pricing = Settings::pricing($db);
$csrf_token = Security::generateCSRF();

$pageTitle = 'Quote Requests';
$activePage = 'quotes.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .quote-row td { vertical-align: top; }
        .quote-details { white-space: pre-wrap; max-width: 420px; font-size: .88rem; color: var(--text-main); }
        .filter-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
        .filter-tabs a { padding: 6px 14px; border-radius: 20px; border: 1px solid var(--border); text-decoration: none; color: var(--text-main); font-size: .88rem; }
        .filter-tabs a.on { background: var(--primary-blue); color: #fff; border-color: var(--primary-blue); }
        .money { font-weight: 700; white-space: nowrap; }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-calculator"></i> Quote Requests</h3>
            <a href="#pricing" class="btn btn-light btn-sm"><i class="fas fa-tags"></i> Edit calculator prices</a>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="filter-tabs">
                <a href="quotes.php" class="<?= $filter === '' ? 'on' : '' ?>">All (<?= array_sum($counts) ?>)</a>
                <?php foreach ($statuses as $k => [$label]): ?><a href="quotes.php?status=<?= $k ?>" class="<?= $filter === $k ? 'on' : '' ?>"><?= $label ?> (<?= (int)($counts[$k] ?? 0) ?>)</a><?php endforeach; ?>
            </div>
            <div class="data-card">
                <table>
                    <thead><tr><th>Client</th><th>Project</th><th>Estimate</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$quotes): ?><tr><td colspan="5" class="empty-row">No quote requests yet. They arrive from the price calculator on your homepage.</td></tr><?php endif; ?>
                    <?php foreach ($quotes as $q):
                        $wa = preg_replace('/\D/', '', (string)$q['phone']);
                        if (strlen($wa) === 10 && $wa[0] === '0') $wa = '250' . substr($wa, 1); // Rwandan number 07... -> 2507...
                    ?>
                        <tr class="quote-row">
                            <td><strong><?= Security::escape($q['name']) ?></strong><br><small><?= Security::escape($q['email']) ?><?= $q['phone'] ? '<br>' . Security::escape($q['phone']) : '' ?></small><br><small style="color: var(--text-secondary, #63758b);"><?= date('M d, Y H:i', strtotime($q['created_at'])) ?></small></td>
                            <td>
                                <strong><?= Security::escape($q['project_type']) ?></strong> · <?= (int)$q['pages'] ?> pages<br>
                                <?php if ($q['extras']): ?><small>Extras: <?= Security::escape($q['extras']) ?></small><br><?php endif; ?>
                                <small>Timeline: <?= Security::escape($q['timeline']) ?><?= $q['budget'] ? ' · Budget: ' . Security::escape($q['budget']) : '' ?></small>
                                <details style="margin-top: 6px;"><summary style="cursor: pointer; color: var(--primary-blue);">Description</summary><div class="quote-details"><?= Security::escape($q['details']) ?></div></details>
                            </td>
                            <td class="money"><?= number_format((float)$q['estimate']) ?> <?= Security::escape($q['currency']) ?></td>
                            <td>
                                <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="status_id" value="<?= (int)$q['id'] ?>">
                                    <select name="status" class="status-select" onchange="this.form.submit()">
                                        <?php foreach ($statuses as $k => [$label]): ?><option value="<?= $k ?>" <?= $q['status'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                                    </select></form>
                            </td>
                            <td><div class="actions">
                                <a href="proposal_edit.php?from_quote=<?= (int)$q['id'] ?>" class="btn btn-primary btn-sm" title="Write a proposal from this request"><i class="fas fa-file-signature"></i> Proposal</a>
                                <a href="mailto:<?= Security::escape($q['email']) ?>?subject=<?= rawurlencode('Your quote: ' . $q['project_type']) ?>" class="btn btn-light btn-sm" title="Reply by email"><i class="fas fa-reply"></i></a>
                                <?php if (strlen($wa) >= 9): ?><a href="https://wa.me/<?= $wa ?>" target="_blank" rel="noopener" class="btn btn-light btn-sm" title="WhatsApp"><i class="fab fa-whatsapp"></i></a><?php endif; ?>
                                <form method="POST" onsubmit="return confirm('Delete this request?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$q['id'] ?>"><button class="btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="form-card" id="pricing">
                <h4 class="form-section-title" style="margin-top: 0; border: 0; padding-top: 0;"><i class="fas fa-tags"></i> Price calculator</h4>
                <p class="form-hint" style="margin-bottom: 14px;">Estimate = project type price + extra pages × price per page + chosen extras, then + urgent % if the client wants it fast. Visitors always see that it is only an estimate.</p>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <div class="form-row">
                        <div class="form-group"><label>Currency</label><input type="text" name="currency" class="form-control" maxlength="5" value="<?= Security::escape($pricing['currency']) ?>"></div>
                        <div class="form-group"><label>Pages included in the price</label><input type="number" name="included_pages" class="form-control" min="1" max="100" value="<?= (int)$pricing['included_pages'] ?>"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>Price per extra page / screen</label><input type="number" name="per_page" class="form-control" min="0" step="any" value="<?= 0 + $pricing['per_page'] ?>"></div>
                        <div class="form-group"><label>Urgent delivery (+ %)</label><input type="number" name="rush_percent" class="form-control" min="0" max="200" value="<?= 0 + $pricing['rush_percent'] ?>"></div>
                    </div>
                    <div class="form-group"><label>Project types – one per line: <code>Name | starting price</code></label>
                        <textarea name="types" class="form-control" rows="6"><?= Security::escape($toLines($pricing['types'], 'base')) ?></textarea></div>
                    <div class="form-group"><label>Extras – one per line: <code>Name | price</code></label>
                        <textarea name="extras" class="form-control" rows="6"><?= Security::escape($toLines($pricing['extras'], 'price')) ?></textarea></div>
                    <button type="submit" name="save_pricing" value="1" class="btn-save"><i class="fas fa-save"></i> Save prices</button>
                    <button type="submit" name="reset_pricing" value="1" class="btn btn-light" onclick="return confirm('Go back to the default prices?');">Reset to defaults</button>
                </form>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
