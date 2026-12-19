<?php
// api/comment.php - comment on an article; shown after the admin approves it
require_once __DIR__ . '/../app/Helpers/Api.php';
require_once __DIR__ . '/../app/Helpers/Mailer.php';

$in = Api::post();
if (!empty($in['website'])) Api::json(true, 'Thank you! Your comment will appear after approval.'); // bot trap

$articleId = (int)($in['article_id'] ?? 0);
$name    = Api::clean($in['name'] ?? '', 100);
$email   = Api::clean($in['email'] ?? '', 150);
$content = Api::clean($in['content'] ?? '', 2000);

if (mb_strlen($name) < 2) Api::json(false, 'Please enter your name.');
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) Api::json(false, 'Please enter a valid email address (or leave it empty).');
if (mb_strlen($content) < 3) Api::json(false, 'Please write your comment.');
if (preg_match_all('~https?://~i', $content) > 2) Api::json(false, 'Too many links in your comment.');

$db = Api::db();
$a = $db->prepare("SELECT title FROM tp_articles WHERE id = ? AND is_published = 1 AND (published_at IS NULL OR published_at <= NOW())");
$a->execute([$articleId]);
$title = $a->fetchColumn();
if ($title === false) Api::json(false, 'Article not found.');
if (!Security::rateLimit($db, 'comment', 4, 3600)) Api::json(false, 'You have sent several comments. Please wait a little.');

$db->prepare("INSERT INTO tp_comments (article_id, name, email, content) VALUES (?, ?, ?, ?)")->execute([$articleId, $name, $email ?: null, $content]);
Mailer::notify($db, 'comments', "New comment on \"$title\"",
    "$name commented on your article \"$title\". It is waiting for your approval.\n\n$content\n\n---\nApprove it here: " . Mailer::adminUrl('comments.php'),
    $email ?: null);
Api::json(true, 'Thank you! Your comment will appear after approval.');
