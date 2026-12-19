<?php
// admin/comments.php - approve or delete article comments
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Text.php';

$db = (new Database())->getConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $ids = array_map('intval', (array)($_POST['ids'] ?? [])) ?: [(int)($_POST['id'] ?? 0)];
        $in = implode(',', array_filter($ids)) ?: '0';
        switch ($_POST['action'] ?? '') {
            case 'approve': $db->exec("UPDATE tp_comments SET is_approved = 1 WHERE id IN ($in)"); $message = "<div class='alert alert-success'>Approved – now visible under the article.</div>"; break;
            case 'hide':    $db->exec("UPDATE tp_comments SET is_approved = 0 WHERE id IN ($in)"); $message = "<div class='alert alert-success'>Hidden from the website.</div>"; break;
            case 'delete':  $db->exec("DELETE FROM tp_comments WHERE id IN ($in)"); $message = "<div class='alert alert-success'>Deleted.</div>"; break;
        }
    }
}

$show = ($_GET['show'] ?? 'pending') === 'all' ? 'all' : 'pending';
$comments = $db->query("SELECT c.*, a.title FROM tp_comments c LEFT JOIN tp_articles a ON a.id = c.article_id " . ($show === 'pending' ? "WHERE c.is_approved = 0 " : "") . "ORDER BY c.id DESC LIMIT 300")->fetchAll();
$pending = (int)$db->query("SELECT COUNT(*) FROM tp_comments WHERE is_approved = 0")->fetchColumn();
$csrf_token = Security::generateCSRF();

$pageTitle = 'Comments';
$activePage = 'comments.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="far fa-comments"></i> Article Comments</h3>
            <div>
                <a href="comments.php" class="btn btn-sm <?= $show === 'pending' ? 'btn-primary' : 'btn-light' ?>">Waiting (<?= $pending ?>)</a>
                <a href="comments.php?show=all" class="btn btn-sm <?= $show === 'all' ? 'btn-primary' : 'btn-light' ?>">All</a>
            </div>
        </header>
        <div class="content-area">
            <?= $message ?>
            <form method="POST" class="data-card" id="bulk">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <?php if ($comments): ?>
                <div style="display: flex; gap: 8px; margin-bottom: 12px; flex-wrap: wrap;">
                    <button name="action" value="approve" class="btn-approve btn-sm"><i class="fas fa-check"></i> Approve selected</button>
                    <button name="action" value="delete" class="btn-danger btn-sm" onclick="return confirm('Delete the selected comments?');"><i class="fas fa-trash"></i> Delete selected</button>
                </div>
                <?php endif; ?>
                <table>
                    <thead><tr><th style="width: 30px;"><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c => c.checked = this.checked)" aria-label="Select all"></th><th>Comment</th><th>Article</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$comments): ?><tr><td colspan="5" class="empty-row"><?= $show === 'pending' ? 'Nothing waiting for approval. 🎉' : 'No comments yet.' ?></td></tr><?php endif; ?>
                    <?php foreach ($comments as $c): ?>
                        <tr>
                            <td><input type="checkbox" class="pick" name="ids[]" value="<?= (int)$c['id'] ?>"></td>
                            <td><strong><?= Security::escape($c['name']) ?></strong> <small><?= $c['email'] ? Security::escape($c['email']) : '' ?> · <?= date('M d, Y H:i', strtotime($c['created_at'])) ?></small>
                                <p style="margin-top: 4px; white-space: pre-wrap; max-width: 520px;"><?= Security::escape($c['content']) ?></p></td>
                            <td><?php if ($c['title']): ?><a href="../public/<?= Security::escape(Text::articleUrl(['id' => $c['article_id'], 'title' => $c['title']])) ?>#comments" target="_blank"><?= Security::escape($c['title']) ?></a><?php else: ?><em>deleted</em><?php endif; ?></td>
                            <td><?= $c['is_approved'] ? '<span class="badge badge-success">Visible</span>' : '<span class="badge badge-warning">Waiting</span>' ?></td>
                            <td><div class="actions">
                                <?php if (!$c['is_approved']): ?><button form="one" name="action" value="approve" class="btn-approve btn-sm" onclick="document.getElementById('one-id').value=<?= (int)$c['id'] ?>" title="Approve"><i class="fas fa-check"></i></button>
                                <?php else: ?><button form="one" name="action" value="hide" class="btn btn-light btn-sm" onclick="document.getElementById('one-id').value=<?= (int)$c['id'] ?>">Hide</button><?php endif; ?>
                                <?php if ($c['email']): ?><a href="mailto:<?= Security::escape($c['email']) ?>?subject=<?= rawurlencode('Re: your comment on "' . $c['title'] . '"') ?>" class="btn btn-light btn-sm" title="Reply"><i class="fas fa-reply"></i></a><?php endif; ?>
                                <button form="one" name="action" value="delete" class="btn-danger btn-sm" onclick="document.getElementById('one-id').value=<?= (int)$c['id'] ?>; return confirm('Delete this comment?');" title="Delete"><i class="fas fa-trash"></i></button>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </form>
            <form method="POST" id="one"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="id" id="one-id" value="0"></form>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
