<?php
// admin/proposal_edit.php - write a proposal (or start from a quote request) and send it
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('finance');
require_once '../app/Helpers/Settings.php';
require_once '../app/Helpers/Mailer.php';

$db = (new Database())->getConnection();
$message = '';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/public/proposal.php?t=';
$p = ['id' => 0, 'quote_id' => null, 'client_name' => '', 'client_email' => '', 'title' => '', 'intro' => '', 'scope' => '', 'timeline' => '', 'price' => 0, 'currency' => 'RWF',
      'payment_terms' => "50% when we start (deposit)\n50% when the project is delivered\nPayment by MTN MoMo, Airtel Money or bank transfer", 'valid_until' => date('Y-m-d', strtotime('+14 days')), 'status' => 'draft', 'token' => ''];

$id = (int)($_GET['id'] ?? 0);
if ($id) {
    $s = $db->prepare("SELECT * FROM tp_proposals WHERE id = ?");
    $s->execute([$id]);
    $p = $s->fetch() ?: $p;
    if (!$p['id']) { header('Location: proposals.php'); exit; }
} elseif (!empty($_GET['from_quote'])) {
    $q = $db->prepare("SELECT * FROM tp_quotes WHERE id = ?");
    $q->execute([(int)$_GET['from_quote']]);
    if ($qt = $q->fetch()) {
        $scope = ["Design and build: " . $qt['project_type'], "Up to " . (int)$qt['pages'] . " pages / screens, responsive on phones, tablets and computers"];
        foreach (array_filter(array_map('trim', explode(',', (string)$qt['extras']))) as $x) $scope[] = $x;
        $scope[] = "Testing, launch and a short training on how to use it";
        $scope[] = "1 month of free support after launch";
        $p = array_merge($p, ['quote_id' => $qt['id'], 'client_name' => $qt['name'], 'client_email' => $qt['email'], 'title' => $qt['project_type'] . ' for ' . $qt['name'],
            'intro' => "Thank you for your request. Here is my proposal based on what you described:\n\n" . $qt['details'],
            'scope' => implode("\n", $scope), 'timeline' => stripos($qt['timeline'], 'urgent') !== false ? '2 to 3 weeks (urgent delivery)' : '3 to 5 weeks',
            'price' => $qt['estimate'], 'currency' => $qt['currency']]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $f = [
            'quote_id' => (int)($_POST['quote_id'] ?? 0) ?: null,
            'client_name' => mb_substr(trim($_POST['client_name'] ?? ''), 0, 120),
            'client_email' => filter_var(trim($_POST['client_email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: null,
            'title' => mb_substr(trim($_POST['title'] ?? ''), 0, 200),
            'intro' => mb_substr(trim(str_replace("\r\n", "\n", $_POST['intro'] ?? '')), 0, 5000),
            'scope' => mb_substr(trim(str_replace("\r\n", "\n", $_POST['scope'] ?? '')), 0, 5000),
            'timeline' => mb_substr(trim($_POST['timeline'] ?? ''), 0, 150),
            'price' => max(0, (float)str_replace([',', ' '], '', $_POST['price'] ?? 0)),
            'currency' => preg_replace('/[^A-Z]/', '', strtoupper($_POST['currency'] ?? 'RWF')) ?: 'RWF',
            'payment_terms' => mb_substr(trim(str_replace("\r\n", "\n", $_POST['payment_terms'] ?? '')), 0, 2000),
            'valid_until' => ($v = strtotime($_POST['valid_until'] ?? '')) ? date('Y-m-d', $v) : null,
        ];
        if ($f['client_name'] === '' || $f['title'] === '') {
            $message = "<div class='alert alert-error'>Please enter the client's name and a title.</div>";
            $p = array_merge($p, $f);
        } else {
            if (!empty($p['id'])) {
                if ($p['status'] === 'accepted') { $message = "<div class='alert alert-error'>This proposal was already accepted, so it can't be changed. Create a new one for changes.</div>"; }
                else $db->prepare("UPDATE tp_proposals SET " . implode('=?, ', array_keys($f)) . "=? WHERE id=?")->execute(array_merge(array_values($f), [$p['id']]));
            } else {
                $f['token'] = bin2hex(random_bytes(16));
                $db->prepare("INSERT INTO tp_proposals (" . implode(',', array_keys($f)) . ") VALUES (" . rtrim(str_repeat('?,', count($f)), ',') . ")")->execute(array_values($f));
                $p['id'] = (int)$db->lastInsertId();
                if ($f['quote_id']) $db->prepare("UPDATE tp_quotes SET status = 'contacted' WHERE id = ? AND status = 'new'")->execute([$f['quote_id']]);
            }
            $s = $db->prepare("SELECT * FROM tp_proposals WHERE id = ?");
            $s->execute([$p['id']]);
            $p = $s->fetch();
            if (!$message) $message = "<div class='alert alert-success'>Proposal saved.</div>";
            if (isset($_POST['send']) && $p['status'] !== 'accepted') {
                $err = null;
                $site = Settings::get($db, 'site_name', 'Portfolio');
                $ok = $p['client_email'] && Mailer::send($db, $p['client_email'], "Proposal: {$p['title']} – $site",
                    "Hello {$p['client_name']},\n\nThank you for your interest. My proposal for \"{$p['title']}\" is ready:\n\n" . $base . $p['token'] .
                    "\n\nYou can read it online and accept it with one click." . ($p['valid_until'] ? " It is valid until " . date('j F Y', strtotime($p['valid_until'])) . "." : '') .
                    "\n\nIf you have any questions, just reply to this email.\n\nBest regards,\n$site", null, $err);
                if ($ok) { $db->prepare("UPDATE tp_proposals SET status = 'sent' WHERE id = ? AND status = 'draft'")->execute([$p['id']]); $p['status'] = $p['status'] === 'draft' ? 'sent' : $p['status']; $message .= "<div class='alert alert-success'>Sent to " . Security::escape($p['client_email']) . ".</div>"; }
                else $message .= "<div class='alert alert-error'>Not sent: " . Security::escape($p['client_email'] ? $err : 'add the client email first') . ". You can also copy the link below and send it on WhatsApp.</div>";
            }
        }
    }
}
$mailReady = Mailer::isConfigured(Mailer::config($db));
$csrf_token = Security::generateCSRF();
$link = !empty($p['token']) ? $base . $p['token'] : '';
$locked = ($p['status'] ?? '') === 'accepted';
$pageTitle = $p['id'] ? 'Proposal #' . $p['id'] : 'New proposal';
$activePage = 'proposals.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar"><h3><i class="fas fa-file-signature"></i> <?= $p['id'] ? 'Proposal #' . (int)$p['id'] : 'New proposal' ?></h3><a href="proposals.php" style="color: var(--primary-blue); text-decoration: none; font-weight: 600;"><i class="fas fa-arrow-left"></i> All proposals</a></header>
        <div class="content-area">
            <?= $message ?>
            <?php if ($link): ?>
            <div class="form-card" style="max-width: 980px;">
                <label style="font-weight: 600;"><i class="fas fa-link"></i> Link for the client</label>
                <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px;">
                    <input type="text" class="form-control" id="plink" value="<?= Security::escape($link) ?>" readonly onclick="this.select()" style="flex: 1 1 320px; font-family: monospace; font-size: .85rem;">
                    <button type="button" class="btn btn-light btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('plink').value).then(() => this.textContent = 'Copied!')"><i class="far fa-copy"></i> Copy</button>
                    <a href="<?= Security::escape($link) ?>&amp;preview=1" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> Preview</a>
                </div>
                <p class="form-hint" style="margin-top: 8px;">Status: <strong><?= ucfirst($p['status']) ?></strong><?= $p['viewed_at'] ? ' · client opened it on ' . date('M d, H:i', strtotime($p['viewed_at'])) : '' ?>
                    <?php if ($p['status'] === 'accepted'): ?> · <strong style="color: #16a34a;">✓ Accepted by <?= Security::escape($p['accepted_name']) ?> on <?= date('M d, Y \a\t H:i', strtotime($p['accepted_at'])) ?> (IP <?= Security::escape($p['accepted_ip']) ?>)</strong><?php endif; ?>
                    <?php if ($p['status'] === 'declined'): ?> · Declined<?= $p['declined_reason'] ? ': "' . Security::escape($p['declined_reason']) . '"' : '' ?><?php endif; ?></p>
            </div>
            <?php endif; ?>
            <form method="POST" class="form-card" style="max-width: 980px;">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="quote_id" value="<?= (int)$p['quote_id'] ?>">
                <fieldset <?= $locked ? 'disabled' : '' ?> style="border: 0; padding: 0; margin: 0;">
                <div class="form-row">
                    <div class="form-group"><label>Client name</label><input type="text" name="client_name" class="form-control" required maxlength="120" value="<?= Security::escape($p['client_name']) ?>"></div>
                    <div class="form-group"><label>Client email</label><input type="email" name="client_email" class="form-control" value="<?= Security::escape($p['client_email']) ?>"></div>
                </div>
                <div class="form-group"><label>Title</label><input type="text" name="title" class="form-control" required maxlength="200" value="<?= Security::escape($p['title']) ?>" placeholder="e.g. School website for Groupe Scolaire X"></div>
                <div class="form-group"><label>Introduction (the client's need, in your words)</label><textarea name="intro" class="form-control" rows="5"><?= Security::escape($p['intro']) ?></textarea></div>
                <div class="form-group"><label>What's included – one item per line</label><textarea name="scope" class="form-control" rows="7"><?= Security::escape($p['scope']) ?></textarea></div>
                <div class="form-row">
                    <div class="form-group"><label>Timeline</label><input type="text" name="timeline" class="form-control" maxlength="150" value="<?= Security::escape($p['timeline']) ?>" placeholder="e.g. 4 weeks"></div>
                    <div class="form-group"><label>Price</label><input type="number" name="price" class="form-control" min="0" step="any" value="<?= 0 + $p['price'] ?>"></div>
                    <div class="form-group" style="max-width: 110px;"><label>Currency</label><input type="text" name="currency" class="form-control" maxlength="5" value="<?= Security::escape($p['currency']) ?>"></div>
                    <div class="form-group"><label>Valid until</label><input type="date" name="valid_until" class="form-control" value="<?= Security::escape($p['valid_until']) ?>"></div>
                </div>
                <div class="form-group"><label>Payment terms – one per line</label><textarea name="payment_terms" class="form-control" rows="3"><?= Security::escape($p['payment_terms']) ?></textarea></div>
                <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save</button>
                <button type="submit" name="send" value="1" class="btn btn-primary" <?= $mailReady ? '' : 'disabled title="Set up Email Alerts in Site Settings first"' ?>><i class="fas fa-paper-plane"></i> Save &amp; email to client</button>
                </fieldset>
            </form>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
