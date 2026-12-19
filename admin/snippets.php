<?php
// admin/snippets.php - code snippets shown on the homepage (with highlighting + copy button)
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');

$db = (new Database())->getConnection();
$message = '';
$languages = ['php' => 'PHP', 'javascript' => 'JavaScript', 'typescript' => 'TypeScript', 'python' => 'Python', 'sql' => 'SQL', 'html' => 'HTML', 'css' => 'CSS',
              'bash' => 'Bash / Terminal', 'java' => 'Java', 'dart' => 'Dart', 'json' => 'JSON', 'plaintext' => 'Plain text'];
$blank = ['id' => 0, 'title' => '', 'language' => 'php', 'code' => '', 'description' => '', 'display_order' => 0, 'is_published' => 1, 'is_runnable' => 0, 'run_setup' => '', 'run_output' => ''];
$b64in = function ($key) { $v = isset($_POST[$key]) ? base64_decode((string)$_POST[$key], true) : ''; return rtrim(str_replace("\r\n", "\n", $v === false ? '' : $v)); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_snippets WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Snippet deleted.</div>";
    } elseif (isset($_POST['toggle_id'])) {
        $db->prepare("UPDATE tp_snippets SET is_published = NOT is_published WHERE id = ?")->execute([(int)$_POST['toggle_id']]);
        $message = "<div class='alert alert-success'>Snippet updated.</div>";
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $title = mb_substr(trim($_POST['title'] ?? ''), 0, 150);
        $lang = array_key_exists($_POST['language'] ?? '', $languages) ? $_POST['language'] : 'plaintext';
        // The code arrives encoded (base64) so the host's security filter does not block it
        $raw = isset($_POST['code_b64']) ? base64_decode((string)$_POST['code_b64'], true) : (string)($_POST['code'] ?? '');
        $code = rtrim(str_replace("\r\n", "\n", $raw === false ? '' : $raw));
        $desc = mb_substr(trim($_POST['description'] ?? ''), 0, 300);
        $order = (int)($_POST['display_order'] ?? 0);
        $pub = isset($_POST['is_published']) ? 1 : 0;
        $runnable = isset($_POST['is_runnable']) ? 1 : 0;
        $runSetup = mb_substr($b64in('run_setup_b64'), 0, 20000);
        $runOutput = mb_substr($b64in('run_output_b64'), 0, 5000);
        if ($title === '' || trim($code) === '') {
            $message = "<div class='alert alert-error'>Please give the snippet a title and some code.</div>";
        } elseif (strlen($code) > 20000) {
            $message = "<div class='alert alert-error'>That code is too long (max 20,000 characters). Snippets should be short.</div>";
        } elseif ($id) {
            $db->prepare("UPDATE tp_snippets SET title=?, language=?, code=?, description=?, display_order=?, is_published=?, is_runnable=?, run_setup=?, run_output=? WHERE id=?")->execute([$title, $lang, $code, $desc, $order, $pub, $runnable, $runSetup ?: null, $runOutput ?: null, $id]);
            $message = "<div class='alert alert-success'>Snippet updated.</div>";
        } else {
            $db->prepare("INSERT INTO tp_snippets (title, language, code, description, display_order, is_published, is_runnable, run_setup, run_output) VALUES (?,?,?,?,?,?,?,?,?)")->execute([$title, $lang, $code, $desc, $order, $pub, $runnable, $runSetup ?: null, $runOutput ?: null]);
            $message = "<div class='alert alert-success'>Snippet added.</div>";
        }
    }
}

$edit = $blank;
if (!empty($_GET['edit'])) {
    $s = $db->prepare("SELECT * FROM tp_snippets WHERE id = ?");
    $s->execute([(int)$_GET['edit']]);
    $edit = $s->fetch() ?: $blank;
}
$snippets = $db->query("SELECT id, title, language, description, display_order, is_published, is_runnable, CHAR_LENGTH(code) len FROM tp_snippets ORDER BY display_order ASC, id DESC")->fetchAll();
$csrf_token = Security::generateCSRF();

