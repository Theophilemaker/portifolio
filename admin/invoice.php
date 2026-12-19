<?php
// admin/invoice.php - create / edit the invoice for a booking, then download it as PDF
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('finance');

$database = new Database();
$db = $database->getConnection();
$message = '';
$bookingId = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM tp_bookings WHERE id = ?");
$stmt->execute([$bookingId]);
$booking = $stmt->fetch();
if (!$booking) { header('Location: bookings.php'); exit; }

$currencies = ['RWF', 'USD', 'EUR', 'KES', 'UGX', 'TZS'];

function next_invoice_no(PDO $db) {
    $year = date('Y');
    $n = (int)$db->query("SELECT COUNT(*) FROM tp_invoices WHERE invoice_no LIKE 'INV-$year-%'")->fetchColumn() + 1;
    do {
        $no = sprintf('INV-%s-%04d', $year, $n++);
        $s = $db->prepare("SELECT COUNT(*) FROM tp_invoices WHERE invoice_no = ?");
        $s->execute([$no]);
    } while ($s->fetchColumn() > 0);
    return $no;
}

function load_invoice(PDO $db, $bookingId) {
    $s = $db->prepare("SELECT * FROM tp_invoices WHERE booking_id = ?");
    $s->execute([$bookingId]);
    return $s->fetch();
}

$invoice = load_invoice($db, $bookingId);
if (!$invoice) {
    // First time: create the invoice with sensible defaults
    $items = [['desc' => $booking['service'] ?: 'Consultation', 'qty' => 1, 'price' => 0]];
    $db->prepare("INSERT INTO tp_invoices (booking_id, invoice_no, items, currency, issue_date, due_date) VALUES (?, ?, ?, 'RWF', CURDATE(), CURDATE() + INTERVAL 14 DAY)")
       ->execute([$bookingId, next_invoice_no($db), json_encode($items)]);
    $invoice = load_invoice($db, $bookingId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRF($_POST['csrf_token'] ?? '')) {
        $message = "<div class='alert alert-error'>Security token expired. Please try again.</div>";
    } else {
        $items = [];
        foreach ((array)($_POST['desc'] ?? []) as $i => $desc) {
            $desc = trim($desc);
            if ($desc === '') continue;
            $items[] = ['desc' => mb_substr($desc, 0, 150), 'qty' => ($q = (float)($_POST['qty'][$i] ?? 1)) > 0 ? $q : 1, 'price' => max(0, (float)str_replace(',', '', $_POST['price'][$i] ?? 0))];
        }
        $currency = in_array($_POST['currency'] ?? '', $currencies, true) ? $_POST['currency'] : 'RWF';
        $tax = max(0, min(100, (float)($_POST['tax_percent'] ?? 0)));
        $status = ($_POST['status'] ?? '') === 'paid' ? 'paid' : 'unpaid';
        $issue = strtotime($_POST['issue_date'] ?? '') ? date('Y-m-d', strtotime($_POST['issue_date'])) : date('Y-m-d');
        $due = strtotime($_POST['due_date'] ?? '') ? date('Y-m-d', strtotime($_POST['due_date'])) : null;
        $db->prepare("UPDATE tp_invoices SET items=?, currency=?, tax_percent=?, notes=?, issue_date=?, due_date=?, status=? WHERE id=?")
           ->execute([json_encode($items), $currency, $tax, mb_substr(trim($_POST['notes'] ?? ''), 0, 1000), $issue, $due, $status, $invoice['id']]);
        // Remember the day it was paid (used by Income & Expenses)
        try { $db->prepare("UPDATE tp_invoices SET paid_at = " . ($status === 'paid' ? "COALESCE(paid_at, CURDATE())" : "NULL") . " WHERE id = ?")->execute([$invoice['id']]); } catch (PDOException $e) {}
        $invoice = load_invoice($db, $bookingId);
        $message = "<div class='alert alert-success'>Invoice saved.</div>";
        if (isset($_POST['save_pdf'])) { header('Location: invoice_pdf.php?id=' . $bookingId); exit; }
    }
}

