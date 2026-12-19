<?php
// admin/analytics.php - visitor statistics (no outside services)
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('finance');
require_once '../app/Helpers/Analytics.php';

// "AI questions" view lives inside this page as well
if (($_GET['view'] ?? '') === 'questions') {
    require __DIR__ . '/conversations.php';
    exit;
}

$database = new Database();
$db = $database->getConnection();
$reportMsg = '';
if (isset($_POST['send_report']) && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    require_once '../app/Helpers/Cron.php';
    $err = null;
    $reportMsg = Cron::weeklyReport($db, true, $err) ? "<div class='alert alert-success'>Weekly report sent to your alerts email.</div>" : "<div class='alert alert-error'>Report not sent: " . Security::escape($err ?: 'set up Email Alerts in Site Settings first.') . "</div>";
}
Analytics::ensure($db);
$message = '';

// Delete statistics
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset'])) {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $what = $_POST['reset'];
        if ($what === 'all') {
            $db->exec("DELETE FROM tp_visits");
            $db->exec("DELETE FROM tp_events");
            $message = "<div class='alert alert-success'>All statistics were deleted.</div>";
        } elseif (in_array($what, ['30', '90', '365'], true)) {
            $d = (int)$what;
            $db->exec("DELETE FROM tp_visits WHERE visit_date < (CURDATE() - INTERVAL $d DAY)");
            $db->exec("DELETE FROM tp_events WHERE created_at < (NOW() - INTERVAL $d DAY)");
            $message = "<div class='alert alert-success'>Statistics older than $d days were deleted.</div>";
        }
    }
}

$range = (int)($_GET['days'] ?? 30);
if (!in_array($range, [7, 30, 90, 365], true)) $range = 30;
$since = date('Y-m-d', strtotime('-' . ($range - 1) . ' days'));
$sinceTs = $since . ' 00:00:00';

$one = function ($sql, $params = []) use ($db) { $s = $db->prepare($sql); $s->execute($params); return $s->fetchColumn(); };
$all = function ($sql, $params = []) use ($db) { $s = $db->prepare($sql); $s->execute($params); return $s->fetchAll(); };

// Totals for the range
$pageViews   = (int)$one("SELECT COUNT(*) FROM tp_visits WHERE visit_date >= ?", [$since]);
$visitors    = (int)$one("SELECT COUNT(DISTINCT visitor_hash, visit_date) FROM tp_visits WHERE visit_date >= ?", [$since]);
$today       = (int)$one("SELECT COUNT(DISTINCT visitor_hash) FROM tp_visits WHERE visit_date = CURDATE()");
$cvViews     = (int)$one("SELECT COUNT(*) FROM tp_events WHERE event = 'cv_view' AND created_at >= ?", [$sinceTs]);
$cvDownloads = (int)$one("SELECT COUNT(*) FROM tp_events WHERE event = 'cv_download' AND created_at >= ?", [$sinceTs]);
$aiQuestions = (int)$one("SELECT COUNT(*) FROM tp_ai_chats WHERE created_at >= ?", [$sinceTs]);

// Visitors per day (every day in the range, including days with 0)
$perDay = [];
foreach ($all("SELECT visit_date, COUNT(DISTINCT visitor_hash) v, COUNT(*) pv FROM tp_visits WHERE visit_date >= ? GROUP BY visit_date", [$since]) as $r) {
    $perDay[$r['visit_date']] = ['v' => (int)$r['v'], 'pv' => (int)$r['pv']];
}
$days = [];
for ($i = $range - 1; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $days[] = ['date' => $d, 'v' => $perDay[$d]['v'] ?? 0, 'pv' => $perDay[$d]['pv'] ?? 0];
}
// Long ranges: group by week so the chart stays readable
if ($range === 365) {
    $weeks = [];
    foreach ($days as $d) {
        $k = date('o-\WW', strtotime($d['date']));
        if (!isset($weeks[$k])) $weeks[$k] = ['date' => $d['date'], 'v' => 0, 'pv' => 0, 'week' => true];
        $weeks[$k]['v'] += $d['v']; $weeks[$k]['pv'] += $d['pv'];
    }
    $days = array_values($weeks);
}
$maxV = max(1, max(array_column($days, 'v')));
$niceMax = $maxV <= 4 ? 4 : (int)(ceil($maxV / pow(10, floor(log10($maxV)))) * pow(10, floor(log10($maxV))));
if ($niceMax < $maxV) $niceMax = $maxV;
if ($niceMax % 2) $niceMax++; // even top value = whole-number middle line

