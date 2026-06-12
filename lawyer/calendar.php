<?php
/**
 * LegalFlow - Lawyer Calendar View
 * 
 * Monthly grid calendar showing all appointments.
 * Colour-coded by status: pending (orange), confirmed (blue), completed (green), cancelled (red).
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

// ─── Determine month to display ───────────────────────────────────────────
$month = isset($_GET['month']) ? max(0, min(11, (int)$_GET['month'])) : (int)date('n') - 1;
$year  = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$year  = max(2024, min(2030, $year));

$firstDay = mktime(0, 0, 0, $month + 1, 1, $year);
$daysInMonth = date('t', $firstDay);
$dayOfWeek   = (int)date('N', $firstDay); // 1=Monday..7=Sunday
$monthName   = date('F Y', $firstDay);

// Previous/Next month
$prevMonth = $month - 1;
$prevYear  = $year;
$nextMonth = $month + 1;
$nextYear  = $year;
if ($prevMonth < 0) { $prevMonth = 11; $prevYear--; }
if ($nextMonth > 11) { $nextMonth = 0; $nextYear++; }

// ─── Fetch appointments for this month ────────────────────────────────────
$startDate = date(DATE_FORMAT, $firstDay);
$endDate   = date(DATE_FORMAT, mktime(0, 0, 0, $month + 1, $daysInMonth, $year));

$stmt = $db->prepare("
    SELECT a.id, a.client_name, a.appointment_date, a.appointment_time, a.status, a.case_type
    FROM appointments a
    WHERE a.lawyer_id = ? AND a.appointment_date >= ? AND a.appointment_date <= ?
    ORDER BY a.appointment_date, a.appointment_time
");
$stmt->execute([$lawyerId, $startDate, $endDate]);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Index appointments by date
$apptsByDate = [];
foreach ($appointments as $appt) {
    $apptsByDate[$appt['appointment_date']][] = $appt;
}

// ─── Generate calendar grid ───────────────────────────────────────────────
$calendarDays = [];

// Add empty cells for days before the 1st
for ($i = 1; $i < $dayOfWeek; $i++) {
    $calendarDays[] = ['day' => null, 'other' => false];
}

// Add days of the month
for ($d = 1; $d <= $daysInMonth; $d++) {
    $date = date(DATE_FORMAT, mktime(0, 0, 0, $month + 1, $d, $year));
    $calendarDays[] = [
        'day'   => $d,
        'date'  => $date,
        'other' => false,
        'appts' => $apptsByDate[$date] ?? [],
    ];
}

// Pad to complete the last week
$remaining = 7 - (count($calendarDays) % 7);
if ($remaining < 7) {
    for ($i = 0; $i < $remaining; $i++) {
        $calendarDays[] = ['day' => null, 'other' => false];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calendar - <?= APP_NAME ?></title>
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
                    <a href="calendar.php" class="btn btn-outline" style="color:var(--gold);border-color:var(--gold);">Calendar</a>
                    <a href="clients.php" class="btn btn-outline">Clients</a>
                    <a href="journal.php" class="btn btn-outline">Journal</a>
                    <a href="settings.php" class="btn btn-outline">Settings</a>
                    <a href="logout.php" class="btn btn-outline">Sign Out</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <div class="form-step">
            <div class="calendar-nav">
                <a href="?month=<?= $prevMonth ?>&year=<?= $prevYear ?>" class="btn btn-outline">&larr; Previous</a>
                <h3><?= $monthName ?></h3>
                <a href="?month=<?= $nextMonth ?>&year=<?= $nextYear ?>" class="btn btn-outline">Next &rarr;</a>
            </div>

            <div class="calendar-grid">
                <div class="calendar-header">Mon</div>
                <div class="calendar-header">Tue</div>
                <div class="calendar-header">Wed</div>
                <div class="calendar-header">Thu</div>
                <div class="calendar-header">Fri</div>
                <div class="calendar-header">Sat</div>
                <div class="calendar-header">Sun</div>

                <?php foreach ($calendarDays as $cell): ?>
                    <?php if ($cell['day'] === null): ?>
                        <div class="calendar-day other-month"></div>
                    <?php else: ?>
                        <div class="calendar-day <?= $cell['date'] === date(DATE_FORMAT) ? 'today' : '' ?>">
                            <div class="day-number"><?= $cell['day'] ?></div>
                            <?php foreach ($cell['appts'] as $appt): ?>
                                <a href="dashboard.php" class="calendar-event <?= $appt['status'] ?>" title="<?= htmlspecialchars($appt['client_name']) ?> - <?= $appt['case_type'] ?>">
                                    <?= htmlspecialchars($appt['appointment_time']) ?> <?= htmlspecialchars(explode(' ', $appt['client_name'])[0]) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <div style="margin-top:1rem;display:flex;gap:1rem;flex-wrap:wrap;font-size:0.85rem;">
                <span><span class="status-badge status-pending">Pending</span></span>
                <span><span class="status-badge status-confirmed">Confirmed</span></span>
                <span><span class="status-badge status-completed">Completed</span></span>
                <span><span class="status-badge status-cancelled">Cancelled</span></span>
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
