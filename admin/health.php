<?php
// admin/health.php - SEO & health checker: security, content quality, picture sizes and broken links
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('settings');
require_once '../app/Helpers/Settings.php';
require_once '../app/Helpers/Mailer.php';

$db = (new Database())->getConnection();
$q = function ($sql) use ($db) { try { return $db->query($sql)->fetchAll(); } catch (PDOException $e) { return []; } };

// ---- External links (checked one by one from the page, so it never times out) ----
$links = [];
$addLink = function ($url, $where, $edit) use (&$links) { $url = trim((string)$url); if (preg_match('~^https?://~i', $url) && $url !== '#') $links[] = ['url' => $url, 'where' => $where, 'edit' => $edit]; };
foreach ($q("SELECT id, title, live_url, github_url FROM tp_projects") as $r) { $addLink($r['live_url'], 'Project: ' . $r['title'] . ' (live)', 'project_edit.php?id=' . $r['id']); $addLink($r['github_url'], 'Project: ' . $r['title'] . ' (GitHub)', 'project_edit.php?id=' . $r['id']); }
foreach ($q("SELECT id, title, demo_url, github_url FROM tp_labs") as $r) { $addLink($r['demo_url'], 'Lab: ' . $r['title'] . ' (demo)', 'labs.php?edit=' . $r['id']); $addLink($r['github_url'], 'Lab: ' . $r['title'] . ' (GitHub)', 'labs.php?edit=' . $r['id']); }
foreach ($q("SELECT id, title, verification_url FROM tp_certificates") as $r) $addLink($r['verification_url'], 'Certificate: ' . $r['title'], 'certificates.php?edit_id=' . $r['id']);
foreach ($q("SELECT id, name, url FROM tp_uses") as $r) $addLink($r['url'], 'Uses: ' . $r['name'], 'uses.php?edit=' . $r['id']);
foreach (Settings::socials($db) as $s) $addLink($s['url'], 'Social: ' . $s['label'], 'settings.php');

if (isset($_GET['check'])) {
    header('Content-Type: application/json');
    $i = (int)$_GET['check'];
    if (!isset($links[$i])) { echo json_encode(['ok' => false, 'code' => 0, 'note' => 'unknown']); exit; }
    $url = $links[$i]['url'];
    $code = 0; $note = '';
    if (function_exists('curl_init')) {
        foreach ([true, false] as $head) { // some sites refuse HEAD: then try a normal request
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_NOBODY => $head, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_RETURNTRANSFER => true, CURLOPT_RANGE => $head ? null : '0-2048', CURLOPT_USERAGENT => 'Mozilla/5.0 (portfolio link checker)', CURLOPT_SSL_VERIFYPEER => true]);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $note = curl_error($ch);
            curl_close($ch);
            if ($code && $code < 400) break;
        }
    } else $note = 'cURL is not available on this server';
    // LinkedIn & some sites block robots with 999/403/429: that does not mean the link is broken
    $blocked = in_array($code, [401, 403, 405, 429, 999], true);
    echo json_encode(['ok' => $code >= 200 && $code < 400, 'blocked' => $blocked, 'code' => $code, 'note' => $note]);
    exit;
}

// ---- Checks ----
$checks = []; // [group, level ok|warn|bad, title, detail, fix link]
$add = function ($group, $level, $title, $detail = '', $fix = '') use (&$checks) { $checks[] = compact('group', 'level', 'title', 'detail', 'fix'); };
$s = Settings::all($db);

// Security
$defaultPw = false;
foreach ($q("SELECT password_hash, tfa_enabled FROM tp_admins") as $a) { if (password_verify('Admin@123', $a['password_hash'])) $defaultPw = true; }
$add('Security', $defaultPw ? 'bad' : 'ok', $defaultPw ? 'The admin still uses the default password' : 'Admin password is not the default one', $defaultPw ? 'Anyone who knows the default password can log in. Change it now.' : '', $defaultPw ? 'password.php' : '');
$tfa = (int)($q("SELECT COUNT(*) n FROM tp_admins WHERE tfa_enabled = 1")[0]['n'] ?? 0);
$add('Security', $tfa ? 'ok' : 'warn', $tfa ? 'Two-step login is on' : 'Two-step login is off', $tfa ? '' : 'A code from your phone makes stolen passwords useless.', $tfa ? '' : 'two_step.php');
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$add('Security', $https ? 'ok' : 'warn', $https ? 'The site uses HTTPS' : 'The admin is open without HTTPS', $https ? '' : 'InfinityFree gives free SSL: Control Panel → SSL certificates. Then always open https://');
if (is_file(__DIR__ . '/../app/Config/secrets.local.php')) $add('Security', 'warn', 'A test settings file is on the server', 'Delete app/Config/secrets.local.php – it is only for testing on a computer.');
$mailOk = Mailer::isConfigured(Mailer::config($db));
$add('Security', $mailOk ? 'ok' : 'warn', $mailOk ? 'Email alerts are set up' : 'Email alerts are not set up', $mailOk ? '' : 'Without them you miss messages, bookings, login alerts and the weekly report.', $mailOk ? '' : 'settings.php');

