<?php
// admin/translations.php - Administrator Translation Override Editor (EN / FR / RW / SW)
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
require_once __DIR__ . '/../app/Helpers/I18n.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'settings', 'view');
$canEdit = Rbac::can($db, 'settings', 'edit');
$message = '';

$langCode = array_key_exists($_GET['lang'] ?? '', I18n::LANGS) ? $_GET['lang'] : 'en';
$q = trim((string)($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    Rbac::requirePermission($db, 'settings', 'edit');
    $targetLang = array_key_exists($_POST['lang_code'] ?? '', I18n::LANGS) ? $_POST['lang_code'] : 'en';
    $key = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)($_POST['trans_key'] ?? ''));
    $val = trim((string)($_POST['trans_value'] ?? ''));
    if ($key !== '') {
        if ($val === '') {
            $db->prepare("DELETE FROM tp_translations WHERE lang_code = ? AND trans_key = ?")->execute([$targetLang, $key]);
            $message = "<div class='alert alert-success'>Override removed for <code>" . Security::escape($key) . "</code>.</div>";
        } else {
            $db->prepare("INSERT INTO tp_translations (lang_code, trans_key, trans_value) VALUES (?, ?, ?)
                          ON DUPLICATE KEY UPDATE trans_value = VALUES(trans_value)")->execute([$targetLang, $key, $val]);
            $message = "<div class='alert alert-success'>Translation saved for <code>" . Security::escape($key) . "</code>!</div>";
        }
    }
    $langCode = $targetLang;
}

$base = require __DIR__ . "/../lang/{$langCode}.php";
$overrides = [];
try {
    $s = $db->prepare("SELECT trans_key, trans_value FROM tp_translations WHERE lang_code = ?");
    $s->execute([$langCode]);
    $overrides = $s->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Throwable $e) {}

$filtered = [];
foreach ($base as $k => $v) {
    $shown = $overrides[$k] ?? $v;
    if ($q === '' || stripos($k, $q) !== false || stripos((string)$shown, $q) !== false) {
        $filtered[$k] = ['base' => $v, 'val' => $shown, 'custom' => isset($overrides[$k])];
    }
}
$filtered = array_slice($filtered, 0, 120, true);

$csrf = Security::generateCSRF();
$pageTitle = 'Translations';
$activePage = 'translations.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-language"></i> Multilingual Translation Editor</h3>
        <div class="quick-links">
            <?php foreach (I18n::LANGS as $lc => $ln): ?>
                <a href="?lang=<?= $lc ?>&q=<?= rawurlencode($q) ?>" class="btn <?= $langCode === $lc ? 'btn-primary' : 'btn-light' ?> btn-sm"><?= Security::escape($ln) ?></a>
            <?php endforeach; ?>
        </div>
    </header>
    <?= $message ?>

    <div class="data-card">
        <div class="table-controls">
            <p class="form-hint" style="margin:0;">Editing <strong><?= Security::escape(I18n::LANGS[$langCode]) ?></strong> overrides (leave blank to revert to file default). Showing <?= count($filtered) ?> keys.</p>
            <form method="GET" class="search-form">
                <input type="hidden" name="lang" value="<?= Security::escape($langCode) ?>">
                <input type="text" name="q" class="form-control" placeholder="Search key or text..." value="<?= Security::escape($q) ?>">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            </form>
        </div>
        <table>
            <thead><tr><th>Key</th><th>Current Value</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($filtered as $k => $info): ?>
                <tr>
                    <td><code><?= Security::escape($k) ?></code><?php if ($info['custom']): ?><br><span class="badge badge-success">Override</span><?php endif; ?></td>
                    <td style="width:60%;">
                        <form method="POST" style="display:flex; gap:8px; align-items:center;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="lang_code" value="<?= Security::escape($langCode) ?>">
                            <input type="hidden" name="trans_key" value="<?= Security::escape($k) ?>">
                            <input type="text" name="trans_value" class="form-control" style="margin:0;" value="<?= Security::escape($info['val']) ?>" <?= $canEdit ? '' : 'disabled' ?>>
                    </td>
                    <td>
                            <?php if ($canEdit): ?><button type="submit" class="btn btn-primary btn-sm">Save</button><?php endif; ?>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
