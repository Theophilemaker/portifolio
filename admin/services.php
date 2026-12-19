<?php
// admin/services.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');

$database = new Database();
$db = $database->getConnection();
$message = '';
$edit_mode = false;
$edit_data = ['id'=>'', 'title'=>'', 'description'=>'', 'icon'=>'', 'display_order'=>'0', 'is_published'=>1];

// Handle Delete
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $db->prepare("DELETE FROM tp_services WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Service deleted.</div>";
    }
}

// Handle Edit Fetch
if (isset($_GET['edit_id'])) {
    $stmt = $db->prepare("SELECT * FROM tp_services WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_id']]);
    $edit_data = $stmt->fetch();
    if ($edit_data) $edit_mode = true;
}

// Handle Add/Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_service'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $icon = trim($_POST['icon']);
        $display_order = (int)$_POST['display_order'];
        $is_published = isset($_POST['is_published']) ? 1 : 0;
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;

        if ($id) {
            $stmt = $db->prepare("UPDATE tp_services SET title=?, description=?, icon=?, display_order=?, is_published=? WHERE id=?");
            $stmt->execute([$title, $description, $icon, $display_order, $is_published, $id]);
            $message = "<div class='alert alert-success'>Service updated!</div>";
            $edit_mode = false;
            $edit_data = ['id'=>'', 'title'=>'', 'description'=>'', 'icon'=>'', 'display_order'=>'0', 'is_published'=>1];
        } else {
            $stmt = $db->prepare("INSERT INTO tp_services (title, description, icon, display_order, is_published) VALUES (?,?,?,?,?)");
            $stmt->execute([$title, $description, $icon, $display_order, $is_published]);
            $message = "<div class='alert alert-success'>Service added!</div>";
        }
    }
}

$services = $db->query("SELECT * FROM tp_services ORDER BY display_order ASC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Services';
$activePage = 'services.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2 style="color: var(--primary-navy);">Manage Services</h2>
        <?= $message ?>
        
        <div class="form-card">
            <h3><?= $edit_mode ? 'Edit Service' : 'Add New Service' ?></h3>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="save_service" value="1">
                <input type="hidden" name="id" value="<?= Security::escape($edit_data['id'] ?? '') ?>">
                
                <input type="text" name="title" class="form-control" placeholder="Service Title (e.g. Web Development)" value="<?= Security::escape($edit_data['title'] ?? '') ?>" required>
                <textarea name="description" class="form-control" placeholder="Service Description" rows="3" required><?= Security::escape($edit_data['description'] ?? '') ?></textarea>
                
                <div style="display:flex; gap:10px; margin-bottom:10px;">
                    <input type="text" name="icon" class="form-control" placeholder="FontAwesome Icon (e.g. fa-code)" value="<?= Security::escape($edit_data['icon'] ?? '') ?>" required>
                    <input type="number" name="display_order" class="form-control" placeholder="Display Order" value="<?= Security::escape($edit_data['display_order'] ?? '0') ?>">
                </div>
                
                <label style="display:block; margin-bottom:10px;">
                    <input type="checkbox" name="is_published" value="1" <?= ($edit_data['is_published'] ?? 1) ? 'checked' : '' ?>> Published
                </label>
                
                <button type="submit" class="btn-primary"><i class="fas fa-save"></i> <?= $edit_mode ? 'Update' : 'Add' ?> Service</button>
                <?php if($edit_mode): ?><a href="services.php" style="margin-left:10px;">Cancel</a><?php endif; ?>
            </form>
        </div>

        <div class="data-card">
            <table>
                <thead><tr><th>Icon</th><th>Title</th><th>Order</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach($services as $s): ?>
                    <tr>
                        <td><i class="fas <?= Security::escape($s['icon']) ?>"></i></td>
                        <td><strong><?= Security::escape($s['title']) ?></strong></td>
                        <td><?= Security::escape($s['display_order']) ?></td>
                        <td><?= $s['is_published'] ? '<span style="color:green;">Published</span>' : '<span style="color:red;">Draft</span>' ?></td>
                        <td><div class="actions">
                            <a href="services.php?edit_id=<?= $s['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i></a>
                            <form method="POST" onsubmit="return confirm('Delete?');">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="delete_id" value="<?= $s['id'] ?>">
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