// SEO
$md = trim((string)($s['meta_description'] ?? ''));
$add('SEO', mb_strlen($md) >= 70 && mb_strlen($md) <= 170 ? 'ok' : 'warn', 'Site description for Google (' . mb_strlen($md) . ' characters)', mb_strlen($md) < 70 ? 'Too short. Aim for 120–160 characters describing who you are and what you do.' : (mb_strlen($md) > 170 ? 'Too long – Google cuts it after about 160 characters.' : ''), 'settings.php');
$add('SEO', !empty($s['google_verification']) ? 'ok' : 'warn', !empty($s['google_verification']) ? 'Google Search Console is verified' : 'Google Search Console is not connected', empty($s['google_verification']) ? 'Add your verification code, then submit public/sitemap.php in Search Console.' : '', 'settings.php');
$profile = $q("SELECT * FROM tp_profile LIMIT 1")[0] ?? [];
$add('SEO', !empty($profile['profile_image']) ? 'ok' : 'warn', 'Profile photo', empty($profile['profile_image']) ? 'Add a professional photo – it builds trust and is used when your site is shared.' : '', 'profile.php');
$hasCv = ($s['cv_mode'] ?? '') === 'auto' || !empty($profile['cv_path']);
$add('SEO', $hasCv ? 'ok' : 'warn', $hasCv ? 'CV available to visitors' : 'No CV for visitors', $hasCv ? '' : 'Turn on the automatic CV or upload a PDF.', 'profile.php');

// Content
foreach ($q("SELECT id, title, short_description, image_path, technologies, cs_problem, cs_metrics FROM tp_projects WHERE is_published = 1") as $p) {
    $issues = [];
    if (empty($p['image_path'])) $issues[] = 'no picture';
    elseif (!is_file(__DIR__ . '/../public/' . $p['image_path'])) $issues[] = 'picture file is missing';
    $len = mb_strlen(trim((string)$p['short_description']));
    if ($len < 50) $issues[] = "short description is very short ($len characters)";
    if (trim((string)$p['technologies']) === '') $issues[] = 'no technologies listed';
    if (trim((string)$p['cs_problem']) === '' && trim((string)$p['cs_metrics']) === '') $issues[] = 'no case study (problem → solution → results)';
    $add('Content', $issues ? (count($issues) > 1 || in_array('no picture', $issues, true) ? 'bad' : 'warn') : 'ok', 'Project: ' . $p['title'], implode(' · ', $issues), 'project_edit.php?id=' . $p['id']);
}
foreach ($q("SELECT id, title, excerpt, cover_image FROM tp_articles WHERE is_published = 1") as $a) {
    $issues = [];
    if (empty($a['cover_image'])) $issues[] = 'no cover picture';
    if (mb_strlen(trim((string)$a['excerpt'])) < 50) $issues[] = 'summary missing or very short (used by Google and when shared)';
    if ($issues) $add('Content', 'warn', 'Article: ' . $a['title'], implode(' · ', $issues), 'article_edit.php?id=' . $a['id']);
}
foreach ($q("SELECT id, title, image_path, description FROM tp_labs") as $l) {
    $issues = [];
    if (empty($l['image_path'])) $issues[] = 'no picture';
    if (mb_strlen(trim((string)$l['description'])) < 30) $issues[] = 'description is very short';
    if ($issues) $add('Content', 'warn', 'Lab: ' . $l['title'], implode(' · ', $issues), 'labs.php?edit=' . $l['id']);
}
foreach ($q("SELECT id, title, image_path FROM tp_certificates") as $c) {
    if (empty($c['image_path'])) $add('Content', 'warn', 'Certificate: ' . $c['title'], 'no picture or PDF – visitors can\'t view it', 'certificates.php?edit_id=' . $c['id']);
    elseif (!is_file(__DIR__ . '/../public/' . $c['image_path'])) $add('Content', 'bad', 'Certificate: ' . $c['title'], 'the file is missing on the server', 'certificates.php?edit_id=' . $c['id']);
}
$dupes = $q("SELECT title, COUNT(*) n FROM tp_projects GROUP BY title HAVING n > 1");
foreach ($dupes as $d) $add('Content', 'warn', 'Two projects have the same title: ' . $d['title'], 'Rename one so Google and visitors can tell them apart.', 'projects.php');
if (!(int)($q("SELECT COUNT(*) n FROM tp_faqs WHERE is_published = 1")[0]['n'] ?? 0)) $add('Content', 'warn', 'No FAQ', 'Answer 4–6 common client questions – they can show directly in Google.', 'faqs.php');

