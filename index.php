<?php
/**
 * LegalFlow - Client Landing Page
 * 
 * Displays lawyer profiles with real-time availability for the next 14 days.
 * Clients can book consultations, describe their case, and upload documents.
 * South African legal market - Mafikeng area focus.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/constants.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$csrftoken = generateCsrfToken();

$db = getDB();
$caseTypes = unserialize(CASE_TYPES);
$urgencyLevels = unserialize(URGENCY_LEVELS);
$firmName = getSetting('firm_name');

// ─── Handle AJAX: Get available slots ─────────────────────────────────────
if (isset($_GET['ajax']) && $_GET['ajax'] === 'slots' && isset($_GET['lawyer_id']) && isset($_GET['date'])) {
    header('Content-Type: application/json');
    $slots = getAvailableSlots((int)$_GET['lawyer_id'], $_GET['date']);
    echo json_encode(['slots' => $slots]);
    exit;
}

// ─── Handle Booking Submission ─────────────────────────────────────────────
$message = '';
$messageType = '';
$bookingComplete = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'book') {
    try {
        // Validate required fields
        $required = ['lawyer_id', 'client_name', 'client_email', 'client_phone', 'appointment_date', 'appointment_time', 'case_type'];
        $errors = [];
        
        if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
            $errors[] = 'Invalid security token. Please refresh the page and try again.';
        }
        
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                $errors[] = ucfirst(str_replace('_', ' ', $field)) . ' is required.';
            }
        }

        // Validate email
        if (!empty($_POST['client_email']) && !filter_var($_POST['client_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        // Validate South African phone number
        $phone = normalisePhoneSA($_POST['client_phone'] ?? '');
        if ($phone === false) {
            $errors[] = 'Please enter a valid South African phone number (e.g., 0712345678 or +27712345678).';
        }

        // Validate date (must be within next 14 days)
        $date = $_POST['appointment_date'] ?? '';
        if (!empty($date)) {
            $ts = strtotime($date);
            if ($ts === false || $ts < strtotime('today') || $ts > strtotime('+14 days')) {
                $errors[] = 'Appointment date must be within the next 14 days.';
            }
        }

        // Validate time slot
        $time = $_POST['appointment_time'] ?? '';
        if (!empty($date) && !empty($time)) {
            $availableSlots = getAvailableSlots((int)$_POST['lawyer_id'], $date);
            if (!in_array($time, $availableSlots)) {
                $errors[] = 'Selected time slot is no longer available. Please choose another time.';
            }
        }

        // Verify lawyer exists and is active
        $stmt = $db->prepare("SELECT id, name, surname, hourly_rate FROM lawyers WHERE id = ? AND is_active = 1");
        $stmt->execute([(int)$_POST['lawyer_id']]);
        $lawyer = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$lawyer) {
            $errors[] = 'Selected lawyer is not available.';
        }

        if (empty($errors)) {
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
                $date,
                $time,
                $_POST['case_type'],
                $_POST['urgency'] ?? 'Medium',
                trim($_POST['description'] ?? ''),
            ]);

            $appointmentId = $db->lastInsertId();

            // Handle file uploads (up to 3 files)
            $uploadedFiles = [];
            if (!empty($_FILES['documents'])) {
                $files = $_FILES['documents'];
                $fileCount = count($files['name']);

                for ($i = 0; $i < min($fileCount, MAX_FILES_PER_BOOKING); $i++) {
                    if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    $file = [
                        'name'     => $files['name'][$i],
                        'type'     => $files['type'][$i],
                        'tmp_name' => $files['tmp_name'][$i],
                        'error'    => $files['error'][$i],
                        'size'     => $files['size'][$i],
                    ];

                    $uploadResult = handleFileUpload($file, trim($_POST['client_email']));
                    if ($uploadResult['success']) {
                        $stmt = $db->prepare("
                            INSERT INTO documents (appointment_id, client_email, file_name, original_name, upload_path)
                            VALUES (?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $appointmentId,
                            trim($_POST['client_email']),
                            $uploadResult['file_name'],
                            $uploadResult['original_name'],
                            $uploadResult['upload_path'],
                        ]);
                        $uploadedFiles[] = $uploadResult['original_name'];
                    } else {
                        // Log upload error but don't fail the booking
                        error_log("LegalFlow Upload Warning: " . $uploadResult['error']);
                    }
                }
            }

            $db->commit();

            // Generate WhatsApp confirmation link
            $apptDate = date(DISPLAY_DATE_FORMAT, strtotime($date));
            $waText = "LegalFlow: Hi {$_POST['client_name']}, your consultation with {$lawyer['name']} {$lawyer['surname']} on {$apptDate} at {$time} has been requested. We will confirm shortly. Firm: " . getSetting('firm_phone');
            $waLink = waMeLink($phone, $waText);

            $bookingComplete = true;
            $message = 'Your consultation has been booked successfully! A confirmation message will be sent to your phone.';
            $messageType = 'success';
        } else {
            $message = implode('<br>', $errors);
            $messageType = 'error';
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log("LegalFlow Booking Error: " . $e->getMessage());
        $message = 'An error occurred while processing your booking. Please try again.';
        $messageType = 'error';
    }
}

// ─── Fetch Active Lawyers ──────────────────────────────────────────────────
$stmt = $db->query("SELECT id, name, surname, bio, profile_pic, hourly_rate FROM lawyers WHERE is_active = 1 ORDER BY name ASC");
$lawyers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> - Book a Consultation | <?= htmlspecialchars($firmName) ?></title>
    <meta name="description" content="Book a legal consultation online with <?= htmlspecialchars($firmName) ?> in Mafikeng. Family law, criminal defence, property law and more.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Playfair+Display:ital,wght@0,400;0,600;0,700;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/styles.css">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' fill='%230a2647'/%3E%3Ctext x='50' y='68' font-size='50' text-anchor='middle' fill='%23c9a84c' font-family='serif'%3EL%3C/text%3E%3C/svg%3E">
    <meta name="theme-color" content="#0a2647">
</head>
<body>
    <!-- ─── Offline Banner ──────────────────────────────────────────────── -->
    <div id="offline-banner" class="offline-banner hidden">
        <span>&#9888;</span> You are offline. Bookings will be saved and sent automatically when you reconnect.
    </div>

    <!-- ─── Header ───────────────────────────────────────────────────────── -->
    <header class="site-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <h1><?= APP_NAME ?></h1>
                    <span class="tagline">Legal Consultation Booking</span>
                </div>
                <nav>
                    <a href="my-bookings.php" class="btn btn-outline">My Bookings</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <!-- ─── Hero Section ────────────────────────────────────────────── -->
        <section class="hero">
            <h2>Book a Legal Consultation</h2>
            <p class="hero-subtitle">Professional legal services in Mafikeng and surrounding areas. Select a lawyer and choose your preferred time.</p>
        </section>

        <!-- ─── Messages ────────────────────────────────────────────────── -->
        <?php if (!empty($message)): ?>
            <div class="message message-<?= $messageType ?>">
                <?= $message ?>
                <?php if ($bookingComplete && isset($waLink)): ?>
                    <div class="wa-confirm">
                        <a href="<?= htmlspecialchars($waLink) ?>" target="_blank" class="btn btn-wa">
                            &#128172; Send WhatsApp Confirmation
                        </a>
                        <p class="text-small">Click to send yourself a confirmation message via WhatsApp.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($bookingComplete): ?>
            <!-- ─── Confirmation ─────────────────────────────────────────── -->
            <div class="confirmation-card">
                <div class="confirmation-icon">&#10003;</div>
                <h3>Booking Confirmed!</h3>
                <p>Your appointment has been submitted successfully. You will receive a confirmation once the lawyer reviews your booking.</p>
                <p><strong>Reference:</strong> #<?= $appointmentId ?? '' ?></p>
                <a href="index.php" class="btn btn-primary">Book Another Consultation</a>
                <a href="my-bookings.php" class="btn btn-outline">View My Bookings</a>
            </div>
        <?php else: ?>
            <!-- ─── Booking Form ─────────────────────────────────────────── -->
            <section class="booking-section">
                <form id="booking-form" class="booking-form" method="POST" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="action" value="book">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrftoken) ?>">

                    <!-- Step 1: Select Lawyer -->
                    <div class="form-step">
                        <h3><span class="step-number">1</span> Select Your Lawyer</h3>
                        <div class="lawyer-grid">
                            <?php foreach ($lawyers as $lawyer): ?>
                                <div class="lawyer-card" data-lawyer-id="<?= $lawyer['id'] ?>">
                                    <div class="lawyer-avatar">
                                        <?php if (!empty($lawyer['profile_pic']) && file_exists($lawyer['profile_pic'])): ?>
                                            <img src="<?= htmlspecialchars($lawyer['profile_pic']) ?>" alt="<?= htmlspecialchars($lawyer['name'] . ' ' . $lawyer['surname']) ?>">
                                        <?php else: ?>
                                            <div class="avatar-placeholder"><?= strtoupper(substr($lawyer['name'], 0, 1) . substr($lawyer['surname'], 0, 1)) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <h4><?= htmlspecialchars($lawyer['name'] . ' ' . $lawyer['surname']) ?></h4>
<?= htmlspecialchars(safeTruncate((string)($lawyer['bio'] ?? ''), 150)) ?>
                                    <p class="lawyer-rate">Rate: <strong><?= CURRENCY ?><?= number_format($lawyer['hourly_rate'], 0) ?>/hr</strong></p>
                                    <input type="radio" name="lawyer_id" value="<?= $lawyer['id'] ?>" id="lawyer_<?= $lawyer['id'] ?>" required>
                                    <label for="lawyer_<?= $lawyer['id'] ?>" class="btn btn-select">Select</label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (empty($lawyers)): ?>
                            <div class="empty-state">
                                <p>No lawyers are currently available for booking. Please check back later or call us directly.</p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Step 2: Personal Details -->
                    <div class="form-step">
                        <h3><span class="step-number">2</span> Your Details</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="client_name">Full Name <span class="required">*</span></label>
                                <input type="text" id="client_name" name="client_name" required placeholder="e.g., John Dlamini">
                            </div>
                        </div>
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label for="client_email">Email Address <span class="required">*</span></label>
                                <input type="email" id="client_email" name="client_email" required placeholder="your@email.com">
                            </div>
                            <div class="form-group">
                                <label for="client_phone">Phone Number <span class="required">*</span></label>
                                <input type="tel" id="client_phone" name="client_phone" required placeholder="e.g., 0712345678" pattern="[0-9+\s\-()]{10,15}" title="South African phone number">
                                <span class="field-hint">SA mobile number (e.g., 071 234 5678)</span>
                            </div>
                        </div>
                    </div>

                    <!-- Step 3: Case Details -->
                    <div class="form-step">
                        <h3><span class="step-number">3</span> Case Information</h3>
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label for="case_type">Case Type <span class="required">*</span></label>
                                <select id="case_type" name="case_type" required>
                                    <option value="">Select case type...</option>
                                    <?php foreach ($caseTypes as $key => $label): ?>
                                        <option value="<?= $key ?>"><?= htmlspecialchars($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="urgency">Urgency</label>
                                <select id="urgency" name="urgency">
                                    <?php foreach ($urgencyLevels as $level): ?>
                                        <option value="<?= $level ?>" <?= $level === 'Medium' ? 'selected' : '' ?>><?= $level ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="description">Describe Your Case <span class="required">*</span></label>
                            <textarea id="description" name="description" rows="4" required placeholder="Briefly describe your legal matter so the lawyer can prepare before your consultation..."></textarea>
                        </div>
                    </div>

                    <!-- Step 4: Choose Date & Time -->
                    <div class="form-step">
                        <h3><span class="step-number">4</span> Choose Date & Time</h3>
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label for="appointment_date">Date <span class="required">*</span></label>
                                <input type="date" id="appointment_date" name="appointment_date" required
                                       min="<?= date(DATE_FORMAT) ?>" max="<?= date(DATE_FORMAT, strtotime('+14 days')) ?>">
                            </div>
                            <div class="form-group">
                                <label for="appointment_time">Time <span class="required">*</span></label>
                                <select id="appointment_time" name="appointment_time" required disabled>
                                    <option value="">First select a date and lawyer</option>
                                </select>
                                <div id="slots-loading" class="hidden">Loading available slots...</div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 5: Upload Documents -->
                    <div class="form-step">
                        <h3><span class="step-number">5</span> Upload Documents <span class="optional">(Optional)</span></h3>
                        <p class="field-hint">Upload relevant documents (up to <?= MAX_FILES_PER_BOOKING ?> files). Accepted: PDF, DOC, JPG, PNG. Max 10MB each.</p>
                        <div id="file-upload-container">
                            <div class="file-upload-row">
                                <input type="file" name="documents[]" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="file-input">
                                <button type="button" class="btn-remove-file hidden" onclick="removeFileUpload(this)">&times;</button>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline" id="add-file-btn" onclick="addFileUpload()">+ Add Another File</button>
                    </div>

                    <!-- Submit -->
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary btn-lg">&#128197; Book Consultation</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </main>

    <!-- ─── Footer ───────────────────────────────────────────────────────── -->
    <footer class="site-footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-info">
                    <h4><?= htmlspecialchars(getSetting('firm_name')) ?></h4>
                    <p><?= htmlspecialchars(getSetting('firm_address')) ?></p>
                    <p>Phone: <?= htmlspecialchars(getSetting('firm_phone')) ?></p>
                    <p>Email: <?= htmlspecialchars(getSetting('firm_email')) ?></p>
                </div>
                <div class="footer-links">
                    <a href="my-bookings.php">View My Bookings</a>
                    <a href="lawyer/login.php">Lawyer Login</a>
                </div>
            </div>
            <div class="footer-bottom">
                <p>&copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved. | POPIA Compliant | Data hosted in South Africa</p>
            </div>
        </div>
    </footer>

    <script src="assets/js/offline-db.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>
