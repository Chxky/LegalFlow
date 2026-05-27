<?php
/**
 * LegalFlow - Constants & Configuration Values
 * 
 * Central place for application-wide constants.
 */

// ─── Case Types (South African legal context) ──────────────────────────────
define('CASE_TYPES', serialize([
    'Family'        => 'Family Law (Divorce, Custody, Maintenance)',
    'Criminal'      => 'Criminal Defence',
    'Corporate'     => 'Corporate & Commercial',
    'Labour'        => 'Labour & Employment',
    'Property'      => 'Property & Conveyancing',
    'Notary'        => 'Notary Services',
    'Conveyancing'  => 'Conveyancing',
    'Estate'        => 'Estate Planning & Wills',
    'Civil'         => 'Civil Litigation',
    'Other'         => 'Other',
]));

// ─── Urgency Levels ────────────────────────────────────────────────────────
define('URGENCY_LEVELS', serialize(['Low', 'Medium', 'High', 'Emergency']));

// ─── Appointment Statuses ──────────────────────────────────────────────────
define('STATUSES', serialize(['pending', 'confirmed', 'completed', 'cancelled']));

// ─── Days of Week ──────────────────────────────────────────────────────────
define('DAYS_OF_WEEK', serialize([
    1 => 'Monday',
    2 => 'Tuesday',
    3 => 'Wednesday',
    4 => 'Thursday',
    5 => 'Friday',
    6 => 'Saturday',
    7 => 'Sunday',
]));

// ─── Session Timeout (60 minutes) ──────────────────────────────────────────
define('SESSION_TIMEOUT', 3600);

// ─── Upload Limits ─────────────────────────────────────────────────────────
define('MAX_FILE_SIZE', 10 * 1024 * 1024); // 10 MB
define('MAX_FILES_PER_BOOKING', 3);
define('ALLOWED_FILE_TYPES', serialize(['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']));

// ─── Date/Time Format ──────────────────────────────────────────────────────
define('DATE_FORMAT', 'Y-m-d');
define('TIME_FORMAT', 'H:i');
define('DATETIME_FORMAT', 'Y-m-d H:i:s');
define('DISPLAY_DATE_FORMAT', 'd F Y');
define('DISPLAY_TIME_FORMAT', 'H:i');

// ─── South African Currency ────────────────────────────────────────────────
define('CURRENCY', 'R');
define('CURRENCY_CODE', 'ZAR');

// ─── WhatsApp ──────────────────────────────────────────────────────────────
define('WHATSAPP_BASE_URL', 'https://wa.me/');

// ─── Invoice Prefix ────────────────────────────────────────────────────────
define('INVOICE_PREFIX', 'INV-');

// ─── App Version ───────────────────────────────────────────────────────────
define('APP_VERSION', '1.0.0');
define('APP_NAME', 'LegalFlow');
