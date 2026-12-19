<?php
// admin/now.php - the "What I'm doing now" box + which new homepage sections are shown
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Settings.php';

$db = (new Database())->getConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $old = Settings::all($db);
        $changed = false;
        foreach (['now_working', 'now_learning', 'now_reading'] as $k) {
            $v = mb_substr(trim(str_replace(["\r", "\n"], ' ', $_POST[$k] ?? '')), 0, 250);
            if ($v !== (string)$old[$k]) $changed = true;
            Settings::set($db, $k, $v);
        }
        $status = in_array($_POST['now_status'] ?? '', ['open', 'busy', 'closed'], true) ? $_POST['now_status'] : 'open';
        if ($status !== $old['now_status']) $changed = true;
        Settings::set($db, 'now_status', $status);
        foreach (['now_enabled', 'show_stats', 'show_snippets', 'show_guestbook', 'show_calculator', 'show_labs_home', 'show_skill_percent'] as $k) Settings::set($db, $k, isset($_POST[$k]) ? '1' : '0');
        // The "Updated" date changes by itself when the text changes
        if ($changed || empty($old['now_updated'])) Settings::set($db, 'now_updated', date('Y-m-d'));
        $message = "<div class='alert alert-success'>Saved." . ($changed ? ' The "Updated" date is now today.' : '') . "</div>";
    }
}

$s = Settings::all($db);
$csrf_token = Security::generateCSRF();
$pageTitle = 'Now & Home Sections';
$activePage = 'now.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-bolt"></i> "Now" &amp; Home Sections</h3>
            <a href="../public/#journey" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> See it on the website</a>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="form-card">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <h4 class="form-section-title" style="margin-top: 0;"><i class="fas fa-bolt"></i> What I'm doing now</h4>
                    <p class="form-hint" style="margin-bottom: 14px;">A short, honest update that shows visitors you are active. Leave a line empty to hide it. The "Updated" date changes automatically when you edit the text.</p>
                    <div class="form-group">
                        <label><input type="checkbox" name="now_enabled" value="1" <?= $s['now_enabled'] === '1' ? 'checked' : '' ?>> Show the "Now" box on the homepage</label>
                    </div>
                    <div class="form-group">
                        <label>🔨 Working on</label>
                        <input type="text" name="now_working" class="form-control" maxlength="250" value="<?= Security::escape($s['now_working']) ?>" placeholder="e.g. Ubumenyi AI – a learning assistant for students">
                    </div>
                    <div class="form-group">
                        <label>🌱 Learning</label>
                        <input type="text" name="now_learning" class="form-control" maxlength="250" value="<?= Security::escape($s['now_learning']) ?>" placeholder="e.g. Laravel queues and Docker">
                    </div>
                    <div class="form-group">
                        <label>📖 Reading</label>
                        <input type="text" name="now_reading" class="form-control" maxlength="250" value="<?= Security::escape($s['now_reading']) ?>" placeholder="e.g. Clean Code by Robert C. Martin">
                    </div>
                    <div class="form-group">
                        <label>Availability for new projects</label>
                        <select name="now_status" class="form-control">
                            <option value="open" <?= $s['now_status'] === 'open' ? 'selected' : '' ?>>🟢 Open to new projects</option>
                            <option value="busy" <?= $s['now_status'] === 'busy' ? 'selected' : '' ?>>🟠 Busy – limited availability</option>
                            <option value="closed" <?= $s['now_status'] === 'closed' ? 'selected' : '' ?>>🔴 Not taking new projects</option>
                        </select>
                        <?php if ($s['now_updated']): ?><p class="form-hint">Last updated: <?= Security::escape(date('M j, Y', strtotime($s['now_updated']))) ?></p><?php endif; ?>
                    </div>

                    <h4 class="form-section-title"><i class="fas fa-th-large"></i> Homepage sections</h4>
                    <?php foreach ([
                        'show_stats' => ['Numbers, "Built with" chart and year-by-year journey', 'Calculated from your projects, experience, education and certificates.'],
                        'show_snippets' => ['Code snippets', 'Add them in <a href="snippets.php">Code Snippets</a>. Hidden when there are none.'],
                        'show_calculator' => ['Price calculator + request a quote', 'Prices are edited in <a href="quotes.php#pricing">Quote Requests</a>.'],
                        'show_guestbook' => ['Visitor guestbook', 'Messages appear after you approve them in <a href="guestbook.php">Guestbook</a>.'],
                        'show_labs_home' => ['Featured labs strip (3 labs)', 'Star labs in <a href="labs.php">Labs</a> to choose which ones appear first.'],
                        'show_skill_percent' => ['Show percentages on skills', 'Off (recommended): skills show a level (Beginner → Expert) and "Used in X projects". On: they show a percentage like before.'],
                    ] as $k => [$label, $hint]): ?>
                        <div class="form-group">
                            <label><input type="checkbox" name="<?= $k ?>" value="1" <?= ($s[$k] ?? (Settings::$defaults[$k] ?? '1')) === '1' ? 'checked' : '' ?>> <?= $label ?></label>
                            <p class="form-hint"><?= $hint ?></p>
                        </div>
                    <?php endforeach; ?>
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save</button>
                </form>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