// Performance: big pictures
$big = []; $bigBytes = 0;
$dir = __DIR__ . '/../public/uploads';
if (is_dir($dir)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || !preg_match('/\.(jpe?g|png|webp)$/i', $file->getFilename())) continue;
        if ($file->getSize() > 400 * 1024) { $big[] = [str_replace(realpath($dir) . DIRECTORY_SEPARATOR, '', $file->getRealPath()), $file->getSize()]; $bigBytes += $file->getSize(); }
    }
}
usort($big, fn($a, $b) => $b[1] <=> $a[1]);
$add('Speed', $big ? 'warn' : 'ok', $big ? count($big) . ' large pictures (' . round($bigBytes / 1048576, 1) . ' MB) slow down your pages' : 'Pictures are a good size',
    $big ? 'Largest: ' . implode(', ', array_map(fn($b) => basename($b[0]) . ' (' . round($b[1] / 1024) . ' KB)', array_slice($big, 0, 3))) . '. Use "Save & shrink existing images" in Site Settings → it resizes them and converts to WebP.' : '', $big ? 'settings.php' : '');

$score = $checks ? round(count(array_filter($checks, fn($c) => $c['level'] === 'ok')) / count($checks) * 100) : 100;
$bad = count(array_filter($checks, fn($c) => $c['level'] === 'bad'));
$warn = count(array_filter($checks, fn($c) => $c['level'] === 'warn'));

