<?php
ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
requireLawyerAuth();

// CSV download headers
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="ledger_' . date('Ymd_His') . '.csv"');

$output = fopen('php://output', 'w');
if ($output === false) {
    die('Failed to open output stream');
}

// Column headers
$headers = ['Invoice No', 'Date', 'Client', 'Case Type', 'Hours', 'Rate', 'Total'];
fputcsv($output, $headers);

$db = getDB();
$stmt = $db->query('SELECT id, appointment_date, client_name, case_type, duration_minutes, hourly_rate, total_fee FROM appointments WHERE total_fee IS NOT NULL ORDER BY appointment_date DESC');
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $hours = $row['duration_minutes'] ? $row['duration_minutes'] / 60 : '';
    $rate = $row['hourly_rate'] ?: getSetting('default_hourly_rate');
    $csvRow = [
        $row['id'],
        $row['appointment_date'],
        $row['client_name'],
        $row['case_type'],
        $hours,
        $rate,
        $row['total_fee']
    ];
    fputcsv($output, $csvRow);
}

fclose($output);
?>