$topProjects = $all("SELECT ref_id, MAX(label) label, COUNT(*) c FROM tp_events WHERE event = 'project_view' AND created_at >= ? GROUP BY ref_id ORDER BY c DESC LIMIT 10", [$sinceTs]);
$topLabs     = $all("SELECT ref_id, MAX(label) label, SUM(event = 'lab_view') v, SUM(event = 'lab_try') t, SUM(event = 'lab_code') c FROM tp_events WHERE event IN ('lab_view', 'lab_try', 'lab_code') AND created_at >= ? GROUP BY ref_id ORDER BY (SUM(event = 'lab_try') + SUM(event = 'lab_view')) DESC LIMIT 10", [$sinceTs]);
$countries   = $all("SELECT COALESCE(NULLIF(country, ''), 'Unknown') country, COUNT(DISTINCT visitor_hash, visit_date) c FROM tp_visits WHERE visit_date >= ? GROUP BY 1 ORDER BY c DESC LIMIT 12", [$since]);
$referrers   = $all("SELECT referrer, COUNT(*) c FROM tp_visits WHERE visit_date >= ? AND referrer <> '' GROUP BY referrer ORDER BY c DESC LIMIT 8", [$since]);
$direct      = (int)$one("SELECT COUNT(*) FROM tp_visits WHERE visit_date >= ? AND (referrer = '' OR referrer IS NULL)", [$since]);
$pages       = $all("SELECT page, COUNT(*) c FROM tp_visits WHERE visit_date >= ? GROUP BY page ORDER BY c DESC", [$since]);

