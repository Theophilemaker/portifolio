<?php
// admin/includes/header.php
// Shared <head>, sidebar and mobile top bar for every admin page.
// Before including, a page may set:
//   $pageTitle  - text for the browser tab
//   $activePage - file name of the current page (e.g. 'projects.php')
$pageTitle  = $pageTitle  ?? 'Admin';
$activePage = $activePage ?? basename($_SERVER['PHP_SELF']);

// Badge counts for the sidebar
$__db = (new Database())->getConnection();
$__count = function ($sql) use ($__db) {
    try { return (int) $__db->query($sql)->fetchColumn(); } catch (PDOException $e) { return 0; }
};
$__badges = [
    'messages.php'     => $__count("SELECT COUNT(*) FROM tp_contact_messages WHERE is_read = 0"),
    'bookings.php'     => $__count("SELECT COUNT(*) FROM tp_bookings WHERE status = 'pending'"),
    'testimonials.php' => $__count("SELECT COUNT(*) FROM tp_testimonials WHERE is_approved = 0"),
    'quotes.php'       => $__count("SELECT COUNT(*) FROM tp_quotes WHERE status = 'new'"),
    'comments.php'     => $__count("SELECT COUNT(*) FROM tp_comments WHERE is_approved = 0"),
    'guestbook.php'       => $__count("SELECT COUNT(*) FROM tp_guestbook WHERE is_approved = 0"),
    'client_messages.php' => $__count("SELECT COUNT(*) FROM tp_client_messages WHERE sender_type = 'client' AND is_read = 0"),
    'tickets.php'         => $__count("SELECT COUNT(*) FROM tp_support_tickets WHERE status IN ('open','assigned')"),
    'proposals.php'       => $__count("SELECT COUNT(*) FROM tp_proposals WHERE status = 'accepted' AND accepted_at > NOW() - INTERVAL 3 DAY"),
];

$__menu = [
    'Overview' => [
        ['dashboard.php', 'fa-tachometer-alt', 'Dashboard'],
        ['bi.php', 'fa-chart-line', 'Business Intelligence'],
        ['analytics.php', 'fa-chart-bar', 'Statistics'],
        ['finance.php', 'fa-coins', 'Income & Expenses'],
        ['health.php', 'fa-heartbeat', 'SEO & Health'],
    ],
    'About You' => [
        ['profile.php', 'fa-user', 'Profile & CV'],
        ['about_facts.php', 'fa-id-badge', 'About Facts'],
        ['now.php', 'fa-bolt', '"Now" & Home Sections'],
        ['about_carousel.php', 'fa-images', 'About Carousel'],
        ['experience.php', 'fa-briefcase', 'Experience'],
        ['education.php', 'fa-graduation-cap', 'Education'],
        ['skills.php', 'fa-code', 'Skills'],
        ['certificates.php', 'fa-certificate', 'Certificates'],
    ],
    'Your Work' => [
        ['projects.php', 'fa-project-diagram', 'Projects'],
        ['project_tasks.php', 'fa-columns', 'Tasks & Kanban'],
        ['labs.php', 'fa-flask', 'Labs'],
        ['services.php', 'fa-concierge-bell', 'Services'],
        ['packages.php', 'fa-tags', 'Pricing / Packages'],
        ['testimonials.php', 'fa-comment-dots', 'Testimonials'],
        ['articles.php', 'fa-pen-nib', 'Articles'],
        ['comments.php', 'fa-comments', 'Comments'],
        ['snippets.php', 'fa-code', 'Code Snippets'],
        ['faqs.php', 'fa-question-circle', 'FAQ'],
        ['uses.php', 'fa-toolbox', '"Uses" Page'],
    ],
    'Clients' => [
        ['messages.php', 'fa-envelope', 'Messages'],
        ['bookings.php', 'fa-calendar-check', 'Bookings'],
        ['quotes.php', 'fa-calculator', 'Quote Requests'],
        ['proposals.php', 'fa-file-signature', 'Proposals'],
        ['clients.php', 'fa-user-lock', 'Client Portal'],
        ['client_messages.php', 'fa-comments', 'Client Messages'],
        ['tickets.php', 'fa-life-ring', 'Support Tickets'],
        ['payments.php', 'fa-mobile-alt', 'Mobile Money'],
        ['subscribers.php', 'fa-envelope-open-text', 'Newsletter'],
        ['guestbook.php', 'fa-globe-africa', 'Guestbook'],
        ['analytics.php?view=questions', 'fa-robot', 'AI Chat History'],
    ],
    'Website' => [
        ['security.php', 'fa-shield-alt', 'Security Center'],
        ['staff.php', 'fa-users-cog', 'Staff & Permissions'],
        ['activity.php', 'fa-history', 'Activity Log'],
        ['themes.php', 'fa-palette', 'Theme & Design'],
        ['visibility.php', 'fa-eye', 'Website Visibility'],
        ['animations.php', 'fa-magic', 'Animation Settings'],
        ['achievements.php', 'fa-trophy', 'Achievements'],
        ['growth.php', 'fa-rocket', 'Growth Modules'],
        ['translations.php', 'fa-language', 'Translations'],
        ['privacy_requests.php', 'fa-user-shield', 'Privacy & Email Logs'],
        ['email_templates.php', 'fa-envelope-open', 'Email Templates'],
        ['settings.php', 'fa-cog', 'Site Settings'],
        ['backup.php', 'fa-database', 'Database Backup'],
        ['password.php', 'fa-key', 'Change Password'],
        ['two_step.php', 'fa-user-shield', 'Two-Step Login'],
    ],
];
$__siteLogo = 'TN';
try {
    $__v = $__db->query("SELECT setting_value FROM tp_site_settings WHERE setting_key='site_logo'")->fetchColumn();
    if ($__v && strlen($__v) <= 5) $__siteLogo = $__v;
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= Security::escape($pageTitle) ?> | THEOPHILEMAKER Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/admin.css') ?>">
    <?php require_once __DIR__ . '/../../app/Helpers/Theme.php'; echo Theme::renderStyleTag($__db, 'admin'); ?>
</head>
<body class="admin-body">

    <!-- Mobile top bar -->
    <div class="admin-mobilebar">
        <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Open menu"><i class="fas fa-bars"></i></button>
        <strong><span class="brand-accent"><?= Security::escape($__siteLogo) ?></span> Admin</strong>
        <a href="../public/" target="_blank" aria-label="View website"><i class="fas fa-external-link-alt"></i></a>
    </div>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <aside class="sidebar" id="adminSidebar">
        <div class="sidebar-header">
            <h2><span class="brand-accent"><?= Security::escape($__siteLogo) ?></span> Admin</h2>
            <a href="../public/" target="_blank" class="view-site"><i class="fas fa-external-link-alt"></i> View website</a>
        </div>
        <nav class="sidebar-menu">
            <?php foreach ($__menu as $__group => $__items): ?>
                <div class="menu-group"><?= Security::escape($__group) ?></div>
                <?php foreach ($__items as [$__file, $__icon, $__label]): ?>
                    <a href="<?= $__file ?>" class="<?= $activePage === $__file ? 'active' : '' ?>">
                        <i class="fas <?= $__icon ?>"></i> <span><?= Security::escape($__label) ?></span>
                        <?php if (!empty($__badges[$__file])): ?><span class="menu-badge"><?= $__badges[$__file] ?></span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <a href="logout.php?token=<?= Security::generateCSRF() ?>" class="logout-link"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a>
        </nav>
    </aside>
