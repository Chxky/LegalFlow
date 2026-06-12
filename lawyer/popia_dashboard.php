<?php
ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
requireLawyerAuth();

// Fetch audit log summary
$db = getDB();
// Total actions
$totalStmt = $db->query('SELECT COUNT(*) as cnt FROM audit_log');
$totalActions = $totalStmt->fetch(PDO::FETCH_ASSOC)['cnt'];
// Recent 5 entries
$entriesStmt = $db->prepare('SELECT action, description, ip_address, user_agent, created_at FROM audit_log ORDER BY created_at DESC LIMIT 5');
$entriesStmt->execute();
$recentEntries = $entriesStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>LegalFlow – POPIA Compliance Dashboard</title>
    <meta name="description" content="Monitor POPIA compliance, view audit logs and generate reports.">
    <link rel="stylesheet" href="../assets/css/styles.css" />
</head>
<body>
    <?php include __DIR__ . '/partials/header.php'; ?>
    <main class="container popia-dashboard">
        <h1>POPIA Compliance Dashboard</h1>
        <section class="stats-grid">
            <div class="stat-card">
                <h4>Total Audited Actions</h4>
                <div class="stat-number"><?php echo htmlspecialchars($totalActions); ?></div>
            </div>
            <!-- Add more summary cards here (e.g., breaches, alerts) -->
        </section>
        <section class="audit-table-section">
            <h2>Recent Audit Log</h2>
            <table class="audit-table">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>IP</th>
                        <th>User Agent</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentEntries as $row): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                        <td><?php echo htmlspecialchars($row['action']); ?></td>
                        <td><?php echo htmlspecialchars($row['description']); ?></td>
                        <td><?php echo htmlspecialchars($row['ip_address']); ?></td>
                        <td><?php echo htmlspecialchars($row['user_agent']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <form method="post" action="export_audit.php" class="export-form">
                <button type="submit" class="btn btn-primary">Export CSV</button>
            </form>
        </section>
    </main>
    <?php include __DIR__ . '/partials/footer.php'; ?>
</body>
</html>
