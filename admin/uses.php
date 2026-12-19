<?php
// admin/uses.php - the "Uses" page: your laptop, editor, tools and favourite resources
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');

$db = (new Database())->getConnection();
$message = '';
$blank = ['id' => 0, 'category' => '', 'name' => '', 'description' => '', 'url' => '', 'display_order' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_uses WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Item deleted.</div>";
    } elseif (isset($_POST['add_examples'])) {
        $ins = $db->prepare("INSERT INTO tp_uses (category, name, description, url, display_order) VALUES (?,?,?,?,?)");
        foreach ([
            ['Hardware', 'My laptop', 'Write your laptop model, processor and memory here.', '', 1],
            ['Editor & terminal', 'Visual Studio Code', 'My main editor, with Prettier, PHP Intelephense and GitLens.', 'https://code.visualstudio.com', 2],
            ['Editor & terminal', 'Git & GitHub', 'Version control for every project, and GitHub for hosting code.', 'https://github.com', 3],
            ['Development', 'XAMPP', 'Local Apache, PHP and MySQL for testing websites on my computer.', 'https://www.apachefriends.org', 4],
            ['Development', 'Postman', 'Testing APIs before connecting them to the front end.', 'https://www.postman.com', 5],
            ['Design', 'Figma', 'Designing screens before writing code.', 'https://www.figma.com', 6],
            ['Learning', 'MDN Web Docs', 'My go-to reference for HTML, CSS and JavaScript.', 'https://developer.mozilla.org', 7],
        ] as $r) $ins->execute($r);
        $message = "<div class='alert alert-success'>Examples added – now edit them to match what you really use.</div>";
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $url = trim($_POST['url'] ?? '');
        $row = [mb_substr(trim($_POST['category'] ?? ''), 0, 60) ?: 'Other', mb_substr(trim($_POST['name'] ?? ''), 0, 120),
                mb_substr(trim($_POST['description'] ?? ''), 0, 300), preg_match('~^https?://~i', $url) ? mb_substr($url, 0, 255) : null, (int)($_POST['display_order'] ?? 0)];
        if ($row[1] === '') $message = "<div class='alert alert-error'>Please enter a name.</div>";
        elseif ($id) { $db->prepare("UPDATE tp_uses SET category=?, name=?, description=?, url=?, display_order=? WHERE id=?")->execute(array_merge($row, [$id])); $message = "<div class='alert alert-success'>Updated.</div>"; }
        else { $db->prepare("INSERT INTO tp_uses (category, name, description, url, display_order) VALUES (?,?,?,?,?)")->execute($row); $message = "<div class='alert alert-success'>Added.</div>"; }
    }
}
$edit = $blank;
if (!empty($_GET['edit'])) { $s = $db->prepare("SELECT * FROM tp_uses WHERE id = ?"); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch() ?: $blank; }
$items = $db->query("SELECT * FROM tp_uses ORDER BY display_order, id")->fetchAll();
$cats = array_values(array_unique(array_merge(['Hardware', 'Editor & terminal', 'Development', 'Design', 'Productivity', 'Learning'], array_column($items, 'category'))));
$csrf_token = Security::generateCSRF();

$pageTitle = 'Uses Page';
$activePage = 'uses.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar"><h3><i class="fas fa-toolbox"></i> "Uses" Page</h3><a href="../public/uses.php" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> See the page</a></header>
        <?= $message ?>
        <div class="content-area split">
            <div class="form-card">
                <h4 style="margin-bottom: 14px; color: var(--primary-navy);"><?= $edit['id'] ? 'Edit item' : 'Add an item' ?></h4>
                <form method="POST" action="uses.php">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
                    <div class="form-group"><label>Category</label><input type="text" name="category" class="form-control" list="ucats" maxlength="60" value="<?= Security::escape($edit['category']) ?>" placeholder="e.g. Hardware">
                        <datalist id="ucats"><?php foreach ($cats as $c): ?><option value="<?= Security::escape($c) ?>"><?php endforeach; ?></datalist></div>
                    <div class="form-group"><label>Name</label><input type="text" name="name" class="form-control" maxlength="120" required value="<?= Security::escape($edit['name']) ?>" placeholder="e.g. Visual Studio Code"></div>
                    <div class="form-group"><label>Why / how I use it</label><textarea name="description" class="form-control" rows="3" maxlength="300"><?= Security::escape($edit['description']) ?></textarea></div>
                    <div class="form-group"><label>Link (optional)</label><input type="url" name="url" class="form-control" value="<?= Security::escape($edit['url']) ?>"></div>
                    <div class="form-group"><label>Order</label><input type="number" name="display_order" class="form-control" value="<?= (int)$edit['display_order'] ?>"></div>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> <?= $edit['id'] ? 'Update' : 'Add' ?></button>
                    <?php if ($edit['id']): ?><a href="uses.php" class="btn btn-light">Cancel</a><?php endif; ?>
                </form>
                <?php if (!$items): ?>
                    <form method="POST" style="margin-top: 16px;"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button name="add_examples" value="1" class="btn btn-light btn-sm"><i class="fas fa-magic"></i> Start with examples</button></form>
                <?php endif; ?>
            </div>
            <div class="data-card" style="flex: 1;">
                <table>
                    <thead><tr><th>Item</th><th>Category</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$items): ?><tr><td colspan="3" class="empty-row">Nothing yet. The page shows a friendly message until you add items.</td></tr><?php endif; ?>
                    <?php foreach ($items as $it): ?>
                        <tr><td><strong><?= Security::escape($it['name']) ?></strong><br><small><?= Security::escape($it['description']) ?></small></td><td><?= Security::escape($it['category']) ?></td>
                            <td><div class="actions"><a href="uses.php?edit=<?= (int)$it['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i></a>
                                <form method="POST" onsubmit="return confirm('Delete?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$it['id'] ?>"><button class="btn-danger"><i class="fas fa-trash"></i></button></form></div></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
