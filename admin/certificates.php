<?php
// admin/certificates.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Upload.php';

$database = new Database();
$db = $database->getConnection();
$message = '';
$edit_mode = false;
$edit_data = ['id'=>'', 'title'=>'', 'issuer'=>'', 'issue_date'=>'', 'credential_id'=>'', 'verification_url'=>'', 'image_path'=>'', 'description'=>''];

// Handle Delete
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $old = $db->prepare("SELECT image_path FROM tp_certificates WHERE id = ?");
        $old->execute([(int)$_POST['delete_id']]);
        Upload::delete($old->fetchColumn());
        $db->prepare("DELETE FROM tp_certificates WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Certificate deleted.</div>";
    }
}

// Handle Edit Fetch
if (isset($_GET['edit_id'])) {
    $stmt = $db->prepare("SELECT * FROM tp_certificates WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_id']]);
    $edit_data = $stmt->fetch();
    if ($edit_data) $edit_mode = true;
}

// Handle Add/Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_certificate'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $title = trim($_POST['title']);
        $issuer = trim($_POST['issuer']);
        $issue_date = trim($_POST['issue_date']);
        $credential_id = trim($_POST['credential_id']);
        $verification_url = trim($_POST['verification_url']);
        $description = trim($_POST['description']);
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $image_path = '';
        if ($id) { $cur = $db->prepare("SELECT image_path FROM tp_certificates WHERE id = ?"); $cur->execute([$id]); $image_path = (string)$cur->fetchColumn(); }

        // Handle Image Upload
        if (!empty($_FILES['image']['name'])) {
            $uploaded = Upload::file($_FILES['image'], '../public/uploads/certificates/', ['jpg', 'jpeg', 'png', 'webp', 'pdf'], 5242880);
            if ($uploaded) {
                if (!empty($image_path)) Upload::delete($image_path);
                $image_path = 'uploads/certificates/' . $uploaded;
            } else {
                $message = "<div class='alert alert-error' style='background:#f8d7da; color:#721c24;'>Upload failed. Use a JPG, PNG, WEBP or PDF file under 5MB.</div>";
            }
        }

        if (!$message) {
            if ($id) {
                $stmt = $db->prepare("UPDATE tp_certificates SET title=?, issuer=?, issue_date=?, credential_id=?, verification_url=?, description=?, image_path=? WHERE id=?");
                $stmt->execute([$title, $issuer, $issue_date, $credential_id, $verification_url, $description, $image_path, $id]);
                $message = "<div class='alert alert-success'>Certificate updated!</div>";
                $edit_mode = false;
                $edit_data = ['id'=>'', 'title'=>'', 'issuer'=>'', 'issue_date'=>'', 'credential_id'=>'', 'verification_url'=>'', 'image_path'=>'', 'description'=>''];
            } else {
                $vCode = 'TM-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
                $stmt = $db->prepare("INSERT INTO tp_certificates (title, issuer, issue_date, credential_id, verification_url, description, image_path, verification_code) VALUES (?,?,?,?,?,?,?,?)");
                $stmt->execute([$title, $issuer, $issue_date, $credential_id, $verification_url, $description, $image_path, $vCode]);
                $message = "<div class='alert alert-success'>Certificate added! Verification code: <strong>{$vCode}</strong></div>";
            }
        }
    }
}

$certificates = $db->query("SELECT * FROM tp_certificates ORDER BY id DESC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Certificates';
$activePage = 'certificates.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2 style="color: var(--primary-navy);">Manage Certificates</h2>
        <?= $message ?>
        
        <div class="form-card">
            <h3><?= $edit_mode ? 'Edit Certificate' : 'Add New Certificate' ?></h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="save_certificate" value="1">
                <input type="hidden" name="id" value="<?= Security::escape($edit_data['id'] ?? '') ?>">
                
                <input type="text" name="title" class="form-control" placeholder="Certificate Title (e.g. Full Stack Web Dev)" value="<?= Security::escape($edit_data['title'] ?? '') ?>" required>
                <input type="text" name="issuer" class="form-control" placeholder="Issuer (e.g. Coursera, ALX)" value="<?= Security::escape($edit_data['issuer'] ?? '') ?>" required>
                <input type="text" name="issue_date" class="form-control" placeholder="Issue Date (e.g. Oct 2023)" value="<?= Security::escape($edit_data['issue_date'] ?? '') ?>" required>
                <input type="text" name="credential_id" class="form-control" placeholder="Credential ID (Optional)" value="<?= Security::escape($edit_data['credential_id'] ?? '') ?>">
                <input type="url" name="verification_url" class="form-control" placeholder="Verification URL (Optional)" value="<?= Security::escape($edit_data['verification_url'] ?? '') ?>">
                <textarea name="description" class="form-control" placeholder="Brief Description (Optional)" rows="2"><?= Security::escape($edit_data['description'] ?? '') ?></textarea>
                
                <label style="display:block; margin-bottom:5px; font-weight:600;">Certificate Image (JPG/PNG)</label>
                <input type="file" name="image" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf">
                <p style="font-size: .82rem; color: #63758b; margin-top: 4px;">A picture (JPG, PNG, WEBP) or the original PDF. Visitors open it with the "View" button.</p>
                <?php if(!empty($edit_data['image_path'])): ?>
                    <?php if (str_ends_with(strtolower($edit_data['image_path']), '.pdf')): ?><a href="../public/<?= Security::escape($edit_data['image_path']) ?>" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-file-pdf"></i> Current PDF</a>
                    <?php else: ?><img src="../public/<?= Security::escape($edit_data['image_path']) ?>" class="img-preview"><?php endif; ?>
                <?php endif; ?>
                
                <button type="submit" class="btn-primary"><i class="fas fa-save"></i> <?= $edit_mode ? 'Update' : 'Add' ?> Certificate</button>
                <?php if($edit_mode): ?><a href="certificates.php" style="margin-left:10px;">Cancel</a><?php endif; ?>
            </form>
        </div>

        <div class="data-card">
            <table>
                <thead><tr><th>Image</th><th>Title</th><th>Issuer</th><th>Date</th><th>Verify Code</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach($certificates as $c):
                        $vc = $c['verification_code'] ?? '';
                    ?>
                    <tr>
                        <td><?php if($c['image_path']): ?><?php if (str_ends_with(strtolower($c['image_path']), '.pdf')): ?><span class="badge badge-muted"><i class="fas fa-file-pdf"></i> PDF</span><?php else: ?><img src="../public/<?= Security::escape($c['image_path']) ?>" style="height:40px; border-radius:4px;"><?php endif; ?><?php endif; ?></td>
                        <td><strong><?= Security::escape($c['title']) ?></strong></td>
                        <td><?= Security::escape($c['issuer']) ?></td>
                        <td><?= Security::escape($c['issue_date']) ?></td>
                        <td>
                            <?php if ($vc): ?>
                                <code><?= Security::escape($vc) ?></code><br>
                                <a href="../public/verify_certificate.php?code=<?= rawurlencode($vc) ?>" target="_blank" style="font-size:.78rem;"><i class="fas fa-qrcode"></i> Verify &amp; QR</a>
                            <?php else: ?>
                                <span style="color:var(--text-secondary);">Auto on migrate</span>
                            <?php endif; ?>
                        </td>
                        <td><div class="actions">
                            <a href="certificates.php?edit_id=<?= $c['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i></a>
                            <form method="POST" onsubmit="return confirm('Delete?');">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="delete_id" value="<?= $c['id'] ?>">
                                <button type="submit" class="btn-danger"><i class="fas fa-trash"></i></button>
                            </form>
                        </div></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