$pageTitle = 'SEO & Health';
$activePage = 'health.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .hc-score { display: flex; align-items: center; gap: 24px; flex-wrap: wrap; }
        .hc-ring { --p: <?= $score ?>; width: 110px; height: 110px; border-radius: 50%; display: grid; place-items: center; background: conic-gradient(<?= $score >= 80 ? '#16a34a' : ($score >= 50 ? '#d97706' : '#dc2626') ?> calc(var(--p) * 1%), #e5e7eb 0); }
        .hc-ring span { width: 86px; height: 86px; border-radius: 50%; background: var(--card-bg); display: grid; place-items: center; font-size: 1.6rem; font-weight: 800; color: var(--primary-navy); }
        .hc-group h4 { margin: 4px 0 10px; color: var(--primary-navy); }
        .hc-row { display: flex; gap: 12px; align-items: flex-start; padding: 10px 0; border-bottom: 1px solid var(--border); }
        .hc-row:last-child { border-bottom: 0; }
        .hc-ic { width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; color: #fff; flex-shrink: 0; font-size: .75rem; }
        .hc-ok { background: #16a34a; } .hc-warn { background: #d97706; } .hc-bad { background: #dc2626; } .hc-wait { background: #94a3b8; }
        .hc-row .grow { flex: 1; min-width: 0; } .hc-row small { color: var(--text-secondary); display: block; overflow-wrap: anywhere; }
        .hc-filter { display: flex; gap: 8px; margin-bottom: 10px; }
    </style>
    <main class="main-content">
        <header class="topbar"><h3><i class="fas fa-heartbeat"></i> SEO &amp; Health Check</h3></header>
        <div class="content-area">
            <div class="data-card hc-score">
                <div class="hc-ring"><span><?= $score ?></span></div>
                <div>
                    <h3 style="color: var(--primary-navy);"><?= $score >= 90 ? 'Excellent! 🎉' : ($score >= 70 ? 'Good – a few things to improve' : 'Needs attention') ?></h3>
                    <p style="color: var(--text-secondary);"><?= $bad ?> important issue<?= $bad === 1 ? '' : 's' ?>, <?= $warn ?> suggestion<?= $warn === 1 ? '' : 's' ?>, <?= count($checks) - $bad - $warn ?> OK. Fix the red ones first.</p>
                    <label style="font-size: .9rem;"><input type="checkbox" id="hide-ok" checked> Hide what is already OK</label>
                </div>
            </div>
            <?php foreach (['Security' => 'fa-shield-alt', 'SEO' => 'fa-search', 'Content' => 'fa-file-alt', 'Speed' => 'fa-tachometer-alt'] as $g => $icon): $rows = array_filter($checks, fn($c) => $c['group'] === $g); if (!$rows) continue; ?>
                <div class="data-card hc-group">
                    <h4><i class="fas <?= $icon ?>"></i> <?= $g ?></h4>
                    <?php foreach ($rows as $c): ?>
                        <div class="hc-row" data-level="<?= $c['level'] ?>">
                            <span class="hc-ic hc-<?= $c['level'] ?>"><i class="fas <?= $c['level'] === 'ok' ? 'fa-check' : ($c['level'] === 'bad' ? 'fa-times' : 'fa-exclamation') ?>"></i></span>
                            <div class="grow"><strong><?= Security::escape($c['title']) ?></strong><?php if ($c['detail']): ?><small><?= Security::escape($c['detail']) ?></small><?php endif; ?></div>
                            <?php if ($c['fix'] && $c['level'] !== 'ok'): ?><a href="<?= Security::escape($c['fix']) ?>" class="btn btn-light btn-sm">Fix</a><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

            <div class="data-card hc-group">
                <h4 style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;"><span><i class="fas fa-link"></i> Links to other websites (<?= count($links) ?>)</span>
                    <button type="button" class="btn btn-primary btn-sm" id="check-links" <?= $links ? '' : 'disabled' ?>><i class="fas fa-play"></i> Check links now</button></h4>
                <p class="form-hint" style="margin-bottom: 8px;">Checks your project, lab, certificate, "uses" and social links one by one. Some sites (LinkedIn, Facebook) block checkers – those show as "can't check" and are usually fine.</p>
                <div id="link-list">
                    <?php foreach ($links as $i => $l): ?>
                        <div class="hc-row" data-link="<?= $i ?>">
                            <span class="hc-ic hc-wait"><i class="fas fa-ellipsis-h"></i></span>
                            <div class="grow"><strong><?= Security::escape($l['where']) ?></strong><small><?= Security::escape($l['url']) ?></small><small class="res"></small></div>
                            <a href="<?= Security::escape($l['edit']) ?>" class="btn btn-light btn-sm">Edit</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </main>
    <script>
        (function () {
            const hide = document.getElementById('hide-ok');
            const apply = () => document.querySelectorAll('.hc-row[data-level="ok"]').forEach(r => r.hidden = hide.checked);
            hide.addEventListener('change', apply); apply();
            const btn = document.getElementById('check-links');
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                let broken = 0;
                for (const row of document.querySelectorAll('[data-link]')) {
                    const ic = row.querySelector('.hc-ic'), res = row.querySelector('.res');
                    ic.className = 'hc-ic hc-wait'; ic.innerHTML = '<i class="fas fa-spinner fa-spin"></i>'; res.textContent = '';
                    try {
                        const r = await (await fetch('health.php?check=' + row.dataset.link, { credentials: 'same-origin' })).json();
                        const lvl = r.ok ? 'ok' : (r.blocked ? 'warn' : 'bad');
                        if (lvl === 'bad') broken++;
                        ic.className = 'hc-ic hc-' + lvl;
                        ic.innerHTML = '<i class="fas ' + (lvl === 'ok' ? 'fa-check' : lvl === 'bad' ? 'fa-times' : 'fa-question') + '"></i>';
                        res.textContent = r.ok ? 'Works (' + r.code + ')' : r.blocked ? "Can't check – the site blocks checkers (" + r.code + '). Open it yourself to confirm.' : 'Broken: ' + (r.code ? 'error ' + r.code : (r.note || 'no answer'));
                        res.style.color = lvl === 'bad' ? '#dc2626' : '';
                    } catch (e) { ic.className = 'hc-ic hc-warn'; res.textContent = 'Could not check.'; }
                }
                btn.disabled = false;
                btn.innerHTML = broken ? '<i class="fas fa-redo"></i> ' + broken + ' broken – check again' : '<i class="fas fa-check"></i> All links checked';
            });
        })();
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
