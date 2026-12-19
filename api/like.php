<?php
// api/like.php - ❤️ like / unlike a project or an article (called through public/index.php)
require_once __DIR__ . '/../app/Helpers/Api.php';

$in = Api::post();
$type = in_array($in['type'] ?? '', ['article', 'lab'], true) ? $in['type'] : 'project';
$id = (int)($in['id'] ?? 0);
if ($id <= 0) Api::json(false, 'Invalid item.');

$db = Api::db();
$table = ['article' => 'tp_articles', 'lab' => 'tp_labs', 'project' => 'tp_projects'][$type];
$exists = $db->prepare("SELECT COUNT(*) FROM $table WHERE id = ?" . ($type === 'lab' ? '' : ' AND is_published = 1'));
$exists->execute([$id]);
if (!$exists->fetchColumn()) Api::json(false, 'Not found.');
if (!Security::rateLimit($db, 'like', 120, 3600)) Api::json(false, 'Too many clicks. Please wait a little.');

$visitor = Api::visitor();
$del = $db->prepare("DELETE FROM tp_likes WHERE item_type = ? AND item_id = ? AND visitor = ?");
$del->execute([$type, $id, $visitor]);
$liked = false;
if (!$del->rowCount()) {
    $db->prepare("INSERT IGNORE INTO tp_likes (item_type, item_id, visitor) VALUES (?, ?, ?)")->execute([$type, $id, $visitor]);
    $liked = true;
}
$c = $db->prepare("SELECT COUNT(*) FROM tp_likes WHERE item_type = ? AND item_id = ?");
$c->execute([$type, $id]);
Api::json(true, '', ['liked' => $liked, 'count' => (int)$c->fetchColumn()]);
