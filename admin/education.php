<?php
// admin/education.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');

$database = new Database();
$db = $database->getConnection();
$message = '';
$edit_mode = false;
$edit_data = ['id' => '', 'qualification' => '', 'program' => '', 'institution' => '', 'start_date' => '', 'end_date' => '', 'description' => ''];

// 1. Handle DELETE
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $stmt = $db->prepare("DELETE FROM tp_education WHERE id = ?");
        $stmt->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Education record deleted.</div>";
    }
}

// 2. Handle EDIT FETCH
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $stmt = $db->prepare("SELECT * FROM tp_education WHERE id = ?");
    $stmt->execute([$edit_id]);
    $fetched_data = $stmt->fetch();
    if ($fetched_data) {
        $edit_data = $fetched_data;
        $edit_mode = true;
    }
}

// 3. Handle ADD / UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_education'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $qualification = trim($_POST['qualification']);
        $program = trim($_POST['program']);
        $institution = trim($_POST['institution']);
        $start_date = trim($_POST['start_date']);
        $end_date = trim($_POST['end_date']);
        $description = trim($_POST['description']);
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;

        if ($id) {
            // UPDATE EXISTING
            $stmt = $db->prepare("UPDATE tp_education SET qualification=?, program=?, institution=?, start_date=?, end_date=?, description=? WHERE id=?");
            $stmt->execute([$qualification, $program, $institution, $start_date, $end_date, $description, $id]);
            $message = "<div class='alert alert-success'>Education record updated!</div>";
            $edit_mode = false;
            $edit_data = ['id' => '', 'qualification' => '', 'program' => '', 'institution' => '', 'start_date' => '', 'end_date' => '', 'description' => ''];
        } else {
            // INSERT NEW
            $stmt = $db->prepare("INSERT INTO tp_education (qualification, program, institution, start_date, end_date, description) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$qualification, $program, $institution, $start_date, $end_date, $description]);
            $message = "<div class='alert alert-success'>Education record added!</div>";
        }
    }
}

$educations = $db->query("SELECT * FROM tp_education ORDER BY id DESC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Education';
$activePage = 'education.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2 style="color: var(--primary-navy);">Manage Education</h2>
        <?= $message ?>
        
        <div class="form-card">
            <h3><?= $edit_mode ? '<i class="fas fa-edit"></i> Edit Education' : '<i class="fas fa-plus"></i> Add New Education' ?></h3>
            <form method="POST" action="education.php">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="save_education" value="1">
                <!-- Crucial hidden field for UPDATE -->
                <input type="hidden" name="id" value="<?= Security::escape($edit_data['id'] ?? '') ?>">
                
                <input type="text" name="qualification" class="form-control" placeholder="Qualification (e.g. Bachelor of Science)" value="<?= Security::escape($edit_data['qualification'] ?? '') ?>" required>
                <input type="text" name="program" class="form-control" placeholder="Program (e.g. Computer Science)" value="<?= Security::escape($edit_data['program'] ?? '') ?>" required>
                <input type="text" name="institution" class="form-control" placeholder="Institution (e.g. University of Rwanda)" value="<?= Security::escape($edit_data['institution'] ?? '') ?>" required>
                
                <div style="display:flex; gap:10px; margin-bottom:10px;">
                    <input type="text" name="start_date" class="form-control" placeholder="Start Date (e.g. 2021)" value="<?= Security::escape($edit_data['start_date'] ?? '') ?>" required>
                    <input type="text" name="end_date" class="form-control" placeholder="End Date (e.g. 2025)" value="<?= Security::escape($edit_data['end_date'] ?? '') ?>" required>
                </div>

                <textarea name="description" class="form-control" placeholder="Description" rows="3"><?= Security::escape($edit_data['description'] ?? '') ?></textarea>
                
                <button type="submit" class="btn-primary">
                    <i class="fas fa-save"></i> <?= $edit_mode ? 'Update Education' : 'Add Education' ?>
                </button>
                <?php if($edit_mode): ?>
                    <a href="education.php" style="margin-left: 10px; color: #666; text-decoration: none;">Cancel Edit</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="data-card">
            <table>
                <thead><tr><th>Qualification</th><th>Institution</th><th>Dates</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach($educations as $e): ?>
                    <tr>
                        <td><strong><?= Security::escape($e['qualification']) ?></strong></td>
                        <td><?= Security::escape($e['institution']) ?></td>
                        <td><?= Security::escape($e['start_date']) ?> - <?= Security::escape($e['end_date']) ?></td>
                        <td><div class="actions">
                            <!-- EDIT BUTTON -->
                            <a href="education.php?edit_id=<?= $e['id'] ?>" class="btn-edit"><i class="fas fa-edit"></i> Edit</a>
                            
                            <!-- DELETE BUTTON -->
                            <form method="POST" action="education.php" onsubmit="return confirm('Are you sure you want to delete this record?');">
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
