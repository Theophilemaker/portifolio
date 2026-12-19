<?php
// admin/profile.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('portfolio');
require_once '../app/Helpers/Upload.php';

$database = new Database();
$db = $database->getConnection();
$message = '';

// Fetch Current Profile
$profile = $db->query("SELECT * FROM tp_profile LIMIT 1")->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'])) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $full_name = trim($_POST['full_name']);
        $headline = trim($_POST['headline']);
        $bio = trim($_POST['bio']);
        $location = trim($_POST['location']);
        $email = trim($_POST['email']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $email = $profile['email'] ?? ''; }
        
        // Update text fields
        $stmt = $db->prepare("UPDATE tp_profile SET full_name=?, headline=?, bio=?, location=?, email=? WHERE id=1");
        $stmt->execute([$full_name, $headline, $bio, $location, $email]);

        $upload_error = false;

        // 1. Handle Hero Profile Image Upload
        if (!empty($_FILES['profile_image']['name'])) {
            $uploaded = Upload::file($_FILES['profile_image'], '../public/uploads/profile/', ['jpg', 'jpeg', 'png', 'webp'], 5242880);
            if ($uploaded) {
                Upload::delete($profile['profile_image'] ?? '');
                $imgPath = 'uploads/profile/' . $uploaded;
                $db->prepare("UPDATE tp_profile SET profile_image = ? WHERE id = 1")->execute([$imgPath]);
            } else {
                $message = "<div class='alert alert-error'>Hero Image upload failed! Ensure it is a JPG/PNG under 5MB.</div>";
                $upload_error = true;
            }
        }

        // 2. Handle About Image Upload (NEW)
        if (!empty($_FILES['about_image']['name'])) {
            $uploadedAbout = Upload::file($_FILES['about_image'], '../public/uploads/profile/', ['jpg', 'jpeg', 'png', 'webp'], 5242880);
            if ($uploadedAbout) {
                Upload::delete($profile['about_image'] ?? '');
                $aboutPath = 'uploads/profile/' . $uploadedAbout;
                $db->prepare("UPDATE tp_profile SET about_image = ? WHERE id = 1")->execute([$aboutPath]);
            } else {
                $message = "<div class='alert alert-error'>About Image upload failed! Ensure it is a JPG/PNG under 5MB.</div>";
                $upload_error = true;
            }
        }

        // Which CV visitors get: the uploaded PDF, or one built automatically from your data
        require_once '../app/Helpers/Settings.php';
        Settings::set($db, 'cv_mode', ($_POST['cv_mode'] ?? '') === 'auto' ? 'auto' : 'upload');

        // 3. Handle CV Upload
        if (!empty($_FILES['cv_file']['name'])) {
            $uploadedCv = Upload::file($_FILES['cv_file'], '../public/uploads/cv/', ['pdf'], 5242880);
            if ($uploadedCv) {
                Upload::delete($profile['cv_path'] ?? ''); // old CV is removed so it can't be downloaded anymore
                $cvPath = 'uploads/cv/' . $uploadedCv;
                $db->prepare("UPDATE tp_profile SET cv_path = ? WHERE id = 1")->execute([$cvPath]);
            } else {
                $message = "<div class='alert alert-error'>CV upload failed! Ensure it is a PDF under 5MB.</div>";
                $upload_error = true;
            }
        }

        if (!$upload_error) {
            $message = "<div class='alert alert-success'>Profile updated successfully!</div>";
        }
        
        // Refresh profile data
        $profile = $db->query("SELECT * FROM tp_profile LIMIT 1")->fetch();
    }
}

$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Profile Settings';
$activePage = 'profile.php';
require __DIR__ . '/includes/header.php';
?>

    <main class="main-content">
        <h2>Profile & CV Management</h2>
        <div class="form-card">
            <?= $message ?>
            <form action="" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" class="form-control" value="<?= Security::escape($profile['full_name'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label>Professional Headline</label>
                    <input type="text" name="headline" class="form-control" value="<?= Security::escape($profile['headline'] ?? '') ?>" required>
                </div>

                <div class="form-group">
                    <label>Biography (About Section)</label>
                    <textarea name="bio" class="form-control" rows="5"><?= Security::escape($profile['bio'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label>Location</label>
                    <input type="text" name="location" class="form-control" value="<?= Security::escape($profile['location'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label>Contact Email</label>
                    <input type="email" name="email" class="form-control" value="<?= Security::escape($profile['email'] ?? '') ?>" required>
                </div>

                <hr style="margin: 30px 0; border: 0; border-top: 1px solid #eee;">

                <!-- HERO IMAGE -->
                <div class="form-group">
                    <label>Hero Profile Image (Main Circle - JPG, PNG)</label>
                    <input type="file" name="profile_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    <?php if (!empty($profile['profile_image'])): ?>
                        <img src="../public/<?= Security::escape($profile['profile_image']) ?>" class="current-img" style="border-radius: 50%; width: 100px; height: 100px;">
                    <?php endif; ?>
                </div>

                <!-- ABOUT IMAGE (NEW) -->
                <div class="form-group">
                    <label>About Section Image (Behind The Scene - JPG, PNG)</label>
                    <input type="file" name="about_image" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    <?php if (!empty($profile['about_image'])): ?>
                        <img src="../public/<?= Security::escape($profile['about_image']) ?>" class="current-img">
                    <?php else: ?>
                        <p style="font-size:0.85rem; color:#888; margin-top:5px;">If empty, the Hero image will be used as fallback.</p>
                    <?php endif; ?>
                </div>

                <!-- CV: uploaded or automatic -->
                <?php require_once '../app/Helpers/Settings.php'; $cvMode = Settings::get($db, 'cv_mode', 'upload'); ?>
                <div class="form-group">
                    <label>Which CV do visitors get?</label>
                    <label style="font-weight: 500; display: block;"><input type="radio" name="cv_mode" value="auto" <?= $cvMode === 'auto' ? 'checked' : '' ?>> ✨ Automatic CV – built from your profile, experience, education, skills, projects and certificates (always up to date, English or French)</label>
                    <label style="font-weight: 500; display: block;"><input type="radio" name="cv_mode" value="upload" <?= $cvMode !== 'auto' ? 'checked' : '' ?>> 📄 The PDF I upload below</label>
                    <p class="form-hint" style="margin-top: 6px;">Preview the automatic CV: <a href="../public/cv.php?lang=en" target="_blank">English</a> · <a href="../public/cv.php?lang=fr" target="_blank">Français</a>. Visitors on the French site get the French version.</p>
                </div>

                <!-- CV UPLOAD -->
                <div class="form-group">
                    <label>Upload CV (PDF only - Max 5MB)</label>
                    <input type="file" name="cv_file" class="form-control" accept=".pdf">
                    <?php if (!empty($profile['cv_path'])): ?>
                        <p style="margin-top: 10px;"><i class="fas fa-file-pdf" style="color:red;"></i> Current CV: <a href="../public/<?= Security::escape($profile['cv_path']) ?>" target="_blank">View CV</a></p>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save Profile</button>
            </form>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
