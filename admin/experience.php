<?php
// admin/experience.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');

$database = new Database();
$db = $database->getConnection();
$message = '';
$edit_mode = false;
$edit_data = ['id' => '', 'position' => '', 'organization' => '', 'start_date' => '', 'end_date' => '', 'description' => '', 'technologies' => ''];

// 1. Handle DELETE
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $stmt = $db->prepare("DELETE FROM tp_experience WHERE id = ?");
        $stmt->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Experience deleted successfully.</div>";
    }
}

// 2. Handle EDIT FETCH
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $stmt = $db->prepare("SELECT * FROM tp_experience WHERE id = ?");
    $stmt->execute([$edit_id]);
    $fetched_data = $stmt->fetch();
    if ($fetched_data) {
        $edit_data = $fetched_data;
        $edit_mode = true;
    }
}

// 3. Handle ADD / UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_experience'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $position = trim($_POST['position']);
        $organization = trim($_POST['organization']);
        $start_date = trim($_POST['start_date']);
        $end_date = trim($_POST['end_date']);
        $description = trim($_POST['description']);
        $technologies = trim($_POST['technologies']);
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;

        if ($id) {
            // UPDATE EXISTING
            $stmt = $db->prepare("UPDATE tp_experience SET position=?, organization=?, start_date=?, end_date=?, description=?, technologies=? WHERE id=?");
            $stmt->execute([$position, $organization, $start_date, $end_date, $description, $technologies, $id]);
            $message = "<div class='alert alert-success'>Experience updated successfully!</div>";
            $edit_mode = false;
            $edit_data = ['id' => '', 'position' => '', 'organization' => '', 'start_date' => '', 'end_date' => '', 'description' => '', 'technologies' => ''];
        } else {
            // INSERT NEW
            $stmt = $db->prepare("INSERT INTO tp_experience (position, organization, start_date, end_date, description, technologies) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$position, $organization, $start_date, $end_date, $description, $technologies]);
            $message = "<div class='alert alert-success'>Experience added successfully!</div>";
        }
    }
}

$experiences = $db->query("SELECT * FROM tp_experience ORDER BY id DESC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Experience';
$activePage = 'experience.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2 style="color: var(--primary-navy);">Manage Experience</h2>
        <?= $message ?>
        
        <div class="form-card">
            <h3><?= $edit_mode ? '<i class="fas fa-edit"></i> Edit Experience' : '<i class="fas fa-plus"></i> Add New Experience' ?></h3>
            <form method="POST" action="experience.php">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="save_experience" value="1">
                <!-- This hidden field is crucial for the UPDATE to work -->
                <input type="hidden" name="id" value="<?= Security::escape($edit_data['id'] ?? '') ?>">
                
                <input type="text" name="position" class="form-control" placeholder="Position (e.g. Lead Developer)" value="<?= Security::escape($edit_data['position'] ?? '') ?>" required>
                <input type="text" name="organization" class="form-control" placeholder="Organization" value="<?= Security::escape($edit_data['organization'] ?? '') ?>" required>
                
                <div style="display:flex; gap:10px; margin-bottom:10px;">
                    <input type="text" name="start_date" class="form-control" placeholder="Start Date (e.g. 2023)" value="<?= Security::escape($edit_data['start_date'] ?? '') ?>" required>
                    <input type="text" name="end_date" class="form-control" placeholder="End Date (e.g. Present)" value="<?= Security::escape($edit_data['end_date'] ?? '') ?>" required>
                </div>

                <textarea name="description" class="form-control" placeholder="Description" rows="3"><?= Security::escape($edit_data['description'] ?? '') ?></textarea>
                <input type="text" name="technologies" class="form-control" placeholder="Technologies (comma separated)" value="<?= Security::escape($edit_data['technologies'] ?? '') ?>">
                
                <button type="submit" class="btn-primary">
                    <i class="fas fa-save"></i> <?= $edit_mode ? 'Update Experience' : 'Add Experience' ?>
                </button>
                <?php if($edit_mode): ?>
                    <a href="experience.php" style="margin-left: 10px; color: #666; text-decoration: none;">Cancel Edit</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="data-card">
            <table>
                <thead><tr><th>Position</th><th>Organization</th><th>Dates</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach($experiences as $e): ?>
                    <tr>
                        <td><strong><?= Security::escape($e['position']) ?></strong></td>
                        <td><?= Security::escape($e['organization']) ?></td>
                        <td><?= Security::escape($e['start_date']) ?> - <?= Security::escape($e['end_date']) ?></td>
                        <td><div class="actions">
                            <!-- EDIT BUTTON -->
                            <a href="experience.php?edit_id=<?= $e['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i> Edit</a>
                            
                            <!-- DELETE BUTTON -->
                            <form method="POST" action="experience.php" onsubmit="return confirm('Are you sure you want to delete this record?');">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="delete_id" value="<?= $e['id'] ?>">
                                <button type="submit" class="btn-danger"><i class="fas fa-trash"></i></button>
                            </form>
                        </div></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
