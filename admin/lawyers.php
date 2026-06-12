<?php
/**
 * LegalFlow - Admin: Manage Lawyers
 * 
 * CRUD operations for attorney profiles.
 * Admin can add, edit, disable, and reset passwords for lawyers.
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

$message = '';
$messageType = '';

// ─── Handle Actions ───────────────────────────────────────────────────────
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
            $message = 'Invalid security token. Please refresh and try again.';
            $messageType = 'error';
        } else {
            // Add new lawyer
        if ($_POST['action'] === 'add') {
            $name      = trim($_POST['name'] ?? '');
            $surname   = trim($_POST['surname'] ?? '');
            $email     = trim($_POST['email'] ?? '');
            $phone     = trim($_POST['phone'] ?? '');
            $bio       = trim($_POST['bio'] ?? '');
            $hourlyRate = (float)($_POST['hourly_rate'] ?? 0);

            if (empty($name) || empty($surname) || empty($email) || empty($phone)) {
                $message = 'Name, surname, email, and phone are required.';
                $messageType = 'error';
            } else {
                // Generate random password
                $tempPassword = bin2hex(random_bytes(6)); // 12 chars
                $passwordHash = password_hash($tempPassword, PASSWORD_DEFAULT);

                $stmt = $db->prepare("
                    INSERT INTO lawyers (name, surname, email, phone, password_hash, bio, hourly_rate)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$name, $surname, $email, $phone, $passwordHash, $bio, $hourlyRate]);

                $lawyerId = $db->lastInsertId();

                // Set default availability (Mon-Fri, 9-5)
                $insertAvail = $db->prepare("
                    INSERT INTO availability (lawyer_id, day_of_week, start_time, end_time, slot_interval_minutes)
                    VALUES (?, ?, ?, ?, ?)
                ");
                for ($day = 1; $day <= 5; $day++) {
                    $insertAvail->execute([$lawyerId, $day, '09:00', '17:00', 60]);
                }

                $message = "Lawyer added successfully! Temporary password: <strong>$tempPassword</strong> (share securely with the lawyer).";
                $messageType = 'success';
            }
        }

        // Edit lawyer
        if ($_POST['action'] === 'edit') {
            $id        = (int)($_POST['lawyer_id'] ?? 0);
            $name      = trim($_POST['name'] ?? '');
            $surname   = trim($_POST['surname'] ?? '');
            $email     = trim($_POST['email'] ?? '');
            $phone     = trim($_POST['phone'] ?? '');
            $bio       = trim($_POST['bio'] ?? '');
            $hourlyRate = (float)($_POST['hourly_rate'] ?? 0);
            $isActive  = isset($_POST['is_active']) ? 1 : 0;

            $stmt = $db->prepare("
                UPDATE lawyers SET name=?, surname=?, email=?, phone=?, bio=?, hourly_rate=?, is_active=?
                WHERE id=?
            ");
            $stmt->execute([$name, $surname, $email, $phone, $bio, $hourlyRate, $isActive, $id]);

            $message = 'Lawyer profile updated.';
            $messageType = 'success';
        }

        // Reset password
        if ($_POST['action'] === 'reset_password') {
            $id = (int)($_POST['lawyer_id'] ?? 0);
            $newPassword = bin2hex(random_bytes(6));
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);

            $stmt = $db->prepare("UPDATE lawyers SET password_hash = ? WHERE id = ?");
            $stmt->execute([$hash, $id]);

            $message = "Password reset. New password: <strong>$newPassword</strong> (share securely with the lawyer).";
            $messageType = 'success';
        }
        }
    }
} catch (Exception $e) {
    error_log("LegalFlow Admin Lawyers Error: " . $e->getMessage());
    $message = 'An error occurred. ' . $e->getMessage();
    $messageType = 'error';
}

$csrftoken = generateCsrfToken();

// ─── Fetch all lawyers ────────────────────────────────────────────────────
$stmt = $db->query("SELECT * FROM lawyers ORDER BY is_active DESC, name ASC");
$lawyers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Editing mode
$editLawyer = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM lawyers WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editLawyer = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Lawyers - <?= APP_NAME ?> Admin</title>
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
                <h2>Manage Lawyers</h2>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message message-<?= $messageType ?>"><?= $message ?></div>
        <?php endif; ?>

        <!-- Add/Edit Lawyer -->
        <div class="settings-section">
            <h3><?= $editLawyer ? 'Edit Lawyer' : 'Add New Lawyer' ?></h3>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrftoken) ?>">
                <input type="hidden" name="action" value="<?= $editLawyer ? 'edit' : 'add' ?>">
                <?php if ($editLawyer): ?>
                    <input type="hidden" name="lawyer_id" value="<?= $editLawyer['id'] ?>">
                <?php endif; ?>

                <div class="form-row two-col">
                    <div class="form-group">
                        <label>First Name</label>
                        <input type="text" name="name" required value="<?= $editLawyer ? htmlspecialchars($editLawyer['name']) : '' ?>">
                    </div>
                    <div class="form-group">
                        <label>Surname</label>
                        <input type="text" name="surname" required value="<?= $editLawyer ? htmlspecialchars($editLawyer['surname']) : '' ?>">
                    </div>
                </div>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="email" required value="<?= $editLawyer ? htmlspecialchars($editLawyer['email']) : '' ?>">
                    </div>
                    <div class="form-group">
                        <label>Phone (WhatsApp)</label>
                        <input type="tel" name="phone" required value="<?= $editLawyer ? htmlspecialchars($editLawyer['phone']) : '' ?>">
                    </div>
                </div>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label>Hourly Rate (ZAR)</label>
                        <input type="number" name="hourly_rate" value="<?= $editLawyer ? $editLawyer['hourly_rate'] : getSetting('default_hourly_rate') ?>" min="0" step="50">
                    </div>
                    <?php if ($editLawyer): ?>
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="is_active" value="1" <?= $editLawyer['is_active'] ? 'checked' : '' ?>>
                                Active
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Professional Bio</label>
                    <textarea name="bio" rows="3"><?= $editLawyer ? htmlspecialchars($editLawyer['bio']) : '' ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary">
                    <?= $editLawyer ? 'Update Lawyer' : 'Add Lawyer' ?>
                </button>
                <?php if ($editLawyer): ?>
                    <a href="lawyers.php" class="btn btn-outline">Cancel</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Lawyer List -->
        <div class="form-step">
            <h3>All Lawyers</h3>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Rate</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lawyers as $lawyer): ?>
                            <tr style="<?= !$lawyer['is_active'] ? 'opacity:0.5;' : '' ?>">
                                <td><strong><?= htmlspecialchars($lawyer['name'] . ' ' . $lawyer['surname']) ?></strong></td>
                                <td><?= htmlspecialchars($lawyer['email']) ?></td>
                                <td><?= formatPhoneDisplay($lawyer['phone']) ?></td>
                                <td><?= CURRENCY ?><?= number_format($lawyer['hourly_rate'], 0) ?></td>
                                <td><?= $lawyer['is_active'] ? '<span class="status-badge status-completed">Active</span>' : '<span class="status-badge status-cancelled">Inactive</span>' ?></td>
                                <td>
                                    <div class="action-btns">
                                        <a href="?edit=<?= $lawyer['id'] ?>" class="btn btn-sm btn-outline">Edit</a>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrftoken) ?>">
                                            <input type="hidden" name="action" value="reset_password">
                                            <input type="hidden" name="lawyer_id" value="<?= $lawyer['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" onclick="return confirm('Reset password for <?= htmlspecialchars($lawyer['name']) ?>?')">Reset Pwd</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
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
