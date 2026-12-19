<?php
// admin/about_carousel.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Upload.php';

$database = new Database();
$db = $database->getConnection();
$message = '';
$edit_mode = false;
$edit_data = ['id'=>'', 'caption_text'=>'', 'image_path'=>'', 'display_order'=>'0', 'is_active'=>1];

// Handle Delete
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $old = $db->prepare("SELECT image_path FROM tp_about_carousel WHERE id = ?");
        $old->execute([(int)$_POST['delete_id']]);
        Upload::delete($old->fetchColumn());
        $db->prepare("DELETE FROM tp_about_carousel WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Image deleted.</div>";
    }
}

// Handle Edit Fetch
if (isset($_GET['edit_id'])) {
    $stmt = $db->prepare("SELECT * FROM tp_about_carousel WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_id']]);
    $edit_data = $stmt->fetch();
    if ($edit_data) $edit_mode = true;
}

// Handle Add/Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_carousel'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $caption = trim($_POST['caption_text']);
        $order = (int)$_POST['display_order'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $image_path = '';
        if ($id) { $cur = $db->prepare("SELECT image_path FROM tp_about_carousel WHERE id = ?"); $cur->execute([$id]); $image_path = (string)$cur->fetchColumn(); }

        // Handle Image Upload
        if (!empty($_FILES['image']['name'])) {
            $uploaded = Upload::file($_FILES['image'], '../public/uploads/about_carousel/', ['jpg', 'jpeg', 'png', 'webp'], 5242880);
            if ($uploaded) {
                if (!empty($image_path)) Upload::delete($image_path);
                $image_path = 'uploads/about_carousel/' . $uploaded;
            } else {
                $message = "<div class='alert alert-error' style='background:#f8d7da; color:#721c24; padding:10px; border-radius:5px; margin-bottom:15px;'>Image upload failed. Ensure it is JPG/PNG under 5MB.</div>";
            }
        }

        if (empty($message) && $image_path === '') {
            $message = "<div class='alert alert-error'>Please choose an image for this slide.</div>";
        }

        if (empty($message)) {
            if ($id) {
                $stmt = $db->prepare("UPDATE tp_about_carousel SET image_path=?, caption_text=?, display_order=?, is_active=? WHERE id=?");
                $stmt->execute([$image_path, $caption, $order, $is_active, $id]);
                $message = "<div class='alert alert-success'>Image updated!</div>";
                $edit_mode = false;
                $edit_data = ['id'=>'', 'caption_text'=>'', 'image_path'=>'', 'display_order'=>'0', 'is_active'=>1];
            } else {
                $stmt = $db->prepare("INSERT INTO tp_about_carousel (image_path, caption_text, display_order, is_active) VALUES (?,?,?,?)");
                $stmt->execute([$image_path, $caption, $order, $is_active]);
                $message = "<div class='alert alert-success'>Image added!</div>";
            }
        }
    }
}

$images = $db->query("SELECT * FROM tp_about_carousel ORDER BY display_order ASC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'About Carousel';
$activePage = 'about_carousel.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2 style="color: var(--primary-navy);">Manage About Carousel</h2>
        <?= $message ?>
        
        <div class="form-card">
            <h3><?= $edit_mode ? 'Edit Image' : 'Add New Image' ?></h3>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="save_carousel" value="1">
                <input type="hidden" name="id" value="<?= Security::escape($edit_data['id'] ?? '') ?>">
                
                <label style="font-weight:600; font-size:0.9rem;">Upload Image (JPG/PNG)</label>
                <input type="file" name="image" class="form-control" accept=".jpg,.jpeg,.png,.webp" <?= $edit_mode ? '' : 'required' ?>>
                <?php if(!empty($edit_data['image_path'])): ?>
                    <img src="../public/<?= Security::escape($edit_data['image_path']) ?>" class="img-preview" style="width: 100px; height: 100px; margin-bottom:10px;">
                <?php endif; ?>

                <input type="text" name="caption_text" class="form-control" placeholder="Caption Text (e.g. 'Coding late night')" value="<?= Security::escape($edit_data['caption_text'] ?? '') ?>" required>
                
                <div style="display:flex; gap:10px; align-items:center; margin-bottom:15px;">
                    <input type="number" name="display_order" class="form-control" placeholder="Display Order (0, 1, 2...)" value="<?= Security::escape($edit_data['display_order'] ?? '0') ?>" style="margin-bottom:0;">
                    <label style="white-space:nowrap;"><input type="checkbox" name="is_active" value="1" <?= ($edit_data['is_active'] ?? 1) ? 'checked' : '' ?>> Active</label>
                </div>
                
                <button type="submit" class="btn-primary"><i class="fas fa-save"></i> <?= $edit_mode ? 'Update' : 'Add' ?> Image</button>
                <?php if($edit_mode): ?><a href="about_carousel.php" style="margin-left:10px;">Cancel</a><?php endif; ?>
            </form>
        </div>

        <div class="data-card">
            <table>
                <thead><tr><th>Preview</th><th>Caption Text</th><th>Order</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach($images as $img): ?>
                    <tr>
                        <td><img src="../public/<?= Security::escape($img['image_path']) ?>" class="img-preview"></td>
                        <td><strong><?= Security::escape($img['caption_text']) ?></strong></td>
                        <td><?= Security::escape($img['display_order']) ?></td>
                        <td><?= $img['is_active'] ? '<span style="color:green;">Active</span>' : '<span style="color:red;">Hidden</span>' ?></td>
                        <td><div class="actions">
                            <a href="about_carousel.php?edit_id=<?= $img['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i></a>
                            <form method="POST" onsubmit="return confirm('Delete this image?');">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="delete_id" value="<?= $img['id'] ?>">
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
