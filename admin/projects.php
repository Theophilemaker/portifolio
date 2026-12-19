<?php
// admin/projects.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('projects');
require_once '../app/Helpers/Upload.php';

$database = new Database();
$db = $database->getConnection();
$message = '';

// Handle Delete Request
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $id = (int)$_POST['delete_id'];
        $old = $db->prepare("SELECT * FROM tp_projects WHERE id = ?");
        $old->execute([$id]);
        $oldRow = $old->fetch() ?: [];
        foreach (['image_path', 'before_image', 'after_image'] as $f) if (!empty($oldRow[$f])) Upload::delete($oldRow[$f]);
        try { $db->prepare("DELETE FROM tp_likes WHERE item_type = 'project' AND item_id = ?")->execute([$id]); } catch (PDOException $e) {}
        try {
            $g = $db->prepare("SELECT image_path FROM tp_project_images WHERE project_id = ?");
            $g->execute([$id]);
            foreach ($g->fetchAll(PDO::FETCH_COLUMN) as $gp) Upload::delete($gp);
            $db->prepare("DELETE FROM tp_project_images WHERE project_id = ?")->execute([$id]);
        } catch (PDOException $e) {}
        $db->prepare("DELETE FROM tp_projects WHERE id = ?")->execute([$id]);
        $message = "<div class='alert alert-success'>Project deleted successfully.</div>";
    } else {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    }
}

// Handle Search & Filter
$search = $_GET['search'] ?? '';
$categoryFilter = $_GET['category'] ?? '';

$query = "SELECT p.*, c.name as category_name FROM tp_projects p LEFT JOIN tp_project_categories c ON p.category_id = c.id WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (p.title LIKE ? OR p.short_description LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if (!empty($categoryFilter)) {
    $query .= " AND p.category_id = ?";
    $params[] = (int)$categoryFilter;
}
$query .= " ORDER BY p.created_at DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$projects = $stmt->fetchAll();

$categories = $db->query("SELECT * FROM tp_project_categories")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Manage Projects';
$activePage = 'projects.php';
require __DIR__ . '/includes/header.php';
?>

    <main class="main-content">
        <header class="topbar">
            <h3 style="color: var(--primary-navy);">Manage Projects</h3>
            <a href="project_edit.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add New Project</a>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="data-card">
                <form method="GET" class="table-controls">
                    <div class="search-form">
                        <input type="text" name="search" class="form-control" placeholder="Search projects..." value="<?= Security::escape($search) ?>">
                        <select name="category" class="form-control">
                            <option value="">All Categories</option>
                            <?php foreach($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>" <?= $categoryFilter == $cat['id'] ? 'selected' : '' ?>><?= Security::escape($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
                    </div>
                </form>

                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Status</th>
                            <th>Published</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($projects)): ?>
                            <tr><td colspan="5" style="text-align:center;">No projects found.</td></tr>
                        <?php else: ?>
                            <?php foreach($projects as $p): ?>
                                <tr>
                                    <td><strong><?= Security::escape($p['title']) ?></strong></td>
                                    <td><?= Security::escape($p['category_name'] ?? 'Uncategorized') ?></td>
                                    <td>
                                        <span class="badge <?= $p['status'] === 'completed' ? 'badge-success' : 'badge-warning' ?>">
                                            <?= ucfirst($p['status']) ?>
                                        </span>
                                    </td>
                                    <td><?= $p['is_published'] ? '<i class="fas fa-check-circle" style="color:green;"></i>' : '<i class="fas fa-times-circle" style="color:red;"></i>' ?></td>
                                    <td>
                                        <a href="project_edit.php?id=<?= $p['id'] ?>" class="btn btn-primary btn-sm"><i class="fas fa-edit"></i></a>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this project?');">
                                            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                            <input type="hidden" name="delete_id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
