<?php
ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
requireLawyerAuth();

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="audit_logs_' . date('Ymd_His') . '.csv"');

$output = fopen('php://output', 'w');
if ($output === false) {
    die('Failed to open output stream');
}

// CSV column headers
$headers = ['Timestamp', 'Action', 'Description', 'IP Address', 'User Agent'];
fputcsv($output, $headers);

$db = getDB();
$stmt = $db->query('SELECT created_at, action, description, ip_address, user_agent FROM audit_log ORDER BY created_at DESC');
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    // Ensure proper formatting for CSV
    $csvRow = [
        $row['created_at'],
        $row['action'],
        $row['description'],
        $row['ip_address'],
        $row['user_agent']
    ];
    fputcsv($output, $csvRow);
}

fclose($output);
?>
