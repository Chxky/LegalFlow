<?php
/**
 * LegalFlow - Admin Reports
 * 
 * Appointment and revenue reports.
 * Features: filters by lawyer/date, CSV export, simple bar chart.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminAuth();

$db = getDB();
$firmName = getSetting('firm_name');

// ─── Filters ──────────────────────────────────────────────────────────────
$filterLawyer = (int)($_GET['lawyer_id'] ?? 0);
$filterFrom   = $_GET['from'] ?? date(DATE_FORMAT, strtotime('-30 days'));
$filterTo     = $_GET['to'] ?? date(DATE_FORMAT);

// ─── Fetch lawyers for filter ─────────────────────────────────────────────
$stmt = $db->query("SELECT id, name, surname FROM lawyers ORDER BY name");
$allLawyers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ─── Fetch report data ───────────────────────────────────────────────────
$sql = "
    SELECT a.appointment_date, a.appointment_time, a.client_name, a.case_type,
           a.status, a.duration_minutes, a.total_fee, a.created_at,
           l.name as lawyer_name, l.surname as lawyer_surname
    FROM appointments a
    JOIN lawyers l ON a.lawyer_id = l.id
    WHERE a.appointment_date >= ? AND a.appointment_date <= ?
";
$params = [$filterFrom, $filterTo];

if ($filterLawyer > 0) {
    $sql .= " AND a.lawyer_id = ?";
    $params[] = $filterLawyer;
}
$sql .= " ORDER BY a.appointment_date DESC, a.appointment_time DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ─── Calculate summary ───────────────────────────────────────────────────
$totalAppts = count($appointments);
$totalRevenue = 0;
$totalDuration = 0;
$statusCounts = ['pending' => 0, 'confirmed' => 0, 'completed' => 0, 'cancelled' => 0];
$revenueByDay = [];

foreach ($appointments as $appt) {
    $totalRevenue += (float)$appt['total_fee'];
    $totalDuration += (int)$appt['duration_minutes'];
    $statusCounts[$appt['status']] = ($statusCounts[$appt['status']] ?? 0) + 1;

    $day = $appt['appointment_date'];
    if (!isset($revenueByDay[$day])) {
        $revenueByDay[$day] = 0;
    }
    $revenueByDay[$day] += (float)$appt['total_fee'];
}

// ─── CSV Export ──────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="legalflow-report-' . date('Ymd') . '.csv"');

    $output = fopen('php://output', 'w');
    // UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['Date', 'Time', 'Client', 'Case Type', 'Lawyer', 'Status', 'Duration (min)', 'Fee (ZAR)']);

    foreach ($appointments as $appt) {
        fputcsv($output, [
            $appt['appointment_date'],
            $appt['appointment_time'],
            $appt['client_name'],
            $appt['case_type'],
            $appt['lawyer_name'] . ' ' . $appt['lawyer_surname'],
            $appt['status'],
            $appt['duration_minutes'] ?? 0,
            $appt['total_fee'] ?? 0,
        ]);
    }

    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <h1><?= APP_NAME ?> <span style="font-size:0.7rem;color:var(--gold);">Admin</span></h1>
                </div>
                <nav>
                    <a href="dashboard.php" class="btn btn-outline">Dashboard</a>
                    <a href="lawyers.php" class="btn btn-outline">Lawyers</a>
                    <a href="settings.php" class="btn btn-outline">Settings</a>
                    <a href="../lawyer/logout.php" class="btn btn-outline">Sign Out</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <div class="dash-header">
            <div class="header-content" style="padding:0 1.25rem;">
                <h2>Reports</h2>
            </div>
        </div>

        <!-- Filters -->
        <div class="settings-section">
            <h3>Filter</h3>
            <form method="GET" class="form-row two-col" style="max-width:100%;">
                <div class="form-group">
                    <label>Lawyer</label>
                    <select name="lawyer_id">
                        <option value="0">All Lawyers</option>
                        <?php foreach ($allLawyers as $lawyer): ?>
                            <option value="<?= $lawyer['id'] ?>" <?= $filterLawyer === $lawyer['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($lawyer['name'] . ' ' . $lawyer['surname']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>From</label>
                    <input type="date" name="from" value="<?= $filterFrom ?>">
                </div>
                <div class="form-group">
                    <label>To</label>
                    <input type="date" name="to" value="<?= $filterTo ?>">
                </div>
                <div class="form-group" style="display:flex;align-items:flex-end;">
                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                    <a href="?export=csv&lawyer_id=<?= $filterLawyer ?>&from=<?= $filterFrom ?>&to=<?= $filterTo ?>" class="btn btn-gold" style="margin-left:0.5rem;">&#128229; Export CSV</a>
                </div>
            </form>
        </div>

        <!-- Summary -->
        <div class="stats-grid">
            <div class="stat-card">
                <h4>Total Appointments</h4>
                <div class="stat-number"><?= $totalAppts ?></div>
            </div>
            <div class="stat-card">
                <h4>Total Revenue</h4>
                <div class="stat-number" style="font-size:1.4rem;"><?= CURRENCY ?><?= number_format($totalRevenue, 2) ?></div>
            </div>
            <div class="stat-card">
                <h4>Total Duration</h4>
                <div class="stat-number" style="font-size:1.4rem;"><?= $totalDuration ?> min</div>
            </div>
            <div class="stat-card">
                <h4>Completed</h4>
                <div class="stat-number" style="color:var(--green);"><?= $statusCounts['completed'] ?></div>
            </div>
        </div>

        <!-- Simple Bar Chart (Revenue by Day) -->
        <div class="form-step">
            <h3>Daily Revenue</h3>
            <?php if (empty($revenueByDay)): ?>
                <div class="empty-state"><p>No data for the selected period.</p></div>
            <?php else: ?>
                <div style="display:flex;align-items:flex-end;gap:3px;height:200px;padding:10px 0;overflow-x:auto;">
                    <?php
                        $maxRevenue = max($revenueByDay);
                        $maxHeight = 180;
                    ?>
                    <?php foreach ($revenueByDay as $day => $rev): ?>
                        <?php
                            $height = $maxRevenue > 0 ? ($rev / $maxRevenue) * $maxHeight : 0;
                        ?>
                        <div style="display:flex;flex-direction:column;align-items:center;min-width:60px;">
                            <div style="background:var(--gold);width:40px;height:<?= $height ?>px;border-radius:4px 4px 0 0;transition:height 0.3s;position:relative;">
                                <span style="position:absolute;top:-20px;left:50%;transform:translateX(-50%);font-size:0.7rem;color:var(--gold);font-weight:bold;"><?= CURRENCY ?><?= number_format($rev, 0) ?></span>
                            </div>
                            <span style="font-size:0.65rem;color:var(--gray-400);margin-top:5px;transform:rotate(-45deg);white-space:nowrap;"><?= date('d M', strtotime($day)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Data Table -->
        <div class="form-step">
            <h3>Appointment Details</h3>
            <?php if (empty($appointments)): ?>
                <div class="empty-state"><p>No appointments found for the selected filters.</p></div>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Client</th>
                                <th>Case Type</th>
                                <th>Lawyer</th>
                                <th>Status</th>
                                <th>Duration</th>
                                <th>Fee</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $appt): ?>
                                <tr>
                                    <td><?= $appt['appointment_date'] ?></td>
                                    <td><?= $appt['appointment_time'] ?></td>
                                    <td><?= htmlspecialchars($appt['client_name']) ?></td>
                                    <td><?= htmlspecialchars($appt['case_type']) ?></td>
                                    <td><?= htmlspecialchars($appt['lawyer_name'] . ' ' . $appt['lawyer_surname']) ?></td>
                                    <td><span class="status-badge status-<?= $appt['status'] ?>"><?= ucfirst($appt['status']) ?></span></td>
                                    <td><?= $appt['duration_minutes'] ? $appt['duration_minutes'] . ' min' : '-' ?></td>
                                    <td><?= $appt['total_fee'] ? CURRENCY . number_format($appt['total_fee'], 2) : '-' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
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
