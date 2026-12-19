<?php
// admin/faqs.php - questions clients often ask (shown on the homepage, and to Google)
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');

$db = (new Database())->getConnection();
$message = '';
$blank = ['id' => 0, 'question' => '', 'answer' => '', 'display_order' => 0, 'is_published' => 1];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_faqs WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Question deleted.</div>";
    } elseif (isset($_POST['toggle_id'])) {
        $db->prepare("UPDATE tp_faqs SET is_published = NOT is_published WHERE id = ?")->execute([(int)$_POST['toggle_id']]);
        $message = "<div class='alert alert-success'>Updated.</div>";
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $row = [mb_substr(trim($_POST['question'] ?? ''), 0, 255), mb_substr(trim($_POST['answer'] ?? ''), 0, 3000), (int)($_POST['display_order'] ?? 0), isset($_POST['is_published']) ? 1 : 0];
        if ($row[0] === '' || $row[1] === '') $message = "<div class='alert alert-error'>Please write both the question and the answer.</div>";
        elseif ($id) { $db->prepare("UPDATE tp_faqs SET question=?, answer=?, display_order=?, is_published=? WHERE id=?")->execute(array_merge($row, [$id])); $message = "<div class='alert alert-success'>Updated.</div>"; }
        else { $db->prepare("INSERT INTO tp_faqs (question, answer, display_order, is_published) VALUES (?,?,?,?)")->execute($row); $message = "<div class='alert alert-success'>Question added.</div>"; }
    }
}
$edit = $blank;
if (!empty($_GET['edit'])) { $s = $db->prepare("SELECT * FROM tp_faqs WHERE id = ?"); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch() ?: $blank; }
$faqs = $db->query("SELECT * FROM tp_faqs ORDER BY display_order, id")->fetchAll();
$csrf_token = Security::generateCSRF();

$pageTitle = 'FAQ';
$activePage = 'faqs.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar"><h3><i class="fas fa-question-circle"></i> FAQ – Questions &amp; Answers</h3><a href="../public/#faq" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> See on website</a></header>
        <?= $message ?>
        <div class="content-area split">
            <div class="form-card">
                <h4 style="margin-bottom: 14px; color: var(--primary-navy);"><?= $edit['id'] ? 'Edit question' : 'Add a question' ?></h4>
                <form method="POST" action="faqs.php">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
                    <div class="form-group"><label>Question</label><input type="text" name="question" class="form-control" maxlength="255" required value="<?= Security::escape($edit['question']) ?>" placeholder="e.g. Do you build mobile apps?"></div>
                    <div class="form-group"><label>Answer</label><textarea name="answer" class="form-control" rows="6" maxlength="3000" required><?= Security::escape($edit['answer']) ?></textarea>
                        <p class="form-hint">Short and clear answers work best (2–4 sentences). Google can show them directly in search results.</p></div>
                    <div class="form-group"><label>Order</label><input type="number" name="display_order" class="form-control" value="<?= (int)$edit['display_order'] ?>"></div>
                    <div class="form-group"><label><input type="checkbox" name="is_published" value="1" <?= $edit['is_published'] ? 'checked' : '' ?>> Published</label></div>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> <?= $edit['id'] ? 'Update' : 'Add' ?></button>
                    <?php if ($edit['id']): ?><a href="faqs.php" class="btn btn-light">Cancel</a><?php endif; ?>
                </form>
            </div>
            <div class="data-card" style="flex: 1;">
                <table>
                    <thead><tr><th>Question</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$faqs): ?><tr><td colspan="3" class="empty-row">No questions yet – the FAQ section is hidden until you add one.</td></tr><?php endif; ?>
                    <?php foreach ($faqs as $f): ?>
                        <tr><td><strong><?= Security::escape($f['question']) ?></strong><br><small><?= Security::escape(mb_substr($f['answer'], 0, 120)) ?>…</small></td>
                            <td><?= $f['is_published'] ? '<span class="badge badge-success">Visible</span>' : '<span class="badge badge-muted">Hidden</span>' ?></td>
                            <td><div class="actions"><a href="faqs.php?edit=<?= (int)$f['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i></a>
                                <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button name="toggle_id" value="<?= (int)$f['id'] ?>" class="btn btn-light btn-sm"><?= $f['is_published'] ? 'Hide' : 'Show' ?></button></form>
                                <form method="POST" onsubmit="return confirm('Delete?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$f['id'] ?>"><button class="btn-danger"><i class="fas fa-trash"></i></button></form></div></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
