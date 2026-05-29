<?php
/**
 * LegalFlow - Send Appointment Reminders (Cron Job)
 * 
 * Run daily at 8:00 AM via cron to send reminders for tomorrow's appointments.
 * 
 * CRON SETUP (cPanel):
 *   0 8 * * * /usr/bin/php /home/youruser/public_html/legalflow/cron/send_reminders.php
 * 
 * MANUAL TEST:
 *   Visit this URL in your browser or run: php cron/send_reminders.php
 * 
 * This script:
 * 1. Finds all confirmed appointments for tomorrow where reminder_sent = 0
 * 2. Sends WhatsApp reminder (or email fallback)
 * 3. Marks reminder_sent = 1
 */

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/functions.php';

set_time_limit(0);

// ─── CLI or web access ───────────────────────────────────────────────────
$isCLI = (php_sapi_name() === 'cli');
if (!$isCLI) {
    header('Content-Type: text/plain');
}

$startTime = microtime(true);
$db = getDB();

$tomorrow = date(DATE_FORMAT, strtotime('+1 day'));
$sent     = 0;
$errors   = 0;
$log      = [];

$log[] = "LegalFlow Reminder Cron: Starting at " . date(DATETIME_FORMAT);
$log[] = "Processing appointments for: $tomorrow";

// ─── Fetch appointments needing reminders ────────────────────────────────
$stmt = $db->prepare("
    SELECT a.*, l.name, l.surname, l.hourly_rate
    FROM appointments a
    JOIN lawyers l ON a.lawyer_id = l.id
    WHERE a.appointment_date = ?
      AND a.status = 'confirmed'
      AND a.reminder_sent = 0
");
$stmt->execute([$tomorrow]);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$log[] = "Found " . count($appointments) . " appointment(s) needing reminders.";

// ─── Send reminders ──────────────────────────────────────────────────────
foreach ($appointments as $appt) {
    $lawyer = [
        'name'    => $appt['name'],
        'surname' => $appt['surname'],
    ];

    $result = sendAppointmentReminder($appt, $lawyer);

    if ($result['success']) {
        // Mark as sent
        $stmt2 = $db->prepare("UPDATE appointments SET reminder_sent = 1 WHERE id = ?");
        $stmt2->execute([$appt['id']]);
        $sent++;

        $log[] = "  [OK] Appointment #{$appt['id']}: {$appt['client_name']} via {$result['method']}";
    } else {
        $errors++;
        $log[] = "  [FAIL] Appointment #{$appt['id']}: {$appt['client_name']} - " . ($result['error'] ?? 'Unknown error');
    }
}

// ─── Summary ─────────────────────────────────────────────────────────────
$duration = round(microtime(true) - $startTime, 2);
$log[] = "Completed in {$duration}s. Sent: $sent, Errors: $errors";

// Log results
$logMessage = implode("\n", $log);
error_log($logMessage);

// Output
if ($isCLI) {
    echo $logMessage . "\n";
} else {
    echo nl2br($logMessage) . "\n";
    echo "\n\nReminder cron completed. $sent sent, $errors errors.";
}
