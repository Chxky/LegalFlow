<?php
/**
 * LegalFlow - Lawyer Settings
 * 
 * Manage working hours (availability template), hourly rate, bio, phone number.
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

$message = '';
$messageType = '';

// ─── Handle Form Submission ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['action']) && $_POST['action'] === 'update_profile') {
            // Update lawyer profile
            $stmt = $db->prepare("
                UPDATE lawyers SET name = ?, surname = ?, email = ?, phone = ?, bio = ?, hourly_rate = ?
                WHERE id = ?
            ");
            $stmt->execute([
                trim($_POST['name']),
                trim($_POST['surname']),
                trim($_POST['email']),
                trim($_POST['phone']),
                trim($_POST['bio']),
                (float)($_POST['hourly_rate'] ?? 0),
                $lawyerId
            ]);
            $message = 'Profile updated successfully.';
            $messageType = 'success';
        }

        if (isset($_POST['action']) && $_POST['action'] === 'update_availability') {
            // Delete existing availability
            $stmt = $db->prepare("DELETE FROM availability WHERE lawyer_id = ?");
            $stmt->execute([$lawyerId]);

            // Insert new availability
            $stmt = $db->prepare("
                INSERT INTO availability (lawyer_id, day_of_week, start_time, end_time, slot_interval_minutes)
                VALUES (?, ?, ?, ?, ?)
            ");

            $days = $_POST['days'] ?? [];
            $startTimes = $_POST['start_time'] ?? [];
            $endTimes = $_POST['end_time'] ?? [];
            $interval = (int)($_POST['slot_interval'] ?? 60);

            foreach ($days as $day) {
                $day = (int)$day;
                if ($day >= 1 && $day <= 7) {
                    $start = $startTimes[$day] ?? '09:00';
                    $end   = $endTimes[$day] ?? '17:00';
                    $stmt->execute([$lawyerId, $day, $start, $end, $interval]);
                }
            }

            $message = 'Availability updated successfully.';
            $messageType = 'success';
        }

        if (isset($_POST['action']) && $_POST['action'] === 'change_password') {
            $current = $_POST['current_password'] ?? '';
            $newPass = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            // Verify current password
            $stmt = $db->prepare("SELECT password_hash FROM lawyers WHERE id = ?");
            $stmt->execute([$lawyerId]);
            $currentHash = $stmt->fetchColumn();

            if (!password_verify($current, $currentHash)) {
                $message = 'Current password is incorrect.';
                $messageType = 'error';
            } elseif (strlen($newPass) < 6) {
                $message = 'New password must be at least 6 characters.';
                $messageType = 'error';
            } elseif ($newPass !== $confirm) {
                $message = 'Passwords do not match.';
                $messageType = 'error';
            } else {
                $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE lawyers SET password_hash = ? WHERE id = ?");
                $stmt->execute([$newHash, $lawyerId]);
                $message = 'Password changed successfully.';
                $messageType = 'success';
            }
        }
    } catch (Exception $e) {
        error_log("LegalFlow Settings Error: " . $e->getMessage());
        $message = 'An error occurred. Please try again.';
        $messageType = 'error';
    }
}

// ─── Fetch current data ───────────────────────────────────────────────────
$stmt = $db->prepare("SELECT * FROM lawyers WHERE id = ?");
$stmt->execute([$lawyerId]);
$lawyer = $stmt->fetch(PDO::FETCH_ASSOC);

// Fetch current availability
$stmt = $db->prepare("SELECT * FROM availability WHERE lawyer_id = ? ORDER BY day_of_week");
$stmt->execute([$lawyerId]);
$availability = $stmt->fetchAll(PDO::FETCH_ASSOC);

$availByDay = [];
foreach ($availability as $a) {
    $availByDay[$a['day_of_week']] = $a;
}

$daysOfWeek = unserialize(DAYS_OF_WEEK);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="../assets/css/styles.css">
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
                    <a href="clients.php" class="btn btn-outline">Clients</a>
                    <a href="journal.php" class="btn btn-outline">Journal</a>
                    <a href="settings.php" class="btn btn-outline" style="color:var(--gold);border-color:var(--gold);">Settings</a>
                    <a href="logout.php" class="btn btn-outline">Sign Out</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <div class="dash-header">
            <div class="header-content" style="padding:0 1.25rem;">
                <h2>Settings</h2>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message message-<?= $messageType ?>"><?= $message ?></div>
        <?php endif; ?>

        <!-- Profile Settings -->
        <div class="settings-section">
            <h3>Profile</h3>
            <form method="POST">
                <input type="hidden" name="action" value="update_profile">
                <div class="form-row two-col">
                    <div class="form-group">
                        <label for="name">First Name</label>
                        <input type="text" id="name" name="name" value="<?= htmlspecialchars($lawyer['name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="surname">Surname</label>
                        <input type="text" id="surname" name="surname" value="<?= htmlspecialchars($lawyer['surname']) ?>" required>
                    </div>
                </div>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($lawyer['email']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="phone">Phone (WhatsApp)</label>
                        <input type="tel" id="phone" name="phone" value="<?= htmlspecialchars($lawyer['phone']) ?>" required>
                    </div>
                </div>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label for="hourly_rate">Hourly Rate (ZAR)</label>
                        <input type="number" id="hourly_rate" name="hourly_rate" value="<?= $lawyer['hourly_rate'] ?: getSetting('default_hourly_rate') ?>" min="0" step="50">
                    </div>
                </div>
                <div class="form-group">
                    <label for="bio">Professional Bio</label>
                    <textarea id="bio" name="bio" rows="4"><?= htmlspecialchars($lawyer['bio']) ?></textarea>
                    <span class="field-hint">Describe your specialisation and experience. This appears on your public profile.</span>
                </div>
                <button type="submit" class="btn btn-primary">Save Profile</button>
            </form>
        </div>

        <!-- Availability Settings -->
        <div class="settings-section">
            <h3>Working Hours</h3>
            <p class="field-hint">Set your weekly availability. Slots outside these hours won't be bookable.</p>
            <form method="POST">
                <input type="hidden" name="action" value="update_availability">
                <div class="form-group">
                    <label for="slot_interval">Appointment Duration (minutes)</label>
                    <select id="slot_interval" name="slot_interval">
                        <option value="30">30 minutes</option>
                        <option value="60" selected>1 hour</option>
                        <option value="90">90 minutes</option>
                        <option value="120">2 hours</option>
                    </select>
                </div>

                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Day</th>
                                <th>Working</th>
                                <th>Start Time</th>
                                <th>End Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($daysOfWeek as $dayNum => $dayName): ?>
                                <?php $avail = $availByDay[$dayNum] ?? null; ?>
                                <tr>
                                    <td><?= $dayName ?></td>
                                    <td>
                                        <input type="checkbox" name="days[]" value="<?= $dayNum ?>"
                                               <?= $avail ? 'checked' : '' ?>>
                                    </td>
                                    <td>
                                        <input type="time" name="start_time[<?= $dayNum ?>]"
                                               value="<?= $avail ? $avail['start_time'] : '09:00' ?>"
                                               style="width:120px;">
                                    </td>
                                    <td>
                                        <input type="time" name="end_time[<?= $dayNum ?>]"
                                               value="<?= $avail ? $avail['end_time'] : '17:00' ?>"
                                               style="width:120px;">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button type="submit" class="btn btn-primary" style="margin-top:1rem;">Save Availability</button>
            </form>
        </div>

        <!-- Change Password -->
        <div class="settings-section">
            <h3>Change Password</h3>
            <form method="POST">
                <input type="hidden" name="action" value="change_password">
                <div class="form-row two-col" style="max-width:500px;">
                    <div class="form-group">
                        <label for="current_password">Current Password</label>
                        <input type="password" id="current_password" name="current_password" required>
                    </div>
                </div>
                <div class="form-row two-col" style="max-width:500px;">
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <input type="password" id="new_password" name="new_password" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                    </div>
                </div>
                <button type="submit" class="btn btn-outline">Change Password</button>
            </form>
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
