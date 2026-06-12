<?php
/**
 * LegalFlow - Lawyer Login
 * 
 * Authenticates lawyers against the database.
 * Session timeout: 60 minutes.
 * Password hashing: password_hash() with PASSWORD_DEFAULT.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$error = '';

// If already logged in, redirect to dashboard
if (isset($_SESSION['lawyer_id'])) {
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
            if (loginLawyer($email, $password)) {
                logAudit(getCurrentLawyerId(), 'login', 'Lawyer logged in successfully');
                header('Location: dashboard.php');
                exit;
            } else {
                $error = 'Invalid credentials or inactive account.';
            }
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
    <title>Lawyer Login - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' fill='%230a2647'/%3E%3Ctext x='50' y='68' font-size='50' text-anchor='middle' fill='%23c9a84c' font-family='serif'%3EL%3C/text%3E%3C/svg%3E">
</head>
<body class="login-page">
    <div class="login-card">
        <div style="text-align:center;margin-bottom:1.5rem;">
            <h2><?= APP_NAME ?></h2>
            <p class="login-subtitle">Lawyer Portal</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="message message-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrftoken) ?>">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required
                       placeholder="your@email.com" autocomplete="email"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required
                       placeholder="Enter your password" autocomplete="current-password">
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg">Sign In</button>
            </div>
        </form>

        <p style="text-align:center;font-size:0.85rem;color:var(--gray-400);margin-top:1rem;">
            <a href="../index.php">&#8592; Back to Booking</a>
        </p>

        <div style="margin-top:1.5rem;padding-top:1rem;border-top:1px solid var(--gray-100);font-size:0.8rem;color:var(--gray-300);text-align:center;">
            <p>Demo account: <strong>demo@legalflow.co.za</strong> / <strong>demopass</strong></p>
        </div>
    </div>
</body>
</html>
