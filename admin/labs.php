<?php
// admin/labs.php - experiments: own page, "Try it here" demo, key code, status, featured on the homepage
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Upload.php';
require_once '../app/Helpers/Labs.php';

$db = (new Database())->getConnection();
$message = '';
$languages = ['javascript' => 'JavaScript', 'html' => 'HTML', 'css' => 'CSS', 'php' => 'PHP', 'python' => 'Python', 'sql' => 'SQL', 'typescript' => 'TypeScript', 'bash' => 'Bash', 'json' => 'JSON', 'plaintext' => 'Plain text'];
$blank = ['id' => 0, 'title' => '', 'description' => '', 'category' => '', 'image_path' => '', 'demo_url' => '', 'github_url' => '', 'content' => '', 'technologies' => '',
          'status' => 'stable', 'difficulty' => '', 'code' => '', 'code_language' => 'javascript', 'is_featured' => 0, 'display_order' => 0,
          'code_runnable' => 0, 'code_setup' => '', 'code_output' => ''];
$b64in = function ($key) { $v = isset($_POST[$key]) ? base64_decode((string)$_POST[$key], true) : ''; return rtrim(str_replace("\r\n", "\n", $v === false ? '' : $v)); };
$cleanUrl = fn($u) => preg_match('~^https?://~i', trim((string)$u)) ? mb_substr(trim($u), 0, 255) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $id = (int)$_POST['delete_id'];
        $old = $db->prepare("SELECT image_path FROM tp_labs WHERE id = ?");
        $old->execute([$id]);
        Upload::delete($old->fetchColumn());
        $db->prepare("DELETE FROM tp_labs WHERE id = ?")->execute([$id]);
        try { $db->prepare("DELETE FROM tp_likes WHERE item_type = 'lab' AND item_id = ?")->execute([$id]); } catch (PDOException $e) {}
        $message = "<div class='alert alert-success'>Lab deleted.</div>";
    } elseif (isset($_POST['feature_id'])) {
        $db->prepare("UPDATE tp_labs SET is_featured = NOT is_featured WHERE id = ?")->execute([(int)$_POST['feature_id']]);
        $message = "<div class='alert alert-success'>Updated. Starred labs appear first, and the top 3 are shown on the homepage.</div>";
    } elseif (isset($_POST['save_lab'])) {
        $id = (int)($_POST['id'] ?? 0);
        $raw = isset($_POST['code_b64']) ? base64_decode((string)$_POST['code_b64'], true) : '';
        $code = rtrim(str_replace("\r\n", "\n", $raw === false ? '' : $raw));
        $f = [
            'title' => mb_substr(trim($_POST['title'] ?? ''), 0, 150),
            'description' => mb_substr(trim($_POST['description'] ?? ''), 0, 500),
            'category' => mb_substr(trim($_POST['category'] ?? ''), 0, 50),
            'demo_url' => $cleanUrl($_POST['demo_url'] ?? ''),
            'github_url' => $cleanUrl($_POST['github_url'] ?? ''),
            'technologies' => mb_substr(trim($_POST['technologies'] ?? ''), 0, 255),
            'status' => array_key_exists($_POST['status'] ?? '', Labs::STATUSES) ? $_POST['status'] : 'stable',
            'difficulty' => array_key_exists($_POST['difficulty'] ?? '', Labs::DIFFICULTIES) ? $_POST['difficulty'] : null,
            'content' => mb_substr(trim(str_replace("\r\n", "\n", $_POST['content'] ?? '')), 0, 60000),
            'code' => strlen($code) > 30000 ? substr($code, 0, 30000) : $code,
            'code_language' => array_key_exists($_POST['code_language'] ?? '', $languages) ? $_POST['code_language'] : 'plaintext',
            'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
            'display_order' => (int)($_POST['display_order'] ?? 0),
            'code_runnable' => isset($_POST['code_runnable']) ? 1 : 0,
            'code_setup' => mb_substr($b64in('code_setup_b64'), 0, 20000) ?: null,
            'code_output' => mb_substr($b64in('code_output_b64'), 0, 5000) ?: null,
        ];
        if ($f['title'] === '') {
            $message = "<div class='alert alert-error'>Please enter a title.</div>";
        } else {
            $image = '';
            if ($id) { $c = $db->prepare("SELECT image_path FROM tp_labs WHERE id = ?"); $c->execute([$id]); $image = (string)$c->fetchColumn(); }
            if (!empty($_FILES['image']['name'])) {
                $up = Upload::file($_FILES['image'], '../public/uploads/labs/', ['jpg', 'jpeg', 'png', 'webp']);
                if ($up) { if ($image) Upload::delete($image); $image = 'uploads/labs/' . $up; }
                else $message .= "<div class='alert alert-error'>The picture could not be uploaded (JPG, PNG or WEBP under 5MB). Other changes were saved.</div>";
            }
            $f['image_path'] = $image;
            $cols = array_keys($f);
            if ($id) {
                $db->prepare("UPDATE tp_labs SET " . implode('=?, ', $cols) . "=? WHERE id=?")->execute(array_merge(array_values($f), [$id]));
                $message .= "<div class='alert alert-success'>Lab updated. <a href='../public/" . Security::escape(Text::labUrl(['id' => $id, 'title' => $f['title']])) . "' target='_blank'>View its page</a></div>";
            } else {
                $db->prepare("INSERT INTO tp_labs (" . implode(',', $cols) . ") VALUES (" . rtrim(str_repeat('?,', count($cols)), ',') . ")")->execute(array_values($f));
                $message .= "<div class='alert alert-success'>Lab added.</div>";
            }
        }
    }
}

