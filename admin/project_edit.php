<?php
// admin/project_edit.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('projects');
require_once '../app/Helpers/Upload.php';
require_once '../app/Helpers/Text.php';

$database = new Database();
$db = $database->getConnection();
$message = '';

$id = $_GET['id'] ?? null;
$project = [
    'title' => '', 'category_id' => '', 'short_description' => '', 'detailed_description' => '',
    'technologies' => '', 'live_url' => '', 'github_url' => '', 'status' => 'completed',
    'is_featured' => 0, 'is_published' => 1, 'image_path' => '',
    'video_url' => '', 'before_image' => '', 'after_image' => '',
    'cs_role' => '', 'cs_duration' => '', 'cs_client' => '', 'cs_problem' => '', 'cs_solution' => '', 'cs_results' => '', 'cs_metrics' => ''
];

// Fetch existing project if editing
if ($id) {
    $stmt = $db->prepare("SELECT * FROM tp_projects WHERE id = ?");
    $stmt->execute([$id]);
    $project = $stmt->fetch();
    if (!$project) { header("Location: projects.php"); exit; }
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title']);
    $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
    $short_desc = trim($_POST['short_description']);
    $detailed_desc = trim($_POST['detailed_description']);
    $technologies = trim($_POST['technologies']);
    $live_url = trim($_POST['live_url']);
    $github_url = trim($_POST['github_url']);
    $status = in_array($_POST['status'] ?? '', ['completed', 'ongoing', 'planned'], true) ? $_POST['status'] : 'completed';
    $is_featured = isset($_POST['is_featured']) ? 1 : 0;
    $is_published = isset($_POST['is_published']) ? 1 : 0;
    
    $image_path = $project['image_path'];
    // Case study (Problem -> Solution -> Results)
    $cs = [];
    foreach (['cs_role' => 150, 'cs_duration' => 80, 'cs_client' => 150, 'cs_problem' => 4000, 'cs_solution' => 4000, 'cs_results' => 4000, 'cs_metrics' => 1000] as $k => $max) {
        $cs[$k] = mb_substr(trim(str_replace("\r\n", "\n", (string)($_POST[$k] ?? ''))), 0, $max) ?: null;
    }
    $video_url = trim($_POST['video_url'] ?? '');
    if ($video_url !== '' && !preg_match('~^https?://~i', $video_url)) $video_url = '';
    $video_url = mb_substr($video_url, 0, 255);

    // Before / after pictures (for the comparison slider)
    $ba = ['before_image' => $project['before_image'] ?? '', 'after_image' => $project['after_image'] ?? ''];
    foreach ($ba as $field => $current) {
        if (isset($_POST['remove_' . $field]) && $current) { Upload::delete($current); $ba[$field] = ''; }
        if (!empty($_FILES[$field]['name'])) {
            $up = Upload::file($_FILES[$field], '../public/uploads/projects/', ['jpg', 'jpeg', 'png', 'webp']);
            if ($up) { if ($ba[$field]) Upload::delete($ba[$field]); $ba[$field] = 'uploads/projects/' . $up; }
            else $upload_error = ($upload_error ?? '') . "<div class='alert alert-error'>The " . str_replace('_image', '', $field) . " picture could not be uploaded (JPG, PNG or WEBP under 5MB).</div>";
        }
    }

    // Handle Image Upload
    if (!empty($_FILES['project_image']['name'])) {
        $uploaded = Upload::file($_FILES['project_image'], '../public/uploads/projects/', ['jpg', 'jpeg', 'png', 'webp']);
        if ($uploaded) {
            if (!empty($image_path)) Upload::delete($image_path); // remove the old picture
            $image_path = 'uploads/projects/' . $uploaded;
        } else {
            $upload_error = "<div class='alert alert-error'>Image upload failed (use JPG, PNG or WEBP under 5MB). Other changes were saved.</div>";
        }
    }

    if ($id) {
        // Update
        $stmt = $db->prepare("UPDATE tp_projects SET title=?, category_id=?, short_description=?, detailed_description=?, technologies=?, live_url=?, github_url=?, status=?, is_featured=?, is_published=?, image_path=? WHERE id=?");
        $stmt->execute([$title, $category_id, $short_desc, $detailed_desc, $technologies, $live_url, $github_url, $status, $is_featured, $is_published, $image_path, $id]);
        $message = "<div class='alert alert-success'>Project updated successfully!</div>";
        $db->prepare("UPDATE tp_projects SET video_url=?, before_image=?, after_image=? WHERE id=?")->execute([$video_url ?: null, $ba['before_image'] ?: null, $ba['after_image'] ?: null, $id]);
        $db->prepare("UPDATE tp_projects SET cs_role=?, cs_duration=?, cs_client=?, cs_problem=?, cs_solution=?, cs_results=?, cs_metrics=? WHERE id=?")->execute(array_merge(array_values($cs), [$id]));
        $stmt = $db->prepare("SELECT * FROM tp_projects WHERE id = ?");
        $stmt->execute([$id]);
        $project = $stmt->fetch();
    } else {
        // Create
        $stmt = $db->prepare("INSERT INTO tp_projects (title, category_id, short_description, detailed_description, technologies, live_url, github_url, status, is_featured, is_published, image_path) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$title, $category_id, $short_desc, $detailed_desc, $technologies, $live_url, $github_url, $status, $is_featured, $is_published, $image_path]);
        $message = "<div class='alert alert-success'>Project created successfully!</div>";
        $id = $db->lastInsertId();
        $db->prepare("UPDATE tp_projects SET video_url=?, before_image=?, after_image=? WHERE id=?")->execute([$video_url ?: null, $ba['before_image'] ?: null, $ba['after_image'] ?: null, $id]);
        $db->prepare("UPDATE tp_projects SET cs_role=?, cs_duration=?, cs_client=?, cs_problem=?, cs_solution=?, cs_results=?, cs_metrics=? WHERE id=?")->execute(array_merge(array_values($cs), [$id]));
        // Refresh data
        $stmt = $db->prepare("SELECT * FROM tp_projects WHERE id = ?");
        $stmt->execute([$id]);
        $project = $stmt->fetch();
    }
    if (!empty($upload_error)) $message = $upload_error . $message;

    // Screenshot gallery: delete ticked images
    foreach (array_map('intval', (array)($_POST['delete_images'] ?? [])) as $imgId) {
        $old = $db->prepare("SELECT image_path FROM tp_project_images WHERE id = ? AND project_id = ?");
        $old->execute([$imgId, $id]);
        if (($path = $old->fetchColumn()) !== false) {
            Upload::delete($path);
            $db->prepare("DELETE FROM tp_project_images WHERE id = ?")->execute([$imgId]);
        }
    }
    // Screenshot gallery: add new images (several at once)
    if (!empty($_FILES['gallery']['name'][0])) {
        $order = (int)$db->query("SELECT COALESCE(MAX(display_order), 0) FROM tp_project_images WHERE project_id = " . (int)$id)->fetchColumn();
        $failed = 0;
        foreach ($_FILES['gallery']['name'] as $i => $n) {
            if ($n === '') continue;
            $one = ['name' => $n, 'type' => $_FILES['gallery']['type'][$i], 'tmp_name' => $_FILES['gallery']['tmp_name'][$i], 'error' => $_FILES['gallery']['error'][$i], 'size' => $_FILES['gallery']['size'][$i]];
            $up = Upload::file($one, '../public/uploads/projects/', ['jpg', 'jpeg', 'png', 'webp']);
            if ($up) $db->prepare("INSERT INTO tp_project_images (project_id, image_path, display_order) VALUES (?, ?, ?)")->execute([$id, 'uploads/projects/' . $up, ++$order]);
            else $failed++;
        }
        if ($failed) $message .= "<div class='alert alert-error'>$failed screenshot(s) could not be uploaded (use JPG, PNG or WEBP under 5MB).</div>";
    }
}

$gallery = [];
if ($id) {
    $g = $db->prepare("SELECT * FROM tp_project_images WHERE project_id = ? ORDER BY display_order ASC, id ASC");
    $g->execute([$id]);
    $gallery = $g->fetchAll();
}

$categories = $db->query("SELECT * FROM tp_project_categories")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = $id ? 'Edit Project' : 'Add Project';
$activePage = 'projects.php';
require __DIR__ . '/includes/header.php';
?>

    <main class="main-content">
        <header class="topbar">
            <h3 style="color: var(--primary-navy);"><?= $id ? 'Edit Project' : 'Add New Project' ?></h3>
            <a href="projects.php" style="color: var(--primary-blue); text-decoration: none; font-weight: 600;"><i class="fas fa-arrow-left"></i> Back to List</a>
        </header>
        <div class="content-area">
            <div class="form-card">
                <?= $message ?>
                <form action="" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    
                    <div class="form-group">
                        <label>Project Title</label>
                        <input type="text" name="title" class="form-control" value="<?= Security::escape($project['title']) ?>" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Category</label>
                            <select name="category_id" class="form-control" required>
                                <option value="">Select Category</option>
                                <?php foreach($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= $project['category_id'] == $cat['id'] ? 'selected' : '' ?>><?= Security::escape($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status" class="form-control">
                                <option value="completed" <?= $project['status'] == 'completed' ? 'selected' : '' ?>>Completed</option>
                                <option value="ongoing" <?= $project['status'] == 'ongoing' ? 'selected' : '' ?>>Ongoing</option>
                                <option value="planned" <?= $project['status'] == 'planned' ? 'selected' : '' ?>>Planned</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Short Description (For Cards)</label>
                        <textarea name="short_description" class="form-control" rows="2" required><?= Security::escape($project['short_description']) ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>How I built it (shown on the project page and in the "Details" pop-up)</label>
                        <textarea name="detailed_description" class="form-control" rows="5"><?= Security::escape($project['detailed_description']) ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Technologies (Comma separated, e.g., PHP, MySQL, JS)</label>
                        <input type="text" name="technologies" class="form-control" value="<?= Security::escape($project['technologies']) ?>">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Live Demo URL</label>
                            <input type="url" name="live_url" class="form-control" value="<?= Security::escape($project['live_url']) ?>">
                        </div>
                        <div class="form-group">
                            <label>GitHub Repository URL</label>
                            <input type="url" name="github_url" class="form-control" value="<?= Security::escape($project['github_url']) ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Project Thumbnail (JPG, PNG, WEBP - max 5MB)</label>
                        <input type="file" name="project_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                        <?php if (!empty($project['image_path'])): ?>
                            <img src="../public/<?= Security::escape($project['image_path']) ?>" class="current-img" alt="Project Image">
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label>Screenshot Gallery (shown on the project's own page)</label>
                        <input type="file" name="gallery[]" class="form-control" accept=".jpg,.jpeg,.png,.webp" multiple>
                        <p class="form-hint">You can select several images at once. They are shrunk automatically.</p>
                        <?php if ($gallery): ?>
                            <div class="gallery-admin">
                                <?php foreach ($gallery as $gi): ?>
                                    <label class="gallery-item">
                                        <img src="../public/<?= Security::escape($gi['image_path']) ?>" alt="">
                                        <span><input type="checkbox" name="delete_images[]" value="<?= (int)$gi['id'] ?>"> Delete</span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <p class="form-hint">Tick "Delete" under a screenshot, then click Update Project.</p>
                        <?php endif; ?>
                    </div>

                    <h4 class="form-section-title"><i class="fas fa-chart-line"></i> Case study (recommended)</h4>
                    <p class="form-hint" style="margin-bottom: 10px;">Recruiters and clients love results. When you fill these, the project page shows a <strong>Problem → Solution → Results</strong> story with big numbers. Leave empty to hide.</p>
                    <div class="form-row">
                        <div class="form-group"><label>My role</label><input type="text" name="cs_role" class="form-control" maxlength="150" value="<?= Security::escape($project['cs_role'] ?? '') ?>" placeholder="e.g. Full-stack developer (solo)"></div>
                        <div class="form-group"><label>Duration</label><input type="text" name="cs_duration" class="form-control" maxlength="80" value="<?= Security::escape($project['cs_duration'] ?? '') ?>" placeholder="e.g. 6 weeks"></div>
                        <div class="form-group"><label>Client / for</label><input type="text" name="cs_client" class="form-control" maxlength="150" value="<?= Security::escape($project['cs_client'] ?? '') ?>" placeholder="e.g. A secondary school in Huye"></div>
                    </div>
                    <div class="form-group"><label>The problem</label><textarea name="cs_problem" class="form-control" rows="3" placeholder="What was wrong or missing before? Who had the problem?"><?= Security::escape($project['cs_problem'] ?? '') ?></textarea></div>
                    <div class="form-group"><label>My solution</label><textarea name="cs_solution" class="form-control" rows="3" placeholder="What did you build and which key decisions did you make?"><?= Security::escape($project['cs_solution'] ?? '') ?></textarea></div>
                    <div class="form-group"><label>The results</label><textarea name="cs_results" class="form-control" rows="3" placeholder="What changed after? Feedback, time saved, users…"><?= Security::escape($project['cs_results'] ?? '') ?></textarea></div>
                    <div class="form-group"><label>Key numbers – one per line: <code>number | what it means</code></label>
                        <textarea name="cs_metrics" class="form-control" rows="3" placeholder="300+ | students use it every week&#10;2× | faster report cards&#10;0 | paper forms left"><?= Security::escape($project['cs_metrics'] ?? '') ?></textarea>
                        <p class="form-hint">Up to 4 are shown as big highlight cards. Be honest – real numbers build trust.</p></div>

                    <h4 class="form-section-title"><i class="fas fa-play-circle"></i> Video demo</h4>
                    <div class="form-group">
                        <label>Video link (YouTube, or a direct .mp4 link)</label>
                        <input type="url" name="video_url" class="form-control" placeholder="https://www.youtube.com/watch?v=..." value="<?= Security::escape($project['video_url'] ?? '') ?>">
                        <p class="form-hint">YouTube and .mp4 videos open in a pop-up on the project page. Other links (Google Drive, Loom...) open in a new tab.</p>
                    </div>

                    <h4 class="form-section-title"><i class="fas fa-columns"></i> Before &amp; after (optional)</h4>
                    <p class="form-hint" style="margin-bottom: 10px;">For redesigns: upload the old and the new look. Visitors drag a slider to compare. Use pictures of the same size.</p>
                    <div class="form-row">
                        <?php foreach (['before_image' => 'Before (old design)', 'after_image' => 'After (new design)'] as $f => $label): ?>
                        <div class="form-group">
                            <label><?= $label ?></label>
                            <input type="file" name="<?= $f ?>" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                            <?php if (!empty($project[$f])): ?>
                                <img src="../public/<?= Security::escape($project[$f]) ?>" class="current-img" alt="">
                                <label style="font-weight: 400;"><input type="checkbox" name="remove_<?= $f ?>" value="1"> Remove</label>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label><input type="checkbox" name="is_featured" value="1" <?= $project['is_featured'] ? 'checked' : '' ?>> Featured Project</label>
                        </div>
                        <div class="form-group">
                            <label><input type="checkbox" name="is_published" value="1" <?= $project['is_published'] ? 'checked' : '' ?>> Published (Visible on site)</label>
                        </div>
                    </div>

                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> <?= $id ? 'Update Project' : 'Create Project' ?></button>
                    <?php if ($id && !empty($project['is_published'])): ?>
                        <a href="../public/<?= Security::escape(Text::projectUrl($project)) ?>" target="_blank" class="btn btn-light" style="margin-left: 8px;"><i class="fas fa-external-link-alt"></i> View project page</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
