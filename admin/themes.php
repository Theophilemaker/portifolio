<?php
// admin/themes.php - Centralized Theme & Design Control Center (10 themes + 7 layout presets + live preview)
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('settings');
require_once __DIR__ . '/../app/Helpers/Theme.php';

$db = (new Database())->getConnection();
$presets = Theme::presets();
$layouts = Theme::layoutPresets();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'reset') {
        Theme::save($db, Theme::defaults());
        Security::logEvent($db, 'config_change', 'info', 'Theme settings restored to defaults');
        $message = "<div class='alert alert-success'><i class='fas fa-check'></i> Theme &amp; design settings restored to Midnight Purple defaults.</div>";
    } elseif ($action === 'apply_layout') {
        $lid = (string)($_POST['layout_id'] ?? '');
        if (isset($layouts[$lid])) {
            $lp = $layouts[$lid];
            Theme::save($db, [
                'layout_preset'   => $lid,
                'active_theme'    => $lp['theme'],
                'font_family'     => $lp['font'],
                'border_radius'   => $lp['radius'],
                'card_style'      => $lp['card_style'],
                'btn_style'       => $lp['btn_style'],
                'hero_style'      => $lp['hero_style'],
                'page_width'      => $lp['page_width'],
                'section_spacing' => $lp['spacing'],
            ]);
            Security::logEvent($db, 'config_change', 'info', 'Applied layout preset: ' . $lp['name']);
            $message = "<div class='alert alert-success'><i class='fas fa-palette'></i> Applied layout preset <strong>" . Security::escape($lp['name']) . "</strong>.</div>";
        }
    } else {
        $active = isset($presets[$_POST['active_theme'] ?? '']) ? $_POST['active_theme'] : Theme::DEFAULT_THEME;
        $adminTheme = isset($presets[$_POST['admin_theme'] ?? '']) ? $_POST['admin_theme'] : 'royal_blue';
        $enabled = array_values(array_intersect((array)($_POST['enabled_themes'] ?? []), array_keys($presets)));
        if (!in_array($active, $enabled, true)) $enabled[] = $active;

        $defaults = $presets['midnight_purple']['colors'];
        $custom = [];
        foreach (Theme::COLOR_KEYS as $ck) {
            $custom[$ck] = Theme::sanitizeHex($_POST['custom'][$ck] ?? '', $defaults[$ck]);
        }

        $allowedFonts = ['Inter', 'Plus Jakarta Sans', 'Space Grotesk', 'JetBrains Mono', 'Poppins', 'DM Sans'];
        $font = in_array($_POST['font_family'] ?? '', $allowedFonts, true) ? $_POST['font_family'] : 'Inter';
        $cardStyle = in_array($_POST['card_style'] ?? '', ['glass', 'solid', 'bordered', 'elevated'], true) ? $_POST['card_style'] : 'glass';
        $btnStyle = in_array($_POST['btn_style'] ?? '', ['gradient', 'solid', 'pill', 'outline'], true) ? $_POST['btn_style'] : 'gradient';
        $headerStyle = in_array($_POST['header_style'] ?? '', ['glass', 'solid', 'minimal'], true) ? $_POST['header_style'] : 'glass';
        $navLayout = in_array($_POST['nav_layout'] ?? '', ['standard', 'centered', 'compact'], true) ? $_POST['nav_layout'] : 'standard';
        $footerLayout = in_array($_POST['footer_layout'] ?? '', ['columns', 'minimal', 'centered'], true) ? $_POST['footer_layout'] : 'columns';
        $heroStyle = in_array($_POST['hero_style'] ?? '', ['split', 'centered', 'editorial'], true) ? $_POST['hero_style'] : 'split';
        $spacing = in_array($_POST['section_spacing'] ?? '', ['compact', 'normal', 'airy'], true) ? $_POST['section_spacing'] : 'normal';
        $fontSize = preg_match('/^\d{2}px$/', $_POST['font_size'] ?? '') ? $_POST['font_size'] : '16px';
        $radius = preg_match('/^\d{1,2}px$/', $_POST['border_radius'] ?? '') ? $_POST['border_radius'] : '14px';
        $width = preg_match('/^\d{3,4}px$/', $_POST['page_width'] ?? '') ? $_POST['page_width'] : '1280px';

        Theme::save($db, [
            'active_theme'         => $active,
            'admin_theme'          => $adminTheme,
            'allow_visitor_switch' => !empty($_POST['allow_visitor_switch']) ? '1' : '0',
            'enabled_themes'       => $enabled,
            'custom_colors'        => $custom,
            'font_family'          => $font,
            'font_size'            => $fontSize,
            'border_radius'        => $radius,
            'card_style'           => $cardStyle,
            'btn_style'            => $btnStyle,
            'header_style'         => $headerStyle,
            'nav_layout'           => $navLayout,
            'footer_layout'        => $footerLayout,
            'hero_style'           => $heroStyle,
            'page_width'           => $width,
            'section_spacing'      => $spacing,
        ]);
        Security::logEvent($db, 'config_change', 'info', 'Updated theme & design configuration', ['active_theme' => $active, 'admin_theme' => $adminTheme]);
        $message = "<div class='alert alert-success'><i class='fas fa-check'></i> Theme &amp; design settings saved!</div>";
    }
}