$edit = $blank;
if (!empty($_GET['edit'])) {
    $s = $db->prepare("SELECT * FROM tp_labs WHERE id = ?");
    $s->execute([(int)$_GET['edit']]);
    $edit = $s->fetch() ?: $blank;
}
$labs = $db->query("SELECT * FROM tp_labs ORDER BY is_featured DESC, display_order ASC, id DESC")->fetchAll();
$clicks = [];
try {
    foreach ($db->query("SELECT ref_id, event, COUNT(*) n FROM tp_events WHERE event IN ('lab_try', 'lab_code') GROUP BY ref_id, event") as $r) $clicks[(int)$r['ref_id']][$r['event']] = (int)$r['n'];
} catch (PDOException $e) {}
$csrf_token = Security::generateCSRF();

$pageTitle = 'Labs';
$activePage = 'labs.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-flask"></i> Labs &amp; Experiments</h3>
            <div><a href="now.php" class="btn btn-light btn-sm">Homepage strip on/off</a> <a href="../public/labs.php" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> Labs page</a></div>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="form-card" style="max-width: 980px;">
                <h4 style="margin-bottom: 14px; color: var(--primary-navy);"><?= $edit['id'] ? 'Edit lab' : 'Add a lab' ?></h4>
                <form method="POST" action="labs.php" enctype="multipart/form-data" id="lab-form">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
                    <input type="hidden" name="code_b64" id="code_b64"><input type="hidden" name="code_setup_b64" id="code_setup_b64"><input type="hidden" name="code_output_b64" id="code_output_b64">
                    <div class="form-row">
                        <div class="form-group"><label>Title</label><input type="text" name="title" class="form-control" maxlength="150" required value="<?= Security::escape($edit['title']) ?>"></div>
                        <div class="form-group"><label>Category</label><input type="text" name="category" class="form-control" maxlength="50" value="<?= Security::escape($edit['category']) ?>" placeholder="e.g. JavaScript, UI, Python"></div>
                    </div>
                    <div class="form-group"><label>Short description (card)</label><textarea name="description" class="form-control" rows="2" maxlength="500"><?= Security::escape($edit['description']) ?></textarea></div>
                    <div class="form-group"><label>Technologies (comma separated)</label><input type="text" name="technologies" class="form-control" maxlength="255" value="<?= Security::escape($edit['technologies']) ?>" placeholder="JavaScript, Canvas, CSS"></div>
                    <div class="form-row">
                        <div class="form-group"><label>Status</label>
                            <select name="status" class="form-control"><?php foreach (Labs::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $edit['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
                        <div class="form-group"><label>Difficulty (optional)</label>
                            <select name="difficulty" class="form-control"><option value="">— don't show —</option><?php foreach (Labs::DIFFICULTIES as $k => $l): ?><option value="<?= $k ?>" <?= $edit['difficulty'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>Live demo URL</label><input type="url" name="demo_url" class="form-control" value="<?= Security::escape($edit['demo_url']) ?>" placeholder="https://...">
                            <p class="form-hint">Opens in a pop-up with "Try it here". Use an <strong>https://</strong> link (GitHub Pages, Netlify, CodePen…). Sites that block pop-ups still open in a new tab.</p></div>
                        <div class="form-group"><label>GitHub URL</label><input type="url" name="github_url" class="form-control" value="<?= Security::escape($edit['github_url']) ?>"></div>
                    </div>
                    <div class="form-group"><label>Picture</label><input type="file" name="image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                        <?php if ($edit['image_path']): ?><img src="../public/<?= Security::escape($edit['image_path']) ?>" class="current-img" alt=""><?php endif; ?></div>
                    <div class="form-group"><label>How it works (its own page – you can use **bold**, lists, `code` and links)</label>
                        <textarea name="content" class="form-control" rows="7"><?= Security::escape($edit['content']) ?></textarea></div>
                    <div class="form-row">
                        <div class="form-group" style="flex: 3;"><label>Key code (shown with highlighting and a Copy button)</label>
                            <textarea id="code_box" class="form-control" rows="8" spellcheck="false" data-b64="<?= base64_encode((string)$edit['code']) ?>" style="font-family: 'Fira Code', Consolas, monospace; font-size: .85rem; white-space: pre; tab-size: 4;"></textarea></div>
                        <div class="form-group" style="flex: 1;"><label>Language</label>
                            <select name="code_language" class="form-control"><?php foreach ($languages as $k => $l): ?><option value="<?= $k ?>" <?= $edit['code_language'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div class="form-group">
                        <label><input type="checkbox" name="code_runnable" value="1" id="code_runnable" <?= !empty($edit['code_runnable']) ? 'checked' : '' ?>> ▶ Visitors can run the key code</label>
                        <p class="form-hint">JavaScript, Python, SQL, HTML and CSS run in the visitor's browser (never on your server). For other languages, fill "Expected output".</p>
                        <div id="code-run-extra">
                            <label style="margin-top: 8px;">Hidden setup code (optional, runs first)</label>
                            <textarea id="code_setup_box" class="form-control" rows="4" spellcheck="false" data-b64="<?= base64_encode((string)$edit['code_setup']) ?>" style="font-family: 'Fira Code', Consolas, monospace; font-size: .85rem; white-space: pre;"></textarea>
                            <label style="margin-top: 8px;">Expected output (optional)</label>
                            <textarea id="code_output_box" class="form-control" rows="3" spellcheck="false" data-b64="<?= base64_encode((string)$edit['code_output']) ?>" style="font-family: 'Fira Code', Consolas, monospace; font-size: .85rem; white-space: pre;"></textarea>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label><input type="checkbox" name="is_featured" value="1" <?= !empty($edit['is_featured']) ? 'checked' : '' ?>> ★ Featured (shown first and on the homepage)</label></div>
                        <div class="form-group"><label>Order (small numbers first)</label><input type="number" name="display_order" class="form-control" value="<?= (int)$edit['display_order'] ?>"></div>
                    </div>
                    <button type="submit" name="save_lab" value="1" class="btn-save"><i class="fas fa-save"></i> <?= $edit['id'] ? 'Update lab' : 'Add lab' ?></button>
                    <?php if ($edit['id']): ?><a href="labs.php" class="btn btn-light" style="margin-left: 6px;">Cancel</a><?php endif; ?>
                </form>
            </div>

            <div class="data-card">
                <table>
                    <thead><tr><th>Picture</th><th>Lab</th><th>Status</th><th title="Page views · Try it clicks · Code clicks">Views / Tries / Code</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$labs): ?><tr><td colspan="5" class="empty-row">No labs yet.</td></tr><?php endif; ?>
                    <?php foreach ($labs as $l): ?>
                        <tr>
                            <td><?php if ($l['image_path']): ?><img src="../public/<?= Security::escape($l['image_path']) ?>" class="thumb" alt=""><?php else: ?><span class="badge badge-muted">none</span><?php endif; ?></td>
                            <td><strong><?= !empty($l['is_featured']) ? '★ ' : '' ?><?= Security::escape($l['title']) ?></strong><br><small><?= Security::escape($l['category']) ?><?= $l['technologies'] ? ' · ' . Security::escape($l['technologies']) : '' ?></small></td>
                            <td><span class="badge badge-muted"><?= Labs::STATUSES[$l['status']] ?? 'Stable' ?></span><?= $l['difficulty'] ? '<br><small>' . (Labs::DIFFICULTIES[$l['difficulty']] ?? '') . '</small>' : '' ?></td>
                            <td><?= number_format((int)$l['views']) ?> / <?= (int)($clicks[(int)$l['id']]['lab_try'] ?? 0) ?> / <?= (int)($clicks[(int)$l['id']]['lab_code'] ?? 0) ?></td>
                            <td><div class="actions">
                                <a href="labs.php?edit=<?= (int)$l['id'] ?>" class="btn-edit" title="Edit"><i class="fas fa-edit"></i></a>
                                <a href="../public/<?= Security::escape(Text::labUrl($l)) ?>" target="_blank" class="btn btn-light btn-sm" title="View page"><i class="fas fa-eye"></i></a>
                                <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><button name="feature_id" value="<?= (int)$l['id'] ?>" class="btn btn-light btn-sm" title="Star / unstar"><?= !empty($l['is_featured']) ? '★ Unstar' : '☆ Star' ?></button></form>
                                <form method="POST" onsubmit="return confirm('Delete this lab?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$l['id'] ?>"><button class="btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
    <script>
        (function () {
            const box = document.getElementById('code_box'), hidden = document.getElementById('code_b64');
            const dec = (s) => { try { return new TextDecoder().decode(Uint8Array.from(atob(s), c => c.charCodeAt(0))); } catch (e) { return ''; } };
            const enc = (s) => { const b = new TextEncoder().encode(s); let out = ''; b.forEach(x => out += String.fromCharCode(x)); return btoa(out); };
            box.value = dec(box.dataset.b64 || '');
            const sb = document.getElementById('code_setup_box'), ob = document.getElementById('code_output_box'), chk = document.getElementById('code_runnable');
            sb.value = dec(sb.dataset.b64 || ''); ob.value = dec(ob.dataset.b64 || '');
            const refresh = () => { document.getElementById('code-run-extra').style.display = chk.checked ? '' : 'none'; };
            chk.addEventListener('change', refresh); refresh();
            box.addEventListener('keydown', (e) => { if (e.key !== 'Tab') return; e.preventDefault(); box.setRangeText('    ', box.selectionStart, box.selectionEnd, 'end'); });
            document.getElementById('lab-form').addEventListener('submit', () => { hidden.value = enc(box.value); document.getElementById('code_setup_b64').value = enc(sb.value); document.getElementById('code_output_b64').value = enc(ob.value); });
        })();
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
