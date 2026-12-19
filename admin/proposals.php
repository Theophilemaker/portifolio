<?php
// admin/proposals.php - professional proposals the client can accept online
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('finance');
require_once '../app/Helpers/Settings.php';

$db = (new Database())->getConnection();
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '') && isset($_POST['delete_id'])) {
    $db->prepare("DELETE FROM tp_proposals WHERE id = ?")->execute([(int)$_POST['delete_id']]);
    $message = "<div class='alert alert-success'>Proposal deleted. Its link no longer works.</div>";
}
$rows = $db->query("SELECT * FROM tp_proposals ORDER BY id DESC")->fetchAll();
$badge = ['draft' => ['Draft', 'badge-muted'], 'sent' => ['Sent', 'badge-warning'], 'accepted' => ['Accepted', 'badge-success'], 'declined' => ['Declined', 'badge-danger']];
$csrf_token = Security::generateCSRF();
$pageTitle = 'Proposals';
$activePage = 'proposals.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar"><h3><i class="fas fa-file-signature"></i> Proposals</h3><a href="proposal_edit.php" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> New proposal</a></header>
        <div class="content-area">
            <?= $message ?>
            <div class="info-msg" style="margin-bottom: 16px;">Tip: open <a href="quotes.php">Quote Requests</a> and click <strong>Proposal</strong> to start from what the client asked for. The client reads it online and clicks <strong>Accept</strong>. Their name, the date, time and IP address are recorded.</div>
            <div class="data-card">
                <table>
                    <thead><tr><th>Proposal</th><th>Client</th><th>Price</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$rows): ?><tr><td colspan="5" class="empty-row">No proposals yet.</td></tr><?php endif; ?>
                    <?php foreach ($rows as $r): [$bl, $bc] = $badge[$r['status']] ?? ['?', 'badge-muted']; $expired = $r['status'] === 'sent' && $r['valid_until'] && $r['valid_until'] < date('Y-m-d'); ?>
                        <tr>
                            <td><strong><?= Security::escape($r['title']) ?></strong><br><small>#<?= (int)$r['id'] ?> · <?= date('M d, Y', strtotime($r['created_at'])) ?><?= $r['viewed_at'] ? ' · opened ' . date('M d', strtotime($r['viewed_at'])) : '' ?></small></td>
                            <td><?= Security::escape($r['client_name']) ?><br><small><?= Security::escape($r['client_email']) ?></small></td>
                            <td style="white-space: nowrap; font-weight: 700;"><?= number_format((float)$r['price']) ?> <?= Security::escape($r['currency']) ?></td>
                            <td><span class="badge <?= $bc ?>"><?= $bl ?></span><?= $expired ? ' <span class="badge badge-muted">expired</span>' : '' ?>
                                <?php if ($r['status'] === 'accepted'): ?><br><small>by <?= Security::escape($r['accepted_name']) ?>, <?= date('M d H:i', strtotime($r['accepted_at'])) ?></small><?php endif; ?></td>
                            <td><div class="actions">
                                <a href="proposal_edit.php?id=<?= (int)$r['id'] ?>" class="btn-edit" title="Edit / send"><i class="fas fa-edit"></i></a>
                                <a href="../public/proposal.php?t=<?= Security::escape($r['token']) ?>&amp;preview=1" target="_blank" class="btn btn-light btn-sm" title="Preview"><i class="fas fa-eye"></i></a>
                                <form method="POST" onsubmit="return confirm('Delete this proposal?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$r['id'] ?>"><button class="btn-danger"><i class="fas fa-trash"></i></button></form>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
