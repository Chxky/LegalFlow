<?php
/**
 * LegalFlow - REST API Endpoints
 * 
 * Provides JSON API endpoints for:
 * - Booking appointments
 * - Fetching available slots
 * - Updating appointment status
 * - Sending reminders
 * - Uploading documents
 * 
 * All responses are JSON. Authentication via session or API key.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$db = getDB();
$action = $_REQUEST['action'] ?? '';

try {
    switch ($action) {
        // ─── Fetch Available Slots ───────────────────────────────────────
        case 'slots':
            $lawyerId = (int)($_GET['lawyer_id'] ?? 0);
            $date     = $_GET['date'] ?? '';

            if ($lawyerId <= 0 || empty($date)) {
                throw new Exception('Missing required parameters: lawyer_id, date');
            }

            $slots = getAvailableSlots($lawyerId, $date);

            echo json_encode([
                'success' => true,
                'slots'   => $slots,
                'date'    => $date,
            ]);
            break;

        // ─── Book Appointment ───────────────────────────────────────────
        case 'book':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('POST method required.');
            }
            if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
                throw new Exception('Invalid CSRF token.');
            }

            // Validate required fields
            $required = ['lawyer_id', 'client_name', 'client_email', 'client_phone', 'appointment_date', 'appointment_time', 'case_type'];
            foreach ($required as $field) {
                if (empty($_POST[$field])) {
                    throw new Exception("Missing required field: $field");
                }
            }

            // Validate SA phone number
            $phone = normalisePhoneSA($_POST['client_phone']);
            if ($phone === false) {
                throw new Exception('Invalid South African phone number.');
            }

            // Validate slot availability
            $availableSlots = getAvailableSlots((int)$_POST['lawyer_id'], $_POST['appointment_date']);
            if (!in_array($_POST['appointment_time'], $availableSlots)) {
                throw new Exception('Selected time slot is no longer available.');
            }

            $db->beginTransaction();

            // Insert appointment
            $stmt = $db->prepare("
                INSERT INTO appointments (lawyer_id, client_name, client_email, client_phone, appointment_date, appointment_time, case_type, urgency, description, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            $stmt->execute([
                (int)$_POST['lawyer_id'],
                trim($_POST['client_name']),
                trim($_POST['client_email']),
                $phone,
                $_POST['appointment_date'],
                $_POST['appointment_time'],
                $_POST['case_type'],
                $_POST['urgency'] ?? 'Medium',
                trim($_POST['description'] ?? ''),
            ]);

            $appointmentId = $db->lastInsertId();

            // Handle file uploads
            if (!empty($_FILES['documents'])) {
                $files = $_FILES['documents'];
                $fileCount = count($files['name']);

                for ($i = 0; $i < min($fileCount, MAX_FILES_PER_BOOKING); $i++) {
                    if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;

                    $file = [
                        'name'     => $files['name'][$i],
                        'type'     => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error'    => $files['error'][$i],
                        'size'     => $files['size'][$i],
                    ];

                    $uploadResult = handleFileUpload($file, trim($_POST['client_email']));
                    if ($uploadResult['success']) {
                        $stmt = $db->prepare("INSERT INTO documents (appointment_id, client_email, file_name, original_name, upload_path) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$appointmentId, trim($_POST['client_email']), $uploadResult['file_name'], $uploadResult['original_name'], $uploadResult['upload_path']]);
                    }
                }
            }

            $db->commit();

            echo json_encode([
                'success'        => true,
                'message'        => 'Booking created successfully.',
                'appointment_id' => $appointmentId,
            ]);
            break;

        // ─── Update Appointment Status ──────────────────────────────────
        case 'update_status':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('POST method required.');
            }
            if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
                throw new Exception('Invalid CSRF token.');
            }

            $appointmentId = (int)($_POST['appointment_id'] ?? 0);
            $status = $_POST['status'] ?? '';
            $validStatuses = ['pending', 'confirmed', 'completed', 'cancelled'];

            if (!in_array($status, $validStatuses)) {
                throw new Exception('Invalid status.');
            }

            $stmt = $db->prepare("UPDATE appointments SET status = ? WHERE id = ?");
            $stmt->execute([$status, $appointmentId]);

            if ($stmt->rowCount() === 0) {
                throw new Exception('Appointment not found.');
            }

            echo json_encode([
                'success' => true,
                'message' => 'Status updated to ' . $status,
            ]);
            break;

        // ─── Send Reminder ──────────────────────────────────────────────
        case 'send_reminder':
            $appointmentId = (int)($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);

            $stmt = $db->prepare("
                SELECT a.*, l.name, l.surname FROM appointments a
                JOIN lawyers l ON a.lawyer_id = l.id
                WHERE a.id = ?
            ");
            $stmt->execute([$appointmentId]);
            $appt = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$appt) {
                throw new Exception('Appointment not found.');
            }

            $lawyer = [
                'name'    => $appt['name'],
                'surname' => $appt['surname'],
            ];

            $result = sendAppointmentReminder($appt, $lawyer);

            if ($result['success']) {
                $stmt = $db->prepare("UPDATE appointments SET reminder_sent = 1 WHERE id = ?");
                $stmt->execute([$appointmentId]);
            }

            echo json_encode([
                'success' => $result['success'],
                'method'  => $result['method'] ?? 'unknown',
                'message' => $result['success'] ? 'Reminder sent.' : 'Failed to send reminder.',
            ]);
            break;

        // ─── Health Check ───────────────────────────────────────────────
        case 'health':
            echo json_encode([
                'success' => true,
                'app'     => APP_NAME,
                'version' => APP_VERSION,
                'time'    => date(DATETIME_FORMAT),
            ]);
            break;

        default:
            throw new Exception('Unknown action. Valid actions: slots, book, update_status, send_reminder, health');
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
    ]);
    error_log("LegalFlow API Error: " . $e->getMessage());
}
