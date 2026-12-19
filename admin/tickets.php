<?php
// admin/tickets.php - IT Support Ticketing System Management
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
require_once __DIR__ . '/../app/Helpers/Attachments.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'tickets', 'view');
$canEdit = Rbac::can($db, 'tickets', 'edit');
$message = '';

$statuses = ['open' => 'Open', 'assigned' => 'Assigned', 'in_progress' => 'In Progress', 'waiting_client' => 'Waiting for Client', 'resolved' => 'Resolved', 'closed' => 'Closed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    Rbac::requirePermission($db, 'tickets', 'edit');
    $action = (string)($_POST['action'] ?? '');
    $tid = (int)($_POST['ticket_id'] ?? 0);

    if ($action === 'update_ticket' && $tid > 0) {
        $status = array_key_exists($_POST['status'] ?? '', $statuses) ? $_POST['status'] : 'open';
        $assign = !empty($_POST['assigned_admin_id']) ? (int)$_POST['assigned_admin_id'] : null;
        $notes  = trim((string)($_POST['resolution_notes'] ?? ''));
        $done   = in_array($status, ['resolved', 'closed'], true) ? date('Y-m-d H:i:s') : null;
        $db->prepare("UPDATE tp_support_tickets SET status=?, assigned_admin_id=?, resolution_notes=?, completed_at=COALESCE(completed_at, ?) WHERE id=?")
           ->execute([$status, $assign, $notes, $done, $tid]);
        Security::logEvent($db, 'ticket_updated', 'info', "Updated ticket #{$tid} to status {$status}");
        $message = "<div class='alert alert-success'>Ticket updated!</div>";
    } elseif ($action === 'reply_ticket' && $tid > 0) {
        $body = trim((string)($_POST['body'] ?? ''));
        $internal = !empty($_POST['is_internal']) ? 1 : 0;
        if ($body !== '') {
            $db->prepare("INSERT INTO tp_support_ticket_messages (ticket_id, sender_type, sender_name, body, is_internal) VALUES (?, 'admin', ?, ?, ?)")
               ->execute([$tid, $_SESSION['admin_username'] ?? 'Support', $body, $internal]);
            $mid = (int)$db->lastInsertId();
            if (!empty($_FILES['attachment']['name'])) {
                $tRow = $db->prepare("SELECT client_id FROM tp_support_tickets WHERE id = ?");
                $tRow->execute([$tid]);
                $tCid = $tRow->fetchColumn() ?: null;
                Attachments::saveUpload($db, $_FILES['attachment'], 'ticket_message', $mid, $tCid ? (int)$tCid : null, $_SESSION['admin_username'] ?? 'Support');
            }
            if (!$internal) {
                $db->prepare("UPDATE tp_support_tickets SET status = IF(status='open','in_progress',status), updated_at=NOW() WHERE id=?")->execute([$tid]);
            }
            $message = "<div class='alert alert-success'>" . ($internal ? 'Internal note added.' : 'Reply sent to ticket thread.') . "</div>";
        }
    }
}

$statusFilter = trim((string)($_GET['status'] ?? ''));
$params = [];
$where = '';
if (array_key_exists($statusFilter, $statuses)) {
    $where = "WHERE t.status = ?";
    $params[] = $statusFilter;
}
$tickets = [];
try {
    $s = $db->prepare("SELECT t.*, a.username AS assignee FROM tp_support_tickets t LEFT JOIN tp_admins a ON a.id = t.assigned_admin_id $where ORDER BY t.id DESC LIMIT 200");
    $s->execute($params);
    $tickets = $s->fetchAll();
} catch (Throwable $e) {}

$selected = null;
$thread = [];
if (!empty($_GET['id'])) {
    $s = $db->prepare("SELECT * FROM tp_support_tickets WHERE id = ?");
    $s->execute([(int)$_GET['id']]);
    $selected = $s->fetch() ?: null;
    if ($selected) {
        $ms = $db->prepare("SELECT * FROM tp_support_ticket_messages WHERE ticket_id = ? ORDER BY id ASC");
        $ms->execute([(int)$selected['id']]);
        $thread = $ms->fetchAll();
        $tkAtts = Attachments::forOwners($db, 'ticket_message', array_column($thread, 'id'));
    }
}

