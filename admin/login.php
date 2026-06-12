<?php
/**
 * LegalFlow - Admin Login
 * 
 * Authenticates the firm administrator.
 * Default credentials: admin@legalflow.co.za / admin123
 * (Must be changed on first login)
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';

$error = '';

// If already logged in, redirect
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: dashboard.php');
    exit;
}

// Handle login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter your email and password.';
    } else {
        if (loginAdmin($email, $password)) {
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Invalid credentials. Please try again.';
        }
    }
}

$csrftoken = generateCsrfToken();

$firmName = getSetting('firm_name');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body class="login-page">
    <div class="login-card">
        <div style="text-align:center;margin-bottom:1.5rem;">
            <h2><?= APP_NAME ?></h2>
            <p class="login-subtitle">Administrator Portal</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="message message-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrftoken) ?>">
            <div class="form-group">
                <label for="email">Admin Email</label>
                <input type="email" id="email" name="email" required placeholder="admin@legalflow.co.za" autocomplete="email">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="Enter password" autocomplete="current-password">
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg">Sign In</button>
            </div>
        </form>

        <p style="text-align:center;font-size:0.85rem;color:var(--gray-400);margin-top:1rem;">
            <a href="../lawyer/login.php">Lawyer Login</a> &middot;
            <a href="../index.php">Client Booking</a>
        </p>
    </div>
</body>
</html>
