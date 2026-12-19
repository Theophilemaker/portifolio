<?php
// admin/project_tasks.php - Advanced Project Management (Kanban Board, List & Calendar Views + Milestones)
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';

$db = (new Database())->getConnection();
Rbac::requirePermission($db, 'projects', 'view');
$canEdit   = Rbac::can($db, 'projects', 'edit');
$canDelete = Rbac::can($db, 'projects', 'delete');
$message   = '';

$statuses   = ['todo' => 'To Do', 'in_progress' => 'In Progress', 'review' => 'Review', 'completed' => 'Completed'];
$priorities = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'urgent' => 'Urgent'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_task') {
        Rbac::requirePermission($db, 'projects', 'edit');
        $id       = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $title    = trim((string)($_POST['title'] ?? ''));
        $desc     = trim((string)($_POST['description'] ?? ''));
        $notes    = trim((string)($_POST['internal_notes'] ?? ''));
        $status   = array_key_exists($_POST['status'] ?? '', $statuses) ? $_POST['status'] : 'todo';
        $priority = array_key_exists($_POST['priority'] ?? '', $priorities) ? $_POST['priority'] : 'medium';
        $due      = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['due_date'] ?? '')) ? $_POST['due_date'] : null;
        $projId   = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
        $clientId = !empty($_POST['client_id']) ? (int)$_POST['client_id'] : null;
        $assignId = !empty($_POST['assigned_admin_id']) ? (int)$_POST['assigned_admin_id'] : null;
        $vis      = !empty($_POST['client_visible']) ? 1 : 0;

        if ($title === '') {
            $message = "<div class='alert alert-error'>Task title is required.</div>";
        } elseif ($id) {
            $db->prepare("UPDATE tp_project_tasks SET project_id=?, client_id=?, assigned_admin_id=?, title=?, description=?, internal_notes=?, status=?, priority=?, due_date=?, client_visible=? WHERE id=?")
               ->execute([$projId, $clientId, $assignId, $title, $desc, $notes, $status, $priority, $due, $vis, $id]);
            $message = "<div class='alert alert-success'>Task updated!</div>";
        } else {
            $db->prepare("INSERT INTO tp_project_tasks (project_id, client_id, assigned_admin_id, title, description, internal_notes, status, priority, due_date, client_visible) VALUES (?,?,?,?,?,?,?,?,?,?)")
               ->execute([$projId, $clientId, $assignId, $title, $desc, $notes, $status, $priority, $due, $vis]);
            $message = "<div class='alert alert-success'>Task created!</div>";
        }
    } elseif ($action === 'move_task') {
        Rbac::requirePermission($db, 'projects', 'edit');
        $id     = (int)($_POST['task_id'] ?? 0);
        $status = array_key_exists($_POST['status'] ?? '', $statuses) ? $_POST['status'] : 'todo';
        if ($id > 0) {
            $db->prepare("UPDATE tp_project_tasks SET status = ? WHERE id = ?")->execute([$status, $id]);
            $message = "<div class='alert alert-success'>Task moved to " . Security::escape($statuses[$status]) . ".</div>";
        }
    } elseif ($action === 'delete_task') {
        Rbac::requirePermission($db, 'projects', 'delete');
        $id = (int)($_POST['task_id'] ?? 0);
        if ($id > 0) {
            $db->prepare("DELETE FROM tp_project_tasks WHERE id = ?")->execute([$id]);
            $message = "<div class='alert alert-success'>Task deleted.</div>";
        }
    } elseif ($action === 'save_milestone') {
        Rbac::requirePermission($db, 'projects', 'edit');
        $title    = trim((string)($_POST['m_title'] ?? ''));
        $due      = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['m_due_date'] ?? '')) ? $_POST['m_due_date'] : null;
        $progress = max(0, min(100, (int)($_POST['m_progress'] ?? 0)));
        $status   = in_array($_POST['m_status'] ?? '', ['pending', 'in_progress', 'completed'], true) ? $_POST['m_status'] : 'pending';
        $projId   = !empty($_POST['m_project_id']) ? (int)$_POST['m_project_id'] : null;
        $clientId = !empty($_POST['m_client_id']) ? (int)$_POST['m_client_id'] : null;
        $vis      = !empty($_POST['m_client_visible']) ? 1 : 0;
        if ($title !== '') {
            $db->prepare("INSERT INTO tp_project_milestones (project_id, client_id, title, due_date, progress, status, client_visible) VALUES (?,?,?,?,?,?,?)")
               ->execute([$projId, $clientId, $title, $due, $progress, $status, $vis]);
            $message = "<div class='alert alert-success'>Milestone added!</div>";
        }
    } elseif ($action === 'delete_milestone') {
        Rbac::requirePermission($db, 'projects', 'delete');
        $mid = (int)($_POST['milestone_id'] ?? 0);
        if ($mid > 0) {
            $db->prepare("DELETE FROM tp_project_milestones WHERE id = ?")->execute([$mid]);
            $message = "<div class='alert alert-success'>Milestone removed.</div>";
        }
    } elseif ($action === 'add_subtask') {
        Rbac::requirePermission($db, 'projects', 'edit');
        $taskId = (int)($_POST['task_id'] ?? 0);
        $sTitle = trim((string)($_POST['subtask_title'] ?? ''));
        if ($taskId > 0 && $sTitle !== '') {
            $db->prepare("INSERT INTO tp_task_subtasks (task_id, title, is_done) VALUES (?, ?, 0)")->execute([$taskId, mb_substr($sTitle, 0, 180)]);
            $message = "<div class='alert alert-success'>Subtask added!</div>";
        }
    } elseif ($action === 'toggle_subtask') {
        Rbac::requirePermission($db, 'projects', 'edit');
        $sid = (int)($_POST['subtask_id'] ?? 0);
        if ($sid > 0) {
            $db->prepare("UPDATE tp_task_subtasks SET is_done = 1 - is_done WHERE id = ?")->execute([$sid]);
        }
    } elseif ($action === 'delete_subtask') {
        Rbac::requirePermission($db, 'projects', 'delete');
        $sid = (int)($_POST['subtask_id'] ?? 0);
        if ($sid > 0) {
            $db->prepare("DELETE FROM tp_task_subtasks WHERE id = ?")->execute([$sid]);
        }
    }
}