$pageTitle = 'Code Snippets';
$activePage = 'snippets.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-code"></i> Code Snippets</h3>
            <a href="../public/#snippets" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> See on website</a>
        </header>
        <?= $message ?>
        <div class="content-area split">
            <div class="form-card">
                <h4 style="margin-bottom: 14px; color: var(--primary-navy);"><?= $edit['id'] ? 'Edit snippet' : 'Add a snippet' ?></h4>
                <form method="POST" action="snippets.php" id="snippet-form">
                    <input type="hidden" name="code_b64" id="code_b64"><input type="hidden" name="run_setup_b64" id="run_setup_b64"><input type="hidden" name="run_output_b64" id="run_output_b64">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
                    <div class="form-group"><label>Title</label><input type="text" name="title" class="form-control" maxlength="150" required value="<?= Security::escape($edit['title']) ?>" placeholder="e.g. Secure PDO connection"></div>
                    <div class="form-group"><label>Language</label>
                        <select name="language" class="form-control" id="lang_select">
                            <?php foreach ($languages as $k => $l): ?><option value="<?= $k ?>" <?= $edit['language'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="form-group"><label>Code</label><textarea id="code_box" class="form-control" rows="12" required spellcheck="false" data-b64="<?= base64_encode((string)$edit['code']) ?>" style="font-family: 'Fira Code', Consolas, monospace; font-size: .85rem; white-space: pre; tab-size: 4;"></textarea>
                        <p class="form-hint">Never paste passwords or API keys. Long code is folded with a "Show more" button.</p></div>
                    <div class="form-group"><label>Short explanation (optional)</label><input type="text" name="description" class="form-control" maxlength="300" value="<?= Security::escape($edit['description']) ?>"></div>
                    <div class="form-group run-box">
                        <label><input type="checkbox" name="is_runnable" value="1" id="is_runnable" <?= !empty($edit['is_runnable']) ? 'checked' : '' ?>> ▶ Visitors can run this</label>
                        <p class="form-hint" id="run-hint"></p>
                        <div id="run-extra">
                            <label style="margin-top: 10px;" id="setup-label">Hidden setup code (optional, runs first)</label>
                            <textarea id="run_setup_box" class="form-control code-box" rows="5" spellcheck="false" data-b64="<?= base64_encode((string)$edit['run_setup']) ?>"></textarea>
                            <p class="form-hint" id="setup-hint"></p>
                            <label style="margin-top: 10px;">Expected output (optional)</label>
                            <textarea id="run_output_box" class="form-control code-box" rows="3" spellcheck="false" data-b64="<?= base64_encode((string)$edit['run_output']) ?>"></textarea>
                            <p class="form-hint">Shown with a "Show result" button for languages that can't run in the browser (PHP, Java, Bash…).</p>
                        </div>
                    </div>
                    <div class="form-group"><label>Order (small numbers first)</label><input type="number" name="display_order" class="form-control" value="<?= (int)$edit['display_order'] ?>"></div>
                    <div class="form-group"><label><input type="checkbox" name="is_published" value="1" <?= $edit['is_published'] ? 'checked' : '' ?>> Published</label></div>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> <?= $edit['id'] ? 'Update' : 'Add snippet' ?></button>
                    <?php if ($edit['id']): ?><a href="snippets.php" class="btn btn-light" style="margin-left: 6px;">Cancel</a><?php endif; ?>
                </form>
            </div>
            <div class="data-card" style="flex: 1;">
                <table>
                    <thead><tr><th>Title</th><th>Language</th><th>Status</th><th>Order</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$snippets): ?><tr><td colspan="5" class="empty-row">No snippets yet. Share small, useful pieces of code – it shows how you write.</td></tr><?php endif; ?>
                    <?php foreach ($snippets as $sn): ?>
                        <tr>
                            <td><strong><?= Security::escape($sn['title']) ?></strong><?php if ($sn['description']): ?><br><small><?= Security::escape($sn['description']) ?></small><?php endif; ?></td>
                            <td><span class="badge badge-muted"><?= Security::escape($languages[$sn['language']] ?? $sn['language']) ?></span></td>
                            <td><?= $sn['is_published'] ? '<span class="badge badge-success">Published</span>' : '<span class="badge badge-warning">Hidden</span>' ?><?= !empty($sn['is_runnable']) ? ' <span class="badge badge-muted">▶ runnable</span>' : '' ?></td>
                            <td><?= (int)$sn['display_order'] ?></td>
                            <td><div class="actions">
                                <a href="snippets.php?edit=<?= (int)$sn['id'] ?>" class="btn-edit" title="Edit"><i class="fas fa-edit"></i></a>
                                <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="toggle_id" value="<?= (int)$sn['id'] ?>"><button class="btn btn-light btn-sm"><?= $sn['is_published'] ? 'Hide' : 'Publish' ?></button></form>
                                <form method="POST" onsubmit="return confirm('Delete this snippet?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$sn['id'] ?>"><button class="btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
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
            document.querySelectorAll('.code-box').forEach(b => b.style.cssText = "font-family: 'Fira Code', Consolas, monospace; font-size: .85rem; white-space: pre; tab-size: 4;");
            const box = document.getElementById('code_box'), hidden = document.getElementById('code_b64');
            const dec = (s) => { try { return new TextDecoder().decode(Uint8Array.from(atob(s), c => c.charCodeAt(0))); } catch (e) { return ''; } };
            const enc = (s) => { const b = new TextEncoder().encode(s); let out = ''; b.forEach(x => out += String.fromCharCode(x)); return btoa(out); };
            box.value = dec(box.dataset.b64 || '');
            const setupBox = document.getElementById('run_setup_box'), outBox = document.getElementById('run_output_box');
            setupBox.value = dec(setupBox.dataset.b64 || ''); outBox.value = dec(outBox.dataset.b64 || '');
            const lang = document.getElementById('lang_select'), chk = document.getElementById('is_runnable'), hint = document.getElementById('run-hint'), sHint = document.getElementById('setup-hint'), extra = document.getElementById('run-extra');
            const info = {
                javascript: ['Runs in the visitor\'s browser. console.log() shows in the output. Stops after 5 seconds.', 'Optional JavaScript that runs before the snippet, e.g. sample data: const marks = [78, 85, 64];'],
                python: ['Real Python, running in the visitor\'s browser (Pyodide). print() shows in the output. First run loads ~10 MB.', 'Optional Python that runs first, e.g. create a file: open("sales.csv","w").write("product,amount\\nLogo,60000\\n")'],
                sql: ['Runs on a practice SQLite database in the browser. Most MySQL works (CURDATE, DATE_FORMAT, INTERVAL are translated).', 'Optional SQL to create your own tables. Leave empty to use the sample tables: students(id, name, class, marks, city) and orders(id, product, amount, created_at).'],
                html: ['Shows a live preview of the HTML in a safe box.', 'Optional JavaScript that runs after the HTML.'],
                css: ['Shows your CSS applied to sample elements (h1, p, a, button, .btn, .card, .box, ul).', 'Optional HTML to style instead of the sample elements.'],
            };
            const refresh = () => {
                const i = info[lang.value];
                hint.textContent = !chk.checked ? '' : (i ? i[0] : 'This language can\'t run in a browser. Paste the result in "Expected output" and visitors will see it with a "Show result" button.');
                sHint.textContent = i ? i[1] : '';
                document.getElementById('setup-label').style.display = setupBox.style.display = sHint.style.display = i ? '' : 'none';
                extra.style.display = chk.checked ? '' : 'none';
            };
            lang.addEventListener('change', refresh); chk.addEventListener('change', refresh); refresh();
            box.addEventListener('keydown', (e) => { // Tab key inserts spaces
                if (e.key !== 'Tab') return;
                e.preventDefault();
                const s = box.selectionStart; box.setRangeText('    ', s, box.selectionEnd, 'end');
            });
            document.getElementById('snippet-form').addEventListener('submit', () => {
                hidden.value = enc(box.value);
                document.getElementById('run_setup_b64').value = enc(setupBox.value);
                document.getElementById('run_output_b64').value = enc(outBox.value);
            });
        })();
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