$items = array_map(fn($it) => array_merge(['desc' => '', 'qty' => 1, 'price' => 0], (array)$it), json_decode((string)$invoice['items'], true) ?: []);
if (!$items) $items = [['desc' => '', 'qty' => 1, 'price' => 0]];
$csrf_token = Security::generateCSRF();
$pageTitle = 'Invoice ' . $invoice['invoice_no'];
$activePage = 'bookings.php';
require __DIR__ . '/includes/header.php';
?>
    <style>
        .inv-items td { padding: 6px; }
        .inv-items input { margin: 0; }
        .inv-totals { margin-left: auto; max-width: 320px; }
        .inv-totals div { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px solid var(--border); }
        .inv-totals .grand { font-size: 1.15rem; font-weight: 700; color: var(--primary-navy); border-bottom: none; }
    </style>
    <main class="main-content">
        <header class="topbar">
            <h3><i class="fas fa-file-invoice"></i> Invoice <?= Security::escape($invoice['invoice_no']) ?>
                <span class="badge <?= $invoice['status'] === 'paid' ? 'badge-success' : 'badge-warning' ?>"><?= ucfirst($invoice['status']) ?></span></h3>
            <div class="actions">
                <a href="invoice_pdf.php?id=<?= $bookingId ?>" class="btn btn-primary btn-sm"><i class="fas fa-file-pdf"></i> Download PDF</a>
                <a href="bookings.php" class="btn btn-light btn-sm"><i class="fas fa-arrow-left"></i> Bookings</a>
            </div>
        </header>
        <div class="content-area">
            <?= $message ?>
            <?php
            $__momo = '';
            try { $__momo = trim((string)$db->query("SELECT GROUP_CONCAT(setting_value) FROM tp_site_settings WHERE setting_key IN ('momo_mtn','momo_airtel') AND setting_value <> ''")->fetchColumn()); } catch (PDOException $e) {}
            $__portal = false;
            try { $__p = $db->prepare("SELECT id FROM tp_clients WHERE booking_id = ?"); $__p->execute([$bookingId]); $__portal = $__p->fetchColumn(); } catch (PDOException $e) {}
            ?>
            <div class="info-msg" style="margin-bottom: 16px; max-width: 980px;">
                <?php if ($__momo): ?><i class="fas fa-mobile-alt"></i> Unpaid RWF invoices include a <strong>"Pay now with Mobile Money"</strong> box with QR codes (<a href="payments.php">numbers</a>).
                <?php else: ?><i class="fas fa-mobile-alt"></i> Add your MTN/Airtel numbers in <a href="payments.php">Mobile Money</a> to show a "Pay now" box with QR codes on this invoice.<?php endif; ?>
                <?= $__portal ? ' The client also sees it in their <a href="client_edit.php?id=' . (int)$__portal . '">portal</a>.' : ' <a href="client_edit.php?from_booking=' . (int)$bookingId . '">Create a client portal</a> so the client can download and pay it online.' ?>
            </div>
            <form method="POST" class="form-card" style="max-width: 980px;">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="form-row">
                    <div>
                        <h3>Bill to</h3>
                        <p><strong><?= Security::escape($booking['full_name']) ?></strong><br><?= Security::escape($booking['email']) ?><br><?= Security::escape($booking['phone']) ?></p>
                        <p class="form-hint">Booking: <?= Security::escape($booking['service']) ?> · <?= Security::escape(date('M d, Y', strtotime($booking['preferred_date']))) ?> <?= Security::escape($booking['preferred_time']) ?></p>
                    </div>
                    <div class="form-row" style="gap: 10px;">
                        <div class="form-group"><label>Issue date</label><input type="date" name="issue_date" class="form-control" value="<?= Security::escape($invoice['issue_date']) ?>"></div>
                        <div class="form-group"><label>Due date</label><input type="date" name="due_date" class="form-control" value="<?= Security::escape($invoice['due_date']) ?>"></div>
                        <div class="form-group"><label>Currency</label>
                            <select name="currency" class="form-control" id="currency"><?php foreach ($currencies as $c): ?><option <?= $invoice['currency'] === $c ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?></select></div>
                        <div class="form-group"><label>Status</label>
                            <select name="status" class="form-control"><option value="unpaid">Unpaid</option><option value="paid" <?= $invoice['status'] === 'paid' ? 'selected' : '' ?>>Paid</option></select></div>
                    </div>
                </div>

                <h3 class="form-section-title"><i class="fas fa-list"></i> Items</h3>
                <table class="inv-items">
                    <thead><tr><th>Description</th><th style="width: 90px;">Qty</th><th style="width: 160px;">Unit price</th><th style="width: 140px; text-align: right;">Amount</th><th style="width: 40px;"></th></tr></thead>
                    <tbody id="item-rows">
                        <?php foreach ($items as $it): ?>
                            <tr>
                                <td><input type="text" name="desc[]" class="form-control" value="<?= Security::escape($it['desc']) ?>" placeholder="e.g. Website design"></td>
                                <td><input type="number" name="qty[]" class="form-control" step="any" min="0" value="<?= Security::escape($it['qty']) ?>"></td>
                                <td><input type="number" name="price[]" class="form-control" step="any" min="0" value="<?= Security::escape($it['price']) ?>"></td>
                                <td class="amount" style="text-align: right;">0</td>
                                <td><button type="button" class="btn-danger btn-sm remove-row" title="Remove"><i class="fas fa-times"></i></button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="button" class="btn btn-light btn-sm" id="add-row" style="margin: 10px 0 20px;"><i class="fas fa-plus"></i> Add item</button>

                <div class="form-row">
                    <div class="form-group">
                        <label>Notes / payment details</label>
                        <textarea name="notes" class="form-control" rows="4" placeholder="e.g. Pay via MTN Mobile Money: 07xx xxx xxx (name)"><?= Security::escape($invoice['notes']) ?></textarea>
                    </div>
                    <div>
                        <div class="form-group"><label>Tax (%)</label><input type="number" name="tax_percent" id="tax" class="form-control" step="any" min="0" max="100" value="<?= Security::escape((float)$invoice['tax_percent']) ?>"></div>
                        <div class="inv-totals">
                            <div><span>Subtotal</span><strong id="subtotal">0</strong></div>
                            <div><span>Tax</span><strong id="taxamt">0</strong></div>
                            <div class="grand"><span>Total</span><span id="total">0</span></div>
                        </div>
                    </div>
                </div>
                <div class="actions" style="margin-top: 10px;">
                    <button type="submit" class="btn-save"><i class="fas fa-save"></i> Save</button>
                    <button type="submit" name="save_pdf" value="1" class="btn btn-primary"><i class="fas fa-file-pdf"></i> Save & download PDF</button>
                </div>
            </form>
        </div>
    </main>
    <script>
        const rows = document.getElementById('item-rows');
        const fmt = (n) => { const c = document.getElementById('currency').value; return (['RWF','UGX','TZS','KES'].includes(c) ? Math.round(n).toLocaleString() : n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })) + ' ' + c; };
        function recalc() {
            let sub = 0;
            rows.querySelectorAll('tr').forEach(tr => {
                const q = parseFloat(tr.querySelector('[name="qty[]"]').value) || 0, p = parseFloat(tr.querySelector('[name="price[]"]').value) || 0;
                tr.querySelector('.amount').textContent = fmt(q * p); sub += q * p;
            });
            const tax = sub * (parseFloat(document.getElementById('tax').value) || 0) / 100;
            document.getElementById('subtotal').textContent = fmt(sub);
            document.getElementById('taxamt').textContent = fmt(tax);
            document.getElementById('total').textContent = fmt(sub + tax);
        }
        document.getElementById('add-row').addEventListener('click', () => {
            const tr = rows.querySelector('tr').cloneNode(true);
            tr.querySelectorAll('input').forEach(i => i.value = i.name === 'qty[]' ? 1 : '');
            rows.appendChild(tr); recalc();
        });
        rows.addEventListener('click', (e) => {
            if (e.target.closest('.remove-row') && rows.querySelectorAll('tr').length > 1) { e.target.closest('tr').remove(); recalc(); }
        });
        document.addEventListener('input', recalc);
        document.getElementById('currency').addEventListener('change', recalc);
        recalc();
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
