<?php
/**
 * LegalFlow - Lawyer Dashboard
 * 
 * Main interface for lawyers after login.
 * Shows today's appointments, summary cards, appointment management.
 * Actions: confirm, complete (with duration/fee), cancel, add notes, send reminders.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireLawyerAuth();

$db = getDB();
$lawyerId = getCurrentLawyerId();
$lawyerName = getCurrentLawyerName();
$firmName = getSetting('firm_name');
$today = date(DATE_FORMAT);

// Get lawyer details
$stmt = $db->prepare("SELECT * FROM lawyers WHERE id = ?");
$stmt->execute([$lawyerId]);
$lawyer = $stmt->fetch(PDO::FETCH_ASSOC);

$message = '';
$messageType = '';

// ─── Handle Actions ───────────────────────────────────────────────────────
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $appointmentId = (int)($_POST['appointment_id'] ?? 0);

        // Verify CSRF token
        if (isset($_POST['csrf_token']) && !verifyCsrfToken($_POST['csrf_token'])) {
            $message = 'Security token expired. Please try again.';
            $messageType = 'error';
        } else {
            switch ($_POST['action']) {
                // ── Confirm Appointment ────────────────────────────────────
                case 'confirm':
                    $stmt = $db->prepare("
                        UPDATE appointments SET status = 'confirmed'
                        WHERE id = ? AND lawyer_id = ? AND status = 'pending'
                    ");
                    $stmt->execute([$appointmentId, $lawyerId]);

                    if ($stmt->rowCount() > 0) {
                        // Send confirmation to client
                        $stmt2 = $db->prepare("
                            SELECT a.*, l.name, l.surname FROM appointments a
                            JOIN lawyers l ON a.lawyer_id = l.id
                            WHERE a.id = ?
                        ");
                        $stmt2->execute([$appointmentId]);
                        $appt = $stmt2->fetch(PDO::FETCH_ASSOC);
                        sendAppointmentConfirmation($appt, $lawyer);

                        $message = 'Appointment confirmed and client notified.';
                        $messageType = 'success';
                    } else {
                        $message = 'Appointment could not be confirmed. It may have been updated already.';
                        $messageType = 'error';
                    }
                    break;

                // ── Complete Appointment ───────────────────────────────────
                case 'complete':
                    $duration = (int)($_POST['duration_minutes'] ?? 0);
                    if ($duration < 5 || $duration > 480) {
                        $message = 'Duration must be between 5 minutes and 8 hours.';
                        $messageType = 'error';
                        break;
                    }

                    $rate = (float)($lawyer['hourly_rate'] ?: getSetting('default_hourly_rate', '1500'));
                    $totalFee = round(($duration / 60) * $rate, 2);

                    $stmt = $db->prepare("
                        UPDATE appointments
                        SET status = 'completed', duration_minutes = ?, total_fee = ?, invoice_sent = 0
                        WHERE id = ? AND lawyer_id = ? AND status IN ('confirmed', 'pending')
                    ");
                    $stmt->execute([$duration, $totalFee, $appointmentId, $lawyerId]);

                    if ($stmt->rowCount() > 0) {
                        // Generate invoice
                        $stmt2 = $db->prepare("
                            SELECT a.*, l.name, l.surname FROM appointments a
                            JOIN lawyers l ON a.lawyer_id = l.id
                            WHERE a.id = ?
                        ");
                        $stmt2->execute([$appointmentId]);
                        $appt = $stmt2->fetch(PDO::FETCH_ASSOC);
                        $appt['total_fee'] = $totalFee;
                        $appt['duration_minutes'] = $duration;

                        $invoicePath = generateInvoicePDF($appt, $lawyer);

                        if (!empty($invoicePath)) {
                            // Mark invoice as sent
                            $stmt3 = $db->prepare("UPDATE appointments SET invoice_sent = 1 WHERE id = ?");
                            $stmt3->execute([$appointmentId]);

                            // Send invoice notification
                            $firmUrl = getSetting('app_url', '');
                            $invoiceUrl = rtrim($firmUrl, '/') . '/download.php?file=' . urlencode(basename($invoicePath)) . '&appt=' . $appointmentId;

                            sendInvoiceNotification($appt['client_phone'], $appt['client_name'], $invoiceUrl);

                            $message = "Appointment completed! Fee: R" . number_format($totalFee, 2) . " (${duration}min @ R" . number_format($rate, 2) . "/hr). Invoice generated and sent.";
                        } else {
                            $message = "Appointment completed! Fee: R" . number_format($totalFee, 2) . " (PDF library not available - invoice saved as HTML).";
                        }
                        $messageType = 'success';
                    } else {
                        $message = 'Appointment could not be completed. Please try again.';
                        $messageType = 'error';
                    }
                    break;

                // ── Cancel Appointment ─────────────────────────────────────
                case 'cancel':
                    $stmt = $db->prepare("
                        UPDATE appointments SET status = 'cancelled'
                        WHERE id = ? AND lawyer_id = ? AND status NOT IN ('completed', 'cancelled')
                    ");
                    $stmt->execute([$appointmentId, $lawyerId]);

                    $message = 'Appointment cancelled.';
                    $messageType = 'success';
                    break;

                // ── Save Notes ─────────────────────────────────────────────
                case 'save_notes':
                    $notes = trim($_POST['lawyer_notes'] ?? '');
                    $stmt = $db->prepare("
                        UPDATE appointments SET lawyer_notes = ?
                        WHERE id = ? AND lawyer_id = ?
                    ");
                    $stmt->execute([$notes, $appointmentId, $lawyerId]);
                    $message = 'Notes saved.';
                    $messageType = 'success';
                    break;

                // ── Send Reminder ──────────────────────────────────────────
                case 'send_reminder':
                    $stmt = $db->prepare("
                        SELECT a.*, l.name, l.surname FROM appointments a
                        JOIN lawyers l ON a.lawyer_id = l.id
                        WHERE a.id = ? AND a.lawyer_id = ?
                    ");
                    $stmt->execute([$appointmentId, $lawyerId]);
                    $appt = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($appt) {
                        $result = sendAppointmentReminder($appt, $lawyer);
                        if ($result['success']) {
                            $stmt2 = $db->prepare("UPDATE appointments SET reminder_sent = 1 WHERE id = ?");
                            $stmt2->execute([$appointmentId]);
                            $message = 'Reminder sent via ' . $result['method'] . '.';
                        } else {
                            $message = 'Failed to send reminder.';
                        }
                        $messageType = $result['success'] ? 'success' : 'error';
                    }
                    break;
            }
        }
    }
} catch (Exception $e) {
    error_log("LegalFlow Dashboard Error: " . $e->getMessage());
    $message = 'An error occurred. Please try again.';
    $messageType = 'error';
}

// ─── Fetch Statistics ─────────────────────────────────────────────────────
$stmt = $db->prepare("SELECT COUNT(*) FROM appointments WHERE lawyer_id = ? AND appointment_date = ? AND status NOT IN ('cancelled')");
$stmt->execute([$lawyerId, $today]);
$todayCount = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM appointments WHERE lawyer_id = ? AND status = 'pending'");
$stmt->execute([$lawyerId]);
$pendingCount = (int)$stmt->fetchColumn();

$stmt = $db->prepare("
    SELECT COUNT(*) FROM appointments
    WHERE lawyer_id = ? AND appointment_date >= ? AND appointment_date <= ? AND status NOT IN ('cancelled')
");
$stmt->execute([$lawyerId, $today, date(DATE_FORMAT, strtotime('+7 days'))]);
$weekCount = (int)$stmt->fetchColumn();

// ─── Fetch Appointments ───────────────────────────────────────────────────
$stmt = $db->prepare("
    SELECT a.*,
           CASE
               WHEN a.appointment_date < ? THEN 'past'
               WHEN a.appointment_date = ? THEN 'today'
               ELSE 'future'
           END as period
    FROM appointments a
    WHERE a.lawyer_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
");
$stmt->execute([$today, $today, $lawyerId]);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$csrftoken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' fill='%230a2647'/%3E%3Ctext x='50' y='68' font-size='50' text-anchor='middle' fill='%23c9a84c' font-family='serif'%3EL%3C/text%3E%3C/svg%3E">
</head>
<body>
    <!-- ─── Header ──────────────────────────────────────────────────────── -->
    <header class="site-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <h1><?= APP_NAME ?></h1>
                    <span class="tagline"><?= htmlspecialchars($firmName) ?></span>
                </div>
                <nav>
                    <a href="dashboard.php" class="btn btn-outline" style="color:var(--gold);border-color:var(--gold);">Dashboard</a>
                    <a href="calendar.php" class="btn btn-outline">Calendar</a>
                    <a href="clients.php" class="btn btn-outline">Clients</a>
                    <a href="journal.php" class="btn btn-outline">Journal</a>
                    <a href="settings.php" class="btn btn-outline">Settings</a>
                    <a href="logout.php" class="btn btn-outline">Sign Out</a>
                </nav>
            </div>
        </div>
    </header>

    <!-- ─── Dashboard Header ────────────────────────────────────────────── -->
    <div class="dash-header">
        <div class="container">
            <div class="header-content">
                <div>
                    <h2>Welcome, <?= htmlspecialchars($lawyer['name']) ?></h2>
                    <span class="user-info"><?= date('l, d F Y') ?></span>
                </div>
            </div>
        </div>
    </div>

    <main class="container">
        <!-- ─── Messages ────────────────────────────────────────────────── -->
        <?php if (!empty($message)): ?>
            <div class="message message-<?= $messageType ?>"><?= $message ?></div>
        <?php endif; ?>

        <!-- ─── Stats Cards ─────────────────────────────────────────────── -->
        <div class="stats-grid">
            <div class="stat-card">
                <h4>Today's Appointments</h4>
                <div class="stat-number"><?= $todayCount ?></div>
            </div>
            <div class="stat-card">
                <h4>Pending Confirmation</h4>
                <div class="stat-number" style="color:var(--orange)"><?= $pendingCount ?></div>
            </div>
            <div class="stat-card">
                <h4>This Week</h4>
                <div class="stat-number"><?= $weekCount ?></div>
            </div>
            <div class="stat-card">
                <h4>Your Rate</h4>
                <div class="stat-number" style="font-size:1.4rem;"><?= CURRENCY ?><?= number_format($lawyer['hourly_rate'] ?: getSetting('default_hourly_rate'), 0) ?>/hr</div>
            </div>
        </div>
    <div class="form-step" style="margin-top:2rem;">
        <h3>Ledger Export</h3>
        <p style="margin-bottom: 1rem; color: var(--text-muted);">Download a CSV ledger of all completed invoices for accounting.</p>
        <form method="get" action="ledger_export.php">
            <button type="submit" class="btn btn-outline" style="border-color:var(--gold);color:var(--gold);">&#128196; Export Ledger CSV</button>
        </form>
    </div>

        <!-- ─── Appointments Table ──────────────────────────────────────── -->
        <div class="form-step">
            <h3>All Appointments</h3>
            <?php if (empty($appointments)): ?>
                <div class="empty-state"><p>No appointments yet. Share your booking link with clients.</p></div>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Phone</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Case Type</th>
                                <th>Status</th>
                                <th>Fee</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $appt): ?>
                                <?php
                                    $statusClass = match($appt['status']) {
                                        'pending'   => 'status-pending',
                                        'confirmed' => 'status-confirmed',
                                        'completed' => 'status-completed',
                                        'cancelled' => 'status-cancelled',
                                        default     => ''
                                    };
                                ?>
                                <tr class="row-<?= $appt['period'] ?>" style="<?= $appt['period'] === 'past' ? 'opacity:0.7;' : '' ?>">
                                    <td><strong><?= htmlspecialchars($appt['client_name']) ?></strong></td>
                                    <td>
                                        <a href="<?= waMeLink($appt['client_phone']) ?>" target="_blank" title="Send WhatsApp">
                                            &#128172; <?= formatPhoneDisplay($appt['client_phone']) ?>
                                        </a>
                                    </td>
                                    <td><?= date(DISPLAY_DATE_FORMAT, strtotime($appt['appointment_date'])) ?></td>
                                    <td><?= $appt['appointment_time'] ?></td>
                                    <td><?= htmlspecialchars($appt['case_type']) ?></td>
                                    <td><span class="status-badge <?= $statusClass ?>"><?= ucfirst($appt['status']) ?></span></td>
                                    <td><?= $appt['total_fee'] ? CURRENCY . number_format($appt['total_fee'], 2) : '-' ?></td>
                                    <td>
                                        <div class="action-btns">
                                            <?php if ($appt['status'] === 'pending'): ?>
                                                <form method="POST" style="display:inline">
                                                    <input type="hidden" name="action" value="confirm">
                                                    <input type="hidden" name="appointment_id" value="<?= $appt['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrftoken ?>">
                                                    <button type="submit" class="btn btn-sm btn-gold" title="Confirm">&#10003;</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if (in_array($appt['status'], ['confirmed', 'pending'])): ?>
                                                <button class="btn btn-sm btn-primary" onclick="openCompleteModal(<?= $appt['id'] ?>, <?= $lawyer['hourly_rate'] ?: getSetting('default_hourly_rate') ?>)" title="Complete">&#9879;</button>
                                            <?php endif; ?>

                                            <?php if (in_array($appt['status'], ['pending', 'confirmed'])): ?>
                                                <form method="POST" style="display:inline" onsubmit="return confirm('Cancel this appointment?')">
                                                    <input type="hidden" name="action" value="cancel">
                                                    <input type="hidden" name="appointment_id" value="<?= $appt['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrftoken ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger" title="Cancel">&#10007;</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($appt['status'] === 'completed' && $appt['invoice_sent']): ?>
                                                <a href="invoice.php?id=<?= $appt['id'] ?>" class="btn btn-sm btn-outline" title="View Invoice" target="_blank">&#128196;</a>
                                            <?php endif; ?>

                                            <?php if ($appt['status'] === 'confirmed'): ?>
                                                <form method="POST" style="display:inline">
                                                    <input type="hidden" name="action" value="send_reminder">
                                                    <input type="hidden" name="appointment_id" value="<?= $appt['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrftoken ?>">
                                                    <button type="submit" class="btn btn-sm btn-wa" title="Send Reminder">&#128172;</button>
                                                </form>
                                            <?php endif; ?>

                                            <!-- View Documents -->
                                            <?php
                                                $stmtDocs = $db->prepare("SELECT id, original_name FROM documents WHERE appointment_id = ?");
                                                $stmtDocs->execute([$appt['id']]);
                                                $docs = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
                                            ?>
                                            <?php if (!empty($docs)): ?>
                                                <div class="docs-dropdown" style="position:relative;display:inline-block;">
                                                    <button class="btn btn-sm btn-outline" onclick="this.nextElementSibling.classList.toggle('hidden')">&#128206; (<?= count($docs) ?>)</button>
                                                    <div class="hidden" style="position:absolute;top:100%;right:0;background:white;border:1px solid #ddd;border-radius:6px;padding:0.5rem;z-index:50;min-width:200px;box-shadow:0 4px 12px rgba(0,0,0,0.15);">
                                                        <?php foreach ($docs as $doc): ?>
                                                            <a href="../download.php?file=<?= urlencode($doc['id']) ?>&appt=<?= $appt['id'] ?>&lawyer=<?= $lawyerId ?>" style="display:block;padding:0.3rem 0.5rem;font-size:0.85rem;">
                                                                &#128196; <?= htmlspecialchars($doc['original_name']) ?>
                                                            </a>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <!-- Lawyer Notes -->
                                        <form method="POST" class="notes-form" style="margin-top:0.5rem;">
                                            <input type="hidden" name="action" value="save_notes">
                                            <input type="hidden" name="appointment_id" value="<?= $appt['id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= $csrftoken ?>">
                                            <textarea name="lawyer_notes" rows="2" placeholder="Private notes..." style="width:100%;font-size:0.8rem;padding:0.4rem;border:1px solid var(--gray-100);border-radius:4px;"><?= htmlspecialchars($appt['lawyer_notes']) ?></textarea>
                                            <button type="submit" class="btn btn-sm btn-outline save-notes-btn" style="font-size:0.7rem;margin-top:0.25rem;">Save Notes</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- ─── Complete Appointment Modal ──────────────────────────────────── -->
    <div id="complete-modal" class="modal-overlay">
        <div class="modal">
            <h3>Complete Appointment</h3>
            <form id="complete-form" method="POST">
                <input type="hidden" name="action" value="complete">
                <input type="hidden" name="appointment_id" id="complete-appointment-id" value="">
                <input type="hidden" name="csrf_token" value="<?= $csrftoken ?>">

                <div class="form-group">
                    <label for="duration-slider">Consultation Duration</label>
                    <input type="range" id="duration-slider" name="duration-slider" min="5" max="480" value="30" step="5"
                           style="width:100%;">
                    <div style="display:flex;justify-content:space-between;font-size:0.8rem;color:var(--gray-300);">
                        <span>5 min</span>
                        <span>4 hours</span>
                        <span>8 hours</span>
                    </div>
                    <div style="display:flex;align-items:center;gap:0.5rem;margin-top:0.5rem;">
                        <input type="number" id="duration-minutes" name="duration_minutes" value="30" min="5" max="480"
                               style="width:100px;text-align:center;">
                        <span>minutes</span>
                    </div>
                </div>

                <div class="form-group" style="display:none;">
                    <input type="text" id="hourly-rate" value="<?= $lawyer['hourly_rate'] ?: getSetting('default_hourly_rate') ?>">
                </div>

                <div style="text-align:center;padding:1rem;background:var(--gray-50);border-radius:var(--radius-sm);margin:1rem 0;border:1px solid var(--gray-100);">
                    <p style="font-size:0.9rem;color:var(--gray-400);margin-bottom:0.25rem;">Total Fee</p>
                    <p id="calculated-fee" style="font-size:2rem;font-weight:bold;color:var(--gold);font-family:'Playfair Display', serif;">R0.00</p>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn btn-outline" onclick="closeCompleteModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">&#10003; Complete &amp; Invoice</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ─── Footer ──────────────────────────────────────────────────────── -->
    <footer class="site-footer">
        <div class="container">
            <div class="footer-bottom">
                <p>&copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved. | v<?= APP_VERSION ?></p>
            </div>
        </div>
    </footer>

    <script src="../assets/js/lawyer.js"></script>
</body>
</html>
