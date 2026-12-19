<?php
// admin/bookings.php
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('clients');
require_once '../app/Helpers/Settings.php';

$database = new Database();
$db = $database->getConnection();
$message = '';

// Handle Delete
if (isset($_POST['delete_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $db->prepare("DELETE FROM tp_bookings WHERE id = ?")->execute([(int)$_POST['delete_id']]);
        $message = "<div class='alert alert-success'>Booking deleted.</div>";
    }
}

// Handle Status Update
if (isset($_POST['update_status_id'])) {
    if (Security::verifyCSRF($_POST['csrf_token'])) {
        $status = in_array($_POST['status'] ?? '', ['pending', 'confirmed', 'cancelled'], true) ? $_POST['status'] : 'pending';
        $db->prepare("UPDATE tp_bookings SET status = ? WHERE id = ?")->execute([$status, (int)$_POST['update_status_id']]);
        $message = "<div class='alert alert-success'>Status updated.</div>";
        // Confirmed: email the client once, with "Add to calendar" links (a reminder follows the day before)
        if ($status === 'confirmed') {
            require_once '../app/Helpers/Calendar.php';
            require_once '../app/Helpers/Mailer.php';
            $bk = $db->prepare("SELECT * FROM tp_bookings WHERE id = ?");
            $bk->execute([(int)$_POST['update_status_id']]);
            $bk = $bk->fetch();
            if ($bk && !$bk['confirm_sent'] && filter_var($bk['email'], FILTER_VALIDATE_EMAIL) && Mailer::isConfigured(Mailer::config($db))) {
                $site = Settings::get($db, 'site_name', 'Portfolio');
                [$st] = Calendar::times($bk);
                $err = null;
                $ok = Mailer::send($db, $bk['email'], "Confirmed: your call on " . date('D j M', $st) . " – $site",
                    "Hello {$bk['full_name']},\n\nYour call is confirmed:\n\nTopic: {$bk['service']}\nDate: " . date('l j F Y', $st) . "\nTime: " . date('H:i', $st) . " (Kigali time, " . Calendar::MINUTES . " minutes)\n\n" .
                    Calendar::emailLinks($db, $bk) . "\n\nYou will get a reminder the day before. Need to change the time? Just reply to this email.\n\nBest regards,\n$site", null, $err);
                if ($ok) {
                    $db->prepare("UPDATE tp_bookings SET confirm_sent = 1 WHERE id = ?")->execute([$bk['id']]);
                    $message .= "<div class='alert alert-success'>Confirmation sent to " . Security::escape($bk['email']) . " with calendar links.</div>";
                } else {
                    $message .= "<div class='alert alert-error'>Status saved, but the confirmation email failed: " . Security::escape($err) . "</div>";
                }
            }
        }
    }
}

// Days off: the public calendar shows them as "Not available" and they cannot be booked
if (isset($_POST['add_day_off']) && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    $from = strtotime($_POST['off_from'] ?? '');
    $to = strtotime(($_POST['off_to'] ?? '') ?: ($_POST['off_from'] ?? ''));
    if (!$from || !$to || $to < $from) {
        $message = "<div class='alert alert-error'>Choose a valid date (or range).</div>";
    } elseif (($to - $from) / 86400 > 60) {
        $message = "<div class='alert alert-error'>Please add at most 60 days at once.</div>";
    } else {
        $note = mb_substr(trim($_POST['off_note'] ?? ''), 0, 150);
        $ins = $db->prepare("INSERT INTO tp_days_off (day, note) VALUES (?, ?) ON DUPLICATE KEY UPDATE note = VALUES(note)");
        $n = 0;
        for ($d = $from; $d <= $to; $d = strtotime('+1 day', $d)) { $ins->execute([date('Y-m-d', $d), $note]); $n++; }
        $message = "<div class='alert alert-success'>$n day(s) marked as not available.</div>";
    }
}
if (isset($_POST['delete_day_off']) && Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
    $db->prepare("DELETE FROM tp_days_off WHERE id = ?")->execute([(int)$_POST['delete_day_off']]);
    $message = "<div class='alert alert-success'>Day off removed.</div>";
}
$daysOff = [];
try { $daysOff = $db->query("SELECT * FROM tp_days_off WHERE day >= CURDATE() ORDER BY day ASC LIMIT 100")->fetchAll(); } catch (PDOException $e) {}
$portals = [];
try { $portals = array_column($db->query("SELECT booking_id, id FROM tp_clients WHERE booking_id IS NOT NULL")->fetchAll(), 'id', 'booking_id'); } catch (PDOException $e) {}

$bookings = $db->query("SELECT * FROM tp_bookings ORDER BY id DESC")->fetchAll();
$csrf_token = Security::generateCSRF();
?>
<?php
$pageTitle = 'Bookings';
$activePage = 'bookings.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2 style="color: var(--primary-navy);">Client Bookings (Schedule Calls)</h2>
        <?= $message ?>
        
        <div class="data-card">
            <table>
                <thead><tr><th>Client</th><th>Service</th><th>Date/Time</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php if(empty($bookings)): ?>
                        <tr><td colspan="5" style="text-align:center;">No bookings yet.</td></tr>
                    <?php endif; ?>
                    
                    <?php foreach($bookings as $b): ?>
                    <tr>
                        <td>
                            <strong><?= Security::escape($b['full_name']) ?></strong><br>
                            <small><?= Security::escape($b['email']) ?><br><?= Security::escape($b['phone']) ?></small>
                        </td>
                        <td><?= Security::escape($b['service']) ?></td>
                        <td><?= Security::escape($b['preferred_date']) ?><br>at <?= Security::escape($b['preferred_time']) ?></td>
                        <td>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="update_status_id" value="<?= $b['id'] ?>">
                                <select name="status" class="status-select" onchange="this.form.submit()">
                                    <option value="pending" <?= $b['status']=='pending'?'selected':'' ?>>Pending</option>
                                    <option value="confirmed" <?= $b['status']=='confirmed'?'selected':'' ?>>Confirmed</option>
                                    <option value="cancelled" <?= $b['status']=='cancelled'?'selected':'' ?>>Cancelled</option>
                                </select>
                            </form>
                        </td>
                        <td><div class="actions">
                            <a href="invoice.php?id=<?= $b['id'] ?>" class="btn-invoice"><i class="fas fa-file-invoice"></i> Invoice</a>
                            <a href="client_edit.php?<?= isset($portals[$b['id']]) ? 'id=' . (int)$portals[$b['id']] : 'from_booking=' . (int)$b['id'] ?>" class="btn btn-light btn-sm" title="Client portal"><i class="fas fa-user-lock"></i> Portal</a>
                            <form method="POST" onsubmit="return confirm('Delete this booking?');">
                                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                <input type="hidden" name="delete_id" value="<?= $b['id'] ?>">
                                <button type="submit" class="btn-danger"><i class="fas fa-trash"></i></button>
                            </form>
                        </div></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="data-card" id="days-off">
            <h3 style="color: var(--primary-navy); margin-bottom: 6px;"><i class="fas fa-umbrella-beach"></i> Days off</h3>
            <p class="form-hint" style="margin-bottom: 14px;">Days you are not available (exams, travel, holidays). Visitors see them as "Not available" on the booking calendar and cannot book them. Fully booked days (all 4 times confirmed) are marked automatically.</p>
            <form method="POST" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-bottom: 14px;">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div><label style="display: block; font-size: .85rem; font-weight: 600;">From</label><input type="date" name="off_from" class="form-control" min="<?= date('Y-m-d') ?>" required></div>
                <div><label style="display: block; font-size: .85rem; font-weight: 600;">To (optional)</label><input type="date" name="off_to" class="form-control" min="<?= date('Y-m-d') ?>"></div>
                <div style="flex: 1; min-width: 180px;"><label style="display: block; font-size: .85rem; font-weight: 600;">Reason (private)</label><input type="text" name="off_note" class="form-control" maxlength="150" placeholder="e.g. Exams"></div>
                <button name="add_day_off" value="1" class="btn-save btn-sm"><i class="fas fa-plus"></i> Add</button>
            </form>
            <?php if (!$daysOff): ?><p class="form-hint">No upcoming days off.</p><?php endif; ?>
            <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                <?php foreach ($daysOff as $d): ?>
                    <form method="POST" class="badge badge-muted" style="display: inline-flex; align-items: center; gap: 6px; font-size: .85rem; padding: 6px 10px;">
                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                        <?= date('D, M j', strtotime($d['day'])) ?><?= $d['note'] ? ' · ' . Security::escape($d['note']) : '' ?>
                        <button name="delete_day_off" value="<?= (int)$d['id'] ?>" style="border: 0; background: none; cursor: pointer; color: var(--danger);" title="Remove" aria-label="Remove"><i class="fas fa-times"></i></button>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
<?php require __DIR__ . '/includes/footer.php'; ?>
