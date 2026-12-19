<?php
// api/site-data.php - small public summary used by the search box (Ctrl+K) and the terminal
require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Helpers/Settings.php';
require_once __DIR__ . '/../app/Helpers/Text.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
$out = ['projects' => [], 'articles' => [], 'labs' => [], 'skills' => [], 'certificates' => [], 'services' => [], 'faqs' => [], 'uses' => [], 'profile' => [], 'socials' => []];
try {
    $db = (new Database())->getConnection();
    $q = function ($sql) use ($db) { try { return $db->query($sql)->fetchAll(); } catch (PDOException $e) { return []; } };
    $s = Settings::all($db);
    $p = $q("SELECT full_name, headline, bio, email, phone, location, cv_path FROM tp_profile LIMIT 1")[0] ?? [];
    $cv = ($s['cv_mode'] ?? 'upload') === 'auto' ? 'cv.php' : (string)($p['cv_path'] ?? '');
    $out['profile'] = ['name' => $s['site_name'] ?: ($p['full_name'] ?? ''), 'headline' => $p['headline'] ?? '', 'bio' => Text::excerpt($p['bio'] ?? '', 400),
        'email' => $s['contact_email'] ?: ($p['email'] ?? ''), 'phone' => $p['phone'] ?? '', 'location' => $p['location'] ?? '', 'cv' => $cv,
        'whatsapp' => preg_replace('/\D+/', '', $s['contact_whatsapp'] ?? ''), 'status' => $s['now_status'] ?? 'open',
        'now' => array_filter(['working' => $s['now_working'] ?? '', 'learning' => $s['now_learning'] ?? '', 'reading' => $s['now_reading'] ?? ''])];
    foreach (Settings::socials($db) as $so) $out['socials'][] = ['label' => $so['label'], 'url' => $so['url']];
    foreach ($q("SELECT id, title, short_description, technologies, created_at FROM tp_projects WHERE is_published = 1 ORDER BY is_featured DESC, created_at DESC") as $r)
        $out['projects'][] = ['t' => $r['title'], 'd' => $r['short_description'], 'k' => $r['technologies'], 'y' => date('Y', strtotime($r['created_at'])), 'u' => Text::projectUrl($r)];
    foreach ($q("SELECT id, title, excerpt, content, published_at FROM tp_articles WHERE is_published = 1 AND (published_at IS NULL OR published_at <= NOW()) ORDER BY published_at DESC") as $r)
        $out['articles'][] = ['t' => $r['title'], 'd' => $r['excerpt'] ?: Text::excerpt($r['content'], 140), 'y' => $r['published_at'] ? date('M Y', strtotime($r['published_at'])) : '', 'u' => Text::articleUrl($r)];
    foreach ($q("SELECT id, title, description, technologies, category FROM tp_labs ORDER BY is_featured DESC, display_order, id DESC") as $r)
        $out['labs'][] = ['t' => $r['title'], 'd' => $r['description'], 'k' => trim(($r['technologies'] ?? '') . ' ' . $r['category']), 'u' => Text::labUrl($r)];
    foreach ($q("SELECT name, category, proficiency_label, keywords, is_learning FROM tp_skills ORDER BY display_order, id") as $r)
        $out['skills'][] = ['t' => $r['name'], 'd' => $r['category'] . ' · ' . $r['proficiency_label'], 'k' => $r['keywords'] ?? '', 'l' => (int)$r['is_learning'], 'lv' => $r['proficiency_label'], 'u' => 'index.php#skills'];
    foreach ($q("SELECT title, issuer, issue_date FROM tp_certificates ORDER BY id DESC") as $r)
        $out['certificates'][] = ['t' => $r['title'], 'd' => trim($r['issuer'] . ' · ' . $r['issue_date'], ' ·'), 'u' => 'index.php#certificates'];
    foreach ($q("SELECT title, description FROM tp_services WHERE is_published = 1 ORDER BY display_order") as $r)
        $out['services'][] = ['t' => $r['title'], 'd' => Text::excerpt($r['description'], 140), 'u' => 'index.php#services'];
    foreach ($q("SELECT question, answer FROM tp_faqs WHERE is_published = 1 ORDER BY display_order, id") as $r)
        $out['faqs'][] = ['t' => $r['question'], 'd' => Text::excerpt($r['answer'], 160), 'u' => 'index.php#faq'];
    foreach ($q("SELECT category, name, description FROM tp_uses ORDER BY display_order, id") as $r)
        $out['uses'][] = ['t' => $r['name'], 'd' => trim($r['category'] . ' · ' . $r['description'], ' ·'), 'u' => 'uses.php'];
} catch (Throwable $e) { error_log('site-data: ' . $e->getMessage()); }
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
