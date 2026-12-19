<?php
// admin/dashboard.php
require_once 'includes/auth_check.php';

$database = new Database();
$db = $database->getConnection();

$count = function ($sql) use ($db) {
    try { return (int) $db->query($sql)->fetchColumn(); } catch (PDOException $e) { return 0; }
};

$stats = [
    ['projects.php',     'blue',   'fa-project-diagram', 'Projects',          $count("SELECT COUNT(*) FROM tp_projects")],
    ['skills.php',       'cyan',   'fa-code',            'Skills',            $count("SELECT COUNT(*) FROM tp_skills")],
    ['certificates.php', 'purple', 'fa-certificate',     'Certificates',      $count("SELECT COUNT(*) FROM tp_certificates")],
    ['services.php',     'green',  'fa-concierge-bell',  'Services',          $count("SELECT COUNT(*) FROM tp_services")],
    ['messages.php',     'red',    'fa-envelope',        'Unread Messages',   $count("SELECT COUNT(*) FROM tp_contact_messages WHERE is_read = 0")],
    ['bookings.php',     'orange', 'fa-calendar-check',  'Pending Bookings',  $count("SELECT COUNT(*) FROM tp_bookings WHERE status = 'pending'")],
    ['testimonials.php', 'cyan',   'fa-comment-dots',    'Reviews to Approve',$count("SELECT COUNT(*) FROM tp_testimonials WHERE is_approved = 0")],
    ['analytics.php',    'green',  'fa-user-friends',    'Visitors Today',    $count("SELECT COUNT(DISTINCT visitor_hash) FROM tp_visits WHERE visit_date = CURDATE()")],
    ['analytics.php?view=questions',     'purple', 'fa-robot',           'AI Questions (7 days)', $count("SELECT COUNT(*) FROM tp_ai_chats WHERE created_at >= (NOW() - INTERVAL 7 DAY)")],
    ['clients.php',      'blue',   'fa-user-tie',        'Active Clients',    $count("SELECT COUNT(*) FROM tp_clients WHERE is_active = 1")],
    ['tickets.php',      'orange', 'fa-life-ring',       'Open Tickets',      $count("SELECT COUNT(*) FROM tp_support_tickets WHERE status IN ('open','assigned','in_progress','waiting_client')")],
    ['client_messages.php','cyan', 'fa-comments',        'Unread Client Msgs',$count("SELECT COUNT(*) FROM tp_client_messages WHERE sender_type = 'client' AND is_read = 0")],
    ['bi.php',           'red',    'fa-file-invoice-dollar','Outstanding Invoices',$count("SELECT COUNT(*) FROM tp_invoices WHERE status IN ('unpaid','sent','overdue')")],
    ['security.php',     'red',    'fa-shield-alt',      'Security Alerts (7d)',$count("SELECT COUNT(*) FROM tp_security_events WHERE severity IN ('high','critical') AND created_at > (NOW() - INTERVAL 7 DAY)")],
];

$recentMessages = [];
$upcomingBookings = [];
try { $recentMessages = $db->query("SELECT id, full_name, subject, is_read, created_at FROM tp_contact_messages ORDER BY created_at DESC LIMIT 5")->fetchAll(); } catch (PDOException $e) {}
try { $upcomingBookings = $db->query("SELECT id, full_name, service, preferred_date, preferred_time, status FROM tp_bookings WHERE preferred_date >= CURDATE() AND status <> 'cancelled' ORDER BY preferred_date ASC LIMIT 5")->fetchAll(); } catch (PDOException $e) {}

// Simple profile completeness check
$profile = $db->query("SELECT * FROM tp_profile LIMIT 1")->fetch() ?: [];
$checks = [
    'Profile photo'   => !empty($profile['profile_image']),
    'CV uploaded'     => !empty($profile['cv_path']),
    'Bio written'     => !empty($profile['bio']),
    'At least 3 projects' => $stats[0][4] >= 3,
    'At least 5 skills'   => $stats[1][4] >= 5,
    'A certificate'   => $stats[2][4] >= 1,
    'A service'       => $stats[3][4] >= 1,
];
$done = count(array_filter($checks));
$percent = (int) round($done / count($checks) * 100);

