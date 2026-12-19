<?php
// admin/backup.php - one-click database backup
require_once 'includes/auth_check.php';
require_once '../app/Helpers/Backup.php';

$database = new Database();
$db = $database->getConnection();
require_once '../app/Helpers/Rbac.php';
Rbac::requirePermission($db, 'security', 'edit');
$message = '';
@set_time_limit(120);

// Download a fresh backup straight to the computer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['download_now'])) {
    if (Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . Backup::fileName() . '"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        Backup::dump($db, $out);
        fclose($out);
        exit;
    }
    $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
}

// Download a backup saved on the server
if (isset($_GET['get'])) {
    $name = $_GET['get'];
    if (Backup::validName($name) && is_file(Backup::dir() . '/' . $name)) {
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize(Backup::dir() . '/' . $name));
        readfile(Backup::dir() . '/' . $name);
        exit;
    }
    $message = "<div class='alert alert-error'>Backup file not found.</div>";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['download_now'])) {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['save_now'])) {
        $name = Backup::fileName();
        $path = Backup::dir() . '/' . $name;
        $fh = @fopen($path, 'w');
        if ($fh) {
            Backup::dump($db, $fh);
            fclose($fh);
            $message = "<div class='alert alert-success'>Backup saved on the server: " . Security::escape($name) . "</div>";
        } else {
            $message = "<div class='alert alert-error'>Could not write the backup file. Check that the folder app/backups can be written.</div>";
        }
    } elseif (isset($_POST['delete_file'])) {
        $name = $_POST['delete_file'];
        if (Backup::validName($name) && is_file(Backup::dir() . '/' . $name)) {
            @unlink(Backup::dir() . '/' . $name);
            $message = "<div class='alert alert-success'>Backup deleted.</div>";
        }
    }
}

$tables = [];
foreach (Backup::tables($db) as $t) {
    $tables[] = ['name' => $t, 'rows' => (int)$db->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', $t) . '`')->fetchColumn()];
}
$saved = Backup::saved();
$size = fn($b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB';
$csrf_token = Security::generateCSRF();

$pageTitle = 'Database Backup';
$activePage = 'backup.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-database"></i> Database Backup</h3>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="dash-grid">
                <div class="form-card">
                    <h3><i class="fas fa-download"></i> Download a backup</h3>
                    <p style="color: var(--text-secondary); margin-bottom: 16px;">Creates a complete copy of your database (profile, projects, skills, messages, bookings, settings...) as a <code>.sql</code> file and downloads it to your computer. Keep it somewhere safe, for example Google Drive.</p>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <button type="submit" name="download_now" value="1" class="btn-save"><i class="fas fa-download"></i> Download backup now</button>
                    </form>
                    <form method="POST" style="margin-top: 10px;">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <button type="submit" name="save_now" value="1" class="btn btn-light"><i class="fas fa-server"></i> Save a copy on the server</button>
                    </form>
                    <p class="form-hint" style="margin-top: 14px;"><strong>To restore:</strong> open phpMyAdmin in the InfinityFree control panel → select your database → <em>Import</em> → choose the backup file → Go. This replaces the current data.</p>
                    <p class="form-hint">Uploaded images and CVs are files, not database data. Back up the <code>public/uploads</code> folder with the File Manager or FTP.</p>
                </div>

                <div class="data-card">
                    <h3><i class="fas fa-table"></i> What is included</h3>
                    <table>
                        <thead><tr><th>Table</th><th style="text-align: right;">Rows</th></tr></thead>
                        <tbody>
                            <?php foreach ($tables as $t): ?>
                                <tr><td><?= Security::escape($t['name']) ?><?= in_array($t['name'], Backup::SKIP_DATA, true) ? ' <small style="color: var(--text-secondary);">(structure only)</small>' : '' ?></td><td style="text-align: right;"><?= number_format($t['rows']) ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="data-card">
                <h3><i class="fas fa-archive"></i> Backups saved on the server</h3>
                <?php if (!$saved): ?>
                    <p style="color: var(--text-secondary);">None yet. Saved backups are stored in a private folder that visitors cannot open.</p>
                <?php else: ?>
                    <table>
                        <thead><tr><th>File</th><th>Created</th><th>Size</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($saved as $b): ?>
                            <tr>
                                <td><i class="fas fa-file-code" style="color: var(--primary-blue);"></i> <?= Security::escape($b['name']) ?></td>
                                <td><?= date('M d, Y H:i', $b['time']) ?></td>
                                <td><?= $size($b['size']) ?></td>
                                <td><div class="actions">
                                    <a href="backup.php?get=<?= urlencode($b['name']) ?>" class="btn-invoice"><i class="fas fa-download"></i> Download</a>
                                    <form method="POST" onsubmit="return confirm('Delete this backup?');">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                        <input type="hidden" name="delete_file" value="<?= Security::escape($b['name']) ?>">
                                        <button type="submit" class="btn-danger"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="form-hint" style="margin-top: 10px;">Free hosting has limited space: delete old backups after downloading them.</p>
                <?php endif; ?>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
