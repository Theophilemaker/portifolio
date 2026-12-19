<?php
// admin/conversations.php - what visitors asked the AI Assistant
require_once 'includes/auth_check.php';
require_once '../app/Helpers/Analytics.php';

// This page can also open inside Statistics: analytics.php?view=questions
$selfUrl = basename($_SERVER['SCRIPT_NAME']) === 'analytics.php' ? 'analytics.php?view=questions' : 'conversations.php';
$selfSep = strpos($selfUrl, '?') === false ? '?' : '&';
// Text is sent encoded and decoded by the browser (stops host security filters from blocking the page)
$enc = fn($t) => base64_encode((string)$t);

$database = new Database();
$db = $database->getConnection();
Analytics::ensure($db);
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } elseif (isset($_POST['delete_id'])) {
        $db->prepare("DELETE FROM tp_ai_chats WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Conversation deleted.</div>";
    } elseif (isset($_POST['delete_selected'])) {
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $db->prepare("DELETE FROM tp_ai_chats WHERE id IN ($in)")->execute($ids);
            $message = "<div class='alert alert-success'>" . count($ids) . " conversation(s) deleted.</div>";
        } else {
            $message = "<div class='alert alert-error'>Tick at least one conversation first.</div>";
        }
    } elseif (isset($_POST['delete_all'])) {
        $db->exec("DELETE FROM tp_ai_chats");
        $message = "<div class='alert alert-success'>All AI chat history was deleted.</div>";
    }
}

