<?php
// admin/visibility.php - Independent Show/Hide Controls vs. Server-Side Feature Policies
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('settings');
require_once __DIR__ . '/../app/Helpers/Visibility.php';

$db = (new Database())->getConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    $ui = (array)($_POST['ui'] ?? []);
    $policy = (array)($_POST['policy'] ?? []);
    $orderRaw = trim((string)($_POST['section_order'] ?? ''));
    $order = $orderRaw !== '' ? array_filter(array_map('trim', explode(',', $orderRaw))) : null;

    Visibility::save($db, $ui, $policy, $order);
    Security::logEvent($db, 'config_change', 'info', 'Updated website visibility and feature policy controls');
    $message = "<div class='alert alert-success'><i class='fas fa-check'></i> Visibility &amp; feature controls saved!</div>";
}

$state = Visibility::all($db);
$groups = Visibility::uiControls();
$policies = Visibility::policyControls();
$csrf = Security::generateCSRF();
$pageTitle = 'Website Visibility';
$activePage = 'visibility.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-eye"></i> Website Visibility &amp; Feature Controls</h3>
        <div class="quick-links">
            <a href="../public/" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-external-link-alt"></i> Preview Site</a>
        </div>
    </header>

    <?= $message ?>

    <div class="data-card" style="border-left:4px solid var(--warning);">
        <strong><i class="fas fa-shield-alt"></i> Important Security Distinction</strong>
        <p class="form-hint" style="margin-top:6px;">
            <strong>Visibility controls (Show / Hide)</strong> only control whether buttons and links appear in the interface.
            They do <strong>not</strong> delete user accounts or replace server-side authorization.
            Use <strong>Server-Side Feature Policies</strong> below to actually enable or disable registration, client login, or AI processing on the server.
        </p>
    </div>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

        <!-- Server-Side Policies -->
        <div class="data-card">
            <h3><i class="fas fa-lock"></i> Server-Side Feature Policies</h3>
            <div class="toggle-grid">
                <?php foreach ($policies as $pk => [$label, $desc]): ?>
                <label class="toggle-row">
                    <div>
                        <strong><?= Security::escape($label) ?></strong>
                        <small><?= Security::escape($desc) ?></small>
                    </div>
                    <input type="checkbox" name="policy[<?= Security::escape($pk) ?>]" value="1" <?= ($state['policy'][$pk] ?? '1') === '1' ? 'checked' : '' ?>>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- UI Visibility Controls -->
        <?php foreach ($groups as $gKey => $grp): ?>
        <div class="data-card">
            <h3><i class="fas <?= $gKey === 'auth' ? 'fa-user-shield' : 'fa-th-large' ?>"></i> <?= Security::escape($grp['label']) ?></h3>
            <div class="toggle-grid">
                <?php foreach ($grp['items'] as $uk => [$label, $desc]): ?>
                <label class="toggle-row">
                    <div>
                        <strong><?= Security::escape($label) ?></strong>
                        <small><?= Security::escape($desc) ?></small>
                    </div>
                    <input type="checkbox" name="ui[<?= Security::escape($uk) ?>]" value="1" <?= ($state['ui'][$uk] ?? '1') === '1' ? 'checked' : '' ?>>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- Section Reordering -->
        <div class="data-card">
            <h3><i class="fas fa-sort"></i> Public Section Display Order</h3>
            <p class="form-hint" style="margin-bottom:12px;">Use the arrows to arrange the preferred order of public homepage sections.</p>
            <input type="hidden" name="section_order" id="sectionOrderInput" value="<?= Security::escape(implode(',', $state['order'])) ?>">
            <ul id="sectionOrderList" class="order-list">
                <?php foreach ($state['order'] as $sec): ?>
                <li data-sec="<?= Security::escape($sec) ?>">
                    <span><i class="fas fa-grip-vertical"></i> <?= Security::escape(ucwords(str_replace('-', ' ', $sec))) ?></span>
                    <div class="actions">
                        <button type="button" class="btn btn-light btn-sm" data-move="-1" aria-label="Move up"><i class="fas fa-arrow-up"></i></button>
                        <button type="button" class="btn btn-light btn-sm" data-move="1" aria-label="Move down"><i class="fas fa-arrow-down"></i></button>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Visibility &amp; Policy Settings</button>
    </form>
</main>
<script>
(function(){
    const list = document.getElementById('sectionOrderList');
    const inp = document.getElementById('sectionOrderInput');
    const sync = () => { inp.value = Array.from(list.children).map(li => li.dataset.sec).join(','); };
    list.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-move]');
        if (!btn) return;
        const li = btn.closest('li');
        const dir = Number(btn.dataset.move);
        if (dir === -1 && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
        if (dir === 1 && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
        sync();
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
