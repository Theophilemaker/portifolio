<?php
// admin/growth.php - Unified Manager: Digital Products, Careers, Downloads, System Status & Feedback Surveys
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
require_once __DIR__ . '/../app/Helpers/Upload.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'portfolio', 'view');
$canEdit = Rbac::can($db, 'portfolio', 'edit');
$message = '';

$tabs = ['products' => 'Digital Store', 'careers' => 'Careers & Internships', 'downloads' => 'Download Center', 'status' => 'System Status', 'surveys' => 'Feedback Surveys'];
$tab = array_key_exists($_GET['tab'] ?? '', $tabs) ? $_GET['tab'] : 'products';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    Rbac::requirePermission($db, 'portfolio', 'edit');
    $act = (string)($_POST['action'] ?? '');

    if ($act === 'add_product') {
        $title = trim((string)($_POST['title'] ?? ''));
        $slug  = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $title), '-')) . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        $cat   = in_array($_POST['category'] ?? '', ['template', 'source_code', 'ui_component', 'documentation', 'learning'], true) ? $_POST['category'] : 'template';
        $price = max(0, (float)($_POST['price'] ?? 0));
        $curr  = in_array($_POST['currency'] ?? '', ['RWF', 'USD', 'EUR'], true) ? $_POST['currency'] : 'RWF';
        $desc  = trim((string)($_POST['description'] ?? ''));
        $prev  = trim((string)($_POST['preview_url'] ?? ''));
        $dl    = trim((string)($_POST['download_url'] ?? ''));
        if ($title !== '') {
            $db->prepare("INSERT INTO tp_digital_products (title, slug, category, description, price, currency, download_url, preview_url, is_published) VALUES (?,?,?,?,?,?,?,?,1)")
               ->execute([$title, $slug, $cat, $desc, $price, $curr, $dl, $prev]);
            $message = "<div class='alert alert-success'>Digital product added!</div>";
        }
    } elseif ($act === 'del_product') {
        $db->prepare("DELETE FROM tp_digital_products WHERE id = ?")->execute([(int)$_POST['id']]);
        $message = "<div class='alert alert-success'>Product deleted.</div>";
    } elseif ($act === 'add_career') {
        $title = trim((string)($_POST['title'] ?? ''));
        $type  = in_array($_POST['type'] ?? '', ['internship', 'full_time', 'part_time', 'contract', 'collaboration'], true) ? $_POST['type'] : 'internship';
        $loc   = trim((string)($_POST['location'] ?? 'Kigali / Remote'));
        $desc  = trim((string)($_POST['description'] ?? ''));
        $req   = trim((string)($_POST['requirements'] ?? ''));
        $url   = trim((string)($_POST['apply_url'] ?? ''));
        $dead  = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['deadline'] ?? '')) ? $_POST['deadline'] : null;
        if ($title !== '') {
            $db->prepare("INSERT INTO tp_careers (title, type, location, description, requirements, apply_url, deadline, is_open) VALUES (?,?,?,?,?,?,?,1)")
               ->execute([$title, $type, $loc, $desc, $req, $url, $dead]);
            $message = "<div class='alert alert-success'>Opportunity posted!</div>";
        }
    } elseif ($act === 'del_career') {
        $db->prepare("DELETE FROM tp_careers WHERE id = ?")->execute([(int)$_POST['id']]);
        $message = "<div class='alert alert-success'>Opportunity removed.</div>";
    } elseif ($act === 'add_download') {
        $title = trim((string)($_POST['title'] ?? ''));
        $cat   = trim((string)($_POST['category'] ?? 'documentation'));
        $ver   = trim((string)($_POST['file_version'] ?? '1.0'));
        $desc  = trim((string)($_POST['description'] ?? ''));
        if ($title !== '' && !empty($_FILES['file']['name'])) {
            $uploaded = Upload::file($_FILES['file'], '../public/uploads/downloads/', ['pdf', 'zip', 'txt', 'md', 'json', 'csv', 'png', 'jpg', 'jpeg', 'webp'], 10485760);
            if ($uploaded) {
                $db->prepare("INSERT INTO tp_downloads (title, category, description, file_path, file_version, is_published) VALUES (?,?,?,?,?,1)")
                   ->execute([$title, $cat, $desc, 'uploads/downloads/' . $uploaded, $ver]);
                $message = "<div class='alert alert-success'>Download uploaded safely!</div>";
            } else {
                $message = "<div class='alert alert-error'>Upload rejected. Allowed: PDF, ZIP, TXT, MD, JSON, CSV, PNG, JPG, WEBP (max 10 MB).</div>";
            }
        }
    } elseif ($act === 'del_download') {
        $s = $db->prepare("SELECT file_path FROM tp_downloads WHERE id = ?");
        $s->execute([(int)$_POST['id']]);
        Upload::delete($s->fetchColumn());
        $db->prepare("DELETE FROM tp_downloads WHERE id = ?")->execute([(int)$_POST['id']]);
        $message = "<div class='alert alert-success'>Download deleted.</div>";
    } elseif ($act === 'update_status') {
        $sid = (int)($_POST['id'] ?? 0);
        $st  = in_array($_POST['status'] ?? '', ['operational', 'degraded', 'maintenance', 'outage'], true) ? $_POST['status'] : 'operational';
        $up  = trim((string)($_POST['uptime_label'] ?? '99.9%'));
        $nt  = trim((string)($_POST['note'] ?? ''));
        $db->prepare("UPDATE tp_system_status SET status=?, uptime_label=?, note=? WHERE id=?")->execute([$st, $up, $nt, $sid]);
        $message = "<div class='alert alert-success'>System status updated!</div>";
    } elseif ($act === 'approve_survey') {
        $db->prepare("UPDATE tp_feedback_surveys SET is_approved = 1 - is_approved WHERE id = ?")->execute([(int)$_POST['id']]);
        $message = "<div class='alert alert-success'>Survey visibility toggled.</div>";
    }
}

