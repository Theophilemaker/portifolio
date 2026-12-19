<?php
// admin/client_edit.php - create / manage one client portal: details, progress, updates, files
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('clients');
require_once '../app/Helpers/Upload.php';
require_once '../app/Helpers/Mailer.php';
require_once '../app/Helpers/Settings.php';

$db = (new Database())->getConnection();
$message = '';
$stages = ['planning' => 'Planning', 'design' => 'Design', 'development' => 'Development', 'testing' => 'Testing', 'launched' => 'Launched'];
$storage = __DIR__ . '/../app/storage/clients/';
$fileTypes = ['pdf', 'zip', 'docx', 'xlsx', 'pptx', 'png', 'jpg', 'jpeg', 'webp', 'txt'];

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$portalBase = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/public/portal.php?t=';

$load = function ($id) use ($db) {
    $s = $db->prepare("SELECT * FROM tp_clients WHERE id = ?");
    $s->execute([(int)$id]);
    return $s->fetch();
};

$id = (int)($_GET['id'] ?? 0);
$client = $id ? $load($id) : null;
if ($id && !$client) { header('Location: clients.php'); exit; }

// New portal from a booking: fill in what we know
$prefill = ['client_name' => '', 'client_email' => '', 'client_phone' => '', 'project_title' => '', 'booking_id' => null, 'status' => 'planning', 'progress' => 0, 'notes' => '', 'is_active' => 1];
if (!$client && !empty($_GET['from_booking'])) {
    $b = $db->prepare("SELECT * FROM tp_bookings WHERE id = ?");
    $b->execute([(int)$_GET['from_booking']]);
    if ($bk = $b->fetch()) {
        $existing = $db->prepare("SELECT id FROM tp_clients WHERE booking_id = ?");
        $existing->execute([$bk['id']]);
        if ($ex = $existing->fetchColumn()) { header('Location: client_edit.php?id=' . (int)$ex); exit; }
        $prefill = array_merge($prefill, ['client_name' => $bk['full_name'], 'client_email' => $bk['email'], 'client_phone' => $bk['phone'], 'project_title' => $bk['service'], 'booking_id' => $bk['id']]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['save_client'])) {
        $data = [
            mb_substr(trim($_POST['client_name'] ?? ''), 0, 120),
            filter_var(trim($_POST['client_email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: null,
            mb_substr(trim($_POST['client_phone'] ?? ''), 0, 40) ?: null,
            ($bid = (int)($_POST['booking_id'] ?? 0)) ? $bid : null,
            mb_substr(trim($_POST['project_title'] ?? ''), 0, 200),
            array_key_exists($_POST['status'] ?? '', $stages) ? $_POST['status'] : 'planning',
            max(0, min(100, (int)($_POST['progress'] ?? 0))),
            mb_substr(trim($_POST['notes'] ?? ''), 0, 3000),
            isset($_POST['is_active']) ? 1 : 0,
        ];
        if ($data[0] === '') {
            $message = "<div class='alert alert-error'>Please enter the client's name.</div>";
        } elseif ($client) {
            $db->prepare("UPDATE tp_clients SET client_name=?, client_email=?, client_phone=?, booking_id=?, project_title=?, status=?, progress=?, notes=?, is_active=? WHERE id=?")->execute(array_merge($data, [$client['id']]));
            $message = "<div class='alert alert-success'>Saved. The client sees the changes right away.</div>";
        } else {
            $db->prepare("INSERT INTO tp_clients (client_name, client_email, client_phone, booking_id, project_title, status, progress, notes, is_active, token) VALUES (?,?,?,?,?,?,?,?,?,?)")
               ->execute(array_merge($data, [bin2hex(random_bytes(16))]));
            header('Location: client_edit.php?id=' . (int)$db->lastInsertId() . '&created=1');
            exit;
        }
    } elseif ($client && isset($_POST['new_link'])) {
        $db->prepare("UPDATE tp_clients SET token = ? WHERE id = ?")->execute([bin2hex(random_bytes(16)), $client['id']]);
        $message = "<div class='alert alert-success'>New link created. The old link no longer works.</div>";
    } elseif ($client && isset($_POST['send_link'])) {
        $err = null;
        $c = $load($client['id']);
        $site = Settings::get($db, 'site_name', 'Portfolio');
        $ok = $c['client_email'] && Mailer::send($db, $c['client_email'], "Your project page – $site",
            "Hello {$c['client_name']},\n\nYou can follow your project" . ($c['project_title'] ? " \"{$c['project_title']}\"" : '') . " here (progress, updates, files and invoices):\n\n" . $portalBase . $c['token'] .
            "\n\nKeep this link private – anyone with it can see the page.\n\nBest regards,\n$site", null, $err);
        $message = $ok ? "<div class='alert alert-success'>Link emailed to " . Security::escape($c['client_email']) . ".</div>"
                       : "<div class='alert alert-error'>Could not send: " . Security::escape($c['client_email'] ? $err : 'add the client\'s email first.') . "</div>";
    } elseif ($client && isset($_POST['add_update'])) {
        $msg = mb_substr(trim($_POST['update_text'] ?? ''), 0, 2000);
        if ($msg === '') $message = "<div class='alert alert-error'>Write the update first.</div>";
        else {
            $db->prepare("INSERT INTO tp_client_updates (client_id, message) VALUES (?, ?)")->execute([$client['id'], $msg]);
            $db->prepare("UPDATE tp_clients SET updated_at = NOW() WHERE id = ?")->execute([$client['id']]);
            $message = "<div class='alert alert-success'>Update posted.</div>";
            if (isset($_POST['email_update']) && $client['client_email']) {
                $err = null;
                $site = Settings::get($db, 'site_name', 'Portfolio');
                $ok = Mailer::send($db, $client['client_email'], 'Project update' . ($client['project_title'] ? ': ' . $client['project_title'] : ''),
                    "Hello {$client['client_name']},\n\n$msg\n\nSee all details: " . $portalBase . $client['token'] . "\n\nBest regards,\n$site", null, $err);
                $message .= $ok ? "<div class='alert alert-success'>Client notified by email.</div>" : "<div class='alert alert-error'>Email not sent: " . Security::escape($err) . "</div>";
            }
        }
    } elseif ($client && isset($_POST['delete_update'])) {
        $db->prepare("DELETE FROM tp_client_updates WHERE id = ? AND client_id = ?")->execute([(int)$_POST['delete_update'], $client['id']]);
        $message = "<div class='alert alert-success'>Update deleted.</div>";
    } elseif ($client && isset($_POST['upload_file'])) {
        if (empty($_FILES['file']['name'])) $message = "<div class='alert alert-error'>Choose a file.</div>";
        else {
            if (!is_dir($storage)) @mkdir($storage, 0755, true);
            $up = Upload::file($_FILES['file'], $storage, $fileTypes, 10 * 1024 * 1024, false);
            if (!$up) $message = "<div class='alert alert-error'>Upload failed. Allowed: " . strtoupper(implode(', ', $fileTypes)) . " up to 10 MB.</div>";
            else {
                $label = mb_substr(trim($_POST['label'] ?? ''), 0, 150) ?: pathinfo($_FILES['file']['name'], PATHINFO_FILENAME);
                $db->prepare("INSERT INTO tp_client_files (client_id, label, file_path) VALUES (?, ?, ?)")->execute([$client['id'], $label, $up]);
                $db->prepare("UPDATE tp_clients SET updated_at = NOW() WHERE id = ?")->execute([$client['id']]);
                $message = "<div class='alert alert-success'>File shared with the client.</div>";
            }
        }
    } elseif ($client && isset($_POST['delete_file'])) {
        $f = $db->prepare("SELECT file_path FROM tp_client_files WHERE id = ? AND client_id = ?");
        $f->execute([(int)$_POST['delete_file'], $client['id']]);
        if (($path = $f->fetchColumn()) !== false) @unlink($storage . basename($path));
        $db->prepare("DELETE FROM tp_client_files WHERE id = ? AND client_id = ?")->execute([(int)$_POST['delete_file'], $client['id']]);
        $message = "<div class='alert alert-success'>File removed.</div>";
    }
    if ($client) $client = $load($client['id']);
}
if (isset($_GET['created']) && $_SERVER['REQUEST_METHOD'] !== 'POST') $message = "<div class='alert alert-success'>Client portal created. Copy the link below and send it to your client.</div>" . $message;

$c = $client ?: $prefill;
$updates = $files = [];
if ($client) {
    $u = $db->prepare("SELECT * FROM tp_client_updates WHERE client_id = ? ORDER BY id DESC");
    $u->execute([$client['id']]);
    $updates = $u->fetchAll();
    $f = $db->prepare("SELECT * FROM tp_client_files WHERE client_id = ? ORDER BY id DESC");
    $f->execute([$client['id']]);
    $files = $f->fetchAll();
}
$bookings = $db->query("SELECT id, full_name, service, preferred_date FROM tp_bookings ORDER BY id DESC LIMIT 100")->fetchAll();
$mailReady = Mailer::isConfigured(Mailer::config($db));
$csrf_token = Security::generateCSRF();
$link = $client ? $portalBase . $client['token'] : '';
$wa = preg_replace('/\D/', '', (string)($c['client_phone'] ?? ''));
if (strlen($wa) === 10 && $wa[0] === '0') $wa = '250' . substr($wa, 1);

$pageTitle = $client ? 'Client: ' . $client['client_name'] : 'New Client Portal';
$activePage = 'clients.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .portal-link { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .portal-link form { display: inline-flex; margin: 0; }
        .portal-link input { flex: 1 1 320px; font-family: monospace; font-size: .85rem; }
        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; }
        .two-col > .form-card { max-width: none; }
        @media (max-width: 1000px) { .two-col { grid-template-columns: 1fr; } }
        .list-row { display: flex; justify-content: space-between; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--border); }
        .list-row p { white-space: pre-wrap; margin-top: 2px; }
        output { font-weight: 700; color: var(--primary-blue); }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-user-lock"></i> <?= $client ? Security::escape($client['client_name']) : 'New client portal' ?></h3>
            <a href="clients.php" style="color: var(--primary-blue); text-decoration: none; font-weight: 600;"><i class="fas fa-arrow-left"></i> All clients</a>
        </header>
        <div class="content-area">
            <?= $message ?>
            <?php if ($client): ?>
            <div class="form-card" style="max-width: none;">
                <label style="font-weight: 600; color: var(--primary-navy);"><i class="fas fa-link"></i> Private link for the client</label>
                <div class="portal-link" style="margin-top: 8px;">
                    <input type="text" class="form-control" id="portal-url" value="<?= Security::escape($link) ?>" readonly onclick="this.select()">
                    <button type="button" class="btn btn-light btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('portal-url').value).then(() => { this.textContent = 'Copied!'; })"><i class="far fa-copy"></i> Copy</button>
                    <a href="<?= Security::escape($link) ?>" target="_blank" rel="noopener" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> Open</a>
                    <?php if (strlen($wa) >= 9): ?><a href="https://wa.me/<?= $wa ?>?text=<?= rawurlencode("Hello {$client['client_name']}, you can follow your project here: $link") ?>" target="_blank" rel="noopener" class="btn btn-light btn-sm"><i class="fab fa-whatsapp"></i> Send on WhatsApp</a><?php endif; ?>
                    <form method="POST" style="display: inline;"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button name="send_link" value="1" class="btn btn-light btn-sm" <?= $mailReady && $client['client_email'] ? '' : 'disabled title="Needs the client email and Email Alerts set up"' ?>><i class="fas fa-envelope"></i> Email it</button></form>
                    <form method="POST" style="display: inline;" onsubmit="return confirm('Create a new link? The old one will stop working.');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button name="new_link" value="1" class="btn btn-light btn-sm"><i class="fas fa-sync"></i> New link</button></form>
                </div>
                <p class="form-hint" style="margin-top: 8px;">Anyone with this link can see the page, so share it only with your client. Last opened: <?= $client['last_seen'] ? date('M d, Y H:i', strtotime($client['last_seen'])) : 'never' ?>.</p>
            </div>
            <?php endif; ?>

            <div class="form-card" style="max-width: none;">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <div class="form-row">
                        <div class="form-group"><label>Client name</label><input type="text" name="client_name" class="form-control" required maxlength="120" value="<?= Security::escape($c['client_name']) ?>"></div>
                        <div class="form-group"><label>Project title</label><input type="text" name="project_title" class="form-control" maxlength="200" value="<?= Security::escape($c['project_title']) ?>" placeholder="e.g. School management website"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>Client email</label><input type="email" name="client_email" class="form-control" value="<?= Security::escape($c['client_email']) ?>"><p class="form-hint">Invoices of bookings made with this email are shown too.</p></div>
                        <div class="form-group"><label>Client phone</label><input type="tel" name="client_phone" class="form-control" value="<?= Security::escape($c['client_phone']) ?>"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>Linked booking (for its invoice)</label>
                            <select name="booking_id" class="form-control">
                                <option value="0">— none —</option>
                                <?php foreach ($bookings as $bk): ?><option value="<?= (int)$bk['id'] ?>" <?= (int)$c['booking_id'] === (int)$bk['id'] ? 'selected' : '' ?>>#<?= (int)$bk['id'] ?> <?= Security::escape($bk['full_name'] . ' – ' . $bk['service'] . ' (' . $bk['preferred_date'] . ')') ?></option><?php endforeach; ?>
                            </select></div>
                        <div class="form-group"><label>Stage</label>
                            <select name="status" class="form-control" id="stage">
                                <?php foreach ($stages as $k => $l): ?><option value="<?= $k ?>" <?= $c['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                            </select></div>
                    </div>
                    <div class="form-group"><label>Progress: <output id="pg-out"><?= (int)$c['progress'] ?>%</output></label>
                        <input type="range" name="progress" min="0" max="100" step="5" value="<?= (int)$c['progress'] ?>" style="width: 100%;" oninput="document.getElementById('pg-out').textContent = this.value + '%'"></div>
                    <div class="form-group"><label>Note for the client (shown under the progress bar)</label><textarea name="notes" class="form-control" rows="3" maxlength="3000"><?= Security::escape($c['notes']) ?></textarea></div>
                    <div class="form-group"><label><input type="checkbox" name="is_active" value="1" <?= $c['is_active'] ? 'checked' : '' ?>> Link is active</label></div>
                    <button type="submit" name="save_client" value="1" class="btn-save"><i class="fas fa-save"></i> <?= $client ? 'Save' : 'Create portal' ?></button>
                </form>
            </div>

            <?php if ($client): ?>
            <div class="two-col">
                <div class="form-card">
                    <h4 style="color: var(--primary-navy); margin-bottom: 12px;"><i class="fas fa-stream"></i> Updates</h4>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <textarea name="update_text" class="form-control" rows="3" maxlength="2000" placeholder="e.g. The home page design is ready – please check the file below."></textarea>
                        <label style="display: block; margin: 8px 0; font-weight: 400;"><input type="checkbox" name="email_update" value="1" <?= $mailReady && $client['client_email'] ? 'checked' : 'disabled' ?>> Also email it to the client</label>
                        <button name="add_update" value="1" class="btn-save btn-sm"><i class="fas fa-plus"></i> Post update</button>
                    </form>
                    <?php foreach ($updates as $u): ?>
                        <div class="list-row">
                            <div><small><?= date('M d, Y H:i', strtotime($u['created_at'])) ?></small><p><?= Security::escape($u['message']) ?></p></div>
                            <form method="POST" onsubmit="return confirm('Delete this update?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button name="delete_update" value="<?= (int)$u['id'] ?>" class="btn-danger btn-sm"><i class="fas fa-trash"></i></button></form>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="form-card">
                    <h4 style="color: var(--primary-navy); margin-bottom: 12px;"><i class="fas fa-folder-open"></i> Files</h4>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <input type="text" name="label" class="form-control" maxlength="150" placeholder="File name shown to the client (optional)" style="margin-bottom: 8px;">
                        <input type="file" name="file" class="form-control" accept="<?= '.' . implode(',.', $fileTypes) ?>">
                        <p class="form-hint"><?= strtoupper(implode(', ', $fileTypes)) ?> · up to 10 MB. Files are private: only this link can download them.</p>
                        <button name="upload_file" value="1" class="btn-save btn-sm" style="margin-top: 6px;"><i class="fas fa-upload"></i> Share file</button>
                    </form>
                    <?php foreach ($files as $f): ?>
                        <div class="list-row">
                            <div><strong><?= Security::escape($f['label']) ?></strong> <span class="badge badge-muted"><?= strtoupper(pathinfo($f['file_path'], PATHINFO_EXTENSION)) ?></span><br><small><?= date('M d, Y', strtotime($f['created_at'])) ?></small></div>
                            <form method="POST" onsubmit="return confirm('Remove this file?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button name="delete_file" value="<?= (int)$f['id'] ?>" class="btn-danger btn-sm"><i class="fas fa-trash"></i></button></form>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
