<?php
/**
 * LegalFlow - Admin Dashboard
 * 
 * Firm-wide overview with statistics, recent appointments across all lawyers,
 * revenue summary, and quick actions.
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

// ─── Statistics ───────────────────────────────────────────────────────────
$stmt = $db->query("SELECT COUNT(*) FROM lawyers WHERE is_active = 1");
$activeLawyers = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status NOT IN ('cancelled')");
$stmt->execute([date(DATE_FORMAT)]);
$todayAppts = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COUNT(*) FROM appointments WHERE status = 'pending'");
$stmt->execute();
$pendingAppts = (int)$stmt->fetchColumn();

$stmt = $db->prepare("SELECT COALESCE(SUM(total_fee), 0) FROM appointments WHERE status = 'completed' AND created_at >= date('now', '-30 days')");
$stmt->execute();
$monthlyRevenue = (float)$stmt->fetchColumn();

// ─── Recent appointments ──────────────────────────────────────────────────
$stmt = $db->query("
    SELECT a.*, l.name, l.surname
    FROM appointments a
    JOIN lawyers l ON a.lawyer_id = l.id
    ORDER BY a.created_at DESC
    LIMIT 20
");
$recentAppts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ─── Revenue by lawyer ────────────────────────────────────────────────────
$stmt = $db->query("
    SELECT l.name, l.surname, COUNT(a.id) as total_appts, COALESCE(SUM(a.total_fee), 0) as total_revenue
    FROM lawyers l
    LEFT JOIN appointments a ON a.lawyer_id = l.id AND a.status = 'completed'
    GROUP BY l.id
    ORDER BY total_revenue DESC
");
$revenueByLawyer = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <h1><?= APP_NAME ?> <span style="font-size:0.7rem;color:var(--gold);">Admin</span></h1>
                    <span class="tagline"><?= htmlspecialchars($firmName) ?></span>
                </div>
                <nav>
                    <a href="dashboard.php" class="btn btn-outline" style="color:var(--gold);border-color:var(--gold);">Dashboard</a>
                    <a href="lawyers.php" class="btn btn-outline">Lawyers</a>
                    <a href="reports.php" class="btn btn-outline">Reports</a>
                    <a href="settings.php" class="btn btn-outline">Settings</a>
                    <a href="../lawyer/logout.php" class="btn btn-outline">Sign Out</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <div class="dash-header">
            <div class="header-content" style="padding:0 1.25rem;">
                <h2>Admin Dashboard</h2>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <h4>Active Lawyers</h4>
                <div class="stat-number"><?= $activeLawyers ?></div>
            </div>
            <div class="stat-card">
                <h4>Today's Appointments</h4>
                <div class="stat-number"><?= $todayAppts ?></div>
            </div>
            <div class="stat-card">
                <h4>Pending Confirmations</h4>
                <div class="stat-number" style="color:var(--orange)"><?= $pendingAppts ?></div>
            </div>
            <div class="stat-card">
                <h4>Revenue (30 days)</h4>
                <div class="stat-number" style="font-size:1.4rem;"><?= CURRENCY ?><?= number_format($monthlyRevenue, 2) ?></div>
            </div>
        </div>

        <!-- Recent Appointments -->
        <div class="form-step">
            <h3>Recent Appointments</h3>
            <?php if (empty($recentAppts)): ?>
                <div class="empty-state"><p>No appointments in the system yet.</p></div>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Lawyer</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Case Type</th>
                                <th>Status</th>
                                <th>Fee</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentAppts as $appt): ?>
                                <tr>
                                    <td><?= htmlspecialchars($appt['client_name']) ?></td>
                                    <td><?= htmlspecialchars($appt['name'] . ' ' . $appt['surname']) ?></td>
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
            <?php endif; ?>
        </div>

        <!-- Revenue by Lawyer -->
        <div class="form-step">
            <h3>Revenue by Lawyer</h3>
            <?php if (empty($revenueByLawyer)): ?>
                <div class="empty-state"><p>No data yet.</p></div>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Lawyer</th>
                                <th>Completed Appointments</th>
                                <th>Total Revenue</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($revenueByLawyer as $row): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['name'] . ' ' . $row['surname']) ?></strong></td>
                                    <td><?= $row['total_appts'] ?></td>
                                    <td><strong><?= CURRENCY ?><?= number_format($row['total_revenue'], 2) ?></strong></td>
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
                <p>&copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved. | Admin Panel</p>
            </div>
        </div>
    </footer>
</body>
</html>
