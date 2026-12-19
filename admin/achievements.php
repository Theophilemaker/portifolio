<?php
// admin/achievements.php - Manage custom Developer Achievements & Milestone Badges
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');

$db = (new Database())->getConnection();
$message = '';
$edit = ['id' => '', 'title' => '', 'category' => 'milestone', 'description' => '', 'icon' => 'fa-trophy', 'badge_color' => '#7C3AED', 'achieved_date' => '', 'display_order' => 0, 'is_published' => 1];
$editing = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    if (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_achievements WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Achievement deleted.</div>";
    } elseif (isset($_POST['save_achievement'])) {
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $title = trim((string)($_POST['title'] ?? ''));
        $cat = trim((string)($_POST['category'] ?? 'milestone'));
        $desc = trim((string)($_POST['description'] ?? ''));
        $icon = preg_replace('/[^a-z0-9-]/i', '', trim((string)($_POST['icon'] ?? 'fa-trophy'))) ?: 'fa-trophy';
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['badge_color'] ?? '')) ? strtoupper($_POST['badge_color']) : '#7C3AED';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['achieved_date'] ?? '')) ? $_POST['achieved_date'] : null;
        $order = (int)($_POST['display_order'] ?? 0);
        $pub = !empty($_POST['is_published']) ? 1 : 0;

        if ($title === '') {
            $message = "<div class='alert alert-error'>Title is required.</div>";
        } elseif ($id) {
            $db->prepare("UPDATE tp_achievements SET title=?, category=?, description=?, icon=?, badge_color=?, achieved_date=?, display_order=?, is_published=? WHERE id=?")
               ->execute([$title, $cat, $desc, $icon, $color, $date, $order, $pub, $id]);
            $message = "<div class='alert alert-success'>Achievement updated!</div>";
        } else {
            $db->prepare("INSERT INTO tp_achievements (title, category, description, icon, badge_color, achieved_date, display_order, is_published) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$title, $cat, $desc, $icon, $color, $date, $order, $pub]);
            $message = "<div class='alert alert-success'>Achievement added!</div>";
        }
    }
}

if (isset($_GET['edit_id'])) {
    $s = $db->prepare("SELECT * FROM tp_achievements WHERE id = ?");
    $s->execute([(int)$_GET['edit_id']]);
    $row = $s->fetch();
    if ($row) { $edit = $row; $editing = true; }
}

$items = [];
try { $items = $db->query("SELECT * FROM tp_achievements ORDER BY display_order ASC, id DESC")->fetchAll(); } catch (Throwable $e) {}
$csrf = Security::generateCSRF();
$pageTitle = 'Achievements';
$activePage = 'achievements.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-trophy"></i> Achievements &amp; Badges</h3>
        <a href="../public/achievements.php" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-external-link-alt"></i> View Public Page</a>
    </header>
    <?= $message ?>

    <div class="form-card">
        <h3><?= $editing ? 'Edit Achievement' : 'Add Achievement' ?></h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="save_achievement" value="1">
            <input type="hidden" name="id" value="<?= Security::escape($edit['id']) ?>">
            <div class="form-row">
                <div class="form-group"><label>Title</label><input type="text" name="title" class="form-control" required value="<?= Security::escape($edit['title']) ?>"></div>
                <div class="form-group"><label>Category</label>
                    <select name="category" class="form-control">
                        <?php foreach (['milestone', 'award', 'project', 'learning', 'community', 'certification'] as $c): ?>
                            <option value="<?= $c ?>" <?= $edit['category'] === $c ? 'selected' : '' ?>><?= ucfirst($c) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>FontAwesome Icon</label><input type="text" name="icon" class="form-control" value="<?= Security::escape($edit['icon']) ?>" placeholder="fa-trophy"></div>
                <div class="form-group"><label>Badge Color</label><input type="color" name="badge_color" class="form-control" style="height:42px;" value="<?= Security::escape($edit['badge_color']) ?>"></div>
                <div class="form-group"><label>Date</label><input type="date" name="achieved_date" class="form-control" value="<?= Security::escape($edit['achieved_date'] ?? '') ?>"></div>
                <div class="form-group"><label>Display Order</label><input type="number" name="display_order" class="form-control" value="<?= (int)$edit['display_order'] ?>"></div>
            </div>
            <div class="form-group"><label>Description</label><textarea name="description" class="form-control" rows="2"><?= Security::escape($edit['description'] ?? '') ?></textarea></div>
            <div class="form-group"><label><input type="checkbox" name="is_published" value="1" <?= !empty($edit['is_published']) ? 'checked' : '' ?>> Published on public page</label></div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $editing ? 'Update' : 'Add' ?> Achievement</button>
            <?php if ($editing): ?><a href="achievements.php" class="btn btn-light btn-sm" style="margin-left:8px;">Cancel</a><?php endif; ?>
        </form>
    </div>

    <div class="data-card">
        <table>
            <thead><tr><th>Icon</th><th>Title</th><th>Category</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$items): ?>
                <tr><td colspan="6" class="empty-row">No custom achievements added yet. Auto-earned milestones already display publicly!</td></tr>
            <?php else: foreach ($items as $a): ?>
                <tr>
                    <td><i class="fas <?= Security::escape($a['icon']) ?>" style="color:<?= Security::escape($a['badge_color']) ?>; font-size:1.2rem;"></i></td>
                    <td><strong><?= Security::escape($a['title']) ?></strong></td>
                    <td><?= Security::escape(ucfirst($a['category'])) ?></td>
                    <td><?= Security::escape($a['achieved_date'] ?? '—') ?></td>
                    <td><span class="badge <?= $a['is_published'] ? 'badge-success' : 'badge-muted' ?>"><?= $a['is_published'] ? 'Published' : 'Hidden' ?></span></td>
                    <td><div class="actions">
                        <a href="achievements.php?edit_id=<?= (int)$a['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i></a>
                        <form method="POST" onsubmit="return confirm('Delete this achievement?');">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="delete_id" value="<?= (int)$a['id'] ?>">
                            <button type="submit" class="btn-danger"><i class="fas fa-trash"></i></button>
                        </form>
                    </div></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
