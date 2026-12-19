<?php
// admin/staff.php - Staff Accounts & Role-Based Permission Matrix (server-side enforced)
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'staff', 'view');
$canEdit = Rbac::can($db, 'staff', 'edit');
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    Rbac::requirePermission($db, 'staff', 'edit');
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create_staff') {
        $username = trim((string)($_POST['username'] ?? ''));
        $email    = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $roleId   = max(1, (int)($_POST['role_id'] ?? 7));

        if ($username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            $message = "<div class='alert alert-error'>Provide a username, valid email, and password (min 8 chars).</div>";
        } else {
            try {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $db->prepare("INSERT INTO tp_admins (username, email, password_hash, role_id) VALUES (?, ?, ?, ?)")
                   ->execute([$username, $email, $hash, $roleId]);
                Security::logEvent($db, 'staff_created', 'medium', "Created staff user '{$username}' with role #{$roleId}");
                $message = "<div class='alert alert-success'><i class='fas fa-check'></i> Staff account created!</div>";
            } catch (PDOException $ex) {
                $message = "<div class='alert alert-error'>Could not create staff user (username or email may already exist).</div>";
            }
        }
    } elseif ($action === 'update_role') {
        $aid = (int)($_POST['admin_id'] ?? 0);
        $rid = max(1, (int)($_POST['role_id'] ?? 1));
        if ($aid === (int)$_SESSION['admin_id'] && $rid !== 1 && Rbac::currentRoleId($db) === 1) {
            $message = "<div class='alert alert-error'>You cannot demote your own Super Admin account.</div>";
        } elseif ($aid > 0) {
            $db->prepare("UPDATE tp_admins SET role_id = ? WHERE id = ?")->execute([$rid, $aid]);
            Security::logEvent($db, 'role_changed', 'high', "Updated role for admin #{$aid} to role #{$rid}");
            $message = "<div class='alert alert-success'>Role updated!</div>";
        }
    } elseif ($action === 'save_permissions') {
        $roleId = (int)($_POST['role_id'] ?? 0);
        if ($roleId <= 1) {
            $message = "<div class='alert alert-error'>Super Admin permissions cannot be restricted.</div>";
        } else {
            $perms = (array)($_POST['perms'] ?? []);
            $stmt = $db->prepare("INSERT INTO tp_role_permissions (role_id, module_key, can_view, can_edit, can_delete)
                                  VALUES (?, ?, ?, ?, ?)
                                  ON DUPLICATE KEY UPDATE can_view = VALUES(can_view), can_edit = VALUES(can_edit), can_delete = VALUES(can_delete)");
            foreach (array_keys(Rbac::MODULES) as $mk) {
                $v = !empty($perms[$mk]['view']) ? 1 : 0;
                $e = !empty($perms[$mk]['edit']) ? 1 : 0;
                $d = !empty($perms[$mk]['delete']) ? 1 : 0;
                $stmt->execute([$roleId, $mk, $v, $e, $d]);
            }
            Security::logEvent($db, 'config_change', 'high', "Updated RBAC permissions for role #{$roleId}");
            $message = "<div class='alert alert-success'><i class='fas fa-check'></i> Role permissions saved!</div>";
        }
    }
}

