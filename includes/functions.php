<?php
/**
 * Record an audit log entry.
 *
 * @param int $lawyerId   ID of the lawyer performing the action
 * @param string $action  Short action name (e.g., 'login', 'send_whatsapp')
 * @param string $description Detailed description of what happened
 */
function logAudit(int $lawyerId, string $action, string $description): void {
    try {
        $db = getDB();
        $stmt = $db->prepare('INSERT INTO audit_log (lawyer_id, action, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)');
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $stmt->execute([$lawyerId, $action, $description, $ip, $ua]);
    } catch (Exception $e) {
        error_log('Audit logging failed: ' . $e->getMessage());
    }
}

function safeTruncate(string $text, int $maxLength): string {
    if (extension_loaded('mbstring')) {
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }
        return mb_substr($text, 0, $maxLength);
    } else {
        if (strlen($text) <= $maxLength) {
            return $text;
        }
        return substr($text, 0, $maxLength);
    }
}

function normalisePhoneSA(string $phone): string|false {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($phone) === 0) return false;
    if (strlen($phone) === 9 && preg_match('/^[0-9]{9}$/', $phone)) {
        return '+27' . $phone;
    }
    if (strlen($phone) === 10 && str_starts_with($phone, '0')) {
        return '+27' . substr($phone, 1);
    }
    if (strlen($phone) === 11 && str_starts_with($phone, '27')) {
        return '+' . $phone;
    }
    if (strlen($phone) === 12 && str_starts_with($phone, '27')) {
        return '+' . $phone;
    }
    if (str_starts_with($phone, '+')) {
        return $phone;
    }
    return false;
}

function formatPhoneDisplay(string $phone): string {
    $cleaned = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($cleaned) === 11 && str_starts_with($cleaned, '27')) {
        $code = substr($cleaned, 0, 2);
        $area = substr($cleaned, 2, 2);
        $first = substr($cleaned, 4, 3);
        $last = substr($cleaned, 7, 4);
        return "+$code $area $first $last";
    }
    if (strlen($cleaned) === 12 && str_starts_with($cleaned, '27')) {
        $code = substr($cleaned, 0, 2);
        $area = substr($cleaned, 2, 3);
        $first = substr($cleaned, 5, 3);
        $last = substr($cleaned, 8, 4);
        return "+$code $area $first $last";
    }
    return $phone;
}

function waMeLink(string $phone, ?string $text = null): string {
    $cleaned = preg_replace('/[^0-9]/', '', $phone);
    $url = WHATSAPP_BASE_URL . $cleaned;
    if ($text !== null && $text !== '') {
        $url .= '?text=' . urlencode($text);
    }
    return $url;
}

function daysUntilAppointment(string $date): int {
    $appointmentDate = new DateTime($date);
    $today = new DateTime('today');
    $interval = $today->diff($appointmentDate);
    return (int)$interval->format('%r%a');
}

function getAvailableSlots(int $lawyerId, string $date): array {
    $db = getDB();
    $dayOfWeek = (int)date('N', strtotime($date));

    $stmt = $db->prepare("
        SELECT start_time, end_time, slot_interval_minutes
        FROM availability
        WHERE lawyer_id = ? AND day_of_week = ? AND is_available = 1
    ");
    $stmt->execute([$lawyerId, $dayOfWeek]);
    $availability = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($availability)) {
        return [];
    }

    $stmt = $db->prepare("
        SELECT appointment_time, duration_minutes
        FROM appointments
        WHERE lawyer_id = ? AND appointment_date = ? AND status NOT IN ('cancelled')
    ");
    $stmt->execute([$lawyerId, $date]);
    $booked = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    $slots = [];
    foreach ($availability as $avail) {
        $start = strtotime($avail['start_time']);
        $end = strtotime($avail['end_time']);
        $interval = (int)($avail['slot_interval_minutes'] ?? 60);

        while ($start < $end) {
            $time = date('H:i', $start);
            if (!isset($booked[$time])) {
                $slots[] = $time;
            }
            $start = strtotime("+{$interval} minutes", $start);
        }
    }

    return $slots;
}

function handleFileUpload(array $file, string $clientEmail): array {
    $allowedTypes = unserialize(ALLOWED_FILE_TYPES);
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowedTypes, true)) {
        return ['success' => false, 'error' => 'File type not allowed.'];
    }

    if ($file['size'] > MAX_FILE_SIZE) {
        return ['success' => false, 'error' => 'File exceeds maximum size of 10MB.'];
    }

    if (EXT_FILEINFO) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        $validMimes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/jpeg', 'image/png'];
        if (!in_array($mime, $validMimes, true)) {
            return ['success' => false, 'error' => 'Invalid file content.'];
        }
    }

    $uploadDir = __DIR__ . '/../uploads';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $ext;
    $uploadPath = $uploadDir . '/' . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
        return ['success' => false, 'error' => 'Failed to save file.'];
    }

    return [
        'success' => true,
        'file_name' => $fileName,
        'original_name' => $file['name'],
        'upload_path' => $uploadPath,
    ];
}

