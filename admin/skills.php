<?php
// admin/skills.php - add / edit skills, link them to proof (projects, certificate), drag to reorder
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Skills.php';

$db = (new Database())->getConnection();
$message = '';
$validLevels = ['Beginner', 'Intermediate', 'Advanced', 'Expert'];
$blank = ['id' => 0, 'name' => '', 'category' => 'Frontend', 'proficiency_label' => 'Intermediate', 'percentage' => 60, 'display_order' => 0,
          'since_year' => '', 'last_used' => 'now', 'is_learning' => 0, 'certificate_id' => null, 'keywords' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_skills WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Skill deleted.</div>";
    } elseif (isset($_POST['save_order'])) {
        $ids = array_filter(array_map('intval', explode(',', (string)$_POST['save_order'])));
        $up = $db->prepare("UPDATE tp_skills SET display_order = ? WHERE id = ?");
        foreach (array_values($ids) as $i => $sid) $up->execute([$i + 1, $sid]);
        $message = "<div class='alert alert-success'>New order saved – the homepage shows skills in this order.</div>";
    } elseif (isset($_POST['save_skill'])) {
        $id = (int)($_POST['id'] ?? 0);
        $name = mb_substr(trim($_POST['name'] ?? ''), 0, 50);
        $category = mb_substr(trim($_POST['category'] ?? '') ?: 'Other', 0, 50);
        $level = in_array($_POST['proficiency_label'] ?? '', $validLevels, true) ? $_POST['proficiency_label'] : 'Intermediate';
        $pct = max(0, min(100, (int)($_POST['percentage'] ?? 0)));
        $since = (int)($_POST['since_year'] ?? 0);
        $since = ($since >= 1980 && $since <= (int)date('Y')) ? $since : null;
        $last = ($_POST['last_used'] ?? '') === 'now' ? 'now' : ((($y = (int)($_POST['last_used'] ?? 0)) >= 1980 && $y <= (int)date('Y')) ? (string)$y : null);
        $learning = isset($_POST['is_learning']) ? 1 : 0;
        $cert = (int)($_POST['certificate_id'] ?? 0) ?: null;
        $keywords = mb_substr(trim($_POST['keywords'] ?? ''), 0, 200);
        if ($name === '') {
            $message = "<div class='alert alert-error'>Please enter the skill name.</div>";
        } elseif ($id) {
            $db->prepare("UPDATE tp_skills SET name=?, category=?, proficiency_label=?, percentage=?, since_year=?, last_used=?, is_learning=?, certificate_id=?, keywords=? WHERE id=?")
               ->execute([$name, $category, $level, $pct, $since, $last, $learning, $cert, $keywords ?: null, $id]);
            $message = "<div class='alert alert-success'>Skill updated.</div>";
        } else {
            $order = (int)$db->query("SELECT COALESCE(MAX(display_order), 0) + 1 FROM tp_skills")->fetchColumn();
            $db->prepare("INSERT INTO tp_skills (name, category, proficiency_label, percentage, display_order, since_year, last_used, is_learning, certificate_id, keywords) VALUES (?,?,?,?,?,?,?,?,?,?)")
               ->execute([$name, $category, $level, $pct, $order, $since, $last, $learning, $cert, $keywords ?: null]);
            $message = "<div class='alert alert-success'>Skill added.</div>";
        }
    }
}

$edit = $blank;
if (!empty($_GET['edit'])) {
    $s = $db->prepare("SELECT * FROM tp_skills WHERE id = ?");
    $s->execute([(int)$_GET['edit']]);
    $edit = $s->fetch() ?: $blank;
}
$skills = $db->query("SELECT * FROM tp_skills ORDER BY display_order ASC, id ASC")->fetchAll();
$projects = $db->query("SELECT id, title, technologies FROM tp_projects WHERE is_published = 1")->fetchAll();
$certs = $db->query("SELECT id, title, issuer FROM tp_certificates ORDER BY id DESC")->fetchAll();
$certTitles = array_column($certs, 'title', 'id');
$categories = array_values(array_unique(array_merge(['Frontend', 'Backend', 'Database', 'Dev Tools', 'Design', 'Soft Skills'], array_column($skills, 'category'))));
$csrf_token = Security::generateCSRF();

