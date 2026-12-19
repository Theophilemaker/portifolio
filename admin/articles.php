<?php
// admin/articles.php - list, publish/unpublish and delete articles
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Upload.php';
require_once '../app/Helpers/Text.php';

$database = new Database();
$db = $database->getConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $old = $db->prepare("SELECT cover_image FROM tp_articles WHERE id = ?");
        $old->execute([(int)$_POST['delete_id']]);
        Upload::delete($old->fetchColumn());
        $db->prepare("DELETE FROM tp_articles WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        try {
            $db->prepare("DELETE FROM tp_comments WHERE article_id = ?")->execute([(int)$_POST['delete_id']]);
            $db->prepare("DELETE FROM tp_likes WHERE item_type = 'article' AND item_id = ?")->execute([(int)$_POST['delete_id']]);
        } catch (PDOException $e) {}
        $message = "<div class='alert alert-success'>Article deleted.</div>";
    } elseif (isset($_POST['toggle_id'])) {
        $db->prepare("UPDATE tp_articles SET is_published = NOT is_published, published_at = COALESCE(published_at, NOW()) WHERE id = ?")->execute([(int)$_POST['toggle_id']]);
        $message = "<div class='alert alert-success'>Article updated.</div>";
    }
}

$articles = $db->query("SELECT id, title, cover_image, is_published, published_at, views, updated_at FROM tp_articles ORDER BY COALESCE(published_at, created_at) DESC, id DESC")->fetchAll();
$csrf_token = Security::generateCSRF();

$pageTitle = 'Articles';
$activePage = 'articles.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-pen-nib"></i> Articles</h3>
            <a href="article_edit.php" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> New Article</a>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="data-card">
                <table>
                    <thead><tr><th>Cover</th><th>Title</th><th>Status</th><th>Published</th><th>Views</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$articles): ?>
                        <tr><td colspan="6" class="empty-row">No articles yet. Write about how you built one of your projects - recruiters love it. <a href="article_edit.php">Write the first one</a></td></tr>
                    <?php endif; ?>
                    <?php foreach ($articles as $a): ?>
                        <tr>
                            <td><?php if ($a['cover_image']): ?><img src="../public/<?= Security::escape($a['cover_image']) ?>" class="thumb" alt=""><?php else: ?><span class="badge badge-muted">none</span><?php endif; ?></td>
                            <td><strong><?= Security::escape($a['title']) ?></strong></td>
                            <td><?= $a['is_published'] ? ($a['published_at'] && strtotime($a['published_at']) > time() ? '<span class="badge badge-warning">⏰ Scheduled</span>' : '<span class="badge badge-success">Published</span>') : '<span class="badge badge-muted">Draft</span>' ?></td>
                            <td><?= $a['published_at'] ? date('M d, Y', strtotime($a['published_at'])) : '-' ?></td>
                            <td><?= number_format((int)$a['views']) ?></td>
                            <td><div class="actions">
                                <a href="article_edit.php?id=<?= (int)$a['id'] ?>" class="btn-edit" title="Edit"><i class="fas fa-edit"></i></a>
                                <?php if ($a['is_published']): ?><a href="../public/<?= Security::escape(Text::articleUrl($a)) ?>" target="_blank" class="btn btn-light btn-sm" title="View"><i class="fas fa-eye"></i></a>
                                <a href="subscribers.php?send=<?= (int)$a['id'] ?>" class="btn btn-light btn-sm" title="Email to newsletter subscribers"><i class="fas fa-paper-plane"></i></a><?php endif; ?>
                                <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="toggle_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="btn btn-light btn-sm"><?= $a['is_published'] ? 'Unpublish' : 'Publish' ?></button></form>
                                <form method="POST" onsubmit="return confirm('Delete this article?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
