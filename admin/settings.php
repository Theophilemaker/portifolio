<?php
// admin/settings.php
require_once 'includes/auth_check.php';
require_once '../app/Helpers/Upload.php';
require_once '../app/Helpers/Settings.php';
require_once '../app/Helpers/Mailer.php';

$database = new Database();
$db = $database->getConnection();
require_once '../app/Helpers/Rbac.php';
Rbac::requirePermission($db, 'settings', 'view');
if ($_SERVER['REQUEST_METHOD'] === 'POST') Rbac::requirePermission($db, 'settings', 'edit');
$message = '';

$textKeys = [
    'site_name', 'site_title', 'meta_description',
    'contact_email', 'contact_phone', 'contact_whatsapp', 'contact_address',
    'social_github', 'social_linkedin', 'social_twitter', 'social_youtube',
    'social_instagram', 'social_facebook', 'social_tiktok', 'google_verification',
];
$limitKeys = [
    'home_limit_skills'       => 'Skills',
    'home_limit_services'     => 'Services',
    'home_limit_projects'     => 'Projects',
    'home_limit_experience'   => 'Experience',
    'home_limit_education'    => 'Education',
    'home_limit_certificates' => 'Certificates',
    'home_limit_testimonials' => 'Testimonials',
];

/**
 * Shrinks images that were uploaded before automatic shrinking existed.
 * Works in small batches so free hosting never times out.
 */
