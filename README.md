# LegalFlow — Legal Consultation Management System

**A modern, secure, mobile-friendly system for South African law firms to manage client appointments, intake, document requests, and secure communication.**

Built for sole practitioners, small partnerships, and medium firms. Tailored for the South African legal market with POPIA compliance, offline-first PWA capabilities for rural areas with patchy connectivity, and WhatsApp-native client communication.

---

## Table of Contents

1. [Features](#features)
2. [System Requirements](#system-requirements)
3. [Installation](#installation)
   - [Local Development (PHP Built-in Server)](#local-development-php-built-in-server)
   - [Production (cPanel / Apache)](#production-cpanel--apache)
   - [SSH / CLI Deployment](#ssh--cli-deployment)
4. [Quick Start](#quick-start)
5. [Configuration](#configuration)
6. [Architecture](#architecture)
   - [Directory Structure](#directory-structure)
   - [File-by-File Breakdown](#file-by-file-breakdown)
7. [Database Schema](#database-schema)
8. [API Reference](#api-reference)
   - [REST API (api/api.php)](#rest-api-apiapiphp)
   - [Data Export (api/export.php)](#data-export-apiexportphp)
   - [WhatsApp (api/send_whatsapp.php)](#whatsapp-apisend_whatsappphp)
   - [File Download (download.php)](#file-download-downloadphp)
9. [Cron Jobs](#cron-jobs)
10. [Security Model](#security-model)
11. [PWA & Offline](#pwa--offline)
12. [POPIA Compliance](#popia-compliance)
13. [Testing](#testing)
14. [Troubleshooting](#troubleshooting)
15. [License & Support](#license--support)

---

## Features

- ✅ **WhatsApp-native** — clients receive reminders and confirm with one tap via `wa.me` links or Twilio WhatsApp API
- ✅ **Pre-appointment intake** — clients describe their case, select case type, urgency, and upload documents before the meeting
- ✅ **Automated reminders** — daily cron sends WhatsApp and/or email reminders for next-day appointments
- ✅ **Two-way WhatsApp** — Twilio webhook accepts inbound replies (confirm, reschedule, cancel) and logs them
- ✅ **Offline-first PWA** — service worker + IndexedDB store allows booking submission even on 2G/3G; auto-syncs when online
- ✅ **Built-in billing & invoicing** — auto-calculates fee from duration × hourly rate, generates downloadable PDF invoices
- ✅ **Lawyer dashboard** — calendar view, client management, appointment status management, per-appointment notes
- ✅ **Admin panel** — manage lawyers, configure firm settings, view reports
- ✅ **Local data hosting** — client data stays in South Africa on your own hosting (POPIA compliant)
- ✅ **No complex practice management bloat** — focused on appointment intake and client communication
- ✅ **CSRF protection** on all forms
- ✅ **Session-based auth** with 60-minute timeout and ID regeneration
- ✅ **File upload validation** (type, size, MIME)
- ✅ **Audit logging** for key actions

---

## System Requirements

| Requirement | Details |
|-------------|---------|
| **PHP** | 8.1 or higher (8.2+ recommended) |
| **Extensions** | `pdo_sqlite`, `sqlite3`, `json`, `curl`, `mbstring`, `fileinfo`, `openssl` |
| **SQLite** | Built-in — no separate database server required |
| **Web Server** | Apache 2.4+ with `mod_rewrite`, or PHP built-in server (dev) |
| **cURL** | Required for Twilio WhatsApp API calls |
| **GD / Imagick** | Optional — for potential image processing |

### PHP Extensions Check

All required extensions are enabled by default in PHP 8.2. Verify with:

```bash
php -m | findstr "pdo_sqlite sqlite3 json curl mbstring fileinfo openssl"
```

### Compatible South African Hosting

| Provider | PHP 8.2 | Notes |
|----------|---------|-------|
| **HOSTAFRICA** | Yes | PHP 8.2 in cPanel selector |
| **Truehost South Africa** | Yes | |
| **Hetzner SA** | Yes | |
| **AFRIHOST** | Yes | |
| **Domains.co.za** | Yes | |

---

## Installation

### Local Development (PHP Built-in Server)

> **Prerequisites:** PHP 8.1+ installed and added to PATH.

```bash
# 1. Clone or download the project
cd C:\Projects
git clone https://github.com/yourorg/legalflow.git
cd legalflow

# 2. Copy environment file (no editing needed for local dev)
copy .env.example .env

# 3. Start the built-in server
php -S localhost:8000
```

The app is now running at `http://localhost:8000`. The SQLite database is created automatically on first visit.

> **Note:** The `.env` file at `C:\Users\User\Desktop\LegalFlow\.env` already has `APP_URL="http://localhost:8000"` configured for local development — no manual changes needed.

### Production (cPanel / Apache)

#### Method 1: cPanel File Manager

1. Download the LegalFlow files to your computer
2. Log into cPanel → **File Manager**
3. Navigate to `public_html` (or `www` / `htdocs`)
4. Create a folder called `legalflow`
5. Upload all files into the `legalflow` folder
6. Set permissions:
   - `database/` → **777** (writable — SQLite needs write access)
   - `uploads/` → **755**
   - `logs/` → **755**
7. Copy `.env.example` to `.env` and edit with your firm details
8. Visit `https://yourdomain.com/legalflow/` — the database creates automatically

#### Method 2: FTP Upload

1. Connect via FTP (FileZilla, etc.)
2. Upload all files to `public_html/legalflow/`
3. Set folder permissions as above
4. Copy `.env.example` → `.env`
5. Visit the site to auto-initialize

### SSH / CLI Deployment

```bash
cd /home/youruser/public_html/
git clone https://github.com/yourorg/legalflow.git
cd legalflow
cp .env.example .env
# Edit .env with your details (see Configuration section)
chmod 777 database/
chmod 755 uploads/ logs/
```

A deployment script is included:

```bash
chmod +x deploy.sh
./deploy.sh
```

---

## Quick Start

After installation:

1. **Visit** `https://yourdomain.com/legalflow/` — see the public booking page
2. **Admin panel:** `https://yourdomain.com/legalflow/admin/login.php`
   - Email: `admin@legalflow.co.za`
   - Password: `admin123`
   - **CHANGE THIS PASSWORD IMMEDIATELY!**
3. **Lawyer login:** `https://yourdomain.com/legalflow/lawyer/login.php`
   - Demo: `demo@legalflow.co.za` / `demopass`
4. Go to **Admin → Settings** to configure your firm name, address, phone, hourly rate
5. Add lawyers via **Admin → Lawyers**
6. Set up the [cron job](#cron-jobs) for automated reminders

---

## Configuration

Copy `.env.example` to `.env` and fill in:

```env
# Firm Details
FIRM_NAME="Your Law Firm Name"
FIRM_ADDRESS="123 Main Street, Mafikeng, 2745"
FIRM_PHONE="+27181234567"
FIRM_EMAIL="info@yourfirm.co.za"
DEFAULT_HOURLY_RATE="1500.00"
APP_URL="https://yourdomain.com/legalflow"
```

### Twilio WhatsApp (Optional)

Leave blank to use free `wa.me` links instead:

```env
TWILIO_SID="your_sid"
TWILIO_TOKEN="your_token"
TWILIO_WHATSAPP_NUMBER="+14155238886"
```

> **How `wa.me` links work:** When Twilio is not configured, the system generates links like `https://wa.me/27821234567?text=...` — the client taps and their WhatsApp opens with a pre-filled message. No cost, no API setup required.

### SMTP Email (Optional)

Leave blank to use PHP's built-in `mail()` function:

```env
SMTP_HOST="mail.yourhost.co.za"
SMTP_PORT="587"
SMTP_USERNAME="noreply@yourfirm.co.za"
SMTP_PASSWORD="yourpassword"
SMTP_ENCRYPTION="tls"
```

### Configuration Constants

Additional app constants are defined in `includes/constants.php`:

| Constant | Value | Purpose |
|----------|-------|---------|
| `SESSION_TIMEOUT` | `1800` (30 min) | Session idle timeout in seconds |
| `UPLOAD_MAX_SIZE` | `10 * 1024 * 1024` | 10 MB max file upload |
| `ALLOWED_FILE_TYPES` | `['pdf','doc','docx','jpg','png',...]` | Accepted upload MIME types |
| `APPOINTMENT_STATUSES` | `pending,confirmed,completed,cancelled` | Valid lifecycle statuses |
| `CASE_TYPES` | `civil, criminal, family, corporate, labour, property, contract, other` | Available case categories |
| `URGENCY_LEVELS` | `low, normal, urgent, emergency` | Priority levels |
| `SA_CURRENCY` | `ZAR` | South African Rand |
| `VAT_RATE` | `0.15` | 15% VAT |
| `DATE_FORMAT` / `DATETIME_FORMAT` | SA locale formats | Display formatting |
| `DEFAULT_TIMEZONE` | `Africa/Johannesburg` | SA Time (UTC+2) |

---

## Architecture

### Directory Structure

```
legalflow/
│
├── index.php                     # Public booking page (client-facing)
├── my-bookings.php               # Client booking lookup by email
├── download.php                  # Secure file download with permission check
├── service-worker.js.php         # PWA service worker (PHP wrapper for dynamic content)
├── manifest.json                 # PWA manifest (app name, icons, theme color)
├── .htaccess                     # Apache security rules
├── .env                          # Environment config (excluded from git)
├── deploy.sh                     # Automated production deployment
│
├── admin/                        # Admin panel
│   ├── login.php                 #   Admin login (separate session)
│   ├── logout.php                #   Session destroy
│   ├── dashboard.php             #   Overview stats
│   ├── lawyers.php               #   CRUD for lawyer accounts
│   ├── reports.php               #   Appointment reports & filters
│   └── settings.php              #   Firm configuration (DB-stored settings)
│
├── lawyer/                       # Lawyer panel
│   ├── login.php                 #   Lawyer login
│   ├── logout.php                #   Session destroy
│   ├── dashboard.php             #   Today's appointments, quick actions
│   ├── calendar.php              #   Full calendar view with filtering
│   ├── clients.php               #   Client list with history
│   ├── settings.php              #   Personal profile & preferences
│   └── invoice.php               #   Generate PDF invoice for appointment
│
├── api/                          # REST API endpoints
│   ├── api.php                   #   Main API (slots, book, confirm, cancel, settings, upload)
│   ├── export.php                #   POPIA data export for clients
│   ├── send_whatsapp.php         #   Send WhatsApp from lawyer panel
│   └── whatsapp-webhook.php      #   Twilio inbound message webhook
│
├── includes/                     # Core PHP libraries
│   ├── config.php                #   DB connection, schema creation, setting helpers
│   ├── constants.php             #   App-wide constants (case types, statuses, limits)
│   ├── auth.php                  #   Auth functions (login, logout, session, CSRF)
│   └── functions.php             #   Helper functions (formatting, validation, notifications)
│
├── assets/                       # Frontend assets
│   ├── css/
│   │   └── styles.css            #   Complete stylesheet (responsive, animations)
│   ├── js/
│   │   ├── app.js                #   Client-side: booking flow, PWA registration, online status
│   │   ├── lawyer.js             #   Lawyer dashboard: modals, calendar, notes, confirmation
│   │   └── offline-db.js         #   IndexedDB offline storage & sync engine
│   └── icons/                    #   PWA icons (192×192, 512×512)
│
├── cron/                         # Scheduled tasks
│   ├── send_reminders.php        #   Daily: WhatsApp/email reminders for tomorrow's appointments
│   └── anonymize_old_data.php    #   Monthly: POPIA data retention anonymization
│
├── database/                     # SQLite database location
│   └── database.sqlite           #   Auto-created on first visit (excluded from git)
│
├── uploads/                      # Client document uploads (outside webroot via .htaccess)
│
├── logs/                         # Error logs
│   └── error.log                 #   PHP error log
│
└── tests/                        # Unit tests
    └── functionsTest.php         #   18 tests for helper functions
```

### File-by-File Breakdown

#### `includes/config.php`
- **Purpose:** Database connection (PDO/SQLite), schema auto-creation, CRUD helpers.
- **Auto-creates all 8 tables** on first request if they don't exist.
- Enables WAL mode (Write-Ahead Logging) for concurrent read performance.
- Provides `getDB()`, `getSetting()`, `setSetting()`, `getAvailableSlots()`, `logAudit()`.

#### `includes/constants.php`
- All app-wide constants: case types, urgency levels, appointment statuses, file type whitelist, upload limits, currency (ZAR), VAT rate, date/time formats, SA timezone.
- Single source of truth — every PHP file references these constants.

#### `includes/auth.php`
- Session management: `isLoggedIn()`, `requireAuth()`, `requireAdmin()`.
- CSRF token generation and validation.
- Secure session practices: ID regeneration on login, timeout check, IP/user-agent fingerprint.

#### `includes/functions.php`
- Utility helpers: `safeTruncate()`, `normalisePhoneSA()`, `formatPhoneDisplay()`, `waMeLink()`, `daysUntilAppointment()`.
- Display: `formatCaseType()`, `formatStatus()`, `formatUrgency()`, `formatCurrency()`, `formatDuration()`.
- Notifications: `sendWhatsApp()`, `sendEmail()`, `sendAppointmentNotification()`. All gracefully fall back when credentials are missing.
- Fee calculation: `calculateFee()`.

#### `api/api.php`
- RESTful endpoint handling all client-side AJAX actions (see [API Reference](#api-reference)).
- Actions: check availability, book, confirm (via token), cancel, upload document, fetch settings.
- All responses are JSON.

#### `api/export.php`
- POPIA right-of-access endpoint. Accepts `?email=client@example.com`.
- Returns full JSON of all appointments and documents for that client email.
- No auth required — email-based (in production, consider adding a token or CAPTCHA).

#### `api/send_whatsapp.php`
- Used by the lawyer panel to send ad-hoc WhatsApp messages to clients.
- Stores message in `whatsapp_messages` table + logs audit trail.
- Sends via Twilio API if credentials are set; otherwise acknowledges storage.

#### `api/whatsapp-webhook.php`
- Twilio webhook receiver for inbound WhatsApp replies.
- Logs the message and attempts to parse structured replies (e.g., "CONFIRM", "CANCEL [reason]").
- Demo-logged on success/failure for debugging.

#### `download.php`
- Secure file download script for uploaded documents.
- Accepts `?file=filename` parameter.
- Validates file exists in `uploads/`, sets proper headers, streams content.
- Blocks directory traversal attempts.

#### `assets/js/offline-db.js`
- **IndexedDB-based** offline storage wrapper.
- `OfflineDB` singleton with methods: `saveBooking()`, `getPendingBookings()`, `syncPendingBookings()`, `markSynced()`, `markSyncFailed()`.
- Stores booking form data as `pending_sync` when `navigator.onLine === false`.
- On reconnect, iterates pending bookings and POSTs them to `api/api.php`.
- Attempts to register a `SyncManager` background sync for supported browsers.
- Max 5 retries before marking sync as `failed`.

#### `assets/js/app.js`
- Client-side booking page logic.
- PWA: registers `service-worker.js`, handles online/offline events, shows status banner.
- Booking flow: lawyer select → date picker → available time slots → form → submit.
- Falls back to offline-db.js when `fetch()` fails.
- Toast notifications for feedback (using CSS animations).

#### `assets/js/lawyer.js`
- Lawyer dashboard interactions.
- Modals: notes editor, confirmation dialog, cancellation reason.
- Calendar navigation (month/week toggle, date picker).
- Appointment status actions: confirm, complete, cancel.
- WhatsApp send button integration.

#### `assets/css/styles.css`
- Refined color palette: deep navy `#0f2b4b`, muted gold `#c9a84c`, clean whites.
- Responsive design (mobile-first breakpoints).
- 11 custom CSS keyframe animations:
  - `fadeIn`, `fadeInUp`, `fadeInDown`, `fadeInScale`
  - `slideInLeft`, `slideInRight`, `slideInUp`
  - `pulse`, `shimmer`, `bounceIn`, `toastIn`
- Print stylesheet for invoices.
- High-contrast mode support.

#### `service-worker.js.php`
- **Note:** This file has a `.php` extension and outputs `Content-Type: application/javascript`.
- Caches app shell (`index.php`, `styles.css`, `app.js`, `offline-db.js`) on install.
- Network-first strategy for API calls; cache-first for assets.
- Fallback to cache when offline for GET requests.
- Background sync registration for pending bookings.

#### `cron/send_reminders.php`
- Queries appointments with status `confirmed` and date = tomorrow.
- For each: sends WhatsApp reminder (via Twilio or `wa.me` link) + email reminder (via SMTP or `mail()`).
- Logs each notification attempt.
- Can be tested by visiting the URL in a browser.

#### `cron/anonymize_old_data.php`
- POPIA compliance: replaces personal data (name, phone, email) with `[anonymized]` after configurable retention period (default 6 years).
- Updates `appointments` and `documents` tables.
- Logs number of records anonymized.

---

## Database Schema

All tables are auto-created in `database/database.sqlite` on first request via `includes/config.php`.

### `lawyers`
| Column | Type | Description |
|--------|------|-------------|
| `id` | INTEGER PK | Auto-increment |
| `name` | TEXT | First name |
| `surname` | TEXT | Last name |
| `email` | TEXT UNIQUE | Login email |
| `phone` | TEXT | SA mobile number |
| `password` | TEXT | bcrypt hash |
| `specialisation` | TEXT | Legal area |
| `bio` | TEXT | Profile description |
| `hourly_rate` | REAL | Override firm default |
| `is_active` | INTEGER | 1=active, 0=disabled |
| `created_at` | TEXT | ISO 8601 timestamp |

### `appointments`
| Column | Type | Description |
|--------|------|-------------|
| `id` | INTEGER PK | Auto-increment |
| `lawyer_id` | INTEGER FK | References `lawyers.id` |
| `client_name` | TEXT | Client full name |
| `client_email` | TEXT | Client email |
| `client_phone` | TEXT | Client phone (SA format) |
| `appointment_date` | TEXT | YYYY-MM-DD |
| `appointment_time` | TEXT | HH:MM |
| `case_type` | TEXT | From `CASE_TYPES` constant |
| `urgency` | TEXT | From `URGENCY_LEVELS` constant |
| `description` | TEXT | Case description |
| `status` | TEXT | `pending`, `confirmed`, `completed`, `cancelled` |
| `duration_minutes` | INTEGER | In minutes |
| `total_fee` | REAL | Calculated fee |
| `confirmation_token` | TEXT | UUID for 1-click confirm |
| `lawyer_notes` | TEXT | Internal lawyer notes |
| `created_at` | TEXT | Timestamp |
| `updated_at` | TEXT | Timestamp |
| `cancelled_at` | TEXT | Nullable |
| `cancellation_reason` | TEXT | Nullable |

### `documents`
| Column | Type | Description |
|--------|------|-------------|
| `id` | INTEGER PK | Auto-increment |
| `appointment_id` | INTEGER FK | References `appointments.id` |
| `client_email` | TEXT | For independent lookup |
| `file_name` | TEXT | Server-stored filename (UUID) |
| `original_name` | TEXT | Original upload filename |
| `file_size` | INTEGER | Bytes |
| `mime_type` | TEXT | Validated MIME type |
| `uploaded_at` | TEXT | Timestamp |

### `availability`
| Column | Type | Description |
|--------|------|-------------|
| `id` | INTEGER PK | Auto-increment |
| `lawyer_id` | INTEGER FK | References `lawyers.id` |
| `day_of_week` | INTEGER | 0=Sunday through 6=Saturday |
| `start_time` | TEXT | HH:MM |
| `end_time` | TEXT | HH:MM |
| `is_available` | INTEGER | 1=available, 0=unavailable |

### `settings`
| Column | Type | Description |
|--------|------|-------------|
| `setting_key` | TEXT PK | Setting name |
| `setting_value` | TEXT | Setting value |

### `audit_log`
| Column | Type | Description |
|--------|------|-------------|
| `id` | INTEGER PK | Auto-increment |
| `lawyer_id` | INTEGER | Nullable (for admin actions) |
| `action` | TEXT | e.g. `login`, `confirm_appointment`, `send_whatsapp` |
| `details` | TEXT | Human-readable description |
| `ip_address` | TEXT | Client IP |
| `created_at` | TEXT | Timestamp |

### `journal_entries`
| Column | Type | Description |
|--------|------|-------------|
| `id` | INTEGER PK | Auto-increment |
| `appointment_id` | INTEGER FK | References `appointments.id` |
| `lawyer_id` | INTEGER FK | References `lawyers.id` |
| `entry_text` | TEXT | Journal content |
| `entry_type` | TEXT | `note`, `reminder`, `update` |
| `created_at` | TEXT | Timestamp |

### `whatsapp_messages`
| Column | Type | Description |
|--------|------|-------------|
| `id` | INTEGER PK | Auto-increment |
| `lawyer_id` | INTEGER | Sender |
| `client_phone` | TEXT | Recipient |
| `direction` | TEXT | `inbound` or `outbound` |
| `message_body` | TEXT | Message content |
| `status` | TEXT | `sent`, `delivered`, `failed` |
| `twilio_sid` | TEXT | Twilio message SID |
| `sent_at` | TEXT | Timestamp |
| `received_at` | TEXT | Timestamp |

### Indexes
- `appointments.client_email` — quick lookup for "my bookings"
- `appointments.appointment_date` — daily reminder queries
- `appointments.status` — dashboard filtering
- `appointments.lawyer_id` — lawyer-specific queries
- `documents.client_email` — POPIA export lookup
- `audit_log.created_at` — audit trail sorting

---

## API Reference

### REST API (api/api.php)

All endpoints accept `POST` with form data. Responses are JSON `{ "success": true/false, ... }`.

#### `action=slots`
Get available time slots for a lawyer on a given date.

| Parameter | Type | Required |
|-----------|------|----------|
| `lawyer_id` | int | Yes |
| `date` | string (Y-m-d) | Yes |

**Response:**
```json
{ "success": true, "slots": ["09:00", "10:00", "11:00", "14:00"] }
```

#### `action=book`
Submit a new booking.

| Parameter | Type | Required |
|-----------|------|----------|
| `lawyer_id` | int | Yes |
| `client_name` | string | Yes |
| `client_email` | string | Yes |
| `client_phone` | string | Yes |
| `appointment_date` | string | Yes |
| `appointment_time` | string | Yes |
| `case_type` | string | Yes |
| `urgency` | string | Yes |
| `description` | string | No |
| `duration_minutes` | int | Yes |

**Response:**
```json
{ "success": true, "message": "...", "appointment_id": 42 }
```

#### `action=confirm`
Confirm an appointment via email token.

| Parameter | Type | Required |
|-----------|------|----------|
| `token` | string | Yes |

**Response:**
```json
{ "success": true, "message": "Appointment confirmed." }
```

#### `action=cancel`
Cancel an appointment.

| Parameter | Type | Required |
|-----------|------|----------|
| `id` | int | Yes |
| `reason` | string | No |

**Response:**
```json
{ "success": true, "message": "Appointment cancelled." }
```

#### `action=upload`
Upload a document for an appointment.

| Parameter | Type | Required |
|-----------|------|----------|
| `appointment_id` | int | Yes |
| `client_email` | string | Yes |
| `file` | file | Yes |

Uploads are validated: MIME type (whitelist in `constants.php`), file size (max 10 MB), and extension.

**Response:**
```json
{ "success": true, "message": "...", "file": "filename.pdf" }
```

#### `action=settings`
Fetch public-facing firm settings.

| Parameter | Type | Required |
|-----------|------|----------|
| *(none)* | | |

### Data Export (api/export.php)

```
GET /api/export.php?email=client@example.com
```

Returns JSON of all appointments and documents for the given email under POPIA right of access.

**Response:**
```json
{
  "success": true,
  "export_date": "2026-05-27 14:30:00",
  "firm_name": "Your Law Firm",
  "client_email": "client@example.com",
  "appointments": [...],
  "documents": [...],
  "total_records": 5
}
```

### WhatsApp (api/send_whatsapp.php)

```
POST /api/send_whatsapp.php
Content-Type: application/x-www-form-urlencoded
```

| Parameter | Type | Required |
|-----------|------|----------|
| `client_phone` | string | Yes |
| `message_body` | string | Yes |

Requires active lawyer session (`requireLawyerAuth()`). Records message in `whatsapp_messages` and sends via Twilio if configured.

### File Download (download.php)

```
GET /download.php?file=uuid-filename.pdf
```

Serves files from the `uploads/` directory securely. Validates file existence, sets proper MIME type and Content-Disposition headers, blocks path traversal.

---

## Cron Jobs

### Daily Reminders (8:00 AM SAST)

Sends WhatsApp and/or email reminders for all **confirmed** appointments scheduled for **tomorrow**.

```cron
0 8 * * * /usr/bin/php /home/youruser/public_html/legalflow/cron/send_reminders.php
```

**Behaviour:**
1. Queries `appointments` WHERE `status = 'confirmed'` AND `appointment_date = date('now', '+1 day')`
2. For each: checks the notification preference (WhatsApp, email, or both)
3. Sends a context-rich message with appointment details and confirmation/ cancellation options
4. Logs each attempt to `error.log`

**Testing:**
```
https://yourdomain.com/legalflow/cron/send_reminders.php
```

### Monthly Data Anonymization (1st of month, 2:00 AM)

POPIA compliance — anonymizes data older than retention period (default 6 years).

```cron
0 2 1 * * /usr/bin/php /home/youruser/public_html/legalflow/cron/anonymize_old_data.php
```

**Behaviour:**
1. Finds appointments where `created_at < date('now', '-6 years')`
2. Replaces `client_name` → `[anonymized]`, `client_email` → `[anonymized]`, `client_phone` → `[anonymized]`
3. Deletes associated documents from `documents` table and filesystem
4. Records the number of records processed and logs it

### cPanel Setup

1. Go to **Cron Jobs** in cPanel
2. Set the time (e.g., `0 8 * * *` for daily)
3. Command: `/usr/bin/php /home/youruser/public_html/legalflow/cron/send_reminders.php`

---

## Security Model

### Authentication
- Passwords hashed with `password_hash()` using bcrypt (PASSWORD_DEFAULT)
- Separate session contexts for admin, lawyer, and public
- Session ID regenerated after every login (`session_regenerate_id(true)`)
- Session timeout: 60 minutes of inactivity (configurable in `constants.php`)
- Session fingerprinting: IP + User-Agent stored and verified on each request

### CSRF Protection
- Every form includes a hidden `csrf_token` field
- Tokens generated via `generateCSRFToken()` in `auth.php`
- Validated on all POST requests in admin/lawyer panels
- Tokens are single-use (regenerated after validation)

### SQL Injection Prevention
- All database queries use PDO prepared statements with parameterized queries
- No raw SQL string concatenation with user input anywhere in the codebase

### File Upload Security
- File type validated against whitelist (`ALLOWED_FILE_TYPES` in `constants.php`)
- File size limited to 10 MB
- MIME type verified server-side via `finfo` (fileinfo extension)
- Files stored with UUID-based filenames (original name preserved separately in DB)
- Upload directory protected via `.htaccess`

### Path Traversal Protection
- `download.php` strips `../`, `..\\`, and null bytes from file parameters
- File existence verified with `realpath()` + prefix check

### Network Security
- `.htaccess` denies access to sensitive files: `.env`, `*.sqlite`, `logs/`, `uploads/`, `includes/`, `cron/`
- Database stored outside the webroot-accessible path (mitigated by .htaccess)

### Audit Trail
- All significant actions logged to `audit_log` table with: actor ID, action type, description, IP address, timestamp
- Actions logged: login, logout, appointment confirm/cancel, status changes, WhatsApp sends, data exports

---

## PWA & Offline

### Service Worker (`service-worker.js.php`)

A PHP-wrapped service worker that:
- **Installs:** pre-caches the app shell (index page, CSS, JS)
- **Activates:** cleans old caches
- **Fetch:** network-first strategy — tries the network, falls back to cache on failure
- **Background Sync:** registers `sync-bookings` event for pending offline bookings

### Offline Database (`assets/js/offline-db.js`)

IndexedDB-based offline storage:
- **Database:** `LegalFlowOffline` (version 1)
- **Store:** `pendingBookings` with indexes on `status` and `created_at`
- **Flow:**
  1. User submits booking → `app.js` attempts `fetch('api/api.php')`
  2. If fetch fails (offline) → saves to IndexedDB via `OfflineDB.saveBooking()`
  3. On `online` event → calls `OfflineDB.syncPendingBookings()`
  4. Each booking is POSTed to API; success = delete from store, failure = increment retry
  5. After 5 failed retries → marked as `failed` (user notified)
- Supports background sync API for Chrome-based browsers

### Testing Offline Mode

1. Open Chrome DevTools (F12) → **Application** → **Service Workers**
2. Verify the service worker is registered and active
3. Go to **Network** tab → check **"Offline"**
4. Fill in the booking form on `index.php` and submit
5. You'll see an offline notification — booking saved locally
6. Uncheck "Offline" to reconnect
7. The booking syncs automatically (check the console for sync status)

---

## POPIA Compliance

LegalFlow is designed to help your firm comply with the **Protection of Personal Information Act** (POPIA):

| Requirement | Implementation |
|-------------|----------------|
| **Consent** | Clients voluntarily provide information when submitting a booking; no data is collected without their action |
| **Purpose Specification** | Data collected only for appointment management and legal service delivery |
| **Data Security** | Files stored outside webroot; served via permission-checked PHP (`download.php`); SQLite WAL mode for data integrity |
| **Data Retention** | Configurable retention period (default 6 years); `cron/anonymize_old_data.php` anonymizes personal data after expiry |
| **Right of Access** | Clients can export all their data via `api/export.php?email=...` — returns all appointments and documents in JSON |
| **Right to Object** | Clients can cancel appointments via web or WhatsApp, which flags their record |
| **Data Localisation** | All data is stored in South Africa on your own hosting — no third-party cloud processing |
| **Accountability** | Full audit log (`audit_log` table) tracks who did what and when |

---

## Testing

### Unit Tests

18 unit tests for helper functions in `tests/functionsTest.php`:

```bash
php tests/functionsTest.php
```

**Coverage:**
- `safeTruncate()` — normal string, short string, null/empty input
- `normalisePhoneSA()` — valid +27 numbers, local 0xx numbers, invalid numbers, international numbers
- `formatPhoneDisplay()` — properly formatted display vs raw input
- `waMeLink()` — basic link generation, message encoding, special characters
- `daysUntilAppointment()` — future date, past date, today
- `formatCaseType()`, `formatStatus()`, `formatUrgency()` — known values and fallback for unknown values
- `formatCurrency()` — ZAR formatting, zero, large numbers
- `formatDuration()` — minutes to human-readable hours/minutes
- `calculateFee()` — hourly rate × duration, zero duration, with VAT

---

## Troubleshooting

### White Screen / Blank Page
- Check `logs/error.log` for PHP errors
- Ensure PHP 8.1+ is active (`php -v`)
- Verify `database/` is writable
- Confirm `.env` file exists and is readable

### "Database connection failed"
- `database/` folder must be writable (777 on Linux)
- Verify `pdo_sqlite` and `sqlite3` extensions are enabled in PHP
- Check `logs/error.log` for SQLite-specific errors

### "500 Internal Server Error"
- Check `.htaccess` for Apache compatibility
- Ensure `mod_rewrite` is enabled
- Check PHP error log (`logs/error.log`)
- On the built-in dev server, `.htaccess` is ignored (this is expected)

### WhatsApp Not Sending
- Go to **Admin → Settings** and verify Twilio credentials
- If Twilio is not configured, the system uses `wa.me` links automatically (free, no setup)
- Ensure phone numbers are in `+27` format

### Cron Not Working
- Use full paths: `/usr/bin/php /home/user/public_html/legalflow/cron/send_reminders.php`
- Test manually by visiting the cron URL in a browser
- Check cron logs in cPanel

### Offline Mode Not Working
- Open DevTools (F12) → **Application** → **Service Workers**
- Check that the service worker is registered and active
- Ensure you're using HTTPS or localhost (service workers require secure context)
- Clear caches and re-register: DevTools → Application → Clear storage

### SQLite Write Permission Errors
```bash
chmod 777 /home/user/public_html/legalflow/database/
chmod 666 /home/user/public_html/legalflow/database/database.sqlite
```

### PHP Not Found in PATH (Windows)
```powershell
# Add PHP to your PATH
[System.Environment]::SetEnvironmentVariable("PATH", $env:PATH + ";C:\xampp\php", [System.EnvironmentVariableTarget]::User)
```

### Missing Vendor Directory
Composer dependencies are **optional** — the app works without them. If you want them:
```bash
composer install --no-dev
```
This installs optional packages (e.g., PHPMailer for SMTP, Twilio SDK). The app has built-in fallbacks for all optional features.

---

## License & Support

&copy; 2025 LegalFlow. All rights reserved.
Built for South African legal practices.

### Support

- Documentation: [codebuff.com/docs](https://codebuff.com/docs)
- Email: support@legalflow.co.za
- Website: [legalflow.co.za](https://legalflow.co.za)
