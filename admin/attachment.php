<?php
// admin/attachment.php - RBAC-protected private attachment downloader for administrators
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
require_once __DIR__ . '/../app/Helpers/Attachments.php';

$db = (new Database())->getConnection();
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('Invalid attachment.'); }

$s = $db->prepare("SELECT * FROM tp_message_attachments WHERE id = ? LIMIT 1");
$s->execute([$id]);
$row = $s->fetch();
if (!$row) { http_response_code(404); exit('Attachment not found.'); }

$mod = $row['owner_type'] === 'client_message' ? 'messages' : 'tickets';
Rbac::requirePermission($db, $mod, 'view');
Attachments::stream($row);
