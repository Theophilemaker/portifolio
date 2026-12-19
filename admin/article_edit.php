<?php
// admin/article_edit.php - write or edit an article
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Upload.php';
require_once '../app/Helpers/Text.php';

$database = new Database();
$db = $database->getConnection();
$message = '';
$id = (int)($_GET['id'] ?? 0);
$article = ['id' => 0, 'title' => '', 'excerpt' => '', 'content' => '', 'cover_image' => '', 'is_published' => 0, 'published_at' => null];

if ($id) {
    $stmt = $db->prepare("SELECT * FROM tp_articles WHERE id = ?");
    $stmt->execute([$id]);
    $article = $stmt->fetch() ?: $article;
    if (!$article['id']) $id = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $title   = trim($_POST['title'] ?? '');
        $excerpt = trim($_POST['excerpt'] ?? '');
        $content = trim(str_replace("\r\n", "\n", $_POST['content'] ?? ''));
        $publish = isset($_POST['is_published']) ? 1 : 0;
        $date    = trim($_POST['published_at'] ?? '');
        $cover   = $article['cover_image'];

        if ($title === '' || mb_strlen($title) > 200) {
            $message = "<div class='alert alert-error'>Please write a title (max 200 characters).</div>";
        } elseif ($content === '') {
            $message = "<div class='alert alert-error'>Please write the article text.</div>";
        } else {
            if (!empty($_FILES['cover']['name'])) {
                $up = Upload::file($_FILES['cover'], '../public/uploads/articles/', ['jpg', 'jpeg', 'png', 'webp']);
                if ($up) { Upload::delete($cover); $cover = 'uploads/articles/' . $up; }
                else $message .= "<div class='alert alert-error'>Cover image upload failed (JPG, PNG or WEBP under 5MB).</div>";
            }
            if (isset($_POST['remove_cover'])) { Upload::delete($cover); $cover = ''; }
            $pubAt = $date !== '' && strtotime($date) ? date('Y-m-d H:i:s', strtotime($date)) : ($article['published_at'] ?: ($publish ? date('Y-m-d H:i:s') : null));

            if ($id) {
                $db->prepare("UPDATE tp_articles SET title=?, excerpt=?, content=?, cover_image=?, is_published=?, published_at=? WHERE id=?")
                   ->execute([$title, mb_substr($excerpt, 0, 300), $content, $cover, $publish, $pubAt, $id]);
            } else {
                $db->prepare("INSERT INTO tp_articles (title, excerpt, content, cover_image, is_published, published_at) VALUES (?,?,?,?,?,?)")
                   ->execute([$title, mb_substr($excerpt, 0, 300), $content, $cover, $publish, $pubAt]);
                $id = (int)$db->lastInsertId();
            }
            $stmt = $db->prepare("SELECT * FROM tp_articles WHERE id = ?");
            $stmt->execute([$id]);
            $article = $stmt->fetch();
            $message .= "<div class='alert alert-success'>Article saved" . ($publish ? ' and published' : ' as a draft') . ".</div>";
        }
        if ($message && strpos($message, 'alert-success') === false) {
            $article = array_merge($article, ['title' => $title, 'excerpt' => $excerpt, 'content' => $content, 'is_published' => $publish]);
        }
    }
}

