<?php
// admin/guestbook.php - approve or delete visitor guestbook messages
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Api.php';

$db = (new Database())->getConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $ids = array_map('intval', (array)($_POST['ids'] ?? [])) ?: [(int)($_POST['id'] ?? 0)];
        $in = implode(',', array_filter($ids)) ?: '0';
        switch ($_POST['action'] ?? '') {
            case 'approve': $db->exec("UPDATE tp_guestbook SET is_approved = 1 WHERE id IN ($in)"); $message = "<div class='alert alert-success'>Approved – now on the guestbook wall.</div>"; break;
            case 'hide':    $db->exec("UPDATE tp_guestbook SET is_approved = 0 WHERE id IN ($in)"); $message = "<div class='alert alert-success'>Hidden from the website.</div>"; break;
            case 'delete':  $db->exec("DELETE FROM tp_guestbook WHERE id IN ($in)"); $message = "<div class='alert alert-success'>Deleted.</div>"; break;
        }
    }
}

$show = ($_GET['show'] ?? 'pending') === 'all' ? 'all' : 'pending';
$rows = $db->query("SELECT * FROM tp_guestbook " . ($show === 'pending' ? "WHERE is_approved = 0 " : "") . "ORDER BY id DESC LIMIT 300")->fetchAll();
$pending = (int)$db->query("SELECT COUNT(*) FROM tp_guestbook WHERE is_approved = 0")->fetchColumn();
$countries = $db->query("SELECT country, country_code, COUNT(*) n FROM tp_guestbook WHERE is_approved = 1 AND country IS NOT NULL GROUP BY country, country_code ORDER BY n DESC LIMIT 12")->fetchAll();
$csrf_token = Security::generateCSRF();

$pageTitle = 'Guestbook';
$activePage = 'guestbook.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-globe-africa"></i> Guestbook</h3>
            <div>
                <a href="guestbook.php" class="btn btn-sm <?= $show === 'pending' ? 'btn-primary' : 'btn-light' ?>">Waiting (<?= $pending ?>)</a>
                <a href="guestbook.php?show=all" class="btn btn-sm <?= $show === 'all' ? 'btn-primary' : 'btn-light' ?>">All</a>
                <a href="../public/#guestbook" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i></a>
            </div>
        </header>
        <div class="content-area">
            <?= $message ?>
            <?php if ($countries): ?>
                <div class="data-card" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                    <strong style="margin-right: 6px;">Visitors from:</strong>
                    <?php foreach ($countries as $c): ?><span class="badge badge-muted" style="font-size: .85rem;"><?= Api::flag($c['country_code']) ?> <?= Security::escape($c['country']) ?> · <?= (int)$c['n'] ?></span><?php endforeach; ?>
                </div>
            <?php endif; ?>
            <form method="POST" class="data-card">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <?php if ($rows): ?>
                <div style="display: flex; gap: 8px; margin-bottom: 12px; flex-wrap: wrap;">
                    <button name="action" value="approve" class="btn-approve btn-sm"><i class="fas fa-check"></i> Approve selected</button>
                    <button name="action" value="delete" class="btn-danger btn-sm" onclick="return confirm('Delete the selected messages?');"><i class="fas fa-trash"></i> Delete selected</button>
                </div>
                <?php endif; ?>
                <table>
                    <thead><tr><th style="width: 30px;"><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c => c.checked = this.checked)" aria-label="Select all"></th><th>Visitor</th><th>Message</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$rows): ?><tr><td colspan="5" class="empty-row"><?= $show === 'pending' ? 'Nothing waiting for approval. 🎉' : 'Nobody has signed yet.' ?></td></tr><?php endif; ?>
                    <?php foreach ($rows as $g): ?>
                        <tr>
                            <td><input type="checkbox" class="pick" name="ids[]" value="<?= (int)$g['id'] ?>"></td>
                            <td><span style="font-size: 1.4rem;"><?= Api::flag($g['country_code']) ?></span> <strong><?= Security::escape($g['name']) ?></strong><br><small><?= Security::escape($g['country'] ?: 'Unknown country') ?> · <?= date('M d, Y', strtotime($g['created_at'])) ?></small></td>
                            <td style="max-width: 460px; white-space: pre-wrap;"><?= Security::escape($g['message']) ?></td>
                            <td><?= $g['is_approved'] ? '<span class="badge badge-success">Visible</span>' : '<span class="badge badge-warning">Waiting</span>' ?></td>
                            <td><div class="actions">
                                <?php if (!$g['is_approved']): ?><button form="one" name="action" value="approve" class="btn-approve btn-sm" onclick="document.getElementById('one-id').value=<?= (int)$g['id'] ?>" title="Approve"><i class="fas fa-check"></i></button>
                                <?php else: ?><button form="one" name="action" value="hide" class="btn btn-light btn-sm" onclick="document.getElementById('one-id').value=<?= (int)$g['id'] ?>">Hide</button><?php endif; ?>
                                <button form="one" name="action" value="delete" class="btn-danger btn-sm" onclick="document.getElementById('one-id').value=<?= (int)$g['id'] ?>; return confirm('Delete this message?');" title="Delete"><i class="fas fa-trash"></i></button>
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
