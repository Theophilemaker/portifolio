<?php
// api/track.php - records anonymous visits and clicks (called through public/index.php)
require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Helpers/Analytics.php';

Security::startSession();
header('Content-Type: application/json');
header('Cache-Control: no-store');

// Don't count the admin or search-engine robots
if (!empty($_SESSION['admin_id']) || Analytics::isBot() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo '{"ok":true}';
    exit;
}

try {
    $db = (new Database())->getConnection();
    Analytics::ensure($db);

    if (!Security::rateLimit($db, 'track', 300, 3600)) {
        echo '{"ok":true}';
        exit;
    }

    $type    = (string)($_POST['track'] ?? '');
    $country = Analytics::country($_POST['tz'] ?? '');
    $hash    = Analytics::visitorHash();

    switch ($type) {
        case 'view':
            $page = in_array($_POST['page'] ?? '', ['home', 'labs', 'lab', 'project', 'articles', 'article', 'uses'], true) ? $_POST['page'] : 'home';
            $db->prepare("INSERT INTO tp_visits (visit_date, page, country, referrer, visitor_hash) VALUES (CURDATE(), ?, ?, ?, ?)")
               ->execute([$page, $country, Analytics::referrerHost($_POST['ref'] ?? ''), $hash]);
            break;

        case 'cv_view':
        case 'cv_download':
            $db->prepare("INSERT INTO tp_events (event, country, visitor_hash) VALUES (?, ?, ?)")->execute([$type, $country, $hash]);
            break;

        case 'project_view':
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $db->prepare("SELECT title FROM tp_projects WHERE id = ? AND is_published = 1");
            $stmt->execute([$id]);
            $title = $stmt->fetchColumn();
            if ($title !== false) {
                try { $db->prepare("UPDATE tp_projects SET views = views + 1 WHERE id = ?")->execute([$id]); } catch (PDOException $ex) {}
                $db->prepare("INSERT INTO tp_events (event, ref_id, label, country, visitor_hash) VALUES ('project_view', ?, ?, ?, ?)")
                   ->execute([$id, $title, $country, $hash]);
            }
            break;

        case 'lab_view':
        case 'lab_try':
        case 'lab_code':
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $db->prepare("SELECT title FROM tp_labs WHERE id = ?");
            $stmt->execute([$id]);
            $title = $stmt->fetchColumn();
            if ($title !== false) {
                if ($type === 'lab_view') $db->prepare("UPDATE tp_labs SET views = views + 1 WHERE id = ?")->execute([$id]);
                $db->prepare("INSERT INTO tp_events (event, ref_id, label, country, visitor_hash) VALUES (?, ?, ?, ?, ?)")
                   ->execute([$type, $id, $title, $country, $hash]);
            }
            break;

        case 'article_view':
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $db->prepare("SELECT title FROM tp_articles WHERE id = ? AND is_published = 1 AND (published_at IS NULL OR published_at <= NOW())");
            $stmt->execute([$id]);
            $title = $stmt->fetchColumn();
            if ($title !== false) {
                $db->prepare("UPDATE tp_articles SET views = views + 1 WHERE id = ?")->execute([$id]);
                $db->prepare("INSERT INTO tp_events (event, ref_id, label, country, visitor_hash) VALUES ('article_view', ?, ?, ?, ?)")
                   ->execute([$id, $title, $country, $hash]);
            }
            break;
    }

    // Keep the tables small: statistics older than 13 months are removed
    if (random_int(1, 200) === 1) {
        $db->exec("DELETE FROM tp_visits WHERE visit_date < (CURDATE() - INTERVAL 400 DAY)");
        $db->exec("DELETE FROM tp_events WHERE created_at < (NOW() - INTERVAL 400 DAY)");
    }
} catch (Throwable $e) {
    error_log('Track error: ' . $e->getMessage());
}
echo '{"ok":true}';
