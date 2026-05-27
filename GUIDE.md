# LegalFlow - Lawyer's Guide

**Your simple system to manage client appointments, send WhatsApp reminders, and generate invoices.**

---

## Getting Started

### 1. Log In
1. Go to your LegalFlow website: `https://yourdomain.com/legalflow/lawyer/login.php`
2. Enter your **Email** and **Password** (provided by your firm administrator)
3. Click **Sign In**

> **Demo account:** Email: `demo@legalflow.co.za` / Password: `demopass`

### 2. Your Dashboard
When you log in, you'll see:
- **Today's appointments** - how many clients you're seeing today
- **Pending confirmations** - bookings waiting for you to confirm
- **This Week** - total appointments for the week
- **Your Rate** - your hourly rate

Below the summary cards is a table of **all appointments** with client names, phone numbers, dates, and status.

---

## Managing Appointments

### Confirm a Booking
- Click the **✓ (green checkmark)** button next to a pending appointment
- The client will automatically receive a WhatsApp confirmation message

### Complete an Appointment
1. After the consultation, click the **⚙ (cog)** button
2. Use the slider to enter the **duration** (how many minutes the consultation took)
3. The fee is calculated automatically based on your hourly rate
4. Click **Complete & Invoice**
5. An invoice is generated and sent to the client via WhatsApp

### Cancel an Appointment
- Click the **✗ (red X)** button next to the appointment
- Confirm that you want to cancel

### Add Private Notes
- Type directly into the text area under each appointment
- Notes are automatically saved - only you can see them

### Send a Reminder
- Click the **💬 (WhatsApp icon)** button to manually send a reminder to the client

### View Uploaded Documents
- Click the **📎 (paperclip icon)** to view documents the client uploaded when booking

---

## Calendar View

Click **Calendar** in the top menu to see a monthly view of all your appointments.

- **Orange** = Pending confirmation
- **Blue** = Confirmed
- **Green** = Completed
- **Red** = Cancelled

Click the arrows to move between months, or click an appointment to jump to your dashboard.

---

## Clients Page

Click **Clients** to see a list of all your clients.

- Click any client to see their full appointment history
- View total revenue generated from that client

---

## Settings

Click **Settings** to customise your profile:

### Profile Tab
- Update your name, email, phone number
- Set your **Hourly Rate** (this is used to calculate fees automatically)
- Write or update your **Professional Bio** (this appears on the public booking page)

### Working Hours Tab
- Set which days you work (tick the boxes)
- Set your start and end times
- Choose appointment duration (default: 60 minutes)
- Clients can only book during these hours

### Change Password
- Enter your current password, then a new password (minimum 6 characters)

---

## How Clients Book with You

1. Clients visit your booking page: `https://yourdomain.com/legalflow/`
2. They see your profile, specialty, and hourly rate
3. They select a date and available time slot
4. They describe their case and upload documents (up to 3 files)
5. The booking appears in your dashboard as **Pending**
6. You confirm → client gets WhatsApp message

---

## WhatsApp Features

- **Automatic confirmations** - sent when you confirm a booking
- **Reminders** - sent automatically the day before (if cron is set up)
- **Manual reminders** - send at any time from the dashboard
- **Invoice notifications** - sent when you complete an appointment
- **Client can reply** CONFIRM to confirm their attendance

> No WhatsApp credits? The system automatically falls back to wa.me links that clients can click.

---

## Billing & Invoices

When you complete an appointment:
1. Enter the **duration** in minutes
2. The system calculates: `(duration ÷ 60) × hourly rate`
3. A professional PDF invoice is created
4. The invoice link is sent to the client via WhatsApp
5. You can also click **Print Invoice** from the invoice page

Invoice includes:
- Firm name, address, contact details
- Your client's details
- Case type and description
- Duration, rate, and total fee
- Unique invoice number (e.g., INV-20251201-001)

---

## Need Help?

- Contact your firm administrator for account issues
- Check the README.md file for technical support
- Email: support@legalflow.co.za

---

*LegalFlow v1.0.0 - Built for South African legal practices. POPIA compliant.*
