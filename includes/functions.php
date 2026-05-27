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
    if (mb_strlen($text) <= $maxLength) {
        return $text;
    }
    return mb_substr($text, 0, $maxLength);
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
?>