function optimize_existing_images(PDO $db, $limit = 12) {
    $refs = [['tp_profile', 'profile_image'], ['tp_profile', 'about_image'], ['tp_projects', 'image_path'], ['tp_project_images', 'image_path'],
             ['tp_certificates', 'image_path'], ['tp_testimonials', 'image_path'], ['tp_labs', 'image_path'], ['tp_about_carousel', 'image_path'], ['tp_articles', 'cover_image']];
    $skip = json_decode((string)Settings::get($db, 'img_opt_skip', '[]'), true) ?: [];
    $paths = [];
    foreach ($refs as [$t, $c]) {
        try { foreach ($db->query("SELECT DISTINCT `$c` FROM `$t` WHERE `$c` LIKE 'uploads/%'")->fetchAll(PDO::FETCH_COLUMN) as $p) $paths[$p] = true; } catch (PDOException $e) {}
    }
    $logo = Settings::get($db, 'site_logo');
    if (strpos((string)$logo, 'uploads/') === 0) $paths[$logo] = true;
    $todo = array_values(array_filter(array_keys($paths), fn($p) => !preg_match('/\.webp$/i', $p) && strpos($p, 'uploads/cv/') !== 0 && !in_array($p, $skip, true) && is_file(__DIR__ . '/../public/' . $p)));

    $done = 0; $saved = 0;
    foreach (array_slice($todo, 0, $limit) as $old) {
        $full = __DIR__ . '/../public/' . $old;
        $before = filesize($full);
        $newName = Upload::optimize($full);
        $new = dirname($old) . '/' . $newName;
        if ($new !== $old && is_file(__DIR__ . '/../public/' . $new)) {
            foreach ($refs as [$t, $c]) {
                try { $db->prepare("UPDATE `$t` SET `$c` = ? WHERE `$c` = ?")->execute([$new, $old]); } catch (PDOException $e) {}
            }
            if ($logo === $old) Settings::set($db, 'site_logo', $new);
            $saved += max(0, $before - filesize(__DIR__ . '/../public/' . $new));
        } else {
            $skip[] = $old; // already small - don't try again
        }
        $done++;
    }
    Settings::set($db, 'img_opt_skip', json_encode(array_values(array_unique($skip))));
    return ['done' => $done, 'remaining' => max(0, count($todo) - $done), 'saved' => $saved];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $errors = [];

        foreach ($textKeys as $key) {
            if (!isset($_POST[$key])) continue;
            $value = trim($_POST[$key]);
            if (strpos($key, 'social_') === 0 && $value !== '' && !preg_match('~^https?://~i', $value)) {
                $errors[] = "The link for " . ucfirst(substr($key, 7)) . " must start with https://";
                continue;
            }
            if ($key === 'contact_email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Contact email is not valid.";
                continue;
            }
            if ($key === 'contact_whatsapp') $value = preg_replace('/\D+/', '', $value); // digits only for wa.me
            Settings::set($db, $key, $value);
        }

        foreach ($limitKeys as $key => $label) {
            if (isset($_POST[$key])) {
                Settings::set($db, $key, (string) max(1, min(50, (int)$_POST[$key])));
            }
        }

        // AI assistant on/off + key + model (stored in tp_ai_settings)
        try {
            Settings::set($db, 'ai_enabled', isset($_POST['ai_enabled']) ? '1' : '0', 'tp_ai_settings');
            $newKey = trim($_POST['groq_api_key'] ?? '');
            if (isset($_POST['remove_groq_key'])) {
                Settings::set($db, 'groq_api_key', '', 'tp_ai_settings');
            } elseif ($newKey !== '') {
                if (strpos($newKey, 'gsk_') !== 0 || strlen($newKey) < 20 || preg_match('/\s/', $newKey)) {
                    $errors[] = "That Groq API key doesn't look right. It should start with gsk_ and have no spaces.";
                } else {
                    Settings::set($db, 'groq_api_key', $newKey, 'tp_ai_settings');
                }
            }
            if (isset($_POST['ai_knowledge'])) {
                $know = trim(str_replace("\r\n", "\n", $_POST['ai_knowledge']));
                if (isset($_POST['reset_ai_knowledge'])) $know = Settings::DEFAULT_AI_KNOWLEDGE;
                Settings::set($db, 'ai_knowledge', mb_substr($know, 0, 8000), 'tp_ai_settings');
            }
            $model = trim($_POST['groq_model'] ?? '');
            if ($model !== '' && preg_match('~^[A-Za-z0-9._/:-]{3,80}$~', $model)) {
                Settings::set($db, 'groq_model', $model, 'tp_ai_settings');
            }
        } catch (PDOException $e) {
            $errors[] = "Could not save the AI setting (tp_ai_settings table missing).";
        }

        // Google Search Console code (accepts the full <meta> tag or just the code)
        if (isset($_POST['google_verification'])) {
            $gv = trim($_POST['google_verification']);
            if (preg_match('/content=["\']([^"\']+)["\']/', $gv, $m)) $gv = $m[1];
            Settings::set($db, 'google_verification', preg_replace('/[^A-Za-z0-9_\-]/', '', $gv));
        }
        Settings::set($db, 'show_github', isset($_POST['show_github']) ? '1' : '0');

        // Email alerts (kept in the private settings table)
        try {
            foreach (['smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_from_name', 'notify_email'] as $k) {
                if (!isset($_POST[$k])) continue;
                $v = trim(str_replace(["\r", "\n"], '', $_POST[$k]));
                if ($k === 'smtp_port') $v = (string)max(1, min(65535, (int)$v ?: 587));
                if ($k === 'smtp_secure' && !in_array($v, ['tls', 'ssl', 'none'], true)) $v = 'tls';
                if ($k === 'notify_email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) { $errors[] = 'The alert email address is not valid.'; continue; }
                Settings::set($db, $k, $v, 'tp_ai_settings');
            }
            if (isset($_POST['smtp_pass']) && trim($_POST['smtp_pass']) !== '') Settings::set($db, 'smtp_pass', preg_replace('/\s+/', '', $_POST['smtp_pass']), 'tp_ai_settings');
            if (isset($_POST['remove_smtp_pass'])) Settings::set($db, 'smtp_pass', '', 'tp_ai_settings');
            foreach (['notify_messages', 'notify_bookings', 'notify_reviews', 'notify_quotes', 'notify_comments', 'notify_guestbook'] as $k) Settings::set($db, $k, isset($_POST[$k]) ? '1' : '0', 'tp_ai_settings');
            Settings::set($db, 'weekly_report', isset($_POST['weekly_report']) ? '1' : '0');
            Settings::set($db, 'login_alert', isset($_POST['login_alert']) ? '1' : '0');
        } catch (PDOException $e) {
            $errors[] = 'Could not save the email settings.';
        }

        // Logo upload
        if (!empty($_FILES['site_logo']['name'])) {
            $uploaded = Upload::file($_FILES['site_logo'], '../public/uploads/logo/', ['jpg', 'jpeg', 'png', 'webp'], 2097152);
            if ($uploaded) {
                Upload::delete(Settings::get($db, 'site_logo'));
                Settings::set($db, 'site_logo', 'uploads/logo/' . $uploaded);
            } else {
                $errors[] = "Invalid logo file. Use JPG, PNG or WEBP (max 2MB).";
            }
        }
        if (isset($_POST['reset_logo'])) {
            Upload::delete(Settings::get($db, 'site_logo'));
            $initials = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', trim($_POST['logo_initials'] ?? 'TN')), 0, 4)) ?: 'TN';
            Settings::set($db, 'site_logo', $initials);
        }

        $extra = '';
        if (isset($_POST['test_email']) && !$errors) {
            $mc = Mailer::config($db);
            $to = $mc['notify_email'] ?: $mc['smtp_user'];
            $err = null;
            if (Mailer::send($db, $to, 'Test email from your portfolio', "It works! \n\nYour portfolio can now email you about new messages, bookings and reviews.\n\nSent " . date('d M Y H:i'), null, $err, $mc)) {
                $extra = "<div class='alert alert-success'><i class='fas fa-envelope-open-text'></i> Test email sent to " . Security::escape($to) . ". Check your inbox (and spam folder).</div>";
            } else {
                $extra = "<div class='alert alert-error'><i class='fas fa-exclamation-triangle'></i> Test email failed: " . Security::escape($err) . "</div>";
            }
        }
        if (isset($_POST['optimize_images'])) {
            $r = optimize_existing_images($db);
            $extra .= "<div class='alert alert-success'><i class='fas fa-compress'></i> Shrunk {$r['done']} image(s), saved " . round($r['saved'] / 1048576, 1) . " MB. "
                . ($r['remaining'] ? "{$r['remaining']} left - click the button again." : "All images are optimized.") . "</div>";
        }
        $message = ($errors
            ? "<div class='alert alert-error'>" . implode('<br>', array_map([Security::class, 'escape'], $errors)) . "</div>"
            : "<div class='alert alert-success'>Settings updated successfully!</div>") . $extra;
    }
}