$roles = $db->query("SELECT * FROM tp_roles ORDER BY id ASC")->fetchAll();
$staff = $db->query("SELECT a.id, a.username, a.email, a.role_id, a.tfa_enabled, a.created_at, r.name AS role_name
                     FROM tp_admins a LEFT JOIN tp_roles r ON r.id = a.role_id ORDER BY a.id ASC")->fetchAll();
$selectedRole = max(2, (int)($_GET['role_id'] ?? 2));
$permMap = [];
try {
    $ps = $db->prepare("SELECT * FROM tp_role_permissions WHERE role_id = ?");
    $ps->execute([$selectedRole]);
    foreach ($ps->fetchAll() as $p) $permMap[$p['module_key']] = $p;
} catch (Throwable $e) {}

$csrf = Security::generateCSRF();
$pageTitle = 'Staff & Permissions';
$activePage = 'staff.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-users-cog"></i> Staff &amp; Role-Based Permissions</h3>
        <a href="security.php" class="btn btn-light btn-sm"><i class="fas fa-shield-alt"></i> Security Center</a>
    </header>
    <?= $message ?>

    <?php if ($canEdit): ?>
    <div class="form-card">
        <h3><i class="fas fa-user-plus"></i> Add Staff Account</h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="create_staff">
            <div class="form-row">
                <div class="form-group"><label>Username</label><input type="text" name="username" class="form-control" required maxlength="60"></div>
                <div class="form-group"><label>Email</label><input type="email" name="email" class="form-control" required maxlength="150"></div>
                <div class="form-group"><label>Temporary Password (min 8 chars)</label><input type="password" name="password" class="form-control" required minlength="8" autocomplete="new-password"></div>
                <div class="form-group"><label>Role</label>
                    <select name="role_id" class="form-control">
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= (int)$r['id'] ?>"><?= Security::escape($r['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> Create Staff User</button>
        </form>
    </div>
    <?php endif; ?>

    <div class="data-card">
        <h3><i class="fas fa-users"></i> Staff Directory (<?= count($staff) ?>)</h3>
        <table>
            <thead><tr><th>Username</th><th>Email</th><th>Role</th><th>2FA</th><th>Created</th></tr></thead>
            <tbody>
            <?php foreach ($staff as $u): ?>
                <tr>
                    <td><strong><?= Security::escape($u['username']) ?></strong></td>
                    <td><?= Security::escape($u['email']) ?></td>
                    <td>
                        <?php if ($canEdit): ?>
                        <form method="POST" style="display:flex; gap:6px; align-items:center;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="update_role">
                            <input type="hidden" name="admin_id" value="<?= (int)$u['id'] ?>">
                            <select name="role_id" class="status-select">
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?= (int)$r['id'] ?>" <?= (int)$u['role_id'] === (int)$r['id'] ? 'selected' : '' ?>><?= Security::escape($r['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-light btn-sm">Save</button>
                        </form>
                        <?php else: ?>
                            <span class="badge badge-muted"><?= Security::escape($u['role_name'] ?? 'Staff') ?></span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge <?= !empty($u['tfa_enabled']) ? 'badge-success' : 'badge-warning' ?>"><?= !empty($u['tfa_enabled']) ? 'Enabled' : 'Off' ?></span></td>
                    <td><small><?= Security::escape($u['created_at']) ?></small></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="data-card">
        <div class="table-controls">
            <h3 style="margin:0;"><i class="fas fa-key"></i> Role Permission Matrix</h3>
            <form method="GET" class="search-form">
                <select name="role_id" class="form-control" onchange="this.form.submit()">
                    <?php foreach ($roles as $r): if ((int)$r['id'] === 1) continue; ?>
                        <option value="<?= (int)$r['id'] ?>" <?= $selectedRole === (int)$r['id'] ? 'selected' : '' ?>><?= Security::escape($r['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <p class="form-hint" style="margin-bottom:12px;">Super Admin always has full access. Permissions below are enforced server-side.</p>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="save_permissions">
            <input type="hidden" name="role_id" value="<?= $selectedRole ?>">
            <table>
                <thead><tr><th>Module</th><th>View</th><th>Edit / Create</th><th>Delete</th></tr></thead>
                <tbody>
                <?php foreach (Rbac::MODULES as $mk => $label):
                    $pm = $permMap[$mk] ?? ['can_view' => 0, 'can_edit' => 0, 'can_delete' => 0];
                ?>
                    <tr>
                        <td><strong><?= Security::escape($label) ?></strong></td>
                        <td><input type="checkbox" name="perms[<?= $mk ?>][view]" value="1" <?= !empty($pm['can_view']) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>></td>
                        <td><input type="checkbox" name="perms[<?= $mk ?>][edit]" value="1" <?= !empty($pm['can_edit']) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>></td>
                        <td><input type="checkbox" name="perms[<?= $mk ?>][delete]" value="1" <?= !empty($pm['can_delete']) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($canEdit): ?>
                <button type="submit" class="btn btn-primary" style="margin-top:14px;"><i class="fas fa-save"></i> Save Permissions</button>
            <?php endif; ?>
        </form>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