$pageTitle = 'Skills';
$activePage = 'skills.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .skill-list { list-style: none; margin: 0; padding: 0; }
        .skill-row { display: flex; align-items: center; gap: 12px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 10px; margin-bottom: 8px; background: var(--card-bg); }
        .skill-row.dragging { opacity: .45; }
        .skill-row.over { border-color: var(--primary-blue); box-shadow: 0 0 0 2px rgba(23,105,210,.15); }
        .drag-handle { cursor: grab; color: var(--text-secondary); padding: 6px; border: 0; background: none; font-size: 1rem; }
        .skill-row .grow { flex: 1; min-width: 0; }
        .skill-row small { color: var(--text-secondary); }
        .chip { display: inline-block; font-size: .72rem; font-weight: 700; padding: 2px 8px; border-radius: 12px; background: #eef2f7; color: var(--text-main); margin-left: 4px; }
        .chip.ok { background: #dcfce7; color: #166534; } .chip.warn { background: #fef3c7; color: #92400e; }
        .order-bar { display: none; gap: 10px; align-items: center; margin-bottom: 12px; padding: 10px 12px; border-radius: 10px; background: #eff6ff; }
        .order-bar.show { display: flex; }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-code"></i> Skills</h3>
            <a href="now.php" class="btn btn-light btn-sm"><i class="fas fa-percent"></i> Show / hide percentages</a>
        </header>
        <?= $message ?>
        <div class="content-area split">
            <div class="form-card">
                <h4 style="margin-bottom: 14px; color: var(--primary-navy);"><?= $edit['id'] ? 'Edit skill' : 'Add a skill' ?></h4>
                <form method="POST" action="skills.php">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
                    <div class="form-group"><label>Skill name</label><input type="text" name="name" class="form-control" maxlength="50" required value="<?= Security::escape($edit['name']) ?>" placeholder="e.g. PHP & MySQL"></div>
                    <div class="form-group"><label>Category (tab on the website)</label>
                        <input type="text" name="category" class="form-control" list="cats" maxlength="50" value="<?= Security::escape($edit['category']) ?>">
                        <datalist id="cats"><?php foreach ($categories as $c): ?><option value="<?= Security::escape($c) ?>"><?php endforeach; ?></datalist></div>
                    <div class="form-row">
                        <div class="form-group"><label>Level</label>
                            <select name="proficiency_label" class="form-control"><?php foreach ($validLevels as $l): ?><option <?= $edit['proficiency_label'] === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
                        <div class="form-group"><label>Bar length (%)</label><input type="number" name="percentage" class="form-control" min="0" max="100" value="<?= (int)$edit['percentage'] ?>"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>Using it since (year)</label><input type="number" name="since_year" class="form-control" min="1980" max="<?= date('Y') ?>" value="<?= Security::escape($edit['since_year']) ?>" placeholder="<?= date('Y') - 2 ?>"></div>
                        <div class="form-group"><label>Last used</label>
                            <select name="last_used" class="form-control">
                                <option value="now" <?= $edit['last_used'] === 'now' ? 'selected' : '' ?>>Using it now</option>
                                <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 8; $y--): ?><option value="<?= $y ?>" <?= (string)$edit['last_used'] === (string)$y ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?>
                                <option value="" <?= $edit['last_used'] === null || $edit['last_used'] === '' ? 'selected' : '' ?>>Don't show</option>
                            </select></div>
                    </div>
                    <div class="form-group"><label>Certificate that proves it (optional)</label>
                        <select name="certificate_id" class="form-control"><option value="0">— none —</option>
                            <?php foreach ($certs as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$edit['certificate_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= Security::escape($c['title'] . ' – ' . $c['issuer']) ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="form-group"><label>Other names used in your projects (optional)</label>
                        <input type="text" name="keywords" class="form-control" maxlength="200" value="<?= Security::escape($edit['keywords']) ?>" placeholder="e.g. Laravel, CodeIgniter">
                        <p class="form-hint">"Used in X projects" is counted by matching the skill name with each project's Technologies. "PHP &amp; MySQL" already matches both PHP and MySQL projects.</p></div>
                    <div class="form-group"><label><input type="checkbox" name="is_learning" value="1" <?= !empty($edit['is_learning']) ? 'checked' : '' ?>> 🌱 I'm still learning this</label></div>
                    <button type="submit" name="save_skill" value="1" class="btn-save"><i class="fas fa-save"></i> <?= $edit['id'] ? 'Update' : 'Add skill' ?></button>
                    <?php if ($edit['id']): ?><a href="skills.php" class="btn btn-light" style="margin-left: 6px;">Cancel</a><?php endif; ?>
                </form>
            </div>

            <div class="data-card" style="flex: 1;">
                <h4 style="margin-bottom: 6px; color: var(--primary-navy);">Your skills <small style="font-weight: 400; color: var(--text-secondary);">· drag <i class="fas fa-grip-vertical"></i> to change the order</small></h4>
                <form method="POST" class="order-bar" id="order-bar">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <input type="hidden" name="save_order" id="order-input">
                    <span style="flex: 1;">The order changed.</span>
                    <button class="btn-save btn-sm"><i class="fas fa-save"></i> Save order</button>
                    <a href="skills.php" class="btn btn-light btn-sm">Undo</a>
                </form>
                <?php if (!$skills): ?><p class="empty-row">No skills yet.</p><?php endif; ?>
                <ul class="skill-list" id="skill-list">
                    <?php foreach ($skills as $s): $n = count(Skills::projectsFor($s, $projects)); ?>
                        <li class="skill-row" draggable="true" data-id="<?= (int)$s['id'] ?>">
                            <button type="button" class="drag-handle" aria-label="Drag to reorder" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></button>
                            <div class="grow">
                                <strong><?= Security::escape($s['name']) ?></strong>
                                <span class="chip"><?= Security::escape($s['proficiency_label']) ?></span>
                                <span class="chip <?= $n ? 'ok' : 'warn' ?>" title="<?= $n ? '' : 'No project lists this technology. Add it to a project\'s Technologies, or add another name below.' ?>"><?= $n ?> project<?= $n === 1 ? '' : 's' ?></span>
                                <?php if (!empty($s['is_learning'])): ?><span class="chip ok">🌱 learning</span><?php endif; ?>
                                <?php if (!empty($s['certificate_id']) && isset($certTitles[$s['certificate_id']])): ?><span class="chip" title="<?= Security::escape($certTitles[$s['certificate_id']]) ?>">✓ certified</span><?php endif; ?>
                                <br><small><?= Security::escape($s['category']) ?><?= $s['since_year'] ? ' · since ' . (int)$s['since_year'] : '' ?><?= $s['last_used'] ? ' · ' . ($s['last_used'] === 'now' ? 'using now' : 'last used ' . Security::escape($s['last_used'])) : '' ?> · bar <?= (int)$s['percentage'] ?>%</small>
                            </div>
                            <div class="actions">
                                <a href="skills.php?edit=<?= (int)$s['id'] ?>" class="btn-edit" title="Edit"><i class="fas fa-edit"></i></a>
                                <form method="POST" onsubmit="return confirm('Delete this skill?');"><input type="hidden" name="csrf_token" value="<?= $csrf_token ?>"><input type="hidden" name="delete_id" value="<?= (int)$s['id'] ?>"><button class="btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </main>
    <script>
        // Drag-and-drop ordering (also works with the keyboard: focus the handle, then Arrow Up / Down)
        (function () {
            const list = document.getElementById('skill-list'), bar = document.getElementById('order-bar'), input = document.getElementById('order-input');
            if (!list) return;
            let dragged = null;
            const changed = () => { input.value = Array.from(list.children).map(li => li.dataset.id).join(','); bar.classList.add('show'); };
            list.addEventListener('dragstart', (e) => { dragged = e.target.closest('.skill-row'); dragged.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', dragged.dataset.id); });
            list.addEventListener('dragend', () => { if (dragged) dragged.classList.remove('dragging'); list.querySelectorAll('.over').forEach(x => x.classList.remove('over')); dragged = null; });
            list.addEventListener('dragover', (e) => {
                e.preventDefault();
                const over = e.target.closest('.skill-row');
                if (!over || over === dragged) return;
                list.querySelectorAll('.over').forEach(x => x.classList.remove('over'));
                over.classList.add('over');
                const r = over.getBoundingClientRect();
                list.insertBefore(dragged, e.clientY > r.top + r.height / 2 ? over.nextSibling : over);
            });
            list.addEventListener('drop', (e) => { e.preventDefault(); changed(); });
            list.addEventListener('keydown', (e) => {
                const row = e.target.closest('.skill-row');
                if (!row || !e.target.classList.contains('drag-handle')) return;
                if (e.key === 'ArrowUp' && row.previousElementSibling) { list.insertBefore(row, row.previousElementSibling); changed(); e.preventDefault(); e.target.focus(); }
                if (e.key === 'ArrowDown' && row.nextElementSibling) { list.insertBefore(row.nextElementSibling, row); changed(); e.preventDefault(); e.target.focus(); }
            });
        })();
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
