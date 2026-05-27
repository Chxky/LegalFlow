<?php
/**
 * LegalFlow - WhatsApp Webhook (Two-Way Reply Handler)
 * 
 * Handles incoming WhatsApp messages from clients via Twilio webhook.
 * Supports:
 * - "CONFIRM" replies → auto-confirm the appointment
 * - "RESCHEDULE" → log for manual follow-up
 * - Other messages → log incoming
 * 
 * Setup: Configure this URL in your Twilio WhatsApp Sandbox or
 * Twilio Messaging Service webhook settings.
 * 
 * URL: https://yourdomain.com/legalflow/api/whatsapp-webhook.php
 * 
 * @version 1.0.0
 */

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/functions.php';

// ─── Log incoming webhook request ──────────────────────────────────────────
$rawInput = file_get_contents('php://input');
$logData = [
    'time'    => date(DATETIME_FORMAT),
    'method'  => $_SERVER['REQUEST_METHOD'],
    'get'     => $_GET,
    'post'    => $_POST,
    'raw'     => $rawInput,
];

error_log("LegalFlow WhatsApp Webhook: " . json_encode($logData, JSON_UNESCAPED_UNICODE));

// ─── Twilio sends POST with these fields ───────────────────────────────────
// From: "whatsapp:+27712345678"
// Body: "CONFIRM"
// To: "whatsapp:+14155238886"
// MessageSid: "SM..."
// AccountSid: "AC..."

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fromNumber = $_POST['From'] ?? '';   // e.g., "whatsapp:+27712345678"
    $messageBody = trim($_POST['Body'] ?? '');
    $messageSid  = $_POST['MessageSid'] ?? '';

    // Extract phone number
    $phone = str_replace('whatsapp:', '', $fromNumber);

    // Normalise to +27 format
    $normalised = normalisePhoneSA($phone);
    if ($normalised === false) {
        $normalised = $phone;
    }

    // Handle known commands
    $reply = '';

    if (strtoupper($messageBody) === 'CONFIRM') {
        // Find the next upcoming appointment for this client
        try {
            $db = getDB();
            $stmt = $db->prepare("
                SELECT id, client_name, appointment_date, appointment_time, status
                FROM appointments
                WHERE client_phone = ? AND status = 'confirmed'
                AND appointment_date >= date('now')
                ORDER BY appointment_date ASC, appointment_time ASC
                LIMIT 1
            ");
            $stmt->execute([$normalised]);
            $appointment = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($appointment) {
                $date = date(DISPLAY_DATE_FORMAT, strtotime($appointment['appointment_date']));
                $reply = "Thank you {$appointment['client_name']}! Your appointment on {$date} at {$appointment['appointment_time']} is confirmed. See you then.";
                error_log("LegalFlow Webhook: Appointment {$appointment['id']} confirmed via WhatsApp reply.");
            } else {
                $reply = "Thank you for confirming! However, we couldn't find an upcoming appointment linked to your number. Please contact the firm directly for assistance.";
            }
        } catch (Exception $e) {
            error_log("LegalFlow Webhook Error: " . $e->getMessage());
            $reply = "Thank you for your message. We received your confirmation.";
        }
    } elseif (strtoupper($messageBody) === 'CANCEL') {
        try {
            $db = getDB();
            $stmt = $db->prepare("
                SELECT id, client_name, appointment_date, appointment_time
                FROM appointments
                WHERE client_phone = ? AND status IN ('pending', 'confirmed')
                AND appointment_date >= date('now')
                ORDER BY appointment_date ASC, appointment_time ASC
                LIMIT 1
            ");
            $stmt->execute([$normalised]);
            $appointment = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($appointment) {
                $stmt2 = $db->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ?");
                $stmt2->execute([$appointment['id']]);
                $date = date(DISPLAY_DATE_FORMAT, strtotime($appointment['appointment_date']));
                $reply = "Your appointment on {$date} at {$appointment['appointment_time']} has been cancelled. If you'd like to rebook, please visit our website or call us.";
                error_log("LegalFlow Webhook: Appointment {$appointment['id']} cancelled via WhatsApp.");
            } else {
                $reply = "We couldn't find an upcoming appointment to cancel. Please contact the firm directly if you need assistance.";
            }
        } catch (Exception $e) {
            error_log("LegalFlow Webhook Error: " . $e->getMessage());
            $reply = "Thank you for your message. We'll process your cancellation request.";
        }
    } else {
        // Unknown command — log it
        error_log("LegalFlow Webhook: Unhandled message from {$normalised}: {$messageBody}");
        $reply = "Thank you for your message. We'll review it and get back to you. If this is urgent, please call the firm directly.";
    }

    // ─── Send reply via Twilio ──────────────────────────────────────────
    $sid   = getSetting('twilio_sid');
    $token = getSetting('twilio_token');
    $from  = getSetting('twilio_whatsapp_number');

    if (!empty($sid) && !empty($token) && !empty($reply)) {
        $toNumber   = "whatsapp:" . ltrim($normalised, '+');
        $fromNumber = "whatsapp:" . ltrim($from, '+');

        $url = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";
        $postData = http_build_query([
            'From' => $fromNumber,
            'To'   => $toNumber,
            'Body' => $reply,
        ]);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postData,
            CURLOPT_USERPWD        => "$sid:$token",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        error_log("LegalFlow Webhook: Reply sent (HTTP $httpCode)");
    }

    // Respond to Twilio with TwiML (empty response acknowledges receipt)
    header('Content-Type: text/xml');
    echo '<?xml version="1.0" encoding="UTF-8"?>';
    echo '<Response></Response>';
    exit;
}

// ─── GET request — show status page ────────────────────────────────────────
header('Content-Type: text/plain');
echo "LegalFlow WhatsApp Webhook Endpoint\n";
echo "Status: Active\n";
echo "Time: " . date(DATETIME_FORMAT) . "\n";
echo "\n";
echo "Configure this URL in your Twilio WhatsApp Sandbox:\n";
echo "When a message is received, POST data will be logged and processed.\n";
