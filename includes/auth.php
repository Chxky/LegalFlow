<?php
/**
 * LegalFlow - Authentication & Session Management
 * 
 * Handles:
 * - Lawyer login sessions with 60-minute timeout
 * - Admin login sessions
 * - Session regeneration after login
 * - Permission checks for lawyer vs admin areas
 * - Secure logout
 */

// ─── Hardened Session Configuration ──────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    if (headers_sent() === false) {
        // Enforce secure session cookies
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Strict');
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || getenv('VERCEL')) {
            ini_set('session.cookie_secure', '1');
        }
        ini_set('session.use_strict_mode', '1');
        
        session_start();
    }
}

/**
 * Regenerate session ID to prevent session fixation attacks.
 * Call after successful login.
 */
function regenerateSession(): void {
    session_regenerate_id(true);
}

/**
 * Check if a session has timed out (60 minutes inactivity).
 * Updates last activity time if session is still valid.
 */
function checkSessionTimeout(): void {
    if (isset($_SESSION['last_activity'])) {
        $inactive = time() - $_SESSION['last_activity'];
        if ($inactive > SESSION_TIMEOUT) {
            // Session expired
            session_unset();
            session_destroy();
            $_SESSION = [];
            return;
        }
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Require lawyer authentication. Redirects to login page if not authenticated.
 * Call at the top of all lawyer-area pages.
 */
function requireLawyerAuth(): void {
    checkSessionTimeout();

    if (!isset($_SESSION['lawyer_id'])) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Require admin authentication. Redirects to admin login if not authenticated.
 * Call at the top of all admin-area pages.
 */
function requireAdminAuth(): void {
    checkSessionTimeout();

    if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
        header('Location: login.php');
        exit;
    }
}

/**
 * Log in a lawyer. Returns true on success, false on failure.
 *
 * @param string $email    Lawyer's email
 * @param string $password Plain-text password
 * @return bool
 */
function loginLawyer(string $email, string $password): bool {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT id, name, surname, email, password_hash, is_active
            FROM lawyers
            WHERE email = ? AND is_active = 1
        ");
        $stmt->execute([$email]);
        $lawyer = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($lawyer && password_verify($password, $lawyer['password_hash'])) {
            regenerateSession();
            $_SESSION['lawyer_id']    = (int) $lawyer['id'];
            $_SESSION['lawyer_name']  = $lawyer['name'] . ' ' . $lawyer['surname'];
            $_SESSION['lawyer_email'] = $lawyer['email'];
            $_SESSION['user_type']    = 'lawyer';
            $_SESSION['last_activity'] = time();
            return true;
        }

        return false;
    } catch (Exception $e) {
        error_log("LegalFlow Auth Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Log in as admin. Returns true on success.
 *
 * @param string $email    Admin email
 * @param string $password Plain-text password
 * @return bool
 */
function loginAdmin(string $email, string $password): bool {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'admin_email'");
        $stmt->execute();
        $adminEmail = $stmt->fetchColumn();

        $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'admin_password_hash'");
        $stmt->execute();
        $adminHash = $stmt->fetchColumn();

        if ($email === $adminEmail && password_verify($password, $adminHash)) {
            regenerateSession();
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_email']     = $email;
            $_SESSION['user_type']       = 'admin';
            $_SESSION['last_activity']   = time();
            return true;
        }

        return false;
    } catch (Exception $e) {
        error_log("LegalFlow Admin Auth Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Get the currently logged-in lawyer's ID, or null if not logged in.
 */
function getCurrentLawyerId(): ?int {
    return $_SESSION['lawyer_id'] ?? null;
}

/**
 * Get the currently logged-in lawyer's display name.
 */
function getCurrentLawyerName(): string {
    return $_SESSION['lawyer_name'] ?? '';
}

/**
 * Get the current user type ('lawyer', 'admin', or null).
 */
function getUserType(): ?string {
    return $_SESSION['user_type'] ?? null;
}

/**
 * Destroy the current session (logout).
 */
function logout(): void {
    session_unset();
    session_destroy();
    $_SESSION = [];

    // Delete session cookie
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
}

/**
 * Generate a CSRF token and store it in session.
 */
function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify a CSRF token against the session-stored token.
 */
function verifyCsrfToken(string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}
