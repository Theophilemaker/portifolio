<?php
// admin/invoice_pdf.php - the invoice as a downloadable PDF (uses fpdf.php)
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('finance');
require_once '../app/Helpers/InvoicePdf.php';

$db = (new Database())->getConnection();
$bookingId = (int)($_GET['id'] ?? 0);
$b = $db->prepare("SELECT * FROM tp_bookings WHERE id = ?");
$b->execute([$bookingId]);
$booking = $b->fetch();
$i = $db->prepare("SELECT * FROM tp_invoices WHERE booking_id = ?");
$i->execute([$bookingId]);
$inv = $i->fetch();
if (!$booking || !$inv) { header('Location: invoice.php?id=' . $bookingId); exit; }

InvoicePdf::output($db, $booking, $inv, 'D');