$csrf = Security::generateCSRF();
$pageTitle = 'Growth Modules';
$activePage = 'growth.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-rocket"></i> Growth &amp; Platform Modules</h3>
        <div class="quick-links">
            <?php foreach ($tabs as $tk => $tl): ?>
                <a href="?tab=<?= $tk ?>" class="btn <?= $tab === $tk ? 'btn-primary' : 'btn-light' ?> btn-sm"><?= Security::escape($tl) ?></a>
            <?php endforeach; ?>
        </div>
    </header>
    <?= $message ?>

    <?php if ($tab === 'products'):
        $rows = $db->query("SELECT * FROM tp_digital_products ORDER BY id DESC")->fetchAll();
    ?>
        <?php if ($canEdit): ?>
        <div class="form-card">
            <h3>Add Digital Product</h3>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="add_product">
                <div class="form-row">
                    <input type="text" name="title" class="form-control" placeholder="Product Title" required>
                    <select name="category" class="form-control"><option value="template">Template</option><option value="source_code">Source Code</option><option value="ui_component">UI Component</option><option value="documentation">Documentation</option><option value="learning">Learning Material</option></select>
                    <input type="number" step="0.01" min="0" name="price" class="form-control" placeholder="Price (0 for Free)" value="0">
                    <select name="currency" class="form-control"><option>RWF</option><option>USD</option><option>EUR</option></select>
                    <input type="url" name="preview_url" class="form-control" placeholder="Preview URL (optional)">
                    <input type="text" name="download_url" class="form-control" placeholder="Download URL or uploads/... (for free items)">
                </div>
                <textarea name="description" class="form-control" rows="2" placeholder="Description"></textarea>
                <button type="submit" class="btn btn-primary btn-sm">Add Product</button>
            </form>
        </div>
        <?php endif; ?>
        <div class="data-card">
            <p class="form-hint" style="margin-bottom:10px;">Public page: <a href="../public/store.php" target="_blank">store.php</a></p>
            <table><thead><tr><th>Title</th><th>Category</th><th>Price</th><th></th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?>
                <tr><td><strong><?= Security::escape($r['title']) ?></strong></td><td><?= Security::escape($r['category']) ?></td><td><?= Security::escape($r['price'] . ' ' . $r['currency']) ?></td>
                <td><?php if ($canEdit): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="del_product"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn-danger btn-sm"><i class="fas fa-trash"></i></button></form><?php endif; ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>

    <?php elseif ($tab === 'careers'):
        $rows = $db->query("SELECT * FROM tp_careers ORDER BY id DESC")->fetchAll();
    ?>
        <?php if ($canEdit): ?>
        <div class="form-card">
            <h3>Post Career / Internship</h3>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="add_career">
                <div class="form-row">
                    <input type="text" name="title" class="form-control" placeholder="Role Title" required>
                    <select name="type" class="form-control"><option value="internship">Internship</option><option value="full_time">Full-time</option><option value="part_time">Part-time</option><option value="contract">Contract</option><option value="collaboration">Collaboration</option></select>
                    <input type="text" name="location" class="form-control" placeholder="Location" value="Kigali / Remote">
                    <input type="date" name="deadline" class="form-control">
                </div>
                <textarea name="description" class="form-control" rows="2" placeholder="Description"></textarea>
                <textarea name="requirements" class="form-control" rows="2" placeholder="Requirements"></textarea>
                <input type="url" name="apply_url" class="form-control" placeholder="Apply URL (optional)">
                <button type="submit" class="btn btn-primary btn-sm">Post Opportunity</button>
            </form>
        </div>
        <?php endif; ?>
        <div class="data-card">
            <p class="form-hint" style="margin-bottom:10px;">Public page: <a href="../public/careers.php" target="_blank">careers.php</a></p>
            <table><thead><tr><th>Role</th><th>Type</th><th>Location</th><th>Deadline</th><th></th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?>
                <tr><td><strong><?= Security::escape($r['title']) ?></strong></td><td><?= Security::escape($r['type']) ?></td><td><?= Security::escape($r['location']) ?></td><td><?= Security::escape($r['deadline'] ?? '—') ?></td>
                <td><?php if ($canEdit): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="del_career"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn-danger btn-sm"><i class="fas fa-trash"></i></button></form><?php endif; ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>

    <?php elseif ($tab === 'downloads'):
        $rows = $db->query("SELECT * FROM tp_downloads ORDER BY id DESC")->fetchAll();
    ?>
        <?php if ($canEdit): ?>
        <div class="form-card">
            <h3>Upload Approved Resource</h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="add_download">
                <div class="form-row">
                    <input type="text" name="title" class="form-control" placeholder="Resource Title" required>
                    <input type="text" name="category" class="form-control" placeholder="Category" value="documentation">
                    <input type="text" name="file_version" class="form-control" placeholder="Version" value="1.0">
                    <input type="file" name="file" class="form-control" required>
                </div>
                <textarea name="description" class="form-control" rows="2" placeholder="Description"></textarea>
                <button type="submit" class="btn btn-primary btn-sm">Upload Safely</button>
            </form>
        </div>
        <?php endif; ?>
        <div class="data-card">
            <p class="form-hint" style="margin-bottom:10px;">Public page: <a href="../public/downloads.php" target="_blank">downloads.php</a></p>
            <table><thead><tr><th>Title</th><th>Category</th><th>Version</th><th>Downloads</th><th></th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?>
                <tr><td><strong><?= Security::escape($r['title']) ?></strong></td><td><?= Security::escape($r['category']) ?></td><td><?= Security::escape($r['file_version']) ?></td><td><?= (int)$r['downloads_count'] ?></td>
                <td><?php if ($canEdit): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="del_download"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn-danger btn-sm"><i class="fas fa-trash"></i></button></form><?php endif; ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>

    <?php elseif ($tab === 'status'):
        $rows = $db->query("SELECT * FROM tp_system_status ORDER BY display_order ASC, id ASC")->fetchAll();
    ?>
        <div class="data-card">
            <p class="form-hint" style="margin-bottom:10px;">Public page: <a href="../public/status.php" target="_blank">status.php</a></p>
            <table><thead><tr><th>Service</th><th>Status &amp; Details</th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= Security::escape($r['service_name']) ?></strong></td>
                    <td>
                        <form method="POST" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="update_status"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <select name="status" class="status-select">
                                <?php foreach (['operational', 'degraded', 'maintenance', 'outage'] as $st): ?><option value="<?= $st ?>" <?= $r['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?>
                            </select>
                            <input type="text" name="uptime_label" class="form-control" style="width:90px; margin:0;" value="<?= Security::escape($r['uptime_label']) ?>">
                            <input type="text" name="note" class="form-control" style="width:240px; margin:0;" value="<?= Security::escape($r['note'] ?? '') ?>">
                            <?php if ($canEdit): ?><button type="submit" class="btn btn-primary btn-sm">Update</button><?php endif; ?>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>

    <?php else:
        $rows = $db->query("SELECT * FROM tp_feedback_surveys ORDER BY id DESC")->fetchAll();
    ?>
        <div class="data-card">
            <table><thead><tr><th>Client</th><th>Project</th><th>Ratings</th><th>Comments</th><th>Status</th></tr></thead><tbody>
            <?php if (!$rows): ?><tr><td colspan="5" class="empty-row">No feedback surveys submitted yet.</td></tr>
            <?php else: foreach ($rows as $r): ?>
                <tr>
                    <td><strong><?= Security::escape($r['client_name']) ?></strong></td>
                    <td><?= Security::escape($r['project_name'] ?? '—') ?></td>
                    <td>Overall: <?= (int)$r['rating'] ?>/5 · Comm: <?= (int)$r['communication_rating'] ?>/5 · Qual: <?= (int)$r['quality_rating'] ?>/5</td>
                    <td><?= Security::escape($r['comments'] ?? '') ?></td>
                    <td><form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="action" value="approve_survey"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-light btn-sm"><?= $r['is_approved'] ? 'Approved' : 'Pending' ?></button></form></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody></table>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
