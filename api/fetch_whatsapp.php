<?php
require_once __DIR__ . '/../includes/functions.php';
requireLawyerAuth();

$phone = $_GET['phone'] ?? '';
if (empty($phone)) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing phone parameter']);
    exit;
}

// Normalise phone number format (assume SA numbers)
$normalised = normalisePhoneSA($phone);
if ($normalised === false) {
    $normalised = $phone;
}

$db = getDB();
$stmt = $db->prepare("SELECT id, direction, message_body, sent_at FROM whatsapp_messages WHERE lawyer_id = ? AND client_phone = ? ORDER BY sent_at ASC");
$stmt->execute([$_SESSION['lawyer_id'], $normalised]);
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: application/json');
echo json_encode($messages);
?>