$view = in_array($_GET['view'] ?? '', ['kanban', 'list', 'calendar'], true) ? $_GET['view'] : 'kanban';
$filterClient = !empty($_GET['client_id']) ? (int)$_GET['client_id'] : 0;
$filterProject = !empty($_GET['project_id']) ? (int)$_GET['project_id'] : 0;

$where = [];
$params = [];
if ($filterClient) { $where[] = 't.client_id = ?'; $params[] = $filterClient; }
if ($filterProject) { $where[] = 't.project_id = ?'; $params[] = $filterProject; }

$tasks = [];
try {
    $sql = "SELECT t.*, p.title AS project_title, c.client_name, a.username AS assignee
            FROM tp_project_tasks t
            LEFT JOIN tp_projects p ON p.id = t.project_id
            LEFT JOIN tp_clients c ON c.id = t.client_id
            LEFT JOIN tp_admins a ON a.id = t.assigned_admin_id"
         . ($where ? " WHERE " . implode(' AND ', $where) : '')
         . " ORDER BY FIELD(t.priority,'urgent','high','medium','low'), t.due_date IS NULL, t.due_date ASC, t.id DESC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();
} catch (Throwable $e) {}

$milestones = [];
try {
    $milestones = $db->query("SELECT m.*, p.title AS project_title, c.client_name
                              FROM tp_project_milestones m
                              LEFT JOIN tp_projects p ON p.id = m.project_id
                              LEFT JOIN tp_clients c ON c.id = m.client_id
                              ORDER BY m.due_date IS NULL, m.due_date ASC, m.id DESC")->fetchAll();
} catch (Throwable $e) {}

$projects = $db->query("SELECT id, title FROM tp_projects ORDER BY title ASC")->fetchAll();
$clients  = $db->query("SELECT id, client_name FROM tp_clients ORDER BY client_name ASC")->fetchAll();
$admins   = $db->query("SELECT id, username FROM tp_admins ORDER BY username ASC")->fetchAll();

$editTask = null;
if (!empty($_GET['edit_id'])) {
    $s = $db->prepare("SELECT * FROM tp_project_tasks WHERE id = ?");
    $s->execute([(int)$_GET['edit_id']]);
    $editTask = $s->fetch() ?: null;
}

$byStatus = ['todo' => [], 'in_progress' => [], 'review' => [], 'completed' => []];
foreach ($tasks as $t) $byStatus[$t['status']][] = $t;

$subtasksByTask = [];
try {
    foreach ($db->query("SELECT * FROM tp_task_subtasks ORDER BY id ASC")->fetchAll() as $st) {
        $subtasksByTask[(int)$st['task_id']][] = $st;
    }
} catch (Throwable $e) {}

$csrf = Security::generateCSRF();
$pageTitle = 'Project Tasks & Kanban';
$activePage = 'project_tasks.php';
require __DIR__ . '/includes/header.php';
?>
<main class="main-content">
    <header class="topbar">
        <h3><i class="fas fa-columns"></i> Project Tasks &amp; Kanban Board</h3>
        <div class="quick-links">
            <a href="?view=kanban" class="btn <?= $view === 'kanban' ? 'btn-primary' : 'btn-light' ?> btn-sm"><i class="fas fa-columns"></i> Kanban</a>
            <a href="?view=list" class="btn <?= $view === 'list' ? 'btn-primary' : 'btn-light' ?> btn-sm"><i class="fas fa-list"></i> List</a>
            <a href="?view=calendar" class="btn <?= $view === 'calendar' ? 'btn-primary' : 'btn-light' ?> btn-sm"><i class="fas fa-calendar-alt"></i> Calendar</a>
        </div>
    </header>
    <?= $message ?>

    <?php if ($canEdit): ?>
    <div class="form-card">
        <h3><i class="fas <?= $editTask ? 'fa-edit' : 'fa-plus-circle' ?>"></i> <?= $editTask ? 'Edit Task' : 'New Project Task' ?></h3>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="save_task">
            <input type="hidden" name="id" value="<?= Security::escape($editTask['id'] ?? '') ?>">
            <div class="form-row">
                <div class="form-group"><label>Task Title</label><input type="text" name="title" class="form-control" required maxlength="180" value="<?= Security::escape($editTask['title'] ?? '') ?>"></div>
                <div class="form-group"><label>Due Date</label><input type="date" name="due_date" class="form-control" value="<?= Security::escape($editTask['due_date'] ?? '') ?>"></div>
                <div class="form-group"><label>Status</label>
                    <select name="status" class="form-control">
                        <?php foreach ($statuses as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($editTask['status'] ?? 'todo') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Priority</label>
                    <select name="priority" class="form-control">
                        <?php foreach ($priorities as $k => $lbl): ?>
                            <option value="<?= $k ?>" <?= ($editTask['priority'] ?? 'medium') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Portfolio Project (optional)</label>
                    <select name="project_id" class="form-control">
                        <option value="">— None —</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= (int)($editTask['project_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= Security::escape($p['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Client (optional)</label>
                    <select name="client_id" class="form-control">
                        <option value="">— Internal —</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= (int)($editTask['client_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= Security::escape($c['client_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Assign To</label>
                    <select name="assigned_admin_id" class="form-control">
                        <option value="">— Unassigned —</option>
                        <?php foreach ($admins as $a): ?>
                            <option value="<?= (int)$a['id'] ?>" <?= (int)($editTask['assigned_admin_id'] ?? 0) === (int)$a['id'] ? 'selected' : '' ?>><?= Security::escape($a['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="display:flex; align-items:end; padding-bottom:8px;">
                    <label style="cursor:pointer;"><input type="checkbox" name="client_visible" value="1" <?= !empty($editTask['client_visible']) ? 'checked' : '' ?>> Visible in Client Portal</label>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group"><label>Description</label><textarea name="description" class="form-control" rows="2"><?= Security::escape($editTask['description'] ?? '') ?></textarea></div>
                <div class="form-group"><label>Internal Notes (Never shown to clients)</label><textarea name="internal_notes" class="form-control" rows="2"><?= Security::escape($editTask['internal_notes'] ?? '') ?></textarea></div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $editTask ? 'Update Task' : 'Create Task' ?></button>
            <?php if ($editTask): ?><a href="project_tasks.php?view=<?= $view ?>" class="btn btn-light btn-sm" style="margin-left:8px;">Cancel</a><?php endif; ?>
        </form>
    </div>
    <?php endif; ?>

    <!-- Filters -->
    <div class="data-card" style="padding:14px 18px;">
        <form method="GET" class="search-form">
            <input type="hidden" name="view" value="<?= Security::escape($view) ?>">
            <select name="client_id" class="form-control" onchange="this.form.submit()">
                <option value="">All Clients</option>
                <?php foreach ($clients as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $filterClient === (int)$c['id'] ? 'selected' : '' ?>><?= Security::escape($c['client_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="project_id" class="form-control" onchange="this.form.submit()">
                <option value="">All Projects</option>
                <?php foreach ($projects as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= $filterProject === (int)$p['id'] ? 'selected' : '' ?>><?= Security::escape($p['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if ($view === 'kanban'): ?>
    <div class="kanban-board">
        <?php foreach ($statuses as $sKey => $sLabel): ?>
        <div class="kanban-col">
            <div class="kanban-col-head">
                <strong><?= $sLabel ?></strong>
                <span class="badge badge-muted"><?= count($byStatus[$sKey]) ?></span>
            </div>
            <?php if (empty($byStatus[$sKey])): ?>
                <p class="form-hint" style="padding:10px 4px;">No tasks here.</p>
            <?php else: foreach ($byStatus[$sKey] as $t):
                $pBadge = match ($t['priority']) { 'urgent', 'high' => 'badge-danger', 'medium' => 'badge-warning', default => 'badge-muted' };
            ?>
            <div class="kanban-card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; margin-bottom:6px;">
                    <span class="badge <?= $pBadge ?>"><?= strtoupper(Security::escape($t['priority'])) ?></span>
                    <?php if ($t['client_visible']): ?><span class="badge badge-success" title="Visible to client"><i class="fas fa-eye"></i> Client</span><?php endif; ?>
                </div>
                <strong><?= Security::escape($t['title']) ?></strong>
                <?php if ($t['client_name'] || $t['project_title']): ?>
                    <small style="display:block; color:var(--text-secondary); margin-top:4px;"><?= Security::escape(trim(($t['project_title'] ?? '') . ' · ' . ($t['client_name'] ?? ''), ' ·')) ?></small>
                <?php endif; ?>
                <small style="display:block; color:var(--text-secondary); margin-top:4px;">
                    <?php if ($t['due_date']): ?><i class="far fa-calendar"></i> <?= Security::escape($t['due_date']) ?> · <?php endif; ?>
                    <?= Security::escape($t['assignee'] ?: 'Unassigned') ?>
                </small>
                <?php $subs = $subtasksByTask[(int)$t['id']] ?? []; ?>
                <?php if ($subs || $canEdit): ?>
                <div style="margin-top:8px; padding-top:6px; border-top:1px dashed var(--border); font-size:.8rem;">
                    <?php foreach ($subs as $sub): ?>
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:4px; margin-bottom:3px;">
                        <form method="POST" style="display:flex; align-items:center; gap:5px; flex:1;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="toggle_subtask">
                            <input type="hidden" name="subtask_id" value="<?= (int)$sub['id'] ?>">
                            <button type="submit" style="background:none; border:none; cursor:pointer; color:<?= $sub['is_done'] ? 'var(--success)' : 'var(--text-secondary)' ?>; padding:0;"><i class="fas <?= $sub['is_done'] ? 'fa-check-square' : 'fa-square' ?>"></i></button>
                            <span style="<?= $sub['is_done'] ? 'text-decoration:line-through; opacity:.65;' : '' ?>"><?= Security::escape($sub['title']) ?></span>
                        </form>
                        <?php if ($canDelete): ?>
                        <form method="POST" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="delete_subtask">
                            <input type="hidden" name="subtask_id" value="<?= (int)$sub['id'] ?>">
                            <button type="submit" style="background:none; border:none; cursor:pointer; color:var(--danger); font-size:.72rem;" title="Remove subtask">×</button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php if ($canEdit): ?>
                    <form method="POST" style="display:flex; gap:4px; margin-top:4px;">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="add_subtask">
                        <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
                        <input type="text" name="subtask_title" placeholder="+ Subtask..." required maxlength="180" style="flex:1; min-width:0; padding:3px 6px; font-size:.75rem; border:1px solid var(--border); border-radius:5px; background:var(--card-bg); color:var(--text-main);">
                        <button type="submit" class="btn btn-light btn-sm" style="padding:2px 7px;">+</button>
                    </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if ($canEdit || $canDelete): ?>
                <div class="kanban-actions">
                    <?php if ($canEdit): ?>
                    <form method="POST" style="display:flex; gap:4px; flex:1;">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="move_task">
                        <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
                        <select name="status" class="status-select" style="font-size:.75rem; padding:3px 6px;" onchange="this.form.submit()">
                            <?php foreach ($statuses as $sk => $sl): ?>
                                <option value="<?= $sk ?>" <?= $t['status'] === $sk ? 'selected' : '' ?>><?= $sl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <a href="?view=kanban&edit_id=<?= (int)$t['id'] ?>" class="btn-edit btn-sm" title="Edit"><i class="fas fa-edit"></i></a>
                    <?php endif; ?>
                    <?php if ($canDelete): ?>
                    <form method="POST" onsubmit="return confirm('Delete this task?');">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="delete_task">
                        <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
                        <button type="submit" class="btn-danger btn-sm" title="Delete"><i class="fas fa-trash"></i></button>
                    </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php elseif ($view === 'list'): ?>
    <div class="data-card">
        <table>
            <thead><tr><th>Task</th><th>Project / Client</th><th>Assignee</th><th>Priority</th><th>Status</th><th>Due</th><th>Actions</th></tr></thead>
            <tbody>
            <?php if (!$tasks): ?><tr><td colspan="7" class="empty-row">No tasks yet.</td></tr>
            <?php else: foreach ($tasks as $t): ?>
                <tr>
                    <td><strong><?= Security::escape($t['title']) ?></strong></td>
                    <td><?= Security::escape(trim(($t['project_title'] ?? '') . ' · ' . ($t['client_name'] ?? ''), ' ·') ?: 'Internal') ?></td>
                    <td><?= Security::escape($t['assignee'] ?: '—') ?></td>
                    <td><span class="badge badge-muted"><?= ucfirst(Security::escape($t['priority'])) ?></span></td>
                    <td><?= Security::escape($statuses[$t['status']] ?? $t['status']) ?></td>
                    <td><?= Security::escape($t['due_date'] ?: '—') ?></td>
                    <td><div class="actions">
                        <?php if ($canEdit): ?><a href="?view=list&edit_id=<?= (int)$t['id'] ?>" class="btn-edit btn-sm"><i class="fas fa-edit"></i></a><?php endif; ?>
                        <?php if ($canDelete): ?>
                        <form method="POST" onsubmit="return confirm('Delete task?');">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="delete_task">
                            <input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>">
                            <button type="submit" class="btn-danger btn-sm"><i class="fas fa-trash"></i></button>
                        </form>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php else: /* calendar view grouped by due month/date */
        $byDate = [];
        foreach ($tasks as $t) {
            $d = $t['due_date'] ?: 'No Due Date';
            $byDate[$d][] = $t;
        }
        ksort($byDate);
    ?>
    <div class="data-card">
        <h3><i class="fas fa-calendar-alt"></i> Task Deadline Calendar</h3>
        <?php if (!$byDate): ?><p class="form-hint">No tasks scheduled.</p>
        <?php else: foreach ($byDate as $dateKey => $items): ?>
            <div style="margin-bottom:18px; padding-bottom:12px; border-bottom:1px solid var(--border);">
                <h4 style="margin-bottom:8px; color:var(--primary-blue);"><i class="far fa-calendar-check"></i> <?= Security::escape($dateKey) ?></h4>
                <?php foreach ($items as $t): ?>
                    <div class="list-item">
                        <div><strong><?= Security::escape($t['title']) ?></strong> <small>(<?= Security::escape($statuses[$t['status']] ?? $t['status']) ?>)</small></div>
                        <span class="badge badge-muted"><?= ucfirst(Security::escape($t['priority'])) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>
    <?php endif; ?>

    <!-- Milestones -->
    <div class="data-card" style="margin-top:24px;">
        <h3><i class="fas fa-flag-checkered"></i> Project Milestones</h3>
        <?php if ($canEdit): ?>
        <form method="POST" style="margin-bottom:18px;">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="save_milestone">
            <div class="form-row">
                <input type="text" name="m_title" class="form-control" placeholder="Milestone title" required>
                <input type="date" name="m_due_date" class="form-control">
                <input type="number" name="m_progress" class="form-control" min="0" max="100" value="0" placeholder="%">
                <select name="m_client_id" class="form-control">
                    <option value="">Internal</option>
                    <?php foreach ($clients as $c): ?><option value="<?= (int)$c['id'] ?>"><?= Security::escape($c['client_name']) ?></option><?php endforeach; ?>
                </select>
                <select name="m_status" class="form-control">
                    <option value="pending">Pending</option>
                    <option value="in_progress">In Progress</option>
                    <option value="completed">Completed</option>
                </select>
                <div style="display:flex; align-items:center; gap:10px;">
                    <label style="margin:0;"><input type="checkbox" name="m_client_visible" value="1" checked> Client visible</label>
                    <button type="submit" class="btn btn-primary btn-sm">Add Milestone</button>
                </div>
            </div>
        </form>
        <?php endif; ?>
        <table>
            <thead><tr><th>Milestone</th><th>Client</th><th>Due</th><th>Progress</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php if (!$milestones): ?><tr><td colspan="6" class="empty-row">No milestones added yet.</td></tr>
            <?php else: foreach ($milestones as $m): ?>
                <tr>
                    <td><strong><?= Security::escape($m['title']) ?></strong></td>
                    <td><?= Security::escape($m['client_name'] ?: 'Internal') ?></td>
                    <td><?= Security::escape($m['due_date'] ?: '—') ?></td>
                    <td><?= (int)$m['progress'] ?>%</td>
                    <td><span class="badge <?= $m['status'] === 'completed' ? 'badge-success' : 'badge-warning' ?>"><?= ucfirst(Security::escape(str_replace('_', ' ', $m['status']))) ?></span></td>
                    <td>
                        <?php if ($canDelete): ?>
                        <form method="POST" onsubmit="return confirm('Delete milestone?');">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="delete_milestone">
                            <input type="hidden" name="milestone_id" value="<?= (int)$m['id'] ?>">
                            <button type="submit" class="btn-danger btn-sm"><i class="fas fa-trash"></i></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
