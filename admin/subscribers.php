<?php
// admin/subscribers.php - newsletter list, CSV export, and emailing a new article to subscribers
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Mailer.php';
require_once '../app/Helpers/Settings.php';
require_once '../app/Helpers/Text.php';

$db = (new Database())->getConnection();
$message = '';
const BATCH = 15; // emails per click (free hosting allows only short page runs)

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$publicUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/public/';

// CSV download
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subscribers-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // Excel reads the accents correctly
    fputcsv($out, ['Email', 'Name', 'Status', 'Subscribed on']);
    foreach ($db->query("SELECT email, name, is_active, created_at FROM tp_subscribers ORDER BY id") as $r) {
        $cell = fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v; // no spreadsheet formulas
        fputcsv($out, [$cell($r['email']), $cell($r['name']), $r['is_active'] ? 'Active' : 'Unsubscribed', $r['created_at']]);
    }
    exit;
}

$mailReady = Mailer::isConfigured(Mailer::config($db));
$sendReport = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_subscribers WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Subscriber removed.</div>";
    } elseif (isset($_POST['toggle_id'])) {
        $db->prepare("UPDATE tp_subscribers SET is_active = NOT is_active WHERE id = ?")->execute([(int)$_POST['toggle_id']]);
        $message = "<div class='alert alert-success'>Subscriber updated.</div>";
    } elseif (isset($_POST['add_email'])) {
        $em = strtolower(trim($_POST['add_email']));
        if (!filter_var($em, FILTER_VALIDATE_EMAIL)) $message = "<div class='alert alert-error'>That email address is not valid.</div>";
        else {
            $db->prepare("INSERT INTO tp_subscribers (email, name, token) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_active = 1")
               ->execute([$em, mb_substr(trim($_POST['add_name'] ?? ''), 0, 100) ?: null, bin2hex(random_bytes(16))]);
            $message = "<div class='alert alert-success'>Subscriber added. Only add people who agreed to receive your emails.</div>";
        }
    } elseif (isset($_POST['send_article'])) {
        $aid = (int)$_POST['send_article'];
        $a = $db->prepare("SELECT * FROM tp_articles WHERE id = ? AND is_published = 1");
        $a->execute([$aid]);
        $article = $a->fetch();
        if (isset($_POST['restart'])) { $db->prepare("UPDATE tp_articles SET newsletter_last_id = 0 WHERE id = ?")->execute([$aid]); $article['newsletter_last_id'] = 0; }
        if (!$article) $message = "<div class='alert alert-error'>Choose a published article.</div>";
        elseif (!$mailReady) $message = "<div class='alert alert-error'>Set up email sending first in <a href='settings.php#email'>Site Settings → Email Alerts</a>.</div>";
        else {
            $site = Settings::get($db, 'site_name', 'Portfolio');
            $url = $publicUrl . Text::articleUrl($article);
            $intro = $article['excerpt'] ?: Text::excerpt($article['content'], 260);
            $list = $db->prepare("SELECT id, email, name, token FROM tp_subscribers WHERE is_active = 1 AND id > ? ORDER BY id LIMIT " . BATCH);
            $list->execute([(int)$article['newsletter_last_id']]);
            $sent = 0; $failed = []; $last = (int)$article['newsletter_last_id'];
            foreach ($list->fetchAll() as $sub) {
                $err = null;
                $body = "Hello" . ($sub['name'] ? ' ' . $sub['name'] : '') . ",\n\nI just published a new article:\n\n" . $article['title'] . "\n\n" . $intro .
                        "\n\nRead it here: $url\n\nThank you for reading!\n$site\n\n---\nYou receive this because you subscribed on my portfolio.\nUnsubscribe: {$publicUrl}index.php?unsubscribe={$sub['token']}";
                if (Mailer::send($db, $sub['email'], "New article: " . $article['title'], $body, null, $err)) $sent++;
                else $failed[] = $sub['email'] . ' (' . $err . ')';
                $last = (int)$sub['id'];
            }
            $db->prepare("UPDATE tp_articles SET newsletter_last_id = ? WHERE id = ?")->execute([$last, $aid]);
            $left = $db->prepare("SELECT COUNT(*) FROM tp_subscribers WHERE is_active = 1 AND id > ?");
            $left->execute([$last]);
            $sendReport = ['article' => $aid, 'sent' => $sent, 'failed' => $failed, 'left' => (int)$left->fetchColumn()];
        }
    }
}

$subs = $db->query("SELECT * FROM tp_subscribers ORDER BY id DESC LIMIT 1000")->fetchAll();
$active = (int)$db->query("SELECT COUNT(*) FROM tp_subscribers WHERE is_active = 1")->fetchColumn();
$articles = $db->query("SELECT id, title, newsletter_last_id, published_at FROM tp_articles WHERE is_published = 1 AND (published_at IS NULL OR published_at <= NOW()) ORDER BY published_at DESC, id DESC LIMIT 30")->fetchAll();
$maxSubId = (int)$db->query("SELECT COALESCE(MAX(id), 0) FROM tp_subscribers WHERE is_active = 1")->fetchColumn();
$preselect = (int)($_GET['send'] ?? ($sendReport['article'] ?? 0));
$csrf_token = Security::generateCSRF();