$cfg = Theme::load($db);
$custom = Theme::colorsFor($cfg, 'custom');
$csrf = Security::generateCSRF();
$pageTitle = 'Theme & Design';
$activePage = 'themes.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-palette"></i> Theme &amp; Design Control Center</h3>
        <div class="quick-links">
            <a href="../public/" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-external-link-alt"></i> Open Public Site</a>
            <form method="POST" onsubmit="return confirm('Restore default Midnight Purple theme and layout settings?');">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="reset">
                <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-undo"></i> Restore Defaults</button>
            </form>
        </div>
    </header>

    <?= $message ?>

    <!-- Layout Presets -->
    <div class="data-card">
        <h3><i class="fas fa-layer-group"></i> One-Click Layout Presets</h3>
        <div class="preset-grid">
            <?php foreach ($layouts as $lid => $lp): ?>
                <form method="POST" class="preset-tile <?= ($cfg['layout_preset'] ?? '') === $lid ? 'active' : '' ?>">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="apply_layout">
                    <input type="hidden" name="layout_id" value="<?= Security::escape($lid) ?>">
                    <strong><?= Security::escape($lp['name']) ?></strong>
                    <small><?= Security::escape($presets[$lp['theme']]['name'] ?? $lp['theme']) ?> · <?= Security::escape($lp['font']) ?> · <?= Security::escape($lp['card_style']) ?></small>
                    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                </form>
            <?php endforeach; ?>
        </div>
    </div>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="save">

        <!-- 10 Selectable Themes -->
        <div class="data-card">
            <h3><i class="fas fa-swatchbook"></i> Selectable Themes (10)</h3>
            <p class="form-hint" style="margin-bottom:14px;">Choose the default public theme, the separate admin dashboard theme, and which themes visitors may switch between.</p>
            <div class="theme-cards-grid">
                <?php foreach ($presets as $slug => $tp):
                    $c = $slug === 'custom' ? $custom : $tp['colors'];
                    $isEnabled = in_array($slug, (array)$cfg['enabled_themes'], true);
                ?>
                <div class="theme-swatch-card <?= $cfg['active_theme'] === $slug ? 'active' : '' ?>">
                    <div class="swatch-bar">
                        <span style="background:<?= Security::escape($c['bg_main']) ?>"></span>
                        <span style="background:<?= Security::escape($c['card_bg']) ?>"></span>
                        <span style="background:<?= Security::escape($c['accent_primary']) ?>"></span>
                        <span style="background:<?= Security::escape($c['accent_secondary']) ?>"></span>
                        <span style="background:<?= Security::escape($c['accent_highlight']) ?>"></span>
                    </div>
                    <strong><?= Security::escape($tp['name']) ?></strong>
                    <small><?= Security::escape($tp['desc']) ?></small>
                    <div class="swatch-controls">
                        <label><input type="radio" name="active_theme" value="<?= Security::escape($slug) ?>" <?= $cfg['active_theme'] === $slug ? 'checked' : '' ?>> Public</label>
                        <label><input type="radio" name="admin_theme" value="<?= Security::escape($slug) ?>" <?= $cfg['admin_theme'] === $slug ? 'checked' : '' ?>> Admin</label>
                        <label><input type="checkbox" name="enabled_themes[]" value="<?= Security::escape($slug) ?>" <?= $isEnabled ? 'checked' : '' ?>> Enabled</label>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div style="margin-top:16px;">
                <label style="font-weight:600; cursor:pointer;">
                    <input type="checkbox" name="allow_visitor_switch" value="1" <?= ($cfg['allow_visitor_switch'] ?? '1') === '1' ? 'checked' : '' ?>>
                    Allow visitors to switch between enabled themes on the public website
                </label>
            </div>
        </div>

        <!-- Custom Theme Color Editor -->
        <div class="data-card">
            <h3><i class="fas fa-fill-drip"></i> Custom Theme Colors</h3>
            <p class="form-hint" style="margin-bottom:14px;">Applies when <strong>Custom Theme</strong> is selected for Public, Admin, or by a visitor.</p>
            <div class="color-grid">
                <?php foreach (Theme::COLOR_KEYS as $ck):
                    $label = ucwords(str_replace('_', ' ', $ck));
                ?>
                <div class="color-item">
                    <label for="cc_<?= Security::escape($ck) ?>"><?= Security::escape($label) ?></label>
                    <div style="display:flex; gap:8px; align-items:center;">
                        <input type="color" id="cc_<?= Security::escape($ck) ?>" name="custom[<?= Security::escape($ck) ?>]" value="<?= Security::escape($custom[$ck]) ?>">
                        <code style="font-size:.82rem; color:var(--text-secondary);"><?= Security::escape($custom[$ck]) ?></code>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Typography, Layout & Component Styles -->
        <div class="data-card">
            <h3><i class="fas fa-sliders-h"></i> Typography, Layout &amp; Styles</h3>
            <div class="form-row">
                <div class="form-group">
                    <label>Font Family</label>
                    <select name="font_family" class="form-control">
                        <?php foreach (['Inter', 'Plus Jakarta Sans', 'Space Grotesk', 'JetBrains Mono', 'Poppins', 'DM Sans'] as $f): ?>
                            <option value="<?= $f ?>" <?= ($cfg['font_family'] ?? '') === $f ? 'selected' : '' ?>><?= $f ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Base Font Size</label>
                    <select name="font_size" class="form-control">
                        <?php foreach (['14px', '15px', '16px', '17px', '18px'] as $v): ?>
                            <option value="<?= $v ?>" <?= ($cfg['font_size'] ?? '') === $v ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Border Radius</label>
                    <select name="border_radius" class="form-control">
                        <?php foreach (['4px', '8px', '10px', '12px', '14px', '18px', '22px'] as $v): ?>
                            <option value="<?= $v ?>" <?= ($cfg['border_radius'] ?? '') === $v ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Page Width</label>
                    <select name="page_width" class="form-control">
                        <?php foreach (['1140px', '1200px', '1280px', '1360px', '1440px'] as $v): ?>
                            <option value="<?= $v ?>" <?= ($cfg['page_width'] ?? '') === $v ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Card Style</label>
                    <select name="card_style" class="form-control">
                        <?php foreach (['glass' => 'Glassmorphism', 'solid' => 'Solid Surface', 'bordered' => 'Crisp Bordered', 'elevated' => 'Elevated Shadow'] as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($cfg['card_style'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Button Style</label>
                    <select name="btn_style" class="form-control">
                        <?php foreach (['gradient' => 'Gradient', 'solid' => 'Solid Accent', 'pill' => 'Rounded Pill', 'outline' => 'Outline'] as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($cfg['btn_style'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Header Style</label>
                    <select name="header_style" class="form-control">
                        <?php foreach (['glass' => 'Translucent Glass', 'solid' => 'Solid Bar', 'minimal' => 'Minimal'] as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($cfg['header_style'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Hero Layout</label>
                    <select name="hero_style" class="form-control">
                        <?php foreach (['split' => 'Split (Text + Photo)', 'centered' => 'Centered', 'editorial' => 'Editorial'] as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($cfg['hero_style'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Navigation Layout</label>
                    <select name="nav_layout" class="form-control">
                        <?php foreach (['standard' => 'Standard', 'centered' => 'Centered', 'compact' => 'Compact'] as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($cfg['nav_layout'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Section Spacing</label>
                    <select name="section_spacing" class="form-control">
                        <?php foreach (['compact' => 'Compact (64px)', 'normal' => 'Normal (90px)', 'airy' => 'Airy (120px)'] as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($cfg['section_spacing'] ?? '') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save &amp; Publish Theme</button>
        </div>
    </form>

    <!-- Multi-Device Preview -->
    <div class="data-card">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
            <h3 style="margin:0;"><i class="fas fa-desktop"></i> Live Responsive Preview</h3>
            <div class="quick-links">
                <button type="button" class="btn btn-light btn-sm" data-pv-w="100%"><i class="fas fa-desktop"></i> Desktop</button>
                <button type="button" class="btn btn-light btn-sm" data-pv-w="768px"><i class="fas fa-tablet-alt"></i> Tablet</button>
                <button type="button" class="btn btn-light btn-sm" data-pv-w="390px"><i class="fas fa-mobile-alt"></i> Mobile</button>
                <button type="button" class="btn btn-primary btn-sm" id="pvReload"><i class="fas fa-sync"></i> Refresh</button>
            </div>
        </div>
        <div class="preview-stage">
            <iframe id="tmPreviewFrame" src="../public/?preview=1" title="Live website preview" style="width:100%; height:520px; border:1px solid var(--border); border-radius:12px; background:#0B1020;"></iframe>
        </div>
    </div>
</main>
<script>
document.querySelectorAll('[data-pv-w]').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('tmPreviewFrame').style.width = btn.getAttribute('data-pv-w');
    });
});
document.getElementById('pvReload').addEventListener('click', () => {
    const f = document.getElementById('tmPreviewFrame');
    f.src = '../public/?preview=' + Date.now();
});
document.querySelectorAll('.color-item input[type="color"]').forEach(inp => {
    inp.addEventListener('input', () => {
        const code = inp.parentElement.querySelector('code');
        if (code) code.textContent = inp.value.toUpperCase();
    });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
