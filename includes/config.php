<?php
/**
 * LegalFlow - Configuration & Database Setup
 * 
 * Handles:
 * - Loading environment variables from .env
 * - SQLite database connection with WAL mode
 * - Automatic table creation on first run
 * - Error logging
 * 
 * South African shared hosting compatible (PHP 8.x, SQLite3)
 */

// Prevent direct access
if (!defined('LEGALFLOW')) {
    http_response_code(403);
    exit('Access denied.');
}

// ─── HTTP Security Headers ─────────────────────────────────────────────────
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https:;");
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// ─── PHP Extension Check (must run before anything else) ────────────────────
$requiredExts = ['pdo_sqlite', 'sqlite3'];
$missingExts = [];
foreach ($requiredExts as $ext) {
    if (!extension_loaded($ext)) {
        $missingExts[] = $ext;
    }
}

if (!empty($missingExts)) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html><head><title>LegalFlow - Configuration Error</title>';
    echo '<style>body{font-family:system-ui,-apple-system,sans-serif;background:linear-gradient(135deg,#0a2647 0%,#1a3a6a 100%);color:#fff;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;}';
    echo '.card{background:#fff;color:#1a1a2e;padding:40px;border-radius:12px;max-width:600px;width:100%;box-shadow:0 10px 40px rgba(0,0,0,0.3);}';
    echo 'h1{font-family:Georgia,"Times New Roman",serif;color:#0a2647;font-size:1.6rem;margin:0 0 5px 0;}';
    echo '.gold{color:#c9a84c;}';
    echo 'h2{font-size:1rem;color:#666;font-weight:normal;margin:0 0 20px 0;}';
    echo 'code{background:#f0f0f0;padding:2px 8px;border-radius:4px;font-size:0.9rem;}';
    echo 'ul{line-height:2;padding-left:20px;}';
    echo 'li{color:#333;}';
    echo '.icon{font-size:2.5rem;margin-bottom:10px;}';
    echo '</style></head><body>';
    echo '<div class="card">';
    echo '<div class="icon">&#9888;</div>';
    echo '<h1>LegalFlow <span class="gold">&#9670;</span></h1>';
    echo '<h2>Server Configuration Required</h2>';
    echo '<p>The following PHP extensions are <strong>required</strong> but not available:</p>';
    echo '<ul>';
    foreach ($missingExts as $ext) {
        $suggestions = [
            'sqlite3'    => 'Install php-sqlite3 or enable <code>extension=sqlite3</code> in php.ini',
            'pdo_sqlite' => 'Install php-pdo-sqlite or enable <code>extension=pdo_sqlite</code> in php.ini',
        ];
        echo '<li><strong>' . htmlspecialchars($ext) . '</strong><br><small style="color:#888;">' . ($suggestions[$ext] ?? 'Enable this extension in php.ini') . '</small></li>';
    }
    echo '</ul>';
    echo '<p style="background:#fff3cd;border:1px solid #ffeeba;padding:12px;border-radius:8px;color:#856404;font-size:0.85rem;margin-top:20px;">';
    echo '<strong>&#128161; Tip:</strong> Contact your hosting provider to enable these extensions. Most South African hosts (HOSTAFRICA, Hetzner, Truehost) support SQLite. In cPanel, go to <strong>Select PHP Version</strong> &rarr; enable <strong>sqlite3</strong> and <strong>pdo_sqlite</strong>.';
    echo '</p>';
    echo '<p style="color:#999;font-size:0.8rem;margin-top:15px;border-top:1px solid #eee;padding-top:15px;">After enabling, refresh this page.</p>';
    echo '</div></body></html>';
    exit;
}

// ─── Optional Extensions (graceful fallback) ───────────────────────────────
define('EXT_MBSTRING', extension_loaded('mbstring'));
define('EXT_FILEINFO', extension_loaded('fileinfo'));
define('EXT_CURL',    extension_loaded('curl'));
define('EXT_JSON',    extension_loaded('json'));
define('EXT_OPENSSL', extension_loaded('openssl'));

// ─── Ensure logs directory exists ─────────────────────────────────────────
$logDir = __DIR__ . '/../logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}

// ─── Error Reporting ───────────────────────────────────────────────────────
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('log_errors', '1');
ini_set('error_log', $logDir . '/error.log');

// ─── Load .env File ────────────────────────────────────────────────────────
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        // Skip comments
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        // Parse KEY="VALUE" or KEY=VALUE
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            // Remove surrounding quotes if present
            if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

// ─── Helper: Get env with default ──────────────────────────────────────────
function env(string $key, string $default = ''): string {
    $value = getenv($key);
    return $value !== false && $value !== '' ? $value : $default;
}

// ─── Database Connection ───────────────────────────────────────────────────
if (getenv('VERCEL') || getenv('VERCEL_ENV')) {
    define('DB_PATH', '/tmp/database.sqlite');
} else {
    define('DB_PATH', __DIR__ . '/../database/database.sqlite');
}

