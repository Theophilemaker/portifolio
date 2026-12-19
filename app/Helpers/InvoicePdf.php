<?php
// app/Helpers/InvoicePdf.php
// Builds the invoice PDF. Used by the admin panel and by the client portal.
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/Qr.php';
require_once __DIR__ . '/../../fpdf.php';

class InvoicePdf {

    /** Invoice total (subtotal + tax) */
    public static function total(array $inv) {
        $sub = 0;
        foreach (json_decode((string)$inv['items'], true) ?: [] as $it) $sub += (float)($it['qty'] ?? 1) * (float)($it['price'] ?? 0);
        return $sub + $sub * (float)$inv['tax_percent'] / 100;
    }

    /** Sends the PDF to the browser. $dest: 'D' = download, 'I' = open in the browser */
    public static function output(PDO $db, array $booking, array $inv, $dest = 'D') {
        $pdf = self::build($db, $booking, $inv);
        $pdf->Output($dest, $inv['invoice_no'] . '.pdf');
    }

    public static function build(PDO $db, array $booking, array $inv) {
        $s = Settings::all($db);
        $items = json_decode((string)$inv['items'], true) ?: [];
        $cur = $inv['currency'];
        $whole = in_array($cur, ['RWF', 'UGX', 'TZS', 'KES'], true);
        $money = fn($n) => number_format($n, $whole ? 0 : 2) . ' ' . $cur;
        // FPDF's built-in fonts use Windows-1252: convert accents, drop what can't be shown
        $tx = function ($str) {
            $str = str_replace(['—', '–', '’', '‘', '“', '”', '…'], ['-', '-', "'", "'", '"', '"', '...'], (string)$str);
            $out = function_exists('iconv') ? @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $str) : utf8_decode($str);
            return $out === false ? $str : $out;
        };

        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetMargins(18, 18, 18);
        $pdf->SetAutoPageBreak(true, 22);
        $pdf->AddPage();
        $pdf->SetTitle($tx('Invoice ' . $inv['invoice_no']));
        $pdf->SetAuthor($tx($s['site_name']));

        // Header band
        $pdf->SetFillColor(11, 31, 58);
        $pdf->Rect(0, 0, 210, 42, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->SetXY(18, 12);
        $pdf->Cell(110, 9, $tx(strtoupper($s['site_name'])), 0, 2);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(160, 178, 198);
        $pdf->Cell(110, 6, $tx($s['site_title']), 0, 2);
        $pdf->SetFont('Helvetica', 'B', 26);
        $pdf->SetTextColor(32, 184, 213);
        $pdf->SetXY(120, 13);
        $pdf->Cell(72, 12, 'INVOICE', 0, 2, 'R');
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(72, 6, $tx($inv['invoice_no']), 0, 0, 'R');

        // From / Bill to / details
        $pdf->SetTextColor(36, 54, 75);
        $y = 52;
        $col = function ($x, $title, array $lines) use ($pdf, $tx, $y) {
            $pdf->SetXY($x, $y);
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->SetTextColor(99, 117, 139);
            $pdf->Cell(58, 5, $tx(strtoupper($title)), 0, 2);
            $pdf->SetTextColor(36, 54, 75);
            foreach ($lines as $k => $line) {
                if ($line === '' || $line === null) continue;
                $pdf->SetFont('Helvetica', $k === 0 ? 'B' : '', $k === 0 ? 11 : 9.5);
                $pdf->MultiCell(58, 5, $tx($line), 0, 'L');
                $pdf->SetX($x);
            }
        };
        $col(18, 'From', [$s['site_name'], $s['contact_email'], $s['contact_phone'], $s['contact_address']]);
        $col(80, 'Bill to', [$booking['full_name'], $booking['email'], $booking['phone']]);
        $col(142, 'Details', [
            'Status: ' . strtoupper($inv['status']),
            'Issued: ' . date('d M Y', strtotime($inv['issue_date'] ?: 'now')),
            $inv['due_date'] ? 'Due: ' . date('d M Y', strtotime($inv['due_date'])) : '',
            'Service: ' . ($booking['service'] ?: '-'),
        ]);

        // Items table
        $pdf->SetXY(18, 96);
        $pdf->SetFillColor(23, 105, 210);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Helvetica', 'B', 10);
        $w = [92, 18, 32, 32];
        foreach (['Description', 'Qty', 'Unit price', 'Amount'] as $k => $h) $pdf->Cell($w[$k], 9, $h, 0, 0, $k === 0 ? 'L' : 'R', true);
        $pdf->Ln();
        $pdf->SetTextColor(36, 54, 75);
        $pdf->SetFont('Helvetica', '', 10);
        $sub = 0; $fill = false;
        foreach ($items as $it) {
            $amount = $it['qty'] * $it['price'];
            $sub += $amount;
            $pdf->SetFillColor(244, 247, 251);
            $qty = rtrim(rtrim(number_format($it['qty'], 2, '.', ''), '0'), '.');
            $pdf->Cell($w[0], 8, $tx(mb_strimwidth($it['desc'], 0, 60, '...')), 'B', 0, 'L', $fill);
            $pdf->Cell($w[1], 8, $qty, 'B', 0, 'R', $fill);
            $pdf->Cell($w[2], 8, $tx($money($it['price'])), 'B', 0, 'R', $fill);
            $pdf->Cell($w[3], 8, $tx($money($amount)), 'B', 0, 'R', $fill);
            $pdf->Ln();
            $fill = !$fill;
        }
        $tax = $sub * (float)$inv['tax_percent'] / 100;

        // Totals
        $pdf->Ln(4);
        $tot = function ($label, $value, $bold = false) use ($pdf, $tx) {
            $pdf->SetX(110);
            $pdf->SetFont('Helvetica', $bold ? 'B' : '', $bold ? 12 : 10);
            $pdf->Cell(50, 8, $tx($label), 0, 0, 'R');
            $pdf->Cell(32, 8, $tx($value), 0, 1, 'R');
        };
        $tot('Subtotal', $money($sub));
        if ((float)$inv['tax_percent'] > 0) $tot('Tax (' . rtrim(rtrim($inv['tax_percent'], '0'), '.') . '%)', $money($tax));
        $pdf->SetDrawColor(23, 105, 210);
        $pdf->Line(120, $pdf->GetY(), 192, $pdf->GetY());
        $tot('TOTAL', $money($sub + $tax), true);

        if ($inv['status'] === 'paid') {
            $pdf->SetTextColor(22, 163, 74);
            $pdf->SetFont('Helvetica', 'B', 22);
            $pdf->SetXY(18, $pdf->GetY() - 14);
            $pdf->Cell(60, 12, 'PAID', 0, 1);
            $pdf->SetTextColor(36, 54, 75);
        }

        if (trim((string)$inv['notes']) !== '') {
            $pdf->Ln(8);
            $pdf->SetFont('Helvetica', 'B', 10);
            $pdf->Cell(0, 6, 'Notes', 0, 1);
            $pdf->SetFont('Helvetica', '', 9.5);
            $pdf->MultiCell(0, 5, $tx($inv['notes']));
        }

        // Mobile Money "Pay now" box with scan-to-dial QR codes
        if ($inv['status'] !== 'paid') self::momoBox($db, $pdf, $tx, $s, $inv, $sub + $tax, $money);

        // Footer
        $pdf->SetY(-30);
        $pdf->SetDrawColor(227, 232, 239);
        $pdf->Line(18, $pdf->GetY(), 192, $pdf->GetY());
        $pdf->Ln(3);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(99, 117, 139);
        $pdf->Cell(0, 5, $tx('Thank you for your business! Questions: ' . $s['contact_email']), 0, 1, 'C');
        return $pdf;
    }

