<?php
/**
 * LegalFlow - Invoice Viewer
 * 
 * Displays a generated invoice for a completed appointment.
 * Provides print button and download option.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireLawyerAuth();

$db = getDB();
$lawyerId = getCurrentLawyerId();

$appointmentId = (int)($_GET['id'] ?? 0);

if (!$appointmentId) {
    http_response_code(404);
    die('Invoice not found.');
}

// Fetch appointment
$stmt = $db->prepare("
    SELECT a.*, l.name, l.surname, l.hourly_rate
    FROM appointments a
    JOIN lawyers l ON a.lawyer_id = l.id
    WHERE a.id = ? AND a.lawyer_id = ? AND a.status = 'completed'
");
$stmt->execute([$appointmentId, $lawyerId]);
$appt = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$appt) {
    http_response_code(404);
    die('Invoice not found.');
}

// Generate invoice if not already generated
$invoiceNo = INVOICE_PREFIX . date('Ymd', strtotime($appt['appointment_date'])) . '-' . str_pad($appt['id'], 3, '0', STR_PAD_LEFT);
$invoiceDir = __DIR__ . '/../uploads/invoices';
$pdfPath = $invoiceDir . '/' . $invoiceNo . '.pdf';

if (!file_exists($pdfPath)) {
    $invoicePath = generateInvoicePDF($appt, $appt);
    if (empty($invoicePath)) {
        die('Failed to generate invoice.');
    }
}

$firmName    = getSetting('firm_name');
$firmAddress = getSetting('firm_address');
$firmPhone   = getSetting('firm_phone');
$firmEmail   = getSetting('firm_email');
$vatNumber   = getSetting('firm_vat_number');

$duration = (int)$appt['duration_minutes'];
$rate     = (float)($appt['hourly_rate'] ?: getSetting('default_hourly_rate'));
$total    = (float)$appt['total_fee'];
$date     = date(DISPLAY_DATE_FORMAT, strtotime($appt['created_at']));
$apptDate = date(DISPLAY_DATE_FORMAT, strtotime($appt['appointment_date']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?= $invoiceNo ?> - <?= APP_NAME ?></title>
    <style>
        body { font-family: 'Georgia', 'Times New Roman', serif; color: #1a1a2e; margin: 0; padding: 40px; }
        .invoice-box { max-width: 800px; margin: 0 auto; padding: 40px; border: 1px solid #e0e0e0; border-radius: 8px; }
        h1 { color: #0a2647; font-size: 28px; margin-bottom: 5px; }
        .firm-details { color: #666; font-size: 14px; margin-bottom: 30px; }
        .invoice-title { color: #0a2647; font-size: 24px; text-align: right; border-bottom: 3px solid #c9a84c; padding-bottom: 10px; margin-bottom: 30px; }
        .client-details { margin-bottom: 30px; }
        .client-details h3 { color: #0a2647; font-size: 16px; margin-bottom: 5px; }
        .client-details p { margin: 2px 0; color: #444; font-size: 14px; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th { background: #0a2647; color: white; padding: 12px 15px; text-align: left; font-size: 13px; }
        td { padding: 12px 15px; border-bottom: 1px solid #e0e0e0; font-size: 14px; }
        .total-row { font-size: 20px; font-weight: bold; text-align: right; margin-top: 20px; padding-top: 10px; border-top: 2px solid #0a2647; }
        .actions { margin-top: 30px; text-align: center; }
        .btn { display: inline-block; padding: 10px 25px; background: #0a2647; color: white; text-decoration: none; border-radius: 6px; font-family: sans-serif; font-size: 14px; margin: 0 5px; cursor: pointer; }
        .btn:hover { background: #1a3a6b; }
        .btn-print { background: #c9a84c; color: #0a2647; }
        .btn-print:hover { background: #dfc06a; }
        .footer { text-align: center; margin-top: 40px; font-size: 12px; color: #999; border-top: 1px solid #e0e0e0; padding-top: 15px; }
    </style>
</head>
<body>
    <div class="invoice-box">
        <h1><?= htmlspecialchars($firmName) ?></h1>
        <div class="firm-details">
            <?= nl2br(htmlspecialchars($firmAddress)) ?><br>
            Phone: <?= htmlspecialchars($firmPhone) ?><br>
            Email: <?= htmlspecialchars($firmEmail) ?>
            <?php if (!empty($vatNumber)): ?><br>VAT: <?= htmlspecialchars($vatNumber) ?><?php endif; ?>
        </div>

        <div class="invoice-title">INVOICE - <?= $invoiceNo ?></div>

        <div class="client-details">
            <h3>Bill To:</h3>
            <p><strong><?= htmlspecialchars($appt['client_name']) ?></strong></p>
            <p><?= htmlspecialchars($appt['client_email']) ?></p>
            <p><?= formatPhoneDisplay($appt['client_phone']) ?></p>
        </div>

        <table>
            <tr>
                <td style="width:50%;border:none;padding-left:0;"><strong>Invoice Date:</strong> <?= $date ?></td>
                <td style="width:50%;border:none;padding-right:0;"><strong>Appointment Date:</strong> <?= $apptDate ?></td>
            </tr>
            <tr>
                <td style="border:none;padding-left:0;" colspan="2"><strong>Case Type:</strong> <?= htmlspecialchars($appt['case_type']) ?></td>
            </tr>
        </table>

        <table>
            <thead>
                <tr>
                    <th>Description</th>
                    <th style="text-align:center;">Duration</th>
                    <th style="text-align:center;">Rate</th>
                    <th style="text-align:center;">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Legal consultation - <?= htmlspecialchars($appt['case_type']) ?></td>
                    <td style="text-align:center;"><?= $duration ?> min</td>
                    <td style="text-align:center;"><?= CURRENCY ?><?= number_format($rate, 2) ?></td>
                    <td style="text-align:center;"><?= CURRENCY ?><?= number_format($total, 2) ?></td>
                </tr>
            </tbody>
        </table>

        <div class="total-row">Total Due: <?= CURRENCY ?><?= number_format($total, 2) ?></div>

        <div class="actions">
            <button class="btn btn-print" onclick="window.print()">&#128424; Print Invoice</button>
            <a href="../download.php?file=<?= urlencode($appt['id']) ?>&appt=<?= $appt['id'] ?>&lawyer=<?= $lawyerId ?>" class="btn">&#128229; Download PDF</a>
        </div>

        <div class="footer">
            Generated by <?= APP_NAME ?> v<?= APP_VERSION ?> | Thank you for your business
        </div>
    </div>
</body>
</html>
