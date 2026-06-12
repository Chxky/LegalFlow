<?php
/**
 * LegalFlow - Clients Page
 * 
 * Lists unique clients who have booked appointments.
 * Click to view full appointment history for a client.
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

$selectedClient = trim($_GET['email'] ?? '');

// ─── Get unique clients for this lawyer ───────────────────────────────────
$stmt = $db->prepare("
    SELECT client_email, client_name, client_phone, COUNT(*) as total_appts,
           MAX(created_at) as last_booking
    FROM appointments
    WHERE lawyer_id = ?
    GROUP BY client_email
    ORDER BY last_booking DESC
");
$stmt->execute([$lawyerId]);
$clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ─── Get appointment history for selected client ──────────────────────────
$clientAppointments = [];
if (!empty($selectedClient)) {
    $stmt = $db->prepare("
        SELECT *
        FROM appointments
        WHERE lawyer_id = ? AND client_email = ?
        ORDER BY appointment_date DESC, appointment_time DESC
    ");
    $stmt->execute([$lawyerId, $selectedClient]);
    $clientAppointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get client info
    $stmt2 = $db->prepare("
        SELECT client_name, client_phone, client_email
        FROM appointments
        WHERE lawyer_id = ? AND client_email = ?
        LIMIT 1
    ");
    $stmt2->execute([$lawyerId, $selectedClient]);
    $clientInfo = $stmt2->fetch(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clients - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' fill='%230a2647'/%3E%3Ctext x='50' y='68' font-size='50' text-anchor='middle' fill='%23c9a84c' font-family='serif'%3EL%3C/text%3E%3C/svg%3E">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <h1><?= APP_NAME ?></h1>
                    <span class="tagline"><?= htmlspecialchars($firmName) ?></span>
                </div>
                <nav>
                    <a href="dashboard.php" class="btn btn-outline">Dashboard</a>
                    <a href="calendar.php" class="btn btn-outline">Calendar</a>
                    <a href="clients.php" class="btn btn-outline" style="color:var(--gold);border-color:var(--gold);">Clients</a>
                    <a href="journal.php" class="btn btn-outline">Journal</a>
                    <a href="settings.php" class="btn btn-outline">Settings</a>
                    <a href="logout.php" class="btn btn-outline">Sign Out</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <div class="dash-header">
            <div class="header-content" style="padding:0 1.25rem;">
                <h2>Clients</h2>
                <span class="user-info"><?= count($clients) ?> total clients</span>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 2fr;gap:1.5rem;">
            <!-- Client List -->
            <div class="form-step">
                <h3 style="border:none;">All Clients</h3>
                <?php if (empty($clients)): ?>
                    <div class="empty-state"><p>No clients yet.</p></div>
                <?php else: ?>
                    <?php foreach ($clients as $client): ?>
                        <a href="?email=<?= urlencode($client['client_email']) ?>" class="client-card" style="display:block;text-decoration:none;color:inherit;">
                            <h4><?= htmlspecialchars($client['client_name']) ?></h4>
                            <p><?= htmlspecialchars($client['client_email']) ?></p>
                            <p><?= formatPhoneDisplay($client['client_phone']) ?></p>
                            <p style="margin-top:0.3rem;font-size:0.8rem;color:var(--gold);">
                                <?= $client['total_appts'] ?> appointment(s) &middot; Last: <?= date(DISPLAY_DATE_FORMAT, strtotime($client['last_booking'])) ?>
                            </p>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Client History -->
            <div class="form-step">
                <?php if (!empty($selectedClient) && isset($clientInfo)): ?>
                    <h3 style="border:none;">
                        History: <?= htmlspecialchars($clientInfo['client_name']) ?>
                        <span style="font-size:0.8rem;color:var(--gray-400);font-family:var(--font-body);font-weight:normal;display:block;">
                            <?= htmlspecialchars($clientInfo['client_email']) ?> &middot; <?= formatPhoneDisplay($clientInfo['client_phone']) ?>
                        </span>
                    </h3>

                    <?php if (empty($clientAppointments)): ?>
                        <div class="empty-state"><p>No appointment history.</p></div>
                    <?php else: ?>
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Case Type</th>
                                        <th>Status</th>
                                        <th>Fee</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($clientAppointments as $appt): ?>
                                        <tr>
                                            <td><?= date(DISPLAY_DATE_FORMAT, strtotime($appt['appointment_date'])) ?></td>
                                            <td><?= $appt['appointment_time'] ?></td>
                                            <td><?= htmlspecialchars($appt['case_type']) ?></td>
                                            <td><span class="status-badge status-<?= $appt['status'] ?>"><?= ucfirst($appt['status']) ?></span></td>
                                            <td><?= $appt['total_fee'] ? CURRENCY . number_format($appt['total_fee'], 2) : '-' ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php
                            $totalRevenue = array_sum(array_column($clientAppointments, 'total_fee'));
                        ?>
                        <div style="margin-top:1rem;text-align:right;font-size:1.1rem;">
                            <strong>Total Revenue: <?= CURRENCY ?><?= number_format($totalRevenue, 2) ?></strong>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <p>Select a client from the list to view their appointment history.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <footer class="site-footer">
        <div class="container">
            <div class="footer-bottom">
                <p>&copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved.</p>
            </div>
        </div>
    </footer>
</body>
</html>
