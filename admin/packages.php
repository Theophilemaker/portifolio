<?php
// admin/packages.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');

$database = new Database();
$db = $database->getConnection();
$message = '';
$edit_mode = false;
$edit_data = ['id'=>'', 'name'=>'', 'price'=>'', 'description'=>'', 'features'=>'', 'is_popular'=>0, 'is_published'=>1];

// Handle Delete
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $db->prepare("DELETE FROM tp_packages WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Package deleted.</div>";
    }
}

// Handle Edit Fetch
if (isset($_GET['edit_id'])) {
    $stmt = $db->prepare("SELECT * FROM tp_packages WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_id']]);
    $edit_data = $stmt->fetch();
    if ($edit_data) $edit_mode = true;
}

// Handle Add/Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_package'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $name = trim($_POST['name']);
        $price = trim($_POST['price']); // Can be "500,000 RWF"
        $description = trim($_POST['description']);
        $features = trim($_POST['features']);
        $is_popular = isset($_POST['is_popular']) ? 1 : 0;
        $is_published = isset($_POST['is_published']) ? 1 : 0;
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;

        if ($id) {
            $stmt = $db->prepare("UPDATE tp_packages SET name=?, price=?, description=?, features=?, is_popular=?, is_published=? WHERE id=?");
            $stmt->execute([$name, $price, $description, $features, $is_popular, $is_published, $id]);
            $message = "<div class='alert alert-success'>Package updated!</div>";
            $edit_mode = false;
            $edit_data = ['id'=>'', 'name'=>'', 'price'=>'', 'description'=>'', 'features'=>'', 'is_popular'=>0, 'is_published'=>1];
        } else {
            $stmt = $db->prepare("INSERT INTO tp_packages (name, price, description, features, is_popular, is_published) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$name, $price, $description, $features, $is_popular, $is_published]);
            $message = "<div class='alert alert-success'>Package added!</div>";
        }
    }
}

$packages = $db->query("SELECT * FROM tp_packages ORDER BY id DESC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Packages';
$activePage = 'packages.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2 style="color: var(--primary-navy);">Manage Pricing Packages</h2>
        <?= $message ?>
        
        <div class="form-card">
            <h3><?= $edit_mode ? 'Edit Package' : 'Add New Package' ?></h3>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="save_package" value="1">
                <input type="hidden" name="id" value="<?= Security::escape($edit_data['id'] ?? '') ?>">
                
                <input type="text" name="name" class="form-control" placeholder="Package Name (e.g. Business Website)" value="<?= Security::escape($edit_data['name'] ?? '') ?>" required>
                
                <!-- Currency Input: You can type "500,000 RWF" -->
                <input type="text" name="price" class="form-control" placeholder="Price (e.g. 500,000 RWF)" value="<?= Security::escape($edit_data['price'] ?? '') ?>" required>
                
                <textarea name="description" class="form-control" placeholder="Short Description" rows="2"><?= Security::escape($edit_data['description'] ?? '') ?></textarea>
                <textarea name="features" class="form-control" placeholder="Features (comma separated: 5 Pages, SEO, Contact Form)" rows="3"><?= Security::escape($edit_data['features'] ?? '') ?></textarea>
                
                <div style="display:flex; gap:20px; margin:15px 0;">
                    <label><input type="checkbox" name="is_popular" value="1" <?= ($edit_data['is_popular'] ?? 0) ? 'checked' : '' ?>> Mark as Popular</label>
                    <label><input type="checkbox" name="is_published" value="1" <?= ($edit_data['is_published'] ?? 1) ? 'checked' : '' ?>> Published</label>
                </div>
                
                <button type="submit" class="btn-primary"><i class="fas fa-save"></i> <?= $edit_mode ? 'Update' : 'Add' ?> Package</button>
                <?php if($edit_mode): ?><a href="packages.php" style="margin-left:10px;">Cancel</a><?php endif; ?>
            </form>
        </div>

        <div class="data-card">
            <table>
                <thead><tr><th>Name</th><th>Price</th><th>Popular</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach($packages as $p): ?>
                    <tr>
                        <td><strong><?= Security::escape($p['name']) ?></strong></td>
                        <td><?= Security::escape($p['price']) ?></td>
                        <td><?= $p['is_popular'] ? '<span style="color:green;">Yes</span>' : 'No' ?></td>
                        <td><div class="actions">
                            <a href="packages.php?edit_id=<?= $p['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i></a>
                            <form method="POST" onsubmit="return confirm('Delete?');">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="delete_id" value="<?= $p['id'] ?>">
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
