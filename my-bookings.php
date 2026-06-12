<?php
/**
 * LegalFlow - My Bookings Page
 * 
 * Clients can look up their appointments by phone number or email.
 * Features: view bookings, cancel (>24h before), reschedule.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/constants.php';
require_once __DIR__ . '/includes/functions.php';

$db = getDB();
$caseTypes = unserialize(CASE_TYPES);
$firmName = getSetting('firm_name');

$bookings = [];
$lookupPerformed = false;
$message = '';
$messageType = '';

// ─── Handle Lookup ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        if ($_POST['action'] === 'lookup') {
            $lookupValue = trim($_POST['lookup_value'] ?? '');
            refetch_bookings:

            if (empty($lookupValue)) {
                $message = 'Please enter your phone number or email.';
                $messageType = 'error';
            } else {
                if (str_contains($lookupValue, '@')) {
                    $stmt = $db->prepare("
                        SELECT a.*, l.name as lawyer_name, l.surname as lawyer_surname
                        FROM appointments a
                        JOIN lawyers l ON a.lawyer_id = l.id
                        WHERE a.client_email = ?
                        ORDER BY a.appointment_date DESC, a.appointment_time DESC
                    ");
                    $stmt->execute([$lookupValue]);
                } else {
                    // Try to match as phone number (partial match)
                    $phone = normalisePhoneSA($lookupValue);
                    if ($phone === false) {
                        $phone = $lookupValue;
                    }
                    $stmt = $db->prepare("
                        SELECT a.*, l.name as lawyer_name, l.surname as lawyer_surname
                        FROM appointments a
                        JOIN lawyers l ON a.lawyer_id = l.id
                        WHERE a.client_phone LIKE ?
                        ORDER BY a.appointment_date DESC, a.appointment_time DESC
                    ");
                    $stmt->execute(['%' . $phone . '%']);
                }

                $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $lookupPerformed = true;

                if (empty($bookings)) {
                    $message = 'No appointments found. Please check your details and try again.';
                    $messageType = 'info';
                }
            }
        }

        // ─── Handle Cancellation ─────────────────────────────────────────
        if ($_POST['action'] === 'cancel' && isset($_POST['booking_id'])) {
            $stmt = $db->prepare("
                SELECT id, appointment_date FROM appointments WHERE id = ? AND status NOT IN ('completed', 'cancelled')
            ");
            $stmt->execute([(int)$_POST['booking_id']]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($booking) {
                $hoursUntil = daysUntilAppointment($booking['appointment_date']) * 24;
                if ($hoursUntil >= 24) {
                    $stmt = $db->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ?");
                    $stmt->execute([(int)$_POST['booking_id']]);
                    $message = 'Your appointment has been cancelled successfully.';
                    $messageType = 'success';
                } else {
                    $message = 'Appointments can only be cancelled more than 24 hours in advance. Please call the firm directly.';
                    $messageType = 'error';
                }
            } else {
                $message = 'Appointment not found or already completed/cancelled.';
                $messageType = 'error';
            }

            // Re-fetch bookings to show updated list
            if (isset($_POST['lookup_value'])) {
                $lookupValue = trim($_POST['lookup_value']);
                goto refetch_bookings;
            }
        }

        // ─── Handle Reschedule ───────────────────────────────────────────
        if ($_POST['action'] === 'reschedule' && isset($_POST['booking_id']) && isset($_POST['new_date']) && isset($_POST['new_time'])) {
            $stmt = $db->prepare("
                SELECT id, lawyer_id, appointment_date FROM appointments WHERE id = ? AND status NOT IN ('completed', 'cancelled')
            ");
            $stmt->execute([(int)$_POST['booking_id']]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($booking) {
                $newDate = $_POST['new_date'];
                $newTime = $_POST['new_time'];

                // Validate the new slot is available
                $availableSlots = getAvailableSlots($booking['lawyer_id'], $newDate);
                if (in_array($newTime, $availableSlots)) {
                    $stmt = $db->prepare("
                        UPDATE appointments SET appointment_date = ?, appointment_time = ?, status = 'pending'
                        WHERE id = ?
                    ");
                    $stmt->execute([$newDate, $newTime, (int)$_POST['booking_id']]);
                    $message = 'Your appointment has been rescheduled. Please wait for confirmation.';
                    $messageType = 'success';
                } else {
                    $message = 'Selected time slot is not available. Please choose another.';
                    $messageType = 'error';
                }
            } else {
                $message = 'Appointment not found.';
                $messageType = 'error';
            }

            // Re-fetch bookings to show updated list
            if (isset($_POST['lookup_value'])) {
                $lookupValue = trim($_POST['lookup_value']);
                goto refetch_bookings;
            }
        }
    } catch (Exception $e) {
        error_log("LegalFlow MyBookings Error: " . $e->getMessage());
        $message = 'An error occurred. Please try again.';
        $messageType = 'error';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings - <?= APP_NAME ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Playfair+Display:ital,wght@0,400;0,600;0,700;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/styles.css">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' fill='%230a2647'/%3E%3Ctext x='50' y='68' font-size='50' text-anchor='middle' fill='%23c9a84c' font-family='serif'%3EL%3C/text%3E%3C/svg%3E">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <h1><a href="index.php"><?= APP_NAME ?></a></h1>
                </div>
                <nav>
                    <a href="index.php" class="btn btn-outline">&#8592; Back to Booking</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <section class="hero">
            <h2>My Bookings</h2>
            <p class="hero-subtitle">View, reschedule, or cancel your appointments.</p>
        </section>

        <?php if (!empty($message)): ?>
            <div class="message message-<?= $messageType ?>"><?= $message ?></div>
        <?php endif; ?>

        <!-- Lookup Form -->
        <?php if (!$lookupPerformed || empty($bookings)): ?>
            <div class="lookup-card">
                <h3>Find Your Appointments</h3>
                <form method="POST" class="lookup-form">
                    <input type="hidden" name="action" value="lookup">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="lookup_value">Enter your Phone Number or Email</label>
                            <input type="text" id="lookup_value" name="lookup_value" required
                                   placeholder="e.g., 0712345678 or your@email.com">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">&#128269; Search</button>
                </form>
            </div>
        <?php endif; ?>

        <!-- Booking Results -->
        <?php if (!empty($bookings)): ?>
            <div class="bookings-list">
                <h3>Your Appointments</h3>
                <?php foreach ($bookings as $booking): ?>
                    <?php
                        $statusClass = match($booking['status']) {
                            'pending'   => 'status-pending',
                            'confirmed' => 'status-confirmed',
                            'completed' => 'status-completed',
                            'cancelled' => 'status-cancelled',
                            default     => ''
                        };
                        $canCancel = daysUntilAppointment($booking['appointment_date']) >= 1;
                        $canReschedule = $booking['status'] !== 'cancelled' && $booking['status'] !== 'completed' && $canCancel;
                        $apptDate = date(DISPLAY_DATE_FORMAT, strtotime($booking['appointment_date']));
                    ?>
                    <div class="booking-card">
                        <div class="booking-header">
                            <span class="booking-date"><?= $apptDate ?> at <?= $booking['appointment_time'] ?></span>
                            <span class="status-badge <?= $statusClass ?>"><?= ucfirst($booking['status']) ?></span>
                        </div>
                        <div class="booking-details">
                            <p><strong>Lawyer:</strong> <?= htmlspecialchars($booking['lawyer_name'] . ' ' . $booking['lawyer_surname']) ?></p>
                            <p><strong>Case Type:</strong> <?= htmlspecialchars($booking['case_type']) ?></p>
                            <p><strong>Urgency:</strong> <?= htmlspecialchars($booking['urgency']) ?></p>
                            <?php if (!empty($booking['description'])): ?>
                                <p><strong>Description:</strong> <?= nl2br(htmlspecialchars($booking['description'])) ?></p>
                            <?php endif; ?>
                        </div>

                        <?php if ($booking['status'] !== 'cancelled' && $booking['status'] !== 'completed'): ?>
                            <div class="booking-actions">
                                <?php if ($canReschedule): ?>
                                    <button class="btn btn-sm btn-outline" onclick="showReschedule(<?= $booking['id'] ?>)">&#128260; Reschedule</button>
                                <?php endif; ?>
                                <?php if ($canCancel): ?>
                                    <form method="POST" style="display:inline" onsubmit="return confirm('Are you sure you want to cancel this appointment?')">
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">&#10007; Cancel</button>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <!-- Reschedule Form (hidden) -->
                            <div id="reschedule-<?= $booking['id'] ?>" class="reschedule-form hidden">
                                <form method="POST">
                                    <input type="hidden" name="action" value="reschedule">
                                    <input type="hidden" name="booking_id" value="<?= $booking['id'] ?>">
                                    <div class="form-row two-col">
                                        <div class="form-group">
                                            <label>New Date</label>
                                            <input type="date" name="new_date" required
                                                   min="<?= date(DATE_FORMAT) ?>" max="<?= date(DATE_FORMAT, strtotime('+14 days')) ?>"
                                                   onchange="loadSlots(<?= $booking['lawyer_id'] ?>, this.value, 'time-<?= $booking['id'] ?>')">
                                        </div>
                                        <div class="form-group">
                                            <label>New Time</label>
                                            <select name="new_time" id="time-<?= $booking['id'] ?>" required disabled>
                                                <option value="">Select date first</option>
                                            </select>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-primary">Confirm Reschedule</button>
                                    <button type="button" class="btn btn-sm btn-outline" onclick="hideReschedule(<?= $booking['id'] ?>)">Cancel</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <footer class="site-footer">
        <div class="container">
            <div class="footer-bottom">
                <p>&copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script>
        async function loadSlots(lawyerId, date, selectId) {
            const select = document.getElementById(selectId);
            select.disabled = true;
            select.innerHTML = '<option value="">Loading...</option>';

            try {
                const response = await fetch(`index.php?ajax=slots&lawyer_id=${lawyerId}&date=${date}`);
                const data = await response.json();
                select.innerHTML = '<option value="">Select a time...</option>';
                if (data.slots && data.slots.length > 0) {
                    data.slots.forEach(slot => {
                        const opt = document.createElement('option');
                        opt.value = slot;
                        opt.textContent = slot;
                        select.appendChild(opt);
                    });
                    select.disabled = false;
                } else {
                    select.innerHTML = '<option value="">No available slots</option>';
                }
            } catch (err) {
                select.innerHTML = '<option value="">Error loading slots</option>';
            }
        }

        function showReschedule(id) {
            document.getElementById('reschedule-' + id).classList.remove('hidden');
        }

        function hideReschedule(id) {
            document.getElementById('reschedule-' + id).classList.add('hidden');
        }
    </script>
</body>
</html>
