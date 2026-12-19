<?php
// admin/testimonials.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Upload.php';

$database = new Database();
$db = $database->getConnection();
$message = '';
$edit_mode = false;
$edit_data = ['id'=>'', 'name'=>'', 'role'=>'', 'content'=>'', 'image_path'=>'', 'is_approved'=>0, 'is_published'=>1];

// Handle Delete
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $old = $db->prepare("SELECT image_path FROM tp_testimonials WHERE id = ?");
        $old->execute([(int)$_POST['delete_id']]);
        Upload::delete($old->fetchColumn());
        $db->prepare("DELETE FROM tp_testimonials WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Testimonial deleted.</div>";
    }
}

// Handle Approve Toggle
if (isset($_POST['toggle_approve_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $db->prepare("UPDATE tp_testimonials SET is_approved = NOT is_approved WHERE id = ?")->execute([(int)$_POST['toggle_approve_id']]);
        $message = "<div class='alert alert-success'>Approval status updated.</div>";
    }
}

// Handle Edit Fetch
if (isset($_GET['edit_id'])) {
    $stmt = $db->prepare("SELECT * FROM tp_testimonials WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_id']]);
    $edit_data = $stmt->fetch();
    if ($edit_data) $edit_mode = true;
}

// Handle Add/Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_testimonial'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $name = trim($_POST['name']);
        $role = trim($_POST['role']);
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $content = trim($_POST['content']);
        $is_approved = isset($_POST['is_approved']) ? 1 : 0;
        $is_published = isset($_POST['is_published']) ? 1 : 0;
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $image_path = '';
        if ($id) { $cur = $db->prepare("SELECT image_path FROM tp_testimonials WHERE id = ?"); $cur->execute([$id]); $image_path = (string)$cur->fetchColumn(); }

        // Handle Image Upload
        if (!empty($_FILES['image']['name'])) {
            $uploaded = Upload::file($_FILES['image'], '../public/uploads/testimonials/', ['jpg', 'jpeg', 'png', 'webp'], 5242880);
            if ($uploaded) {
                if (!empty($image_path)) Upload::delete($image_path);
                $image_path = 'uploads/testimonials/' . $uploaded;
            }
        }

        if ($id) {
            $stmt = $db->prepare("UPDATE tp_testimonials SET name=?, role=?, content=?, image_path=?, is_approved=?, is_published=?, rating=? WHERE id=?");
            $stmt->execute([$name, $role, $content, $image_path, $is_approved, $is_published, $rating, $id]);
            $message = "<div class='alert alert-success'>Testimonial updated!</div>";
            $edit_mode = false;
            $edit_data = ['id'=>'', 'name'=>'', 'role'=>'', 'content'=>'', 'image_path'=>'', 'is_approved'=>0, 'is_published'=>1];
        } else {
            $stmt = $db->prepare("INSERT INTO tp_testimonials (name, role, content, image_path, is_approved, is_published, rating) VALUES (?,?,?,?,?,?,?)");
            $stmt->execute([$name, $role, $content, $image_path, $is_approved, $is_published, $rating]);
            $message = "<div class='alert alert-success'>Testimonial added!</div>";
        }
    }
}

$testimonials = $db->query("SELECT * FROM tp_testimonials ORDER BY id DESC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Testimonials';
$activePage = 'testimonials.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2 style="color: var(--primary-navy);">Manage Testimonials</h2>
        <?= $message ?>
        
        <div class="form-card">
            <h3><?= $edit_mode ? 'Edit Testimonial' : 'Add New Testimonial' ?></h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="save_testimonial" value="1">
                <input type="hidden" name="id" value="<?= Security::escape($edit_data['id'] ?? '') ?>">
                
                <input type="text" name="name" class="form-control" placeholder="Client Name" value="<?= Security::escape($edit_data['name'] ?? '') ?>" required>
                <input type="text" name="role" class="form-control" placeholder="Role / Organization" value="<?= Security::escape($edit_data['role'] ?? '') ?>">
                <select name="rating" class="form-control" aria-label="Rating">
                    <?php $r = (int)($edit_data['rating'] ?? 5) ?: 5; for ($i = 5; $i >= 1; $i--): ?>
                        <option value="<?= $i ?>" <?= $r === $i ? 'selected' : '' ?>><?= str_repeat('★', $i) . str_repeat('☆', 5 - $i) ?> (<?= $i ?>/5)</option>
                    <?php endfor; ?>
                </select>
                <textarea name="content" class="form-control" placeholder="Testimonial Content" rows="3" required><?= Security::escape($edit_data['content'] ?? '') ?></textarea>
                
                <label style="display:block; margin-bottom:5px; font-weight:600;">Client Photo (Optional)</label>
                <input type="file" name="image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                <?php if(!empty($edit_data['image_path'])): ?>
                    <img src="../public/<?= Security::escape($edit_data['image_path']) ?>" class="img-preview">
                <?php endif; ?>
                
                <div style="display:flex; gap:20px; margin:15px 0;">
                    <label><input type="checkbox" name="is_approved" value="1" <?= ($edit_data['is_approved'] ?? 0) ? 'checked' : '' ?>> Approved</label>
                    <label><input type="checkbox" name="is_published" value="1" <?= ($edit_data['is_published'] ?? 1) ? 'checked' : '' ?>> Published</label>
                </div>
                
                <button type="submit" class="btn-primary"><i class="fas fa-save"></i> <?= $edit_mode ? 'Update' : 'Add' ?> Testimonial</button>
                <?php if($edit_mode): ?><a href="testimonials.php" style="margin-left:10px;">Cancel</a><?php endif; ?>
            </form>
        </div>

        <div class="data-card">
            <table>
                <thead><tr><th>Photo</th><th>Name</th><th>Role</th><th>Rating</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach($testimonials as $t): ?>
                    <tr>
                        <td><?php if($t['image_path']): ?><img src="../public/<?= Security::escape($t['image_path']) ?>" class="img-preview"><?php else: ?><i class="fas fa-user-circle" style="font-size:2rem;"></i><?php endif; ?></td>
                        <td><strong><?= Security::escape($t['name']) ?></strong></td>
                        <td><?= Security::escape($t['role']) ?></td>
                        <td style="color: #f59e0b; white-space: nowrap;"><?php $tr = max(1, min(5, (int)($t['rating'] ?? 5))); echo str_repeat('★', $tr) . '<span style="color:#cbd5e1">' . str_repeat('★', 5 - $tr) . '</span>'; ?><br><small style="color: var(--text-secondary);"><?= Security::escape(mb_strimwidth($t['content'], 0, 60, '…')) ?></small></td>
                        <td>
                            <?= $t['is_approved'] ? '<span style="color:green;">Approved</span>' : '<span style="color:red;">Pending</span>' ?>
                        </td>
                        <td><div class="actions">
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="toggle_approve_id" value="<?= $t['id'] ?>">
                                <button type="submit" class="btn-approve" title="Toggle Approval"><i class="fas fa-check"></i></button>
                            </form>
                            <a href="testimonials.php?edit_id=<?= $t['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i></a>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete?');">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="delete_id" value="<?= $t['id'] ?>">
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