$admins = $db->query("SELECT id, username FROM tp_admins ORDER BY username ASC")->fetchAll();
$csrf = Security::generateCSRF();
$pageTitle = 'Support Tickets';
$activePage = 'tickets.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-life-ring"></i> IT Support Tickets</h3>
        <div class="quick-links">
            <a href="../public/support.php" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-external-link-alt"></i> Public Ticket Form</a>
        </div>
    </header>
    <?= $message ?>

    <div class="content-area split">
        <div class="data-card" style="width:100%;">
            <div class="table-controls">
                <h3 style="margin:0;">Ticket Queue (<?= count($tickets) ?>)</h3>
                <form method="GET" class="search-form">
                    <select name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">All Statuses</option>
                        <?php foreach ($statuses as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <table>
                <thead><tr><th>Ticket #</th><th>Subject</th><th>Requester</th><th>Priority</th><th>Status</th><th></th></tr></thead>
                <tbody>
                <?php if (!$tickets): ?><tr><td colspan="6" class="empty-row">No support tickets yet.</td></tr>
                <?php else: foreach ($tickets as $tk): ?>
                    <tr>
                        <td><code><?= Security::escape($tk['ticket_no']) ?></code></td>
                        <td><strong><?= Security::escape($tk['subject']) ?></strong><br><small><?= Security::escape(ucfirst($tk['category'])) ?></small></td>
                        <td><?= Security::escape($tk['requester_name']) ?><br><small><?= Security::escape($tk['requester_email']) ?></small></td>
                        <td><span class="badge <?= in_array($tk['priority'], ['high','urgent'], true) ? 'badge-danger' : 'badge-muted' ?>"><?= strtoupper(Security::escape($tk['priority'])) ?></span></td>
                        <td><span class="badge <?= in_array($tk['status'], ['resolved','closed'], true) ? 'badge-success' : 'badge-warning' ?>"><?= Security::escape($statuses[$tk['status']] ?? $tk['status']) ?></span></td>
                        <td><a href="?id=<?= (int)$tk['id'] ?>" class="btn btn-primary btn-sm">Open</a></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($selected): ?>
    <div class="data-card" style="margin-top:20px;">
        <h3>Ticket <?= Security::escape($selected['ticket_no']) ?> — <?= Security::escape($selected['subject']) ?></h3>
        <p style="margin-bottom:14px; color:var(--text-secondary);">
            From <strong><?= Security::escape($selected['requester_name']) ?></strong> (<?= Security::escape($selected['requester_email']) ?>)
            · Created <?= Security::escape($selected['created_at']) ?>
            <?php if ($selected['completed_at']): ?> · Completed <?= Security::escape($selected['completed_at']) ?><?php endif; ?>
        </p>
        <div style="padding:14px; border:1px solid var(--border); border-radius:10px; margin-bottom:18px; white-space:pre-wrap;"><?= Security::escape($selected['description']) ?></div>

        <?php if ($canEdit): ?>
        <form method="POST" style="margin-bottom:20px; padding-bottom:16px; border-bottom:1px solid var(--border);">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="update_ticket">
            <input type="hidden" name="ticket_id" value="<?= (int)$selected['id'] ?>">
            <div class="form-row">
                <div class="form-group"><label>Status</label>
                    <select name="status" class="form-control">
                        <?php foreach ($statuses as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= $selected['status'] === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Assigned Technician</label>
                    <select name="assigned_admin_id" class="form-control">
                        <option value="">— Unassigned —</option>
                        <?php foreach ($admins as $a): ?>
                            <option value="<?= (int)$a['id'] ?>" <?= (int)$selected['assigned_admin_id'] === (int)$a['id'] ? 'selected' : '' ?>><?= Security::escape($a['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-group"><label>Resolution Notes</label><textarea name="resolution_notes" class="form-control" rows="2"><?= Security::escape($selected['resolution_notes'] ?? '') ?></textarea></div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save"></i> Update Ticket</button>
        </form>
        <?php endif; ?>

        <h4 style="margin-bottom:10px;">Conversation Thread</h4>
        <div class="msg-thread">
            <?php if (!$thread): ?><p class="form-hint">No replies yet.</p>
            <?php else: foreach ($thread as $m): ?>
                <div class="thread-bubble <?= $m['sender_type'] === 'admin' ? 'from-admin' : 'from-client' ?> <?= !empty($m['is_internal']) ? 'is-internal' : '' ?>">
                    <strong><?= Security::escape($m['sender_name']) ?> <?= !empty($m['is_internal']) ? '(Internal Note)' : '' ?></strong>
                    <small><?= Security::escape($m['created_at']) ?></small>
                    <p style="margin-top:6px; white-space:pre-wrap;"><?= Security::escape($m['body']) ?></p>
                    <?php foreach ($tkAtts[(int)$m['id']] ?? [] as $att): ?>
                        <a href="attachment.php?id=<?= (int)$att['id'] ?>" class="badge badge-muted" style="margin-top:6px;"><i class="fas fa-paperclip"></i> <?= Security::escape($att['original_name']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; endif; ?>
        </div>

        <?php if ($canEdit): ?>
        <form method="POST" enctype="multipart/form-data" style="margin-top:14px;">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="reply_ticket">
            <input type="hidden" name="ticket_id" value="<?= (int)$selected['id'] ?>">
            <textarea name="body" class="form-control" rows="3" required placeholder="Write a response or internal note..."></textarea>
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px; flex-wrap:wrap; gap:10px;">
                <label style="margin:0;"><input type="checkbox" name="is_internal" value="1"> Internal staff note (hidden from client)</label>
                <input type="file" name="attachment" style="font-size:.82rem;">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-paper-plane"></i> Send Reply</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