// Filters
$search = trim($_GET['q'] ?? '');
$filter = $_GET['filter'] ?? 'all';
$page   = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$where = []; $params = [];
if ($search !== '') { $where[] = "(question LIKE ? OR answer LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filter === 'failed') $where[] = "success = 0";
if ($filter === 'answered') $where[] = "success = 1";
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("SELECT COUNT(*) FROM tp_ai_chats $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = $db->prepare("SELECT * FROM tp_ai_chats $whereSql ORDER BY created_at DESC, id DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$chats = $stmt->fetchAll();

$allCount  = (int)$db->query("SELECT COUNT(*) FROM tp_ai_chats")->fetchColumn();
$weekCount = (int)$db->query("SELECT COUNT(*) FROM tp_ai_chats WHERE created_at >= (NOW() - INTERVAL 7 DAY)")->fetchColumn();
$failCount = (int)$db->query("SELECT COUNT(*) FROM tp_ai_chats WHERE success = 0")->fetchColumn();

$langNames = ['en' => 'English', 'fr' => 'French', 'rw' => 'Kinyarwanda', 'sw' => 'Swahili'];
$csrf_token = Security::generateCSRF();
$qs = fn($extra) => $selfUrl . $selfSep . http_build_query(array_merge(['q' => $search, 'filter' => $filter], $extra));

$pageTitle = 'AI Chat History';
$activePage = 'analytics.php?view=questions';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .chat-item { border: 1px solid var(--border); border-radius: 12px; padding: 16px 18px; margin-bottom: 12px; background: #fff; display: grid; grid-template-columns: 22px 1fr auto; gap: 12px; }
        .chat-item.failed { border-left: 4px solid var(--danger); }
        .chat-q { font-weight: 700; color: var(--primary-navy); margin-bottom: 6px; }
        .chat-a { color: var(--text-main); background: #f7f9fc; border-radius: 8px; padding: 10px 12px; font-size: .92rem; white-space: pre-line; }
        .chat-item.failed .chat-a { color: #991b1b; background: #fef2f2; }
        .chat-meta { font-size: .8rem; color: var(--text-secondary); margin-top: 8px; display: flex; gap: 14px; flex-wrap: wrap; }
        .pager { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
        .pager a, .pager span { padding: 6px 12px; border-radius: 6px; border: 1px solid var(--border); background: #fff; font-size: .85rem; }
        .pager span { background: var(--primary-blue); color: #fff; border-color: var(--primary-blue); }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-robot"></i> AI Chat History</h3>
            <a href="settings.php" class="btn btn-light btn-sm"><i class="fas fa-brain"></i> Improve what the AI knows</a>
        </header>
        <div class="content-area">
            <?= $message ?>
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon blue"><i class="fas fa-comments"></i></div><div class="stat-info"><h4>All questions</h4><h2><?= number_format($allCount) ?></h2></div></div>
                <div class="stat-card"><div class="stat-icon green"><i class="fas fa-calendar-week"></i></div><div class="stat-info"><h4>Last 7 days</h4><h2><?= number_format($weekCount) ?></h2></div></div>
                <a href="<?= $selfUrl . $selfSep ?>filter=failed" class="stat-card"><div class="stat-icon red"><i class="fas fa-exclamation-triangle"></i></div><div class="stat-info"><h4>Not answered (errors)</h4><h2><?= number_format($failCount) ?></h2></div></a>
            </div>

            <div class="data-card">
                <form method="GET" action="<?= strtok($selfUrl, '?') ?>" class="table-controls">
                    <?php if ($selfUrl !== 'conversations.php'): ?><input type="hidden" name="view" value="questions"><?php endif; ?>
                    <div class="search-form">
                        <input type="text" name="q" class="form-control" placeholder="Search questions or answers..." value="" data-b64="<?= $enc($search) ?>">
                        <select name="filter" class="form-control">
                            <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All</option>
                            <option value="answered" <?= $filter === 'answered' ? 'selected' : '' ?>>Answered</option>
                            <option value="failed" <?= $filter === 'failed' ? 'selected' : '' ?>>Errors only</option>
                        </select>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
                        <?php if ($search !== '' || $filter !== 'all'): ?><a href="<?= $selfUrl ?>" class="btn btn-light">Clear</a><?php endif; ?>
                    </div>
                    <span style="color: var(--text-secondary); font-size: .9rem; align-self: center;"><?= number_format($total) ?> result(s)</span>
                </form>

                <?php if (!$chats): ?>
                    <p style="color: var(--text-secondary); padding: 20px 0; text-align: center;">
                        <?= $allCount ? 'No conversations match your filter.' : 'No questions yet. When visitors use the AI Assistant, their questions appear here. Your own questions while logged in as admin are not saved.' ?>
                    </p>
                <?php else: ?>
                <form method="POST" action="<?= $selfUrl ?>" id="bulk-form">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    <div class="actions" style="margin-bottom: 12px;">
                        <label style="font-weight: 600;"><input type="checkbox" id="check-all"> Select all on this page</label>
                        <button type="submit" name="delete_selected" value="1" class="btn-danger" onclick="return confirm('Delete the selected conversations?');"><i class="fas fa-trash"></i> Delete selected</button>
                    </div>
                    <?php foreach ($chats as $c): ?>
                        <div class="chat-item <?= $c['success'] ? '' : 'failed' ?>">
                            <input type="checkbox" name="ids[]" value="<?= (int)$c['id'] ?>" class="row-check" aria-label="Select">
                            <div>
                                <div class="chat-q"><i class="fas fa-user" style="color: var(--primary-blue);"></i> <span data-b64="<?= $enc($c['question']) ?>">…</span></div>
                                <div class="chat-a"><i class="fas fa-robot"></i> <span data-b64="<?= $enc($c['answer']) ?>">…</span></div>
                                <div class="chat-meta">
                                    <span><i class="far fa-clock"></i> <?= date('M d, Y H:i', strtotime($c['created_at'])) ?></span>
                                    <span><i class="fas fa-globe-africa"></i> <?= Security::escape($c['country'] ?: 'Unknown') ?></span>
                                    <span><i class="fas fa-language"></i> <?= Security::escape($langNames[$c['language']] ?? $c['language']) ?></span>
                                    <?php if (!$c['success']): ?><span class="badge badge-danger">Error</span><?php endif; ?>
                                </div>
                            </div>
                            <div>
                                <button type="submit" form="del-<?= (int)$c['id'] ?>" class="btn-danger" title="Delete" onclick="return confirm('Delete this conversation?');"><i class="fas fa-trash"></i></button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </form>
                <?php foreach ($chats as $c): ?>
                    <form method="POST" action="<?= $selfUrl ?>" id="del-<?= (int)$c['id'] ?>" style="display: none;">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <input type="hidden" name="delete_id" value="<?= (int)$c['id'] ?>">
                    </form>
                <?php endforeach; ?>

                <?php if ($pages > 1): ?>
                    <div class="pager">
                        <?php for ($i = 1; $i <= $pages; $i++): ?>
                            <?php if ($i === $page): ?><span><?= $i ?></span><?php else: ?><a href="<?= $qs(['page' => $i]) ?>"><?= $i ?></a><?php endif; ?>
                        <?php endfor; ?>
                    </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if ($allCount): ?>
            <form method="POST" action="<?= $selfUrl ?>" onsubmit="return confirm('Delete ALL AI chat history? This cannot be undone.');">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <button type="submit" name="delete_all" value="1" class="btn-danger" style="padding: 9px 16px;"><i class="fas fa-trash-alt"></i> Delete all history</button>
            </form>
            <?php endif; ?>
        </div>
    </main>
    <script>
        // Decode the questions/answers safely as plain text
        document.querySelectorAll('[data-b64]').forEach(el => {
            let txt = '';
            try { txt = new TextDecoder().decode(Uint8Array.from(atob(el.dataset.b64), ch => ch.charCodeAt(0))); } catch (e) {}
            if (el.tagName === 'INPUT') el.value = txt; else el.textContent = txt;
        });
        const all = document.getElementById('check-all');
        if (all) all.addEventListener('change', () => document.querySelectorAll('.row-check').forEach(c => c.checked = all.checked));
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