    private static function momoBox(PDO $db, $pdf, $tx, array $s, array $inv, $total, $money) {
        $nets = [];
        foreach (['mtn' => 'MTN MoMo', 'airtel' => 'Airtel Money'] as $k => $label) {
            $ussd = Settings::momoUssd($db, $k, $total);
            if ($ussd !== '') $nets[] = [$label, preg_replace('/\D/', '', $s['momo_' . $k]), $ussd];
        }
        if (!$nets || $inv['currency'] !== 'RWF') return;

        $h = 46;
        if ($pdf->GetY() + $h + 12 > 297 - 34) $pdf->AddPage();
        $pdf->Ln(8);
        $y = $pdf->GetY();
        $pdf->SetFillColor(255, 248, 225);
        $pdf->SetDrawColor(255, 204, 0);
        $pdf->Rect(18, $y, 174, $h, 'DF');

        $pdf->SetXY(23, $y + 4);
        $pdf->SetTextColor(36, 54, 75);
        $pdf->SetFont('Helvetica', 'B', 12);
        $pdf->Cell(100, 6, 'Pay now with Mobile Money', 0, 2);
        $pdf->SetFont('Helvetica', '', 9.5);
        $lines = ['Amount: ' . $money($total) . '   Reference: ' . $inv['invoice_no']];
        foreach ($nets as [$label, $number]) $lines[] = $label . ': ' . $number . ($s['momo_name'] ? ' (' . $s['momo_name'] . ')' : '');
        $lines[] = 'Scan a code with your phone camera to dial the payment,';
        $lines[] = 'or dial *182# and send to the number above.';
        foreach ($lines as $l) { $pdf->SetX(23); $pdf->Cell(110, 5.2, $tx($l), 0, 2); }

        // QR codes on the right (one per network)
        $size = 34; $x = 192 - 4 - $size;
        foreach (array_reverse($nets) as [$label, , $ussd]) {
            Qr::toPdf($pdf, 'tel:' . str_replace('#', '%23', $ussd), $x, $y + 3, $size);
            $pdf->SetXY($x, $y + 3 + $size);
            $pdf->SetFont('Helvetica', 'B', 7.5);
            $pdf->Cell($size, 5, $tx($label), 0, 0, 'C');
            $x -= $size + 4;
        }
        $pdf->SetY($y + $h);
        $pdf->SetTextColor(36, 54, 75);
    }
}
