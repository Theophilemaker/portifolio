<?php
// admin/messages.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('messages');

$database = new Database();
$db = $database->getConnection();
$message = '';

// Handle Delete Request
$csrfOk = $_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$csrfOk) {
    $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
}
if ($csrfOk && isset($_POST['delete_id'])) {
    $stmt = $db->prepare("DELETE FROM tp_contact_messages WHERE id = ?");
    $stmt->execute([(int)$_POST['delete_id']]);
    $message = "<div class='alert alert-success'>Message deleted successfully.</div>";
}

// Handle Mark as Read/Unread Request
if ($csrfOk && isset($_POST['toggle_read_id'])) {
    $stmt = $db->prepare("UPDATE tp_contact_messages SET is_read = NOT is_read WHERE id = ?");
    $stmt->execute([(int)$_POST['toggle_read_id']]);
}
if ($csrfOk && isset($_POST['mark_all_read'])) {
    $db->exec("UPDATE tp_contact_messages SET is_read = 1");
    $message = "<div class='alert alert-success'>All messages marked as read.</div>";
}

// Fetch all messages
$messages = $db->query("SELECT * FROM tp_contact_messages ORDER BY created_at DESC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Messages';
$activePage = 'messages.php';
require __DIR__ . '/includes/header.php';
?>

    <!-- Main Content -->
    <main class="main-content">
        <header class="topbar">
            <h3 style="color: var(--primary-navy); margin: 0;">Contact Messages</h3>
            <div class="actions">
                <span style="font-size: 0.9rem; color: var(--text-secondary);"><?= count($messages) ?> Total Messages</span>
                <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button type="submit" name="mark_all_read" value="1" class="btn btn-light btn-sm"><i class="fas fa-check-double"></i> Mark all read</button></form>
            </div>
        </header>
        
        <div class="content-area">
            <?= $message ?>
            
            <?php if(empty($messages)): ?>
                <div style="text-align: center; padding: 50px; background: #fff; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
                    <i class="fas fa-inbox" style="font-size: 3rem; color: #ccc; margin-bottom: 15px;"></i>
                    <h3 style="color: var(--text-secondary); margin: 0;">No messages yet</h3>
                    <p style="color: #999;">When visitors use the contact form, their messages will appear here.</p>
                </div>
            <?php else: ?>
                <?php foreach($messages as $msg): ?>
                    <div class="message-card <?= $msg['is_read'] ? '' : 'unread' ?>">
                        <div class="msg-header">
                            <div>
                                <div class="msg-subject"><?= Security::escape($msg['subject']) ?></div>
                                <div class="msg-meta">
                                    From: <strong><?= Security::escape($msg['full_name']) ?></strong> 
                                    (<a href="mailto:<?= Security::escape($msg['email']) ?>" style="color: var(--primary-blue);"><?= Security::escape($msg['email']) ?></a>)
                                </div>
                            </div>
                            <div class="msg-meta">
                                <i class="far fa-clock"></i> <?= date('M d, Y H:i', strtotime($msg['created_at'])) ?>
                            </div>
                        </div>
                        <div class="msg-body"><?= nl2br(Security::escape($msg['message'])) ?></div>
                        
                        <div class="msg-actions">
                            <!-- Toggle Read/Unread Form -->
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="toggle_read_id" value="<?= $msg['id'] ?>">
                                <a class="btn btn-light" href="mailto:<?= Security::escape($msg['email']) ?>?subject=<?= rawurlencode('Re: ' . $msg['subject']) ?>"><i class="fas fa-reply"></i> Reply</a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-<?= $msg['is_read'] ? 'envelope' : 'check' ?>"></i> 
                                    Mark as <?= $msg['is_read'] ? 'Unread' : 'Read' ?>
                                </button>
                            </form>
                            
                            <!-- Delete Form -->
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this message?');">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="delete_id" value="<?= $msg['id'] ?>">
                                <button type="submit" class="btn btn-danger">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
