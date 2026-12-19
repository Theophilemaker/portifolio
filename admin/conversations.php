<?php
// admin/conversations.php - Consolidated alias redirecting cleanly to admin/ai_chats.php
require_once 'includes/auth_check.php';
header('Location: ai_chats.php', true, 302);
exit;