$settings = Settings::all($db);
$aiEnabled = '1';
try { $v = $db->query("SELECT setting_value FROM tp_ai_settings WHERE setting_key='ai_enabled'")->fetchColumn(); if ($v !== false) $aiEnabled = $v; } catch (PDOException $e) {}
$aiCfg = Settings::ai($db);
$mail = Mailer::config($db);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$siteRoot = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
$keyHint = $aiCfg['key'] !== '' ? substr($aiCfg['key'], 0, 4) . '••••••••' . substr($aiCfg['key'], -4) : '';
$csrf_token = Security::generateCSRF();
$val = fn($k) => Security::escape($settings[$k] ?? '');

$pageTitle = 'Site Settings';
$activePage = 'settings.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3>Website Settings</h3>
            <a href="dashboard.php"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        </header>
        <div class="content-area">
            <div class="form-card">
                <?= $message ?>
                <form action="" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">

                    <h3><i class="fas fa-globe"></i> Brand & SEO</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Site Name (Brand)</label>
                            <input type="text" name="site_name" class="form-control" value="<?= $val('site_name') ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Site Title (SEO)</label>
                            <input type="text" name="site_title" class="form-control" value="<?= $val('site_title') ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Meta Description (shown in Google & link previews)</label>
                        <textarea name="meta_description" class="form-control" rows="2" maxlength="300"><?= $val('meta_description') ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Site Logo (JPG, PNG, WEBP - max 2MB)</label>
                        <input type="file" name="site_logo" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                        <?php if (strlen($settings['site_logo'] ?? '') > 5): ?>
                            <img src="../public/<?= $val('site_logo') ?>" class="current-logo" alt="Logo">
                            <div style="margin-top: 10px;">
                                <input type="text" name="logo_initials" class="form-control" placeholder="Initials, e.g. TN" style="max-width: 160px; display: inline-block; margin: 0;">
                                <button type="submit" name="reset_logo" value="1" class="btn btn-light btn-sm" onclick="return confirm('Remove the logo image and use text initials?');">Use initials instead</button>
                            </div>
                        <?php else: ?>
                            <p class="form-hint">Current logo: text initials (<?= $val('site_logo') ?: 'TN' ?>)</p>
                        <?php endif; ?>
                    </div>

                    <h3 class="form-section-title"><i class="fas fa-address-card"></i> Contact Details (shown on the website)</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="contact_email" class="form-control" value="<?= $val('contact_email') ?>">
                        </div>
                        <div class="form-group">
                            <label>Phone</label>
                            <input type="text" name="contact_phone" class="form-control" value="<?= $val('contact_phone') ?>" placeholder="+250 7xx xxx xxx">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>WhatsApp number (with country code)</label>
                            <input type="text" name="contact_whatsapp" class="form-control" value="<?= $val('contact_whatsapp') ?>" placeholder="250793473101">
                            <p class="form-hint">Digits only, e.g. 250793473101. Leave empty to hide WhatsApp.</p>
                        </div>
                        <div class="form-group">
                            <label>Address</label>
                            <input type="text" name="contact_address" class="form-control" value="<?= $val('contact_address') ?>">
                        </div>
                    </div>

                    <h3 class="form-section-title"><i class="fas fa-share-alt"></i> Social Links</h3>
                    <p class="form-hint" style="margin-bottom: 12px;">Paste full links (https://...). Empty links are hidden on the website automatically.</p>
                    <div class="form-row">
                        <?php foreach (['github' => 'GitHub', 'linkedin' => 'LinkedIn', 'twitter' => 'X (Twitter)', 'youtube' => 'YouTube', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok'] as $k => $label): ?>
                            <div class="form-group">
                                <label><?= $label ?></label>
                                <input type="url" name="social_<?= $k ?>" class="form-control" value="<?= $val('social_' . $k) ?>" placeholder="https://">
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <h3 class="form-section-title"><i class="fas fa-th-large"></i> Home Page Display</h3>
                    <p class="form-hint" style="margin-bottom: 12px;">How many items each section shows before the visitor clicks <strong>"View All"</strong>. The small facts under your bio (location, studies...) are edited in <a href="about_facts.php">About Facts</a>.</p>
                    <div class="form-row">
                        <?php foreach ($limitKeys as $key => $label): ?>
                            <div class="form-group">
                                <label><?= $label ?></label>
                                <input type="number" min="1" max="50" name="<?= $key ?>" class="form-control" value="<?= (int)($settings[$key] ?? 6) ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <h3 class="form-section-title"><i class="fas fa-robot"></i> AI Assistant</h3>
                    <div class="form-group">
                        <label style="font-weight: 500;"><input type="checkbox" name="ai_enabled" value="1" <?= $aiEnabled === '1' ? 'checked' : '' ?>> Enable the AI chat assistant on the website</label>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Groq API Key</label>
                            <input type="password" name="groq_api_key" class="form-control" autocomplete="off"
                                   placeholder="<?= $keyHint ? 'Saved: ' . Security::escape($keyHint) . ' — paste a new key to replace' : 'Paste your key (starts with gsk_)' ?>">
                            <p class="form-hint">
                                <?php if ($keyHint): ?>
                                    <span style="color: var(--success); font-weight: 600;"><i class="fas fa-check-circle"></i> Key saved</span> · leave empty to keep it ·
                                    <label style="display: inline; font-weight: 400;"><input type="checkbox" name="remove_groq_key" value="1"> remove key</label>
                                <?php else: ?>
                                    Get a free key at <a href="https://console.groq.com/keys" target="_blank" rel="noopener">console.groq.com/keys</a>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="form-group">
                            <label>AI Model</label>
                            <input type="text" name="groq_model" class="form-control" list="groq-models" value="<?= Security::escape($aiCfg['model']) ?>">
                            <datalist id="groq-models">
                                <option value="openai/gpt-oss-20b">
                                <option value="openai/gpt-oss-120b">
                                <option value="qwen/qwen3-32b">
                            </datalist>
                            <p class="form-hint">Default: openai/gpt-oss-20b. The test page lists the models your account can use.</p>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>What the AI knows about you</label>
                        <textarea name="ai_knowledge" class="form-control" rows="16" maxlength="8000" style="font-size: .9rem; line-height: 1.5;"><?= Security::escape(Settings::aiKnowledge($db)) ?></textarea>
                        <p class="form-hint">The assistant uses this text (plus your profile, skills, projects, services, experience, education and certificates from the database) to answer visitors. Write facts only. Max 8000 characters.
                            · <label style="display: inline; font-weight: 400;"><input type="checkbox" name="reset_ai_knowledge" value="1"> reset to the original text</label></p>
                    </div>
                    <p style="margin-bottom: 18px;"><a href="ai_test.php" class="btn btn-light btn-sm"><i class="fas fa-stethoscope"></i> Test the AI Assistant</a></p>

                    <h3 class="form-section-title" id="email"><i class="fas fa-envelope"></i> Email Alerts</h3>
                    <p class="form-hint" style="margin-bottom: 12px;">Get an email when someone sends a message, books a call or leaves a review. Free hosting can't send email by itself, so it sends through your Gmail or a free Brevo account.
                        Quick fill: <button type="button" class="btn btn-light btn-sm" data-smtp="smtp.gmail.com,587,tls">Gmail</button> <button type="button" class="btn btn-light btn-sm" data-smtp="smtp-relay.brevo.com,587,tls">Brevo</button></p>
                    <div class="form-row">
                        <div class="form-group">
                            <label>SMTP server</label>
                            <input type="text" name="smtp_host" id="smtp_host" class="form-control" value="<?= Security::escape($mail['smtp_host']) ?>" placeholder="smtp.gmail.com">
                        </div>
                        <div class="form-row" style="gap: 10px;">
                            <div class="form-group">
                                <label>Port</label>
                                <input type="number" name="smtp_port" id="smtp_port" class="form-control" value="<?= Security::escape($mail['smtp_port']) ?>">
                            </div>
                            <div class="form-group">
                                <label>Security</label>
                                <select name="smtp_secure" id="smtp_secure" class="form-control">
                                    <?php foreach (['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None'] as $k => $l): ?>
                                        <option value="<?= $k ?>" <?= $mail['smtp_secure'] === $k ? 'selected' : '' ?>><?= $l ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Login (your Gmail address / Brevo login)</label>
                            <input type="text" name="smtp_user" class="form-control" value="<?= Security::escape($mail['smtp_user']) ?>" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label>Password (Gmail App Password / Brevo SMTP key)</label>
                            <input type="password" name="smtp_pass" class="form-control" autocomplete="new-password" placeholder="<?= $mail['smtp_pass'] !== '' ? 'Saved - leave empty to keep it' : '' ?>">
                            <p class="form-hint">
                                <?php if ($mail['smtp_pass'] !== ''): ?><span style="color: var(--success); font-weight: 600;"><i class="fas fa-check-circle"></i> Saved</span> · <label style="display: inline; font-weight: 400;"><input type="checkbox" name="remove_smtp_pass" value="1"> remove</label> · <?php endif; ?>
                                Gmail: turn on 2-Step Verification, then create an App Password at <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">myaccount.google.com/apppasswords</a>. Your normal Gmail password will not work.
                            </p>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Send alerts to</label>
                            <input type="email" name="notify_email" class="form-control" value="<?= Security::escape($mail['notify_email']) ?>" placeholder="<?= Security::escape($settings['contact_email']) ?>">
                            <p class="form-hint">Leave empty to use the login address.</p>
                        </div>
                        <div class="form-group">
                            <label>Sender name</label>
                            <input type="text" name="smtp_from_name" class="form-control" value="<?= Security::escape($mail['smtp_from_name']) ?>" placeholder="Portfolio Website">
                        </div>
                    </div>
                    <div class="form-group">
                        <label style="font-weight: 500; display: inline; margin-right: 16px;"><input type="checkbox" name="notify_messages" value="1" <?= $mail['notify_messages'] === '1' ? 'checked' : '' ?>> New messages</label>
                        <label style="font-weight: 500; display: inline; margin-right: 16px;"><input type="checkbox" name="notify_bookings" value="1" <?= $mail['notify_bookings'] === '1' ? 'checked' : '' ?>> New bookings</label>
                        <label style="font-weight: 500; display: inline; margin-right: 16px;"><input type="checkbox" name="notify_reviews" value="1" <?= $mail['notify_reviews'] === '1' ? 'checked' : '' ?>> New reviews</label>
                        <label style="font-weight: 500; display: inline; margin-right: 16px;"><input type="checkbox" name="notify_quotes" value="1" <?= $mail['notify_quotes'] === '1' ? 'checked' : '' ?>> Quote requests</label>
                        <label style="font-weight: 500; display: inline; margin-right: 16px;"><input type="checkbox" name="notify_comments" value="1" <?= $mail['notify_comments'] === '1' ? 'checked' : '' ?>> Article comments</label>
                        <label style="font-weight: 500; display: inline;"><input type="checkbox" name="notify_guestbook" value="1" <?= $mail['notify_guestbook'] === '1' ? 'checked' : '' ?>> Guestbook</label>
                        <br><label style="font-weight: 500; display: inline; margin-right: 16px;"><input type="checkbox" name="weekly_report" value="1" <?= Settings::get($db, 'weekly_report', '1') === '1' ? 'checked' : '' ?>> 📊 Weekly report every Monday</label>
                        <label style="font-weight: 500; display: inline;"><input type="checkbox" name="login_alert" value="1" <?= Settings::get($db, 'login_alert', '1') === '1' ? 'checked' : '' ?>> 🔐 Alert me when someone logs in to admin</label>
                        <p class="form-hint">Clients also get booking confirmations with "Add to calendar" links, and a reminder the day before their call.</p>
                    </div>
                    <p style="margin-bottom: 18px;"><button type="submit" name="test_email" value="1" class="btn btn-light btn-sm"><i class="fas fa-paper-plane"></i> Save & send a test email</button></p>

                    <h3 class="form-section-title"><i class="fab fa-google"></i> Google Search</h3>
                    <div class="form-group">
                        <label>Google Search Console verification code</label>
                        <input type="text" name="google_verification" class="form-control" value="<?= $val('google_verification') ?>" placeholder='Paste the <meta name="google-site-verification" ...> tag or just its code'>
                        <p class="form-hint">
                            1. Open <a href="https://search.google.com/search-console" target="_blank" rel="noopener">Google Search Console</a> → Add property → <strong>URL prefix</strong> → <code><?= Security::escape($siteRoot) ?>/public/</code><br>
                            2. Choose <strong>HTML tag</strong>, paste it here, save, then click Verify in Google.<br>
                            3. In Search Console → Sitemaps, submit: <code><?= Security::escape($siteRoot) ?>/public/sitemap.php</code> (<a href="../public/sitemap.php" target="_blank">view sitemap</a>)
                        </p>
                    </div>

                    <h3 class="form-section-title"><i class="fab fa-github"></i> GitHub Activity</h3>
                    <div class="form-group">
                        <label style="font-weight: 500;"><input type="checkbox" name="show_github" value="1" <?= ($settings['show_github'] ?? '1') === '1' ? 'checked' : '' ?>> Show my latest GitHub repositories on the home page</label>
                        <p class="form-hint">Uses the GitHub link from Social Links above. The list refreshes every 6 hours.</p>
                    </div>

                    <h3 class="form-section-title"><i class="fas fa-tachometer-alt"></i> Website Speed</h3>
                    <p class="form-hint" style="margin-bottom: 10px;">New uploads are shrunk automatically (max 1600px, WebP). This button shrinks the images you uploaded before, a few at a time.</p>
                    <p style="margin-bottom: 18px;"><button type="submit" name="optimize_images" value="1" class="btn btn-light btn-sm"><i class="fas fa-compress-arrows-alt"></i> Save & shrink existing images</button></p>

                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save Settings</button>
                </form>
            </div>
        </div>
    </main>
    <script>
        document.querySelectorAll('[data-smtp]').forEach(b => b.addEventListener('click', () => {
            const [h, port, sec] = b.dataset.smtp.split(',');
            document.getElementById('smtp_host').value = h;
            document.getElementById('smtp_port').value = port;
            document.getElementById('smtp_secure').value = sec;
        }));
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