function sendAppointmentReminder(array $appt, array $lawyer): array {
    $phone = $appt['client_phone'];
    $name = $appt['client_name'];
    $date = date(DISPLAY_DATE_FORMAT, strtotime($appt['appointment_date']));
    $time = $appt['appointment_time'];
    $lawyerName = ($lawyer['name'] ?? '') . ' ' . ($lawyer['surname'] ?? '');

    $message = "LegalFlow Reminder: Hi {$name}, this is a reminder of your consultation with {$lawyerName} on {$date} at {$time}. Please arrive 10 minutes early. To confirm, reply CONFIRM. To cancel, reply CANCEL.";

    $sent = sendWhatsApp($phone, $message);
    if ($sent) {
        return ['success' => true, 'method' => 'whatsapp'];
    }

    $emailSent = sendEmail($appt['client_email'], 'Appointment Reminder', $message);
    if ($emailSent) {
        return ['success' => true, 'method' => 'email'];
    }

    return ['success' => false, 'error' => 'No notification method available.'];
}

function sendAppointmentConfirmation(array $appt, array $lawyer): void {
    $phone = $appt['client_phone'];
    $name = $appt['client_name'];
    $date = date(DISPLAY_DATE_FORMAT, strtotime($appt['appointment_date']));
    $time = $appt['appointment_time'];
    $lawyerName = ($lawyer['name'] ?? '') . ' ' . ($lawyer['surname'] ?? '');

    $message = "LegalFlow: Hi {$name}, your consultation with {$lawyerName} on {$date} at {$time} has been confirmed. See you then! Reply CANCEL to cancel.";
    sendWhatsApp($phone, $message);
    sendEmail($appt['client_email'], 'Appointment Confirmed', $message);
}

