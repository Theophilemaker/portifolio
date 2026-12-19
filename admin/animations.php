<?php
// admin/animations.php - Advanced Animation & Interaction Settings Control Center
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('settings');
require_once __DIR__ . '/../app/Helpers/Motion.php';

$db = (new Database())->getConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    if (($_POST['action'] ?? '') === 'reset') {
        Motion::save($db, Motion::defaults());
        Security::logEvent($db, 'config_change', 'info', 'Animation settings restored to defaults');
        $message = "<div class='alert alert-success'><i class='fas fa-check'></i> Animation settings restored to defaults.</div>";
    } else {
        Motion::save($db, [
            'enabled'    => !empty($_POST['enabled']),
            'intensity'  => (string)($_POST['intensity'] ?? 'normal'),
            'speed'      => (float)($_POST['speed'] ?? 1.0),
            'duration'   => (int)($_POST['duration'] ?? 600),
            'categories' => (array)($_POST['categories'] ?? []),
        ]);
        Security::logEvent($db, 'config_change', 'info', 'Updated animation settings', ['intensity' => (string)($_POST['intensity'] ?? 'normal')]);
        $message = "<div class='alert alert-success'><i class='fas fa-check'></i> Animation settings saved!</div>";
    }
}

$cfg = Motion::load($db);
$cats = Motion::categories();
$csrf = Security::generateCSRF();
$pageTitle = 'Animation Settings';
$activePage = 'animations.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-magic"></i> Animation Settings</h3>
        <div class="quick-links">
            <form method="POST" onsubmit="return confirm('Restore default animation settings?');">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="reset">
                <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-undo"></i> Restore Defaults</button>
            </form>
        </div>
    </header>

    <?= $message ?>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="save">

        <div class="data-card">
            <h3><i class="fas fa-tachometer-alt"></i> Global Animation Control</h3>
            <p class="form-hint" style="margin-bottom:16px;">The website always respects each visitor's operating system <code>prefers-reduced-motion</code> setting and remains fully usable when all animations are disabled.</p>
            <div class="form-group">
                <label style="cursor:pointer; font-size:1rem;">
                    <input type="checkbox" name="enabled" value="1" <?= $cfg['enabled'] === '1' ? 'checked' : '' ?>>
                    <strong>Enable animations across the public website</strong>
                </label>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Animation Intensity</label>
                    <select name="intensity" class="form-control">
                        <?php foreach (Motion::INTENSITIES as $int): ?>
                            <option value="<?= $int ?>" <?= $cfg['intensity'] === $int ? 'selected' : '' ?>><?= ucfirst($int) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Speed Multiplier (<span id="speedVal"><?= Security::escape($cfg['speed']) ?></span>x)</label>
                    <input type="range" name="speed" id="speedSlider" min="0.3" max="2.5" step="0.1" value="<?= Security::escape($cfg['speed']) ?>" class="form-control">
                </div>
                <div class="form-group">
                    <label>Base Duration (ms)</label>
                    <input type="number" name="duration" id="durInput" min="100" max="2000" step="50" value="<?= Security::escape($cfg['duration']) ?>" class="form-control">
                </div>
            </div>
        </div>

        <div class="data-card">
            <h3><i class="fas fa-list-check"></i> Individual Animation Categories (20)</h3>
            <div class="toggle-grid">
                <?php foreach ($cats as $ck => $label): ?>
                <label class="toggle-row">
                    <span><strong><?= Security::escape($label) ?></strong></span>
                    <input type="checkbox" name="categories[<?= Security::escape($ck) ?>]" value="1" <?= ($cfg['categories'][$ck] ?? '0') === '1' ? 'checked' : '' ?>>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="data-card">
            <h3><i class="fas fa-play-circle"></i> Live Timing Preview</h3>
            <div class="motion-preview-box" id="motionPreviewBox">
                <div class="motion-preview-card" id="motionPreviewCard">
                    <strong>THEOPHILEMAKER</strong>
                    <span>Preview transition timing</span>
                </div>
                <button type="button" class="btn btn-light btn-sm" id="testAnimBtn"><i class="fas fa-play"></i> Replay Animation</button>
            </div>
        </div>

        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Animation Settings</button>
    </form>
</main>
<script>
const sp = document.getElementById('speedSlider');
const spVal = document.getElementById('speedVal');
const dur = document.getElementById('durInput');
const card = document.getElementById('motionPreviewCard');
sp.addEventListener('input', () => { spVal.textContent = sp.value; });
document.getElementById('testAnimBtn').addEventListener('click', () => {
    const ms = Math.round(Number(dur.value || 600) / Math.max(0.3, Number(sp.value || 1)));
    card.style.transition = 'none';
    card.style.opacity = '0';
    card.style.transform = 'translateY(18px) scale(0.96)';
    void card.offsetWidth;
    card.style.transition = `all ${ms}ms cubic-bezier(0.22, 1, 0.36, 1)`;
    card.style.opacity = '1';
    card.style.transform = 'translateY(0) scale(1)';
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
