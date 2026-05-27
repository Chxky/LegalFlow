<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
requireLawyerAuth(); // ensure logged in lawyer

// Expect POST with client_phone and message_body
$clientPhone = $_POST['client_phone'] ?? '';
$messageBody = trim($_POST['message_body'] ?? '');
if (empty($clientPhone) || empty($messageBody)) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing client_phone or message_body']);
    exit;
}

// Normalise phone number (SA format)
$normalised = normalisePhoneSA($clientPhone);
if ($normalised === false) {
    $normalised = $clientPhone;
}

// Store outbound message in DB
try {
    $db = getDB();
    $stmt = $db->prepare("INSERT INTO whatsapp_messages (lawyer_id, client_phone, direction, message_body, status, sent_at) VALUES (?, ?, 'outbound', ?, 'sent', datetime('now'))");
    $stmt->execute([$_SESSION['lawyer_id'], $normalised, $messageBody]);
    $messageId = $db->lastInsertId();
    // Log audit
    logAudit($_SESSION['lawyer_id'], 'send_whatsapp', "Sent WhatsApp message to {$normalised}, ID {$messageId}");
} catch (Exception $e) {
    error_log('Failed to record WhatsApp message: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
    exit;
}

// Send via Twilio if credentials are set
$sid   = getSetting('twilio_sid');
$token = getSetting('twilio_token');
$from  = getSetting('twilio_whatsapp_number');
if (!empty($sid) && !empty($token) && !empty($from)) {
    $toNumber   = "whatsapp:" . ltrim($normalised, '+');
    $fromNumber = "whatsapp:" . ltrim($from, '+');
    $url = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";
    $postData = http_build_query([
        'From' => $fromNumber,
        'To'   => $toNumber,
        'Body' => $messageBody,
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
    if ($httpCode >= 200 && $httpCode < 300) {
        echo json_encode(['success' => true, 'message_id' => $messageId]);
    } else {
        error_log('Twilio send error: HTTP ' . $httpCode . ' Response: ' . $response);
        http_response_code(502);
        echo json_encode(['error' => 'Failed to send via Twilio']);
    }
} else {
    // Twilio not configured – just acknowledge storage
    echo json_encode(['success' => true, 'note' => 'Message stored, Twilio not configured', 'message_id' => $messageId]);
}
?>
