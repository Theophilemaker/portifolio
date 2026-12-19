<?php
// admin/about_facts.php - the fact pills in the About section of the website
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/AboutFacts.php';

$database = new Database();
$db = $database->getConnection();
AboutFacts::ensure($db);
$message = '';
$edit = ['id' => '', 'icon' => 'fa-check-circle', 'color' => '#3b82f6', 'text' => '', 'display_order' => 0, 'is_active' => 1];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_about_facts WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Fact deleted.</div>";
    } elseif (isset($_POST['toggle_id'])) {
        $db->prepare("UPDATE tp_about_facts SET is_active = NOT is_active WHERE id = ?")->execute([(int)$_POST['toggle_id']]);
        $message = "<div class='alert alert-success'>Visibility updated.</div>";
    } elseif (isset($_POST['save_fact'])) {
        $text = trim($_POST['text'] ?? '');
        if ($text === '' || mb_strlen($text) > 150) {
            $message = "<div class='alert alert-error'>Please write the fact (max 150 characters).</div>";
        } else {
            $icon  = AboutFacts::cleanIcon($_POST['icon'] ?? '');
            $color = AboutFacts::cleanColor($_POST['color'] ?? '');
            $order = (int)($_POST['display_order'] ?? 0);
            $active = isset($_POST['is_active']) ? 1 : 0;
            $id = (int)($_POST['id'] ?? 0);
            if ($id) {
                $db->prepare("UPDATE tp_about_facts SET icon=?, color=?, text=?, display_order=?, is_active=? WHERE id=?")->execute([$icon, $color, $text, $order, $active, $id]);
                $message = "<div class='alert alert-success'>Fact updated.</div>";
            } else {
                $db->prepare("INSERT INTO tp_about_facts (icon, color, text, display_order, is_active) VALUES (?,?,?,?,?)")->execute([$icon, $color, $text, $order, $active]);
                $message = "<div class='alert alert-success'>Fact added.</div>";
            }
        }
    }
}

