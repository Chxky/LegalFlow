# LegalFlow - Legal Consultation Management System

**A modern, secure, mobile-friendly system for South African law firms to manage client appointments, intake, document requests, and secure communication.**

Built for sole practitioners, small partnerships, and medium firms. Tailored for the South African legal market with POPIA compliance and offline-first PWA capabilities for rural areas.

---

## Features

- ✅ **WhatsApp-native** - clients get reminders and confirm with one tap
- ✅ **Pre-appointment intake** - clients describe case, upload docs before meeting
- ✅ **Offline-first PWA** - works on patchy 2G/3G in townships and rural areas
- ✅ **Built-in billing & invoice** - auto-calculate fee from duration, generate PDF
- ✅ **Local data hosting** - client data stays in South Africa (POPIA compliant)
- ✅ **Simple for solo practitioners** - no complex practice management bloat

---

## System Requirements

| Requirement | Details |
|------------|---------|
| **Web Server** | Apache 2.4+ with mod_rewrite |
| **PHP** | 8.0 or higher (8.2 recommended) |
| **SQLite** | SQLite3 extension enabled (default on PHP 8) |
| **cURL** | Required for Twilio WhatsApp API |
| **GD/Imagick** | Optional - for image processing |

### Check Your Hosting
Most South African hosts support these out of the box:
- **HOSTAFRICA** - Yes, PHP 8.2 available
- **Truehost South Africa** - Yes
- **Hetzner SA** - Yes
- **AFRIHOST** - Yes
- **Domains.co.za** - Yes

---

## Installation

### Method 1: cPanel File Manager (Recommended for beginners)

1. **Download** the LegalFlow files to your computer
2. **Log into cPanel** and open **File Manager**
3. Navigate to `public_html` (or `www` or `htdocs`)
4. Create a folder called `legalflow`
5. **Upload all files** into the `legalflow` folder
6. Set permissions:
   - `database/` folder → **777** (writable)
   - `uploads/` folder → **755**
   - `logs/` folder → **755**
7. Copy `.env.example` to `.env` and edit with your details
8. Visit `https://yourdomain.com/legalflow/` - the database is created automatically!

### Method 2: FTP Upload

1. Connect to your hosting via FTP (FileZilla, etc.)
2. Upload all files to `public_html/legalflow/`
3. Set folder permissions as above
4. Copy `.env.example` to `.env`
5. Visit the site to auto-initialize

### Method 3: SSH / CLI (Advanced)

```bash
cd /home/youruser/public_html/
git clone https://github.com/yourorg/legalflow.git
cd legalflow
cp .env.example .env
# Edit .env with your details
chmod 777 database/
php -r "echo 'Installation complete';"
```

---

## Quick Start

After installation:

1. **Visit** `https://yourdomain.com/legalflow/` - see the booking page
2. **Admin panel:** `https://yourdomain.com/legalflow/admin/login.php`
   - Email: `admin@legalflow.co.za`
   - Password: `admin123`
   - **CHANGE THIS PASSWORD IMMEDIATELY!**
3. **Lawyer login:** `https://yourdomain.com/legalflow/lawyer/login.php`
   - Demo: `demo@legalflow.co.za` / `demopass`
4. Go to **Admin > Settings** to configure your firm details
5. Add lawyers via **Admin > Lawyers**

---

## Configuration (.env file)

Copy `.env.example` to `.env` and fill in:

```bash
FIRM_NAME="Your Law Firm Name"
FIRM_ADDRESS="123 Main Street, Mafikeng, 2745"
FIRM_PHONE="+27181234567"
FIRM_EMAIL="info@yourfirm.co.za"
DEFAULT_HOURLY_RATE="1500.00"
APP_URL="https://yourdomain.com/legalflow"
```

**Twilio WhatsApp** (optional - leave blank to use free wa.me links):
```bash
TWILIO_SID="your_sid"
TWILIO_TOKEN="your_token"
TWILIO_WHATSAPP_NUMBER="+14155238886"
```

**SMTP Email** (optional - leave blank to use PHP mail()):
```bash
SMTP_HOST="mail.yourhost.co.za"
SMTP_PORT="587"
SMTP_USERNAME="noreply@yourfirm.co.za"
SMTP_PASSWORD="yourpassword"
SMTP_ENCRYPTION="tls"
```

---

## Setting Up Cron Jobs

### WhatsApp/Email Reminders
Send reminders at 8:00 AM daily:
```
0 8 * * * /usr/bin/php /home/youruser/public_html/legalflow/cron/send_reminders.php
```

**cPanel:**
1. Go to **Cron Jobs** in cPanel
2. Set: `0 8 * * *`
3. Command: `/usr/bin/php /home/youruser/public_html/legalflow/cron/send_reminders.php`