$csrf_token = Security::generateCSRF();
$pageTitle = 'Visitor Statistics';
$activePage = 'analytics.php';
require __DIR__ . '/includes/header.php';
$fmt = fn($n) => number_format((int)$n);
?>
    <style>
        .range-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
        .range-tabs a { padding: 7px 14px; border-radius: 20px; border: 1px solid var(--border); color: var(--text-secondary); font-weight: 600; font-size: .85rem; background: #fff; }
        .range-tabs a.active { background: var(--primary-blue); border-color: var(--primary-blue); color: #fff; }
        .chart-wrap { position: relative; padding: 10px 0 0 34px; }
        .chart-grid { position: absolute; left: 34px; right: 0; top: 10px; height: 220px; }
        .chart-grid span { position: absolute; left: 0; right: 0; border-top: 1px solid #eef2f7; font-size: .72rem; color: var(--text-secondary); }
        .chart-grid span b { position: absolute; left: -34px; top: -8px; width: 28px; text-align: right; font-weight: 500; }
        .chart-bars { position: relative; height: 220px; display: flex; align-items: flex-end; gap: 2px; border-bottom: 1px solid #cbd5e1; }
        .chart-bar { flex: 1; height: 100%; display: flex; align-items: flex-end; position: relative; cursor: default; }
        .chart-bar i { display: block; width: 100%; max-width: 26px; margin: 0 auto; background: var(--primary-blue); border-radius: 4px 4px 0 0; min-height: 0; transition: opacity .15s; }
        .chart-bar:hover i { opacity: .75; }
        .chart-bar .tip { display: none; position: absolute; bottom: calc(100% + 6px); left: 50%; transform: translateX(-50%); background: var(--primary-navy); color: #fff; padding: 6px 10px; border-radius: 6px; font-size: .78rem; white-space: nowrap; z-index: 5; pointer-events: none; }
        .chart-bar:hover .tip { display: block; }
        .chart-labels { display: flex; gap: 2px; margin-top: 6px; }
        .chart-labels span { flex: 1; text-align: center; font-size: .7rem; color: var(--text-secondary); white-space: nowrap; overflow: visible; }
        .meter-row { display: grid; grid-template-columns: 1fr auto; gap: 4px 12px; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--border); }
        .meter-row:last-child { border-bottom: none; }
        .meter { grid-column: 1 / -1; height: 6px; background: #eef2f7; border-radius: 4px; overflow: hidden; }
        .meter i { display: block; height: 100%; background: var(--primary-blue); border-radius: 4px; }
        .empty-note { color: var(--text-secondary); padding: 14px 0; }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-chart-bar"></i> Visitor Statistics</h3>
            <form method="POST" style="margin-left: auto; margin-right: 10px;"><input type="hidden" name="csrf_token" value="<?= Security::generateCSRF() ?>"><button class="btn btn-light btn-sm" name="send_report" value="1" title="Email me the weekly summary now"><i class="fas fa-paper-plane"></i> Email me the weekly report</button></form>
            <nav class="range-tabs" aria-label="Date range">
                <?php foreach ([7 => '7 days', 30 => '30 days', 90 => '90 days', 365 => '12 months'] as $d => $label): ?>
                    <a href="?days=<?= $d ?>" class="<?= $range === $d ? 'active' : '' ?>"><?= $label ?></a>
                <?php endforeach; ?>
            </nav>
        </header>
        <div class="content-area"><?= $reportMsg ?>
            <?= $message ?>
            <div class="stats-grid">
                <?php foreach ([
                    ['blue',   'fa-user-friends', 'Visitors',          $visitors],
                    ['cyan',   'fa-eye',          'Page views',        $pageViews],
                    ['green',  'fa-calendar-day', 'Visitors today',    $today],
                    ['purple', 'fa-file-alt',     'CV views',          $cvViews],
                    ['orange', 'fa-download',     'CV downloads',      $cvDownloads],
                    ['red',    'fa-robot',        'AI questions',      $aiQuestions, 'analytics.php?view=questions'],
                ] as $card): [$c, $icon, $label, $val] = $card; $link = $card[4] ?? null; ?>
                    <<?= $link ? 'a href="' . $link . '"' : 'div' ?> class="stat-card">
                        <div class="stat-icon <?= $c ?>"><i class="fas <?= $icon ?>"></i></div>
                        <div class="stat-info"><h4><?= $label ?></h4><h2><?= $fmt($val) ?></h2></div>
                    </<?= $link ? 'a' : 'div' ?>>
                <?php endforeach; ?>
            </div>

            <div class="data-card">
                <h3>Visitors per <?= $range === 365 ? 'week' : 'day' ?></h3>
                <?php if ($pageViews === 0): ?>
                    <p class="empty-note">No visits recorded yet. Statistics start from the moment this update is online. Your own visits while logged in as admin are not counted.</p>
                <?php else: ?>
                <div class="chart-wrap" role="img" aria-label="Visitors per <?= $range === 365 ? 'week' : 'day' ?>">
                    <div class="chart-grid">
                        <?php foreach ([1, 0.5, 0] as $f): ?>
                            <span style="top: <?= (1 - $f) * 100 ?>%;"><b><?= $fmt(round($niceMax * $f)) ?></b></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="chart-bars">
                        <?php foreach ($days as $d):
                            $h = $d['v'] > 0 ? max(2, $d['v'] / $niceMax * 100) : 0;
                            $label = !empty($d['week']) ? 'Week of ' . date('M j', strtotime($d['date'])) : date('D, M j', strtotime($d['date']));
                        ?>
                            <div class="chart-bar">
                                <i style="height: <?= round($h, 2) ?>%;"></i>
                                <span class="tip"><?= $label ?>: <strong><?= $fmt($d['v']) ?></strong> visitors · <?= $fmt($d['pv']) ?> page views</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="chart-labels">
                        <?php $every = max(1, (int)ceil(count($days) / 8)); foreach ($days as $i => $d): ?>
                            <span><?= ($i % $every === 0 || $i === count($days) - 1) ? date('M j', strtotime($d['date'])) : '' ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="dash-grid">
                <div class="data-card">
                    <h3><i class="fas fa-project-diagram"></i> Most viewed projects</h3>
                    <?php if (!$topProjects): ?><p class="empty-note">No project has been opened yet (counted when a visitor clicks "Details").</p><?php endif; ?>
                    <?php $maxP = max(1, ...array_map('intval', array_column($topProjects, 'c') ?: [1])); foreach ($topProjects as $p): ?>
                        <div class="meter-row">
                            <span><?= Security::escape($p['label']) ?></span><strong><?= $fmt($p['c']) ?></strong>
                            <div class="meter"><i style="width: <?= round($p['c'] / $maxP * 100) ?>%;"></i></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="data-card">
                    <h3><i class="fas fa-flask"></i> Labs activity</h3>
                    <?php if (!$topLabs): ?><p class="empty-note">No lab activity yet. Opening a lab page, "Try it here" and code clicks are counted.</p><?php endif; ?>
                    <?php $maxL = max(1, ...array_map(fn($r) => (int)$r['v'] + (int)$r['t'], $topLabs ?: [['v' => 1, 't' => 0]])); foreach ($topLabs as $l): ?>
                        <div class="meter-row">
                            <span><?= Security::escape($l['label']) ?></span><strong title="page views · tries · code clicks"><?= $fmt($l['v']) ?> <small style="color: var(--text-secondary); font-weight: 500;">views · <?= $fmt($l['t']) ?> tries · <?= $fmt($l['c']) ?> code</small></strong>
                            <div class="meter"><i style="width: <?= round(((int)$l['v'] + (int)$l['t']) / $maxL * 100) ?>%;"></i></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="data-card">
                    <h3><i class="fas fa-globe-africa"></i> Visitors by country</h3>
                    <?php if (!$countries): ?><p class="empty-note">No visits yet.</p><?php endif; ?>
                    <?php $totalC = max(1, array_sum(array_column($countries, 'c'))); foreach ($countries as $c): ?>
                        <div class="meter-row">
                            <span><?= Security::escape($c['country']) ?></span><strong><?= $fmt($c['c']) ?> <small style="color: var(--text-secondary); font-weight: 500;">(<?= round($c['c'] / $totalC * 100) ?>%)</small></strong>
                            <div class="meter"><i style="width: <?= round($c['c'] / $totalC * 100) ?>%;"></i></div>
                        </div>
                    <?php endforeach; ?>
                    <p class="form-hint" style="margin-top: 10px;">Country is worked out from the visitor's time zone, so no outside service is used.</p>
                </div>
            </div>

            <div class="dash-grid">
                <div class="data-card">
                    <h3><i class="fas fa-link"></i> Where visitors came from</h3>
                    <?php $totalR = max(1, $direct + array_sum(array_column($referrers, 'c'))); ?>
                    <?php if ($pageViews === 0): ?><p class="empty-note">No visits yet.</p><?php else: ?>
                        <div class="meter-row">
                            <span>Direct / typed the address</span><strong><?= $fmt($direct) ?></strong>
                            <div class="meter"><i style="width: <?= round($direct / $totalR * 100) ?>%;"></i></div>
                        </div>
                        <?php foreach ($referrers as $r): ?>
                            <div class="meter-row">
                                <span><?= Security::escape($r['referrer']) ?></span><strong><?= $fmt($r['c']) ?></strong>
                                <div class="meter"><i style="width: <?= round($r['c'] / $totalR * 100) ?>%;"></i></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="data-card">
                    <h3><i class="fas fa-file"></i> Pages</h3>
                    <?php if (!$pages): ?><p class="empty-note">No visits yet.</p><?php endif; ?>
                    <?php foreach ($pages as $p): ?>
                        <div class="meter-row">
                            <span><?= ['labs' => 'Labs page', 'lab' => 'Lab pages', 'project' => 'Project pages', 'articles' => 'Articles list', 'article' => 'Article pages'][$p['page']] ?? 'Home page' ?></span><strong><?= $fmt($p['c']) ?></strong>
                            <div class="meter"><i style="width: <?= round($p['c'] / max(1, $pageViews) * 100) ?>%;"></i></div>
                        </div>
                    <?php endforeach; ?>

                    <h3 class="form-section-title"><i class="fas fa-trash-alt"></i> Delete statistics</h3>
                    <form method="POST" class="actions" onsubmit="return confirm('Delete these statistics? This cannot be undone.');">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <select name="reset" class="form-control" style="width: auto; margin: 0;">
                            <option value="90">Older than 90 days</option>
                            <option value="30">Older than 30 days</option>
                            <option value="365">Older than 1 year</option>
                            <option value="all">Delete ALL statistics</option>
                        </select>
                        <button type="submit" class="btn-danger" style="padding: 9px 16px;"><i class="fas fa-trash"></i> Delete</button>
                    </form>
                    <p class="form-hint" style="margin-top: 8px;">AI chat history is kept separately in <a href="analytics.php?view=questions">AI Chat History</a>.</p>
                </div>
            </div>

            <p class="form-hint"><i class="fas fa-user-shield"></i> Privacy: no names, emails or IP addresses are stored. Each visitor gets an anonymous code that changes every day. Search-engine robots and your own admin visits are not counted.</p>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