$pageTitle = 'Dashboard';
$activePage = 'dashboard.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <header class="topbar">
            <h3>Welcome back, <?= Security::escape($_SESSION['admin_username']) ?>! 👋</h3>
            <div class="quick-links">
                <a href="project_edit.php" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> New Project</a>
                <a href="themes.php" class="btn btn-light btn-sm"><i class="fas fa-palette"></i> Themes</a>
                <a href="visibility.php" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> Visibility</a>
                <a href="animations.php" class="btn btn-light btn-sm"><i class="fas fa-magic"></i> Animations</a>
                <a href="security.php" class="btn btn-light btn-sm"><i class="fas fa-shield-alt"></i> Security</a>
                <a href="../public/" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-eye"></i> View Site</a>
            </div>
        </header>

        <div class="content-area">
            <div class="stats-grid">
                <?php foreach ($stats as [$link, $color, $icon, $label, $value]): ?>
                    <a href="<?= $link ?>" class="stat-card">
                        <div class="stat-icon <?= $color ?>"><i class="fas <?= $icon ?>"></i></div>
                        <div class="stat-info">
                            <h4><?= $label ?></h4>
                            <h2><?= $value ?></h2>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="dash-grid">
                <div class="data-card">
                    <h3><i class="fas fa-envelope"></i> Latest Messages</h3>
                    <?php if (empty($recentMessages)): ?>
                        <p style="color: var(--text-secondary);">No messages yet.</p>
                    <?php else: foreach ($recentMessages as $m): ?>
                        <div class="list-item">
                            <div>
                                <strong><?= Security::escape($m['full_name']) ?></strong>
                                <?php if (!$m['is_read']): ?><span class="badge badge-danger">New</span><?php endif; ?><br>
                                <small><?= Security::escape($m['subject']) ?></small>
                            </div>
                            <small><?= date('M d', strtotime($m['created_at'])) ?></small>
                        </div>
                    <?php endforeach; endif; ?>
                    <a href="messages.php" class="btn btn-light btn-sm" style="margin-top: 10px;">Open inbox</a>
                </div>

                <div class="data-card">
                    <h3><i class="fas fa-calendar-check"></i> Upcoming Bookings</h3>
                    <?php if (empty($upcomingBookings)): ?>
                        <p style="color: var(--text-secondary);">No upcoming bookings.</p>
                    <?php else: foreach ($upcomingBookings as $b): ?>
                        <div class="list-item">
                            <div>
                                <strong><?= Security::escape($b['full_name']) ?></strong><br>
                                <small><?= Security::escape($b['service']) ?></small>
                            </div>
                            <div style="text-align: right;">
                                <small><?= Security::escape(date('D, M d', strtotime($b['preferred_date']))) ?> · <?= Security::escape($b['preferred_time']) ?></small><br>
                                <span class="badge <?= $b['status'] === 'confirmed' ? 'badge-success' : 'badge-warning' ?>"><?= ucfirst(Security::escape($b['status'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                    <a href="bookings.php" class="btn btn-light btn-sm" style="margin-top: 10px;">Manage bookings</a>
                </div>
            </div>

            <div class="data-card">
                <h3><i class="fas fa-tasks"></i> Portfolio Completeness: <?= $percent ?>%</h3>
                <div style="height: 10px; background: #eef2f7; border-radius: 10px; overflow: hidden; margin-bottom: 15px;">
                    <div style="height: 100%; width: <?= $percent ?>%; background: linear-gradient(90deg, var(--primary-blue), var(--accent-cyan));"></div>
                </div>
                <div class="quick-links">
                    <?php foreach ($checks as $label => $ok): ?>
                        <span class="badge <?= $ok ? 'badge-success' : 'badge-muted' ?>"><i class="fas <?= $ok ? 'fa-check' : 'fa-circle' ?>"></i> <?= $label ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