**HOSTAFRICA:**
- Use the **Cron Manager** in your hosting control panel
- Set time to 8:00 AM daily
- Command: `php /home/yourhostinguser/public_html/legalflow/cron/send_reminders.php`

**Truehost:**
- Use **Cron Jobs** in cPanel
- Same as above

### Data Anonymization (Monthly)
Run on the 1st of each month at 2:00 AM:
```
0 2 1 * * /usr/bin/php /home/youruser/public_html/legalflow/cron/anonymize_old_data.php
```

### Manual Test
You can test the reminder script by visiting:
```
https://yourdomain.com/legalflow/cron/send_reminders.php
```

---

## Directory Structure

```
/legalflow/
├── index.php                 # Client booking page
├── my-bookings.php           # Client booking lookup
├── download.php              # Secure file download
├── service-worker.js         # PWA offline support
├── manifest.json             # PWA manifest
├── .htaccess                 # Security rules
├── .env.example              # Configuration template
├── GUIDE.md                  # Lawyer's guide
├── README.md                 # This file
├── deploy.sh                 # Deployment script
├── lawyer/                   # Lawyer panel
│   ├── login.php, dashboard.php, calendar.php,
│   ├── clients.php, settings.php, invoice.php, logout.php
├── admin/                    # Admin panel
│   ├── login.php, dashboard.php, lawyers.php,
│   ├── reports.php, settings.php
├── api/                      # REST API
│   ├── api.php, export.php
├── includes/                 # Core libraries
│   ├── config.php, constants.php, auth.php, functions.php
├── assets/                   # Frontend
│   ├── css/styles.css
│   ├── js/app.js, lawyer.js, offline-db.js
├── uploads/                  # Protected file storage
├── cron/                     # Cron jobs
│   ├── send_reminders.php, anonymize_old_data.php
├── database/                 # SQLite database (auto-created)
└── logs/                     # Error logs
```

---

## Troubleshooting

### White Screen / Blank Page
- Check `logs/error.log` for PHP errors
- Ensure PHP 8.0+ is active
- Check file permissions (database/ must be writable)
- Verify .env file exists and is readable

### "Database connection failed"
- Check that `database/` folder is writable (777)
- Verify SQLite3 extension is enabled in PHP
- Check `logs/error.log` for details

### "500 Internal Server Error"
- Check `.htaccess` file for Apache compatibility
- Ensure mod_rewrite is enabled
- Check PHP error log

### WhatsApp not sending
- Go to **Admin > Settings** and verify Twilio credentials
- If Twilio not configured, the system uses wa.me links automatically
- Check that the phone number is in +27 format

### Cron not working
- **HOSTAFRICA:** Use full paths: `/usr/bin/php /home/user/public_html/legalflow/cron/send_reminders.php`
- **Truehost:** Same as above
- Test manually by visiting the cron URL in your browser
- Check cron logs in cPanel

### Offline mode not working
- Open Chrome DevTools (F12) > Application > Service Workers
- Check that the service worker is registered
- For testing: DevTools > Network > check "Offline"

### SQLite write permission errors
```bash
chmod 777 /home/user/public_html/legalflow/database/
chmod 666 /home/user/public_html/legalflow/database/database.sqlite
```

---

## POPIA Compliance

LegalFlow is designed to help your firm comply with the Protection of Personal Information Act (POPIA):

- ✅ **Consent** - clients provide information voluntarily when booking
- ✅ **Purpose specification** - data collected only for appointment management
- ✅ **Data security** - files stored outside webroot, served via permission-checked PHP
- ✅ **Data retention** - configurable (default 6 years), with anonymization cron
- ✅ **Right of access** - clients can export their data via `api/export.php?email=...`
- ✅ **Data localisation** - all data stored in South Africa on your own hosting

---

## Testing Offline Mode

1. Open Chrome DevTools (F12)
2. Go to the **Network** tab
3. Check the **"Offline"** checkbox
4. Fill in the booking form on `index.php`
5. Submit - you'll see an offline notification
6. Uncheck "Offline" to reconnect
7. The booking will sync automatically

---

## Security

- Passwords hashed with `password_hash()` (bcrypt)
- Session timeout after 60 minutes of inactivity
- Session ID regenerated after login
- CSRF tokens on all forms
- SQL injection prevention via prepared statements
- File upload validation (type, size, MIME)
- `.htaccess` protects `.env`, `.sqlite`, `uploads/`
- Documents served via permission-checked PHP script

---

## License

© 2025 LegalFlow. All rights reserved.
Built for South African legal practices.

---

## Support

For technical support:
- Documentation: [codebuff.com/docs](https://codebuff.com/docs)
- Email: support@legalflow.co.za
- Website: [legalflow.co.za](https://legalflow.co.za)