function generateInvoicePDF(array $appt, array $lawyer): string {
    $invoiceDir = __DIR__ . '/../uploads/invoices';
    if (!is_dir($invoiceDir)) {
        mkdir($invoiceDir, 0755, true);
    }

    $invoiceNo = INVOICE_PREFIX . date('Ymd', strtotime($appt['appointment_date'])) . '-' . str_pad($appt['id'], 3, '0', STR_PAD_LEFT);
    $pdfPath = $invoiceDir . '/' . $invoiceNo . '.pdf';

    $firmName = getSetting('firm_name');
    $firmAddress = getSetting('firm_address');
    $firmPhone = getSetting('firm_phone');
    $firmEmail = getSetting('firm_email');

    $html = "
    <html><head><meta charset='utf-8'>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; color: #1a1a2e; padding: 40px; }
        h1 { color: #0a2647; font-size: 28px; margin-bottom: 5px; }
        .firm-details { color: #666; font-size: 14px; margin-bottom: 30px; }
        .invoice-title { color: #0a2647; font-size: 24px; text-align: right; border-bottom: 3px solid #c9a84c; padding-bottom: 10px; margin-bottom: 30px; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th { background: #0a2647; color: white; padding: 12px; text-align: left; }
        td { padding: 12px; border-bottom: 1px solid #e0e0e0; }
        .total { font-size: 20px; font-weight: bold; text-align: right; margin-top: 20px; }
    </style></head><body>
    <h1>" . htmlspecialchars($firmName) . "</h1>
    <div class='firm-details'>" . nl2br(htmlspecialchars($firmAddress)) . "<br>Phone: " . htmlspecialchars($firmPhone) . "<br>Email: " . htmlspecialchars($firmEmail) . "</div>
    <div class='invoice-title'>INVOICE - {$invoiceNo}</div>
    <p><strong>Client:</strong> " . htmlspecialchars($appt['client_name']) . "<br>
    <strong>Email:</strong> " . htmlspecialchars($appt['client_email']) . "<br>
    <strong>Date:</strong> " . date(DISPLAY_DATE_FORMAT, strtotime($appt['appointment_date'])) . "</p>
    <table><tr><th>Description</th><th>Duration</th><th>Rate</th><th>Amount</th></tr>
    <tr><td>Legal consultation</td><td>" . (int)($appt['duration_minutes'] ?? 0) . " min</td>
    <td>" . CURRENCY . number_format((float)($lawyer['hourly_rate'] ?? getSetting('default_hourly_rate')), 2) . "</td>
    <td>" . CURRENCY . number_format((float)($appt['total_fee'] ?? 0), 2) . "</td></tr></table>
    <div class='total'>Total Due: " . CURRENCY . number_format((float)($appt['total_fee'] ?? 0), 2) . "</div>
    </body></html>";

    if (class_exists('\\FPDF')) {
        try {
            $pdf = new \FPDF();
            $pdf->AddPage();
            $pdf->WriteHTML($html);
            $pdf->Output('F', $pdfPath);
            if (file_exists($pdfPath)) {
                return $pdfPath;
            }
        } catch (Exception $e) {
            error_log("LegalFlow PDF generation failed: " . $e->getMessage());
        }
    }

    $htmlPath = $invoiceDir . '/' . $invoiceNo . '.html';
    file_put_contents($htmlPath, $html);
    return $htmlPath;
}

function sendInvoiceNotification(string $phone, string $name, string $url): void {
    $message = "LegalFlow: Hi {$name}, your invoice is ready. View it here: {$url}";
    sendWhatsApp($phone, $message);
    sendEmail('', 'Invoice Ready', $message);
}

function sendWhatsApp(string $phone, string $message): bool {
    $sid = getSetting('twilio_sid');
    $token = getSetting('twilio_token');
    $from = getSetting('twilio_whatsapp_number');

    if (!empty($sid) && !empty($token) && !empty($from) && !empty($phone) && EXT_CURL) {
        $toNumber = "whatsapp:" . ltrim($phone, '+');
        $fromNumber = "whatsapp:" . ltrim($from, '+');
        $url = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";
        $postData = http_build_query(['From' => $fromNumber, 'To' => $toNumber, 'Body' => $message]);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postData,
            CURLOPT_USERPWD => "{$sid}:{$token}",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $httpCode >= 200 && $httpCode < 300;
    }

    return false;
}

function sendEmail(string $to, string $subject, string $body): bool {
    if (empty($to)) {
        return false;
    }

    $host = getSetting('smtp_host');
    $port = getSetting('smtp_port');
    $username = getSetting('smtp_username');
    $password = getSetting('smtp_password');
    $encryption = getSetting('smtp_encryption');

    if (!empty($host) && !empty($username) && !empty($password) && class_exists('\\PHPMailer\\PHPMailer\\PHPMailer')) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->Port = (int)$port;
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
            $mail->SMTPSecure = $encryption;
            $mail->setFrom($username, getSetting('firm_name'));
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("LegalFlow SMTP Error: " . $e->getMessage());
            return false;
        }
    }

    $headers = 'From: ' . getSetting('firm_email') . "\r\n" . 'Content-Type: text/plain; charset=utf-8';
    return mail($to, $subject, $body, $headers);
}
?>
