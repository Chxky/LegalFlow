<?php
/**
 * LegalFlow - Secure File Download
 * 
 * Serves uploaded documents and invoices securely.
 * Permission checks ensure only the assigned lawyer or the client can access files.
 * Files are stored outside webroot (uploads/.htaccess denies all).
 * 
 * Usage:
 *   download.php?file=ID&appt=APPOINTMENT_ID&lawyer=LAWYER_ID  (lawyer access)
 *   download.php?file=ID&appt=APPOINTMENT_ID&email=CLIENT_EMAIL (client access)
 */

define('LEGALFLOW', true);
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/constants.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$db = getDB();

$fileId    = (int)($_GET['file'] ?? 0);
$apptId    = (int)($_GET['appt'] ?? 0);
$lawyerId  = (int)($_GET['lawyer'] ?? 0);
$clientEmail = trim($_GET['email'] ?? '');

// Also check session-based auth
$sessionLawyerId = getCurrentLawyerId();

if ($fileId <= 0 || $apptId <= 0) {
    http_response_code(400);
    exit('Invalid request.');
}

try {
    // Fetch document record
    $stmt = $db->prepare("
        SELECT d.*, a.lawyer_id, a.client_email as appt_client_email
        FROM documents d
        JOIN appointments a ON d.appointment_id = a.id
        WHERE d.id = ? AND a.id = ?
    ");
    $stmt->execute([$fileId, $apptId]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$doc) {
        http_response_code(404);
        exit('Document not found.');
    }

    // Check permissions
    $isLawyer = false;
    $isClient = false;

    // Check if a lawyer is accessing (via session or URL param)
    if ($sessionLawyerId !== null && (int)$sessionLawyerId === (int)$doc['lawyer_id']) {
        $isLawyer = true;
    } elseif ($lawyerId > 0 && (int)$lawyerId === (int)$doc['lawyer_id']) {
        $isLawyer = true;
    }

    // Check if the client is accessing
    if (!empty($clientEmail) && strtolower($clientEmail) === strtolower($doc['appt_client_email'])) {
        $isClient = true;
    }

    if (!$isLawyer && !$isClient) {
        http_response_code(403);
        exit('Access denied. You do not have permission to view this file.');
    }

    // Check if file exists
    if (!file_exists($doc['upload_path'])) {
        http_response_code(404);
        exit('File not found on server.');
    }

    // Serve the file
    $mimeTypes = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
    ];

    $ext = strtolower(pathinfo($doc['original_name'], PATHINFO_EXTENSION));
    $mime = $mimeTypes[$ext] ?? 'application/octet-stream';

    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . ($isClient ? 'inline' : 'attachment') . '; filename="' . basename($doc['original_name']) . '"');
    header('Content-Length: ' . filesize($doc['upload_path']));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');

    readfile($doc['upload_path']);
    exit;

} catch (Exception $e) {
    error_log("LegalFlow Download Error: " . $e->getMessage());
    http_response_code(500);
    exit('An error occurred while processing your download.');
}
