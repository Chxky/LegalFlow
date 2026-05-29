<?php
/**
 * LegalFlow - Data Anonymization (POPIA Compliance)
 * 
 * Anonymizes client data for appointments older than the configured
 * retention period (default: 6 years).
 * 
 * CRON SETUP (monthly):
 *   0 2 1 * * /usr/bin/php /home/youruser/public_html/legalflow/cron/anonymize_old_data.php
 * 
 * This script replaces client names, emails, and phone numbers with
 * anonymized values so the data is no longer personally identifiable.
 */

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/functions.php';

set_time_limit(0);

$isCLI = (php_sapi_name() === 'cli');

$startTime = microtime(true);
$db = getDB();

$retentionYears = (int) getSetting('data_retention_years', '6');
$cutoffDate = date(DATE_FORMAT, strtotime("-{$retentionYears} years"));

$log = [];
$log[] = "LegalFlow Data Anonymization Cron: Starting at " . date(DATETIME_FORMAT);
$log[] = "Retention period: {$retentionYears} years";
$log[] = "Anonymizing data older than: {$cutoffDate}";

try {
    // Find old appointments
    $stmt = $db->prepare("
        SELECT id, client_name, client_email, client_phone
        FROM appointments
        WHERE appointment_date < ?
          AND (client_name NOT LIKE 'Anonymized%') -- Skip already anonymized
        LIMIT 100
    ");
    $stmt->execute([$cutoffDate]);
    $oldAppointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $anonymized = 0;

    foreach ($oldAppointments as $appt) {
        $anonName  = 'Anonymized Client #' . $appt['id'];
        $anonEmail = 'anon-' . $appt['id'] . '@anonymized.legalflow';
        $anonPhone = '+27000000000';

        $stmt = $db->prepare("
            UPDATE appointments
            SET client_name = ?, client_email = ?, client_phone = ?, description = '[Anonymized]', lawyer_notes = ''
            WHERE id = ?
        ");
        $stmt->execute([$anonName, $anonEmail, $anonPhone, $appt['id']]);
        $anonymized++;
    }

    // Also anonymize documents linked to old appointments
    $stmt = $db->prepare("
        SELECT d.id, d.upload_path FROM documents d
        JOIN appointments a ON d.appointment_id = a.id
        WHERE a.appointment_date < ?
          AND d.client_email NOT LIKE '%@anonymized.legalflow'
        LIMIT 100
    ");
    $stmt->execute([$cutoffDate]);
    $oldDocs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $documentsDeleted = 0;

    foreach ($oldDocs as $doc) {
        // Delete the actual file from disk
        if (!empty($doc['upload_path']) && file_exists($doc['upload_path'])) {
            @unlink($doc['upload_path']);
            $documentsDeleted++;
        }
        // Remove the database record
        $stmt = $db->prepare("DELETE FROM documents WHERE id = ?");
        $stmt->execute([$doc['id']]);
    }

    $log[] = "Anonymized {$anonymized} old appointment record(s) and deleted {$documentsDeleted} document file(s).";

} catch (Exception $e) {
    $log[] = "ERROR: " . $e->getMessage();
    error_log("LegalFlow Anonymization Error: " . $e->getMessage());
}

$duration = round(microtime(true) - $startTime, 2);
$log[] = "Completed in {$duration}s.";

$logMessage = implode("\n", $log);
error_log($logMessage);

if ($isCLI) {
    echo $logMessage . "\n";
} else {
    echo nl2br($logMessage);
}