if (isset($_GET['edit_id']) && !($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_fact']))) {
    $stmt = $db->prepare("SELECT * FROM tp_about_facts WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_id']]);
    $edit = $stmt->fetch() ?: $edit;
}
$editing = !empty($edit['id']);

$facts = $db->query("SELECT * FROM tp_about_facts ORDER BY display_order ASC, id ASC")->fetchAll();
$profileLocation = $db->query("SELECT location FROM tp_profile LIMIT 1")->fetchColumn() ?: 'Kigali, Rwanda';
$countOf = function ($sql) use ($db) { try { return (int)$db->query($sql)->fetchColumn(); } catch (PDOException $e) { return 0; } };
$vars = [
    '{location}' => $profileLocation,
    '{projects}' => $countOf("SELECT COUNT(*) FROM tp_projects WHERE is_published = 1"),
    '{certificates}' => $countOf("SELECT COUNT(*) FROM tp_certificates"),
    '{skills}' => $countOf("SELECT COUNT(*) FROM tp_skills"),
];
$icons = ['fa-map-marker-alt', 'fa-graduation-cap', 'fa-university', 'fa-laptop-code', 'fa-code', 'fa-briefcase', 'fa-folder-open', 'fa-certificate',
          'fa-award', 'fa-trophy', 'fa-language', 'fa-heart', 'fa-rocket', 'fa-lightbulb', 'fa-users', 'fa-clock', 'fa-globe-africa', 'fa-check-circle'];
$csrf_token = Security::generateCSRF();

$pageTitle = 'About Facts';
$activePage = 'about_facts.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .pill-preview { display: inline-flex; align-items: center; gap: 10px; background: #f7f9fc; border: 1px solid var(--border); padding: 10px 14px; border-radius: 10px; font-weight: 600; font-size: .9rem; }
        .icon-pick { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
        .icon-pick button { width: 36px; height: 36px; border-radius: 8px; border: 1px solid var(--border); background: #fff; cursor: pointer; color: var(--text-main); }
        .icon-pick button:hover, .icon-pick button.on { border-color: var(--primary-blue); color: var(--primary-blue); background: #eef4ff; }
        .muted-row { opacity: .5; }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-id-badge"></i> About Facts</h3>
            <a href="../public/#about" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> See on website</a>
        </header>
        <div class="content-area split">
            <div class="form-card">
                <?= $message ?>
                <h3><?= $editing ? '<i class="fas fa-edit"></i> Edit fact' : '<i class="fas fa-plus"></i> Add a fact' ?></h3>
                <form method="POST" action="about_facts.php">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="hidden" name="save_fact" value="1">
                    <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">

                    <div class="form-group">
                        <label>Text</label>
                        <input type="text" name="text" id="f-text" class="form-control" maxlength="150" required value="<?= Security::escape($edit['text']) ?>" placeholder="e.g. BIT Student, University of Rwanda">
                        <p class="form-hint">Automatic words: <?php foreach (AboutFacts::PLACEHOLDERS as $ph => $desc): ?><code title="<?= Security::escape($desc) ?>"><?= $ph ?></code> <?php endforeach; ?></p>
                    </div>
                    <div class="form-group">
                        <label>Icon</label>
                        <input type="text" name="icon" id="f-icon" class="form-control" value="<?= Security::escape($edit['icon']) ?>">
                        <div class="icon-pick">
                            <?php foreach ($icons as $ic): ?><button type="button" data-icon="<?= $ic ?>" title="<?= $ic ?>"><i class="fas <?= $ic ?>"></i></button><?php endforeach; ?>
                        </div>
                        <p class="form-hint">Any Font Awesome icon name works, e.g. fa-star.</p>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Icon colour</label>
                            <input type="color" name="color" id="f-color" class="form-control" style="height: 42px; padding: 4px;" value="<?= Security::escape($edit['color']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Order</label>
                            <input type="number" name="display_order" class="form-control" value="<?= (int)$edit['display_order'] ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label style="font-weight: 500;"><input type="checkbox" name="is_active" value="1" <?= $edit['is_active'] ? 'checked' : '' ?>> Show on website</label>
                    </div>
                    <div class="form-group">
                        <label>Preview</label>
                        <span class="pill-preview"><i id="p-icon" class="fas <?= Security::escape($edit['icon']) ?>" style="color: <?= Security::escape($edit['color']) ?>;"></i> <span id="p-text"><?= Security::escape(AboutFacts::render($edit['text'] ?: 'Your fact', $vars)) ?></span></span>
                    </div>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> <?= $editing ? 'Update fact' : 'Add fact' ?></button>
                    <?php if ($editing): ?><a href="about_facts.php" class="btn btn-light" style="margin-left: 8px;">Cancel</a><?php endif; ?>
                </form>
            </div>

            <div class="data-card">
                <h3>Facts on your website</h3>
                <p class="form-hint" style="margin-bottom: 12px;">These show as small boxes under your bio in the About section. Use facts recruiters can check, e.g. your studies, your role and your number of projects.</p>
                <table>
                    <thead><tr><th>Fact</th><th>Order</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php if (!$facts): ?><tr><td colspan="4" class="empty-row">No facts yet. Add one with the form.</td></tr><?php endif; ?>
                    <?php foreach ($facts as $f): ?>
                        <tr class="<?= $f['is_active'] ? '' : 'muted-row' ?>">
                            <td><span class="pill-preview"><i class="fas <?= Security::escape($f['icon']) ?>" style="color: <?= Security::escape($f['color']) ?>;"></i> <?= Security::escape(AboutFacts::render($f['text'], $vars)) ?></span>
                                <?php if (strpos($f['text'], '{') !== false): ?><br><small style="color: var(--text-secondary);">Written as: <?= Security::escape($f['text']) ?></small><?php endif; ?></td>
                            <td><?= (int)$f['display_order'] ?></td>
                            <td><?= $f['is_active'] ? '<span class="badge badge-success">Shown</span>' : '<span class="badge badge-muted">Hidden</span>' ?></td>
                            <td><div class="actions">
                                <a href="about_facts.php?edit_id=<?= (int)$f['id'] ?>" class="btn-edit" title="Edit"><i class="fas fa-edit"></i></a>
                                <form method="POST"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="toggle_id" value="<?= (int)$f['id'] ?>">
                                    <button type="submit" class="btn btn-light btn-sm" title="<?= $f['is_active'] ? 'Hide' : 'Show' ?>"><i class="fas <?= $f['is_active'] ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button></form>
                                <form method="POST" onsubmit="return confirm('Delete this fact?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$f['id'] ?>">
                                    <button type="submit" class="btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
    <script>
        // Live preview
        const vars = <?= json_encode($vars, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
        const t = document.getElementById('f-text'), ic = document.getElementById('f-icon'), co = document.getElementById('f-color');
        const pt = document.getElementById('p-text'), pi = document.getElementById('p-icon');
        function render() {
            let s = t.value || 'Your fact';
            for (const k in vars) s = s.split(k).join(vars[k]);
            pt.textContent = s;
            pi.className = 'fas ' + (ic.value.trim().replace(/^(fas|far|fab)\s+/, '') || 'fa-check-circle');
            pi.style.color = co.value;
            document.querySelectorAll('.icon-pick button').forEach(b => b.classList.toggle('on', b.dataset.icon === ic.value.trim()));
        }
        [t, ic, co].forEach(el => el.addEventListener('input', render));
        document.querySelectorAll('.icon-pick button').forEach(b => b.addEventListener('click', () => { ic.value = b.dataset.icon; render(); }));
        render();
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
