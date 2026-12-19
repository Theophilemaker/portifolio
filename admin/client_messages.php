<?php
// admin/client_messages.php - Secure Client-to-Administrator Communication Center
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
require_once __DIR__ . '/../app/Helpers/Attachments.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'messages', 'view');
$canEdit = Rbac::can($db, 'messages', 'edit');
$message = '';

$activeClientId = (int)($_GET['client_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    Rbac::requirePermission($db, 'messages', 'edit');
    $cid = (int)($_POST['client_id'] ?? 0);
    $subject = trim((string)($_POST['subject'] ?? ''));
    $body = trim((string)($_POST['body'] ?? ''));
    if ($cid > 0 && $body !== '') {
        $db->prepare("INSERT INTO tp_client_messages (client_id, sender_type, sender_name, subject, body, is_read) VALUES (?, 'admin', ?, ?, ?, 1)")
           ->execute([$cid, $_SESSION['admin_username'] ?? 'Admin', $subject, $body]);
        $msgId = (int)$db->lastInsertId();
        if (!empty($_FILES['attachment']['name'])) {
            Attachments::saveUpload($db, $_FILES['attachment'], 'client_message', $msgId, $cid, $_SESSION['admin_username'] ?? 'Admin');
        }
        $activeClientId = $cid;
        $message = "<div class='alert alert-success'>Message sent to client!</div>";
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$clients = [];
try {
    $clients = $db->query("SELECT c.id, c.client_name, c.client_email,
                           (SELECT COUNT(*) FROM tp_client_messages m WHERE m.client_id = c.id AND m.sender_type='client' AND m.is_read=0) AS unread
                           FROM tp_clients c ORDER BY unread DESC, c.client_name ASC")->fetchAll();
} catch (Throwable $e) {}

$thread = [];
$activeClient = null;
if ($activeClientId > 0) {
    foreach ($clients as $cl) { if ((int)$cl['id'] === $activeClientId) $activeClient = $cl; }
    if ($activeClient) {
        $db->prepare("UPDATE tp_client_messages SET is_read = 1 WHERE client_id = ? AND sender_type = 'client'")->execute([$activeClientId]);
        $sql = "SELECT * FROM tp_client_messages WHERE client_id = ?" . ($q !== '' ? " AND (body LIKE ? OR subject LIKE ?)" : '') . " ORDER BY id ASC";
        $params = [$activeClientId];
        if ($q !== '') { $like = '%' . $q . '%'; $params[] = $like; $params[] = $like; }
        $s = $db->prepare($sql);
        $s->execute($params);
        $thread = $s->fetchAll();
        $msgAtts = Attachments::forOwners($db, 'client_message', array_column($thread, 'id'));
    }
}

$csrf = Security::generateCSRF();
$pageTitle = 'Client Messages';
$activePage = 'client_messages.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-comments"></i> Client Communication Center</h3>
        <a href="clients.php" class="btn btn-light btn-sm"><i class="fas fa-user-lock"></i> Manage Clients</a>
    </header>
    <?= $message ?>

    <div class="content-area split">
        <div class="form-card" style="width:300px;">
            <h3>Clients</h3>
            <?php if (!$clients): ?><p class="form-hint">No clients created yet.</p>
            <?php else: foreach ($clients as $cl): ?>
                <a href="?client_id=<?= (int)$cl['id'] ?>" class="list-item" style="color:inherit; padding:10px; border-radius:8px; <?= $activeClientId === (int)$cl['id'] ? 'background:rgba(124,58,237,.12);' : '' ?>">
                    <div><strong><?= Security::escape($cl['client_name']) ?></strong><br><small><?= Security::escape($cl['client_email']) ?></small></div>
                    <?php if (!empty($cl['unread'])): ?><span class="menu-badge"><?= (int)$cl['unread'] ?></span><?php endif; ?>
                </a>
            <?php endforeach; endif; ?>
        </div>

        <div class="data-card">
            <?php if (!$activeClient): ?>
                <p class="form-hint">Select a client on the left to view conversation history or send a message.</p>
            <?php else: ?>
                <div class="table-controls">
                    <h3 style="margin:0;">Conversation: <?= Security::escape($activeClient['client_name']) ?></h3>
                    <form method="GET" class="search-form">
                        <input type="hidden" name="client_id" value="<?= $activeClientId ?>">
                        <input type="text" name="q" class="form-control" placeholder="Search messages..." value="<?= Security::escape($q) ?>">
                        <button type="submit" class="btn btn-light btn-sm">Search</button>
                    </form>
                </div>
                <div class="msg-thread">
                    <?php if (!$thread): ?><p class="form-hint">No messages yet.</p>
                    <?php else: foreach ($thread as $m): ?>
                        <div class="thread-bubble <?= $m['sender_type'] === 'admin' ? 'from-admin' : 'from-client' ?>">
                            <strong><?= Security::escape($m['sender_name']) ?></strong>
                            <small><?= Security::escape($m['created_at']) ?></small>
                            <?php if (!empty($m['subject'])): ?><div style="font-weight:600; margin-top:4px;"><?= Security::escape($m['subject']) ?></div><?php endif; ?>
                            <p style="margin-top:4px; white-space:pre-wrap;"><?= Security::escape($m['body']) ?></p>
                            <?php foreach ($msgAtts[(int)$m['id']] ?? [] as $att): ?>
                                <a href="attachment.php?id=<?= (int)$att['id'] ?>" class="badge badge-muted" style="margin-top:6px;"><i class="fas fa-paperclip"></i> <?= Security::escape($att['original_name']) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
                <?php if ($canEdit): ?>
                <form method="POST" enctype="multipart/form-data" style="margin-top:16px;">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="client_id" value="<?= $activeClientId ?>">
                    <input type="text" name="subject" class="form-control" placeholder="Subject (optional)" maxlength="180">
                    <textarea name="body" class="form-control" rows="3" required placeholder="Type your message..."></textarea>
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                        <input type="file" name="attachment" style="font-size:.82rem;" title="Optional attachment (max 5 MB)">
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane"></i> Send Message</button>
                    </div>
                </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
