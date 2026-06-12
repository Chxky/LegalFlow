<?php
/**
 * LegalFlow - Admin System Settings
 * 
 * Configure firm name, logo, contact details, Twilio API keys,
 * SMTP email, reminder lead time, default hourly rate.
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

// ─── Handle Form Submission ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $message = 'Invalid security token. Please refresh and try again.';
        $messageType = 'error';
    } else {
        try {
            if (isset($_POST['action'])) {
            $configFields = [
                'firm_name', 'firm_address', 'firm_phone', 'firm_email',
                'firm_vat_number', 'default_hourly_rate', 'reminder_hours_before',
                'data_retention_years', 'app_url',
                'twilio_sid', 'twilio_token', 'twilio_whatsapp_number',
                'smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_encryption',
            ];

            foreach ($configFields as $field) {
                if (isset($_POST[$field])) {
                    if ($field === 'smtp_password' && empty($_POST[$field])) {
                        continue; // Don't overwrite password with empty
                    }
                    setSetting($field, trim($_POST[$field]));
                }
            }

            // Handle admin password change
            if (!empty($_POST['admin_password'])) {
                $newHash = password_hash($_POST['admin_password'], PASSWORD_DEFAULT);
                setSetting('admin_password_hash', $newHash);
            }

            $message = 'Settings saved successfully.';
            $messageType = 'success';
        }
    } catch (Exception $e) {
        error_log("LegalFlow Admin Settings Error: " . $e->getMessage());
        $message = 'An error occurred while saving settings.';
        $messageType = 'error';
    }
}

$csrftoken = generateCsrfToken();

// ─── Fetch current settings ───────────────────────────────────────────────
$settings = [];
$stmt = $db->query("SELECT setting_key, setting_value FROM settings");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - <?= APP_NAME ?> Admin</title>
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
                    <a href="reports.php" class="btn btn-outline">Reports</a>
                    <a href="dashboard.php" class="btn btn-outline">&#8592; Back</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container">
        <div class="dash-header">
            <div class="header-content" style="padding:0 1.25rem;">
                <h2>System Settings</h2>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message message-<?= $messageType ?>"><?= $message ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrftoken) ?>">
            <input type="hidden" name="action" value="update">

            <!-- Firm Details -->
            <div class="settings-section">
                <h3>Firm Details</h3>
                <div class="form-group">
                    <label>Firm Name</label>
                    <input type="text" name="firm_name" value="<?= htmlspecialchars($settings['firm_name'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Firm Address</label>
                    <textarea name="firm_address" rows="2"><?= htmlspecialchars($settings['firm_address'] ?? '') ?></textarea>
                </div>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="tel" name="firm_phone" value="<?= htmlspecialchars($settings['firm_phone'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" name="firm_email" value="<?= htmlspecialchars($settings['firm_email'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label>VAT Number (Optional)</label>
                        <input type="text" name="firm_vat_number" value="<?= htmlspecialchars($settings['firm_vat_number'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Application URL</label>
                        <input type="url" name="app_url" value="<?= htmlspecialchars($settings['app_url'] ?? '') ?>" placeholder="https://yourdomain.com/legalflow">
                    </div>
                </div>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label>Default Hourly Rate (ZAR)</label>
                        <input type="number" name="default_hourly_rate" value="<?= $settings['default_hourly_rate'] ?? '1500' ?>" step="50">
                    </div>
                    <div class="form-group">
                        <label>Reminder Hours Before</label>
                        <input type="number" name="reminder_hours_before" value="<?= $settings['reminder_hours_before'] ?? '24' ?>" min="1" max="168">
                    </div>
                </div>
                <div class="form-group">
                    <label>Data Retention (years, POPIA)</label>
                    <input type="number" name="data_retention_years" value="<?= $settings['data_retention_years'] ?? '6' ?>" min="1" max="10">
                    <span class="field-hint">After this period, client data will be anonymised.</span>
                </div>
            </div>

            <!-- Twilio / WhatsApp -->
            <div class="settings-section">
                <h3>Twilio WhatsApp API</h3>
                <p class="field-hint">Leave blank to use wa.me links (free, no API). Fill in to enable automatic WhatsApp messaging.</p>
                <div class="form-group">
                    <label>Twilio Account SID</label>
                    <input type="text" name="twilio_sid" value="<?= htmlspecialchars($settings['twilio_sid'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Twilio Auth Token</label>
                    <input type="password" name="twilio_token" value="<?= htmlspecialchars($settings['twilio_token'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>WhatsApp Sender Number (Twilio)</label>
                    <input type="tel" name="twilio_whatsapp_number" value="<?= htmlspecialchars($settings['twilio_whatsapp_number'] ?? '') ?>" placeholder="+14155238886">
                    <span class="field-hint">The WhatsApp number Twilio provisioned for your account.</span>
                </div>
            </div>

            <!-- SMTP Email -->
            <div class="settings-section">
                <h3>SMTP Email (Fallback)</h3>
                <p class="field-hint">Used when WhatsApp is unavailable. Leave blank to use PHP mail() function.</p>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label>SMTP Host</label>
                        <input type="text" name="smtp_host" value="<?= htmlspecialchars($settings['smtp_host'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>SMTP Port</label>
                        <input type="number" name="smtp_port" value="<?= $settings['smtp_port'] ?? '587' ?>">
                    </div>
                </div>
                <div class="form-row two-col">
                    <div class="form-group">
                        <label>SMTP Username</label>
                        <input type="text" name="smtp_username" value="<?= htmlspecialchars($settings['smtp_username'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>SMTP Password</label>
                        <input type="password" name="smtp_password" placeholder="Leave blank to keep current">
                    </div>
                </div>
                <div class="form-group">
                    <label>SMTP Encryption</label>
                    <select name="smtp_encryption">
                        <option value="tls" <?= ($settings['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : '' ?>>TLS</option>
                        <option value="ssl" <?= ($settings['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL</option>
                        <option value="" <?= empty($settings['smtp_encryption']) ? 'selected' : '' ?>>None</option>
                    </select>
                </div>
            </div>

            <!-- Admin Password -->
            <div class="settings-section">
                <h3>Admin Account</h3>
                <div class="form-row two-col" style="max-width:500px;">
                    <div class="form-group">
                        <label>New Admin Password (leave blank to keep current)</label>
                        <input type="password" name="admin_password" minlength="6">
                    </div>
                </div>
            </div>

            <div style="text-align:center;margin:2rem 0;">
                <button type="submit" class="btn btn-primary btn-lg">&#128190; Save All Settings</button>
            </div>
        </form>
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