/**
 * Get SQLite database connection with WAL mode for better concurrency.
 * Creates database directory if it doesn't exist.
 */
function getDB(): PDO {
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $dbDir = dirname(DB_PATH);
    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0777, true);
    }

    try {
        $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Enable WAL mode for better concurrent access
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');

        // Auto-create tables on first run
        initializeDatabase($pdo);

        return $pdo;
    } catch (PDOException $e) {
        error_log("LegalFlow DB Error: " . $e->getMessage());
        http_response_code(500);
        die('Database connection failed. Please check the error log.');
    }
}

/**
 * Initialize database schema. Creates all tables if they don't exist,
 * and inserts default data (admin user, demo lawyer, default settings).
 */
function initializeDatabase(PDO $pdo): void {
    // ─── Create lawyers table ──────────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lawyers (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            name          TEXT NOT NULL,
            surname       TEXT NOT NULL,
            email         TEXT NOT NULL UNIQUE,
            phone         TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            bio           TEXT DEFAULT '',
            profile_pic   TEXT DEFAULT '',
            hourly_rate   REAL DEFAULT 0,
            is_active     INTEGER DEFAULT 1,
            created_at    TEXT DEFAULT (datetime('now'))
        )
    ");

    // ─── Create appointments table ─────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS appointments (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            lawyer_id        INTEGER NOT NULL,
            client_name      TEXT NOT NULL,
            client_email     TEXT NOT NULL,
            client_phone     TEXT NOT NULL,
            appointment_date TEXT NOT NULL,
            appointment_time TEXT NOT NULL,
            case_type        TEXT NOT NULL DEFAULT 'Other',
            urgency          TEXT NOT NULL DEFAULT 'Medium',
            description      TEXT DEFAULT '',
            status           TEXT NOT NULL DEFAULT 'pending',
            duration_minutes INTEGER DEFAULT NULL,
            total_fee        REAL DEFAULT NULL,
            created_at       TEXT DEFAULT (datetime('now')),
            reminder_sent    INTEGER DEFAULT 0,
            lawyer_notes     TEXT DEFAULT '',
            invoice_sent     INTEGER DEFAULT 0,
            FOREIGN KEY (lawyer_id) REFERENCES lawyers(id) ON DELETE CASCADE
        )
    ");

    // ─── Create documents table ────────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS documents (
            id              INTEGER PRIMARY KEY AUTOINCREMENT,
            appointment_id  INTEGER DEFAULT NULL,
            client_email    TEXT NOT NULL,
            file_name       TEXT NOT NULL,
            original_name   TEXT NOT NULL,
            upload_path     TEXT NOT NULL,
            uploaded_at     TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL
        )
    ");

    // ─── Create availability table ─────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS availability (
            id                  INTEGER PRIMARY KEY AUTOINCREMENT,
            lawyer_id           INTEGER NOT NULL,
            day_of_week         INTEGER NOT NULL CHECK(day_of_week BETWEEN 1 AND 7),
            start_time          TEXT NOT NULL,
            end_time            TEXT NOT NULL,
            slot_interval_minutes INTEGER DEFAULT 60,
            is_available        INTEGER DEFAULT 1,
            FOREIGN KEY (lawyer_id) REFERENCES lawyers(id) ON DELETE CASCADE
        )
    ");

    // ─── Create settings table ─────────────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            setting_key  TEXT NOT NULL UNIQUE,
            setting_value TEXT NOT NULL DEFAULT ''
        )
    ");

    // ─── Create journal entries table ──────────────────────────────────────
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS journal_entries (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            lawyer_id         INTEGER NOT NULL,
            client_email      TEXT DEFAULT NULL,
            appointment_id    INTEGER DEFAULT NULL,
            title             TEXT NOT NULL,
            entry_type        TEXT NOT NULL,
            content           TEXT NOT NULL,
            security_level    TEXT NOT NULL DEFAULT 'Confidential',
            billing_status    TEXT NOT NULL DEFAULT 'Non-Billable',
            duration_minutes  INTEGER DEFAULT 0,
            created_at        TEXT DEFAULT (datetime('now')),
            FOREIGN KEY (lawyer_id) REFERENCES lawyers(id) ON DELETE CASCADE,
            FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL
        )
    ");

        // ─── Create audit_log table ────────────────────────────────────────
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS audit_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                lawyer_id INTEGER NOT NULL,
                action TEXT NOT NULL,
                description TEXT NOT NULL,
                ip_address TEXT,
                user_agent TEXT,
                created_at TEXT DEFAULT (datetime('now')),
                FOREIGN KEY (lawyer_id) REFERENCES lawyers(id) ON DELETE CASCADE
            )
        ");

        // ─── Create whatsapp_messages table ─────────────────────────────────────
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS whatsapp_messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                lawyer_id INTEGER NOT NULL,
                client_phone TEXT NOT NULL,
                message TEXT NOT NULL,
                direction TEXT NOT NULL CHECK(direction IN ('outbound','inbound')),
                status TEXT NOT NULL,
                sent_at TEXT DEFAULT (datetime('now')),
                FOREIGN KEY (lawyer_id) REFERENCES lawyers(id) ON DELETE CASCADE
            )
        ");

        // ─── Create invoice_ledger table ────────────────────────────────────────
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS invoice_ledger (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                appointment_id INTEGER NOT NULL,
                invoice_path TEXT NOT NULL,
                exported_at TEXT DEFAULT (datetime('now')),
                format TEXT NOT NULL,
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
            )
        ");

    // ─── Schema migrations for existing databases ─────────────────────────
    try {
        $pdo->exec("SELECT is_available FROM availability LIMIT 1");
    } catch (PDOException $e) {
        // Column doesn't exist yet — add it
        try {
            $pdo->exec("ALTER TABLE availability ADD COLUMN is_available INTEGER DEFAULT 1");
        } catch (PDOException $e2) {
            error_log("LegalFlow Migration: Failed to add is_available column: " . $e2->getMessage());
        }
    }

    // ─── Check if default data needs to be inserted ────────────────────────
    $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM settings");
    $settingsCount = $stmt->fetch(PDO::FETCH_ASSOC)['cnt'];

    if ($settingsCount === 0) {
        // Insert default settings
        $defaultSettings = [
            ['firm_name', 'Mafikeng Legal Practice'],
            ['firm_address', '123 Main Street, Mafikeng, 2745'],
            ['firm_phone', '+27181234567'],
            ['firm_email', 'info@legalflow.co.za'],
            ['firm_vat_number', ''],
            ['default_hourly_rate', '1500.00'],
            ['reminder_hours_before', '24'],
            ['data_retention_years', '6'],
            ['admin_email', env('ADMIN_EMAIL', 'admin@legalflow.co.za')],
            ['admin_password_hash', password_hash(env('ADMIN_PASSWORD', 'admin123'), PASSWORD_DEFAULT)],
            ['twilio_sid', env('TWILIO_SID', '')],
            ['twilio_token', env('TWILIO_TOKEN', '')],
            ['twilio_whatsapp_number', env('TWILIO_WHATSAPP_NUMBER', '')],
            ['smtp_host', env('SMTP_HOST', '')],
            ['smtp_port', env('SMTP_PORT', '587')],
            ['smtp_username', env('SMTP_USERNAME', '')],
            ['smtp_password', env('SMTP_PASSWORD', '')],
            ['smtp_encryption', env('SMTP_ENCRYPTION', 'tls')],
            ['app_url', env('APP_URL', 'http://localhost/legalflow')],
        ];

        $insert = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
        ");
        foreach ($defaultSettings as $setting) {
            $insert->execute($setting);
        }
    }

    // ─── Create demo lawyer if none exist ──────────────────────────────────
    $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM lawyers");
    $lawyerCount = $stmt->fetch(PDO::FETCH_ASSOC)['cnt'];

    if ($lawyerCount === 0) {
        $demoPasswordHash = password_hash('demopass', PASSWORD_DEFAULT);
        $pdo->prepare("
            INSERT INTO lawyers (name, surname, email, phone, password_hash, bio, hourly_rate)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            'Thabo',
            'Molefe',
            'demo@legalflow.co.za',
            '+27721234567',
            $demoPasswordHash,
            'Specialising in Family Law, Criminal Defence, and Property Law. Practising in Mafikeng and surrounding areas for over 10 years.',
            1500.00
        ]);

        // Set default availability for demo lawyer (Mon-Fri, 9am-5pm)
        $lawyerId = $pdo->lastInsertId();
        $insertAvail = $pdo->prepare("
            INSERT INTO availability (lawyer_id, day_of_week, start_time, end_time, slot_interval_minutes)
            VALUES (?, ?, ?, ?, ?)
        ");
        for ($day = 1; $day <= 5; $day++) {
            $insertAvail->execute([$lawyerId, $day, '09:00', '17:00', 60]);
        }
    }

    // ─── Ensure uploads directory is protected ─────────────────────────────
    $uploadsDir = __DIR__ . '/../uploads';
    if (!is_dir($uploadsDir)) {
        mkdir($uploadsDir, 0755, true);
    }
    $htaccessPath = $uploadsDir . '/.htaccess';
    if (!file_exists($htaccessPath)) {
        file_put_contents($htaccessPath, "Deny from all\n");
    }
}

/**
 * Get a setting value from the database
 */
function getSetting(string $key, string $default = ''): string {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row['setting_value'] : $default;
    } catch (Exception $e) {
        error_log("LegalFlow: Error getting setting '$key': " . $e->getMessage());
        return $default;
    }
}

/**
 * Update a setting value in the database
 */
function setSetting(string $key, string $value): bool {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
            ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value
        ");
        return $stmt->execute([$key, $value]);
    } catch (Exception $e) {
        error_log("LegalFlow: Error setting '$key': " . $e->getMessage());
        return false;
    }
}
