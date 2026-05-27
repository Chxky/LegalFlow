<?php
/**
 * LegalFlow - POPIA Data Export
 * 
 * Endpoint for clients to request their data under POPIA's right of access.
 * Returns JSON of all appointments and documents for a given client email.
 * 
 * Usage: api/export.php?email=client@example.com
 */

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$email = trim($_GET['email'] ?? '');

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please provide a valid email address.',
    ]);
    exit;
}

try {
    $db = getDB();

    // Fetch all appointments for this client
    $stmt = $db->prepare("
        SELECT a.id, a.client_name, a.client_email, a.client_phone, a.appointment_date,
               a.appointment_time, a.case_type, a.urgency, a.description, a.status,
               a.duration_minutes, a.total_fee, a.created_at, a.lawyer_notes,
               l.name as lawyer_name, l.surname as lawyer_surname
        FROM appointments a
        JOIN lawyers l ON a.lawyer_id = l.id
        WHERE a.client_email = ?
        ORDER BY a.created_at DESC
    ");
    $stmt->execute([$email]);
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Fetch all documents for this client
    $stmt = $db->prepare("
        SELECT id, appointment_id, file_name, original_name, uploaded_at
        FROM documents
        WHERE client_email = ?
        ORDER BY uploaded_at DESC
    ");
    $stmt->execute([$email]);
    $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Firm information
    $firmName = getSetting('firm_name');
    $firmEmail = getSetting('firm_email');
    $firmPhone = getSetting('firm_phone');

    echo json_encode([
        'success'       => true,
        'export_date'   => date(DATETIME_FORMAT),
        'firm_name'     => $firmName,
        'firm_email'    => $firmEmail,
        'firm_phone'    => $firmPhone,
        'client_email'  => $email,
        'appointments'  => $appointments,
        'documents'     => $documents,
        'total_records' => count($appointments) + count($documents),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    error_log("LegalFlow Export Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'An error occurred while exporting data.',
    ]);
}
