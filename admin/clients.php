<?php
// admin/clients.php - client portals (one private link per client project)
require_once 'includes/auth_check.php';

$db = (new Database())->getConnection();
require_once '../app/Helpers/Rbac.php';
Rbac::requirePermission($db, 'clients', 'view');
if ($_SERVER['REQUEST_METHOD'] === 'POST') Rbac::requirePermission($db, 'clients', 'delete');
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $id = (int)$_POST['delete_id'];
        $f = $db->prepare("SELECT file_path FROM tp_client_files WHERE client_id = ?");
        $f->execute([$id]);
        foreach ($f->fetchAll(PDO::FETCH_COLUMN) as $path) @unlink(__DIR__ . '/../app/storage/clients/' . basename($path));
        $db->prepare("DELETE FROM tp_client_files WHERE client_id = ?")->execute([$id]);
        $db->prepare("DELETE FROM tp_client_updates WHERE client_id = ?")->execute([$id]);
        $db->prepare("DELETE FROM tp_clients WHERE id = ?")->execute([$id]);
        $message = "<div class='alert alert-success'>Client portal deleted (with its files). The old link no longer works.</div>";
    }
}

$clients = $db->query("SELECT c.*, (SELECT COUNT(*) FROM tp_client_files f WHERE f.client_id = c.id) files, (SELECT COUNT(*) FROM tp_client_updates u WHERE u.client_id = c.id) updates FROM tp_clients c ORDER BY c.updated_at DESC")->fetchAll();
$csrf_token = Security::generateCSRF();
$stages = ['planning' => 'Planning', 'design' => 'Design', 'development' => 'Development', 'testing' => 'Testing', 'launched' => 'Launched'];

$pageTitle = 'Client Portal';
$activePage = 'clients.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-user-lock"></i> Client Portal</h3>
            <a href="client_edit.php" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> New client portal</a>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="info-msg" style="margin-bottom: 16px;">Each client gets a private link (no password) where they see the project progress, your updates, shared files and their invoices with a Mobile Money "Pay now" box. Tip: open a booking and click <strong>Portal</strong> to create one from it.</div>
            <div class="data-card">
                <table>
                    <thead><tr><th>Client</th><th>Project</th><th>Progress</th><th>Last opened</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$clients): ?><tr><td colspan="5" class="empty-row">No client portals yet. <a href="client_edit.php">Create the first one</a>.</td></tr><?php endif; ?>
                    <?php foreach ($clients as $c): ?>
                        <tr>
                            <td><strong><?= Security::escape($c['client_name']) ?></strong><br><small><?= Security::escape($c['client_email'] ?: '-') ?></small>
                                <?php if (!$c['is_active']): ?><br><span class="badge badge-muted">Link disabled</span><?php endif; ?></td>
                            <td><?= Security::escape($c['project_title'] ?: '-') ?><br><small><?= (int)$c['updates'] ?> updates · <?= (int)$c['files'] ?> files</small></td>
                            <td style="min-width: 150px;">
                                <span class="badge badge-muted"><?= $stages[$c['status']] ?? Security::escape($c['status']) ?></span> <strong><?= (int)$c['progress'] ?>%</strong>
                                <div style="height: 6px; background: var(--border); border-radius: 4px; margin-top: 6px;"><div style="height: 100%; width: <?= (int)$c['progress'] ?>%; background: var(--primary-blue); border-radius: 4px;"></div></div>
                            </td>
                            <td><?= $c['last_seen'] ? date('M d, H:i', strtotime($c['last_seen'])) : '<small>Never</small>' ?></td>
                            <td><div class="actions">
                                <a href="client_edit.php?id=<?= (int)$c['id'] ?>" class="btn-edit" title="Manage"><i class="fas fa-edit"></i></a>
                                <a href="../public/portal.php?t=<?= Security::escape($c['token']) ?>" target="_blank" rel="noopener" class="btn btn-light btn-sm" title="Open as the client sees it"><i class="fas fa-eye"></i></a>
                                <form method="POST" onsubmit="return confirm('Delete this client portal and all its files?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$c['id'] ?>"><button class="btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