$csrf_token = Security::generateCSRF();
$pageTitle = $id ? 'Edit Article' : 'New Article';
$activePage = 'articles.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .md-help { background: #f7f9fc; border: 1px solid var(--border); border-radius: 10px; padding: 14px 16px; font-size: .85rem; color: var(--text-secondary); }
        .md-help code { background: #e9eef5; padding: 1px 5px; border-radius: 4px; color: var(--primary-navy); }
        .md-help table td { padding: 3px 8px; border: none; }
        .editor-toolbar { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 6px; }
        .editor-toolbar button { border: 1px solid var(--border); background: #fff; border-radius: 6px; padding: 5px 10px; cursor: pointer; font-size: .85rem; }
        .editor-toolbar button:hover { border-color: var(--primary-blue); color: var(--primary-blue); }
        #content { font-family: 'Fira Code', ui-monospace, monospace; font-size: .9rem; line-height: 1.6; min-height: 380px; }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-pen-nib"></i> <?= $id ? 'Edit Article' : 'New Article' ?></h3>
            <div class="actions">
                <?php if ($id && $article['is_published']): ?><a href="../public/<?= Security::escape(Text::articleUrl($article)) ?>" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> View</a><?php endif; ?>
                <a href="articles.php" class="btn btn-light btn-sm"><i class="fas fa-arrow-left"></i> All articles</a>
            </div>
        </header>
        <div class="content-area split">
            <div class="form-card" style="flex: 1; width: auto; max-width: none;">
                <?= $message ?>
                <form method="POST" action="article_edit.php<?= $id ? '?id=' . $id : '' ?>" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <div class="form-group">
                        <label>Title</label>
                        <input type="text" name="title" class="form-control" maxlength="200" required value="<?= Security::escape($article['title']) ?>" placeholder="How I built Ubumenyi AI">
                    </div>
                    <div class="form-group">
                        <label>Short summary <small style="font-weight: 400;">(shown on cards and in Google - optional)</small></label>
                        <textarea name="excerpt" class="form-control" rows="2" maxlength="300"><?= Security::escape($article['excerpt']) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Article</label>
                        <div class="editor-toolbar">
                            <button type="button" data-wrap="## |" title="Heading">H2</button>
                            <button type="button" data-wrap="**|**" title="Bold"><b>B</b></button>
                            <button type="button" data-wrap="*|*" title="Italic"><i>I</i></button>
                            <button type="button" data-wrap="- |" title="List">• List</button>
                            <button type="button" data-wrap="[|](https://)" title="Link">Link</button>
                            <button type="button" data-wrap="`|`" title="Code">Code</button>
                            <button type="button" data-wrap="```&#10;|&#10;```" title="Code block">Code block</button>
                            <button type="button" data-wrap="> |" title="Quote">Quote</button>
                        </div>
                        <textarea name="content" id="content" class="form-control" required><?= Security::escape($article['content']) ?></textarea>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Cover image</label>
                            <input type="file" name="cover" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                            <?php if ($article['cover_image']): ?>
                                <img src="../public/<?= Security::escape($article['cover_image']) ?>" class="current-img" alt="">
                                <label style="font-weight: 400;"><input type="checkbox" name="remove_cover" value="1"> remove cover</label>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label>Publish date</label>
                            <input type="datetime-local" name="published_at" class="form-control" value="<?= $article['published_at'] ? date('Y-m-d\TH:i', strtotime($article['published_at'])) : '' ?>">
                            <p class="form-hint">⏰ <strong>Schedule it:</strong> tick "Published" and choose a future date and time. The article appears on the website automatically at that moment (Kigali time).</p>
                            <label style="font-weight: 500; margin-top: 12px;"><input type="checkbox" name="is_published" value="1" <?= $article['is_published'] ? 'checked' : '' ?>> Published (visible on the website)</label>
                            <?php if ($article['is_published'] && $article['published_at'] && strtotime($article['published_at']) > time()): ?>
                                <p class="badge badge-warning" style="margin-top: 8px; display: inline-block;">⏰ Scheduled for <?= date('D j M Y, H:i', strtotime($article['published_at'])) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save Article</button>
                </form>
            </div>
            <div class="md-help" style="width: 280px; flex-shrink: 0;">
                <strong style="color: var(--primary-navy);">Formatting</strong>
                <table>
                    <tr><td><code>## Title</code></td><td>Heading</td></tr>
                    <tr><td><code>**bold**</code></td><td><b>bold</b></td></tr>
                    <tr><td><code>*italic*</code></td><td><i>italic</i></td></tr>
                    <tr><td><code>- item</code></td><td>List</td></tr>
                    <tr><td><code>1. item</code></td><td>Numbered</td></tr>
                    <tr><td><code>[text](https://...)</code></td><td>Link</td></tr>
                    <tr><td><code>`code`</code></td><td>Code</td></tr>
                    <tr><td><code>&gt; text</code></td><td>Quote</td></tr>
                </table>
                <p style="margin-top: 8px;">Leave an empty line between paragraphs.</p>
                <p style="margin-top: 8px;"><strong>Ideas:</strong> how you built Ubumenyi AI, lessons from EduSmart, a PHP security tip, your journey as a BIT student.</p>
            </div>
        </div>
    </main>
    <script>
        const ta = document.getElementById('content');
        document.querySelectorAll('[data-wrap]').forEach(b => b.addEventListener('click', () => {
            const [before, after] = b.dataset.wrap.split('|');
            const s = ta.selectionStart, e = ta.selectionEnd, sel = ta.value.slice(s, e);
            ta.setRangeText(before + sel + after, s, e, 'end');
            ta.focus();
            if (!sel) ta.selectionStart = ta.selectionEnd = s + before.length;
        }));
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