$pageTitle = 'Newsletter';
$activePage = 'subscribers.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-envelope-open-text"></i> Newsletter <small style="font-weight: 400; color: var(--text-secondary);">· <?= $active ?> active subscriber<?= $active === 1 ? '' : 's' ?></small></h3>
            <a href="subscribers.php?export=1" class="btn btn-light btn-sm"><i class="fas fa-file-csv"></i> Export CSV</a>
        </header>
        <div class="content-area">
            <?= $message ?>
            <?php if ($sendReport): ?>
                <div class="alert <?= $sendReport['failed'] ? 'alert-error' : 'alert-success' ?>">
                    Sent <?= $sendReport['sent'] ?> email<?= $sendReport['sent'] === 1 ? '' : 's' ?>.
                    <?php if ($sendReport['failed']): ?><br>Failed: <?= Security::escape(implode('; ', array_slice($sendReport['failed'], 0, 5))) ?><?php endif; ?>
                    <?php if ($sendReport['left'] > 0): ?><br><strong><?= $sendReport['left'] ?> left.</strong> Sending the next batch in a few seconds… <span id="auto-next"></span><?php else: ?><br><strong>Done – every subscriber got this article.</strong><?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="form-card">
                <h4 class="form-section-title" style="margin-top: 0; border: 0; padding-top: 0;"><i class="fas fa-paper-plane"></i> Email an article to subscribers</h4>
                <?php if (!$mailReady): ?><p class="form-hint" style="color: var(--danger);">Email sending is not set up yet. Do it in <a href="settings.php#email">Site Settings → Email Alerts</a> (Gmail App Password works).</p><?php endif; ?>
                <?php if (!$articles): ?><p class="form-hint">Publish an article first.</p><?php else: ?>
                <form method="POST" id="send-form">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <div class="form-group">
                        <label>Article</label>
                        <select name="send_article" class="form-control">
                            <?php foreach ($articles as $a): $done = $maxSubId > 0 && (int)$a['newsletter_last_id'] >= $maxSubId; ?>
                                <option value="<?= (int)$a['id'] ?>" <?= $preselect === (int)$a['id'] ? 'selected' : '' ?>><?= Security::escape($a['title']) ?><?= $done ? ' ✓ sent' : ((int)$a['newsletter_last_id'] > 0 ? ' (partly sent)' : '') ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">Emails go out <?= BATCH ?> at a time (free hosting limit). Already-emailed people are skipped, so you can safely click again. Tick "send again" to restart from the beginning.</p>
                    </div>
                    <div class="form-group"><label style="font-weight: 400;"><input type="checkbox" name="restart" value="1"> Send again to everyone</label></div>
                    <button type="submit" class="btn-save" <?= $mailReady && $active ? '' : 'disabled' ?> onclick="return this.form.dataset.auto === '1' || confirm('Email this article to <?= $active ?> subscriber(s)?');"><i class="fas fa-paper-plane"></i> Send</button>
                </form>
                <?php endif; ?>
            </div>

            <div class="data-card">
                <form method="POST" style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px;">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="email" name="add_email" class="form-control" placeholder="email@example.com" required style="max-width: 260px;">
                    <input type="text" name="add_name" class="form-control" placeholder="Name (optional)" style="max-width: 200px;">
                    <button class="btn btn-light btn-sm"><i class="fas fa-plus"></i> Add</button>
                </form>
                <table>
                    <thead><tr><th>Email</th><th>Name</th><th>Since</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$subs): ?><tr><td colspan="5" class="empty-row">No subscribers yet. The sign-up box is in your website footer and under every article.</td></tr><?php endif; ?>
                    <?php foreach ($subs as $s): ?>
                        <tr>
                            <td><?= Security::escape($s['email']) ?></td>
                            <td><?= Security::escape($s['name'] ?: '-') ?></td>
                            <td><?= date('M d, Y', strtotime($s['created_at'])) ?></td>
                            <td><?= $s['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-muted">Unsubscribed</span>' ?></td>
                            <td><div class="actions">
                                <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="toggle_id" value="<?= (int)$s['id'] ?>"><button class="btn btn-light btn-sm"><?= $s['is_active'] ? 'Pause' : 'Activate' ?></button></form>
                                <form method="POST" onsubmit="return confirm('Remove this subscriber?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$s['id'] ?>"><button class="btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
    <?php if ($sendReport && $sendReport['left'] > 0 && $sendReport['sent'] > 0): ?>
    <script>
        // Keep sending, one batch at a time, until everyone has the article
        (function () {
            let n = 5; const el = document.getElementById('auto-next'), f = document.getElementById('send-form');
            const tick = () => { el.textContent = '(' + n + ')'; if (n-- <= 0) { f.dataset.auto = '1'; f.querySelector('[name=restart]').checked = false; f.requestSubmit ? f.requestSubmit() : f.submit(); } else setTimeout(tick, 1000); };
            tick();
        })();
    </script>
    <?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
