# LegalFlow - Production Deployment Guide

## Quick Start - Deploy to Render (Free Tier)

Render offers a free PHP hosting tier perfect for LegalFlow. Here's how to deploy in 5 minutes:

### Step 1: Prepare Your Repository
```bash
# If not already a git repo:
git init
git add .
git commit -m "Initial LegalFlow commit"
```

### Step 2: Push to GitHub
1. Go to https://github.com/new and create a new repository
2. Follow the instructions to push your code:
```bash
git remote add origin https://github.com/YOUR_USERNAME/legalflow.git
git branch -M main
git push -u origin main
```

### Step 3: Deploy to Render
1. Go to https://render.com and sign up (free)
2. Click **"New +"** → **"Web Service"**
3. Select **"Deploy an existing Git repository"** and connect GitHub
4. Choose the `legalflow` repository
5. Fill in the configuration:
   - **Name**: `legalflow-demo`
   - **Environment**: `Docker`
   - **Auto-Deploy**: Enable
   - **Instance Type**: Free (0.5 CPU, 512MB RAM)

6. Click **"Create Web Service"**
7. Render will build and deploy automatically (takes 2-3 minutes)

### Step 4: Configure Environment Variables
In Render dashboard:
1. Go to your service → **"Environment"**
2. Add these variables:
   ```
   ADMIN_EMAIL=admin@legalflow.co.za
   ADMIN_PASSWORD=SecurePassword123!
   FIRM_NAME=Mafikeng Legal Practice
   APP_ENV=production
   ```
3. Click **"Deploy"** to apply changes

### Step 5: Access Your App
Your app will be available at: `https://legalflow-demo.onrender.com`

**Login URLs:**
- Client Booking: `https://legalflow-demo.onrender.com`
- Admin: `https://legalflow-demo.onrender.com/admin/login.php`
- Lawyer: `https://legalflow-demo.onrender.com/lawyer/login.php`

## Default Credentials

After deployment, use these to log in:

**Admin Portal:**
- Email: `admin@legalflow.co.za`
- Password: `SecurePassword123!` (or your custom value)

**Demo Lawyer Account:**
- Email: `demo@legalflow.co.za`
- Password: `demopass`

---

## Alternative: Deploy to Railway

Railway is another great option with better free tier:

1. Go to https://railway.app and sign up
2. Create new project → "Deploy from GitHub"
3. Select your `legalflow` repository
4. Railway will auto-detect the Dockerfile
5. Add environment variables (same as Render)
6. Deploy!

Your app will be at: `https://your-project-name.up.railway.app`

---

## Alternative: Deploy to Vercel

This repo now includes `vercel.json`, so you can also deploy using Vercel's Docker builder.

1. Go to https://vercel.com and sign in
2. Create a new project and import your `legalflow` GitHub repo
3. Vercel will use the `Dockerfile` and `vercel.json` configuration
4. Add the same environment variables as Render:
   - `ADMIN_EMAIL`
   - `ADMIN_PASSWORD`
   - `FIRM_NAME`
   - `FIRM_PHONE`
   - `FIRM_EMAIL`
   - `APP_ENV=production`
   - `APP_URL=https://<your-vercel-domain>`
5. Deploy the project

After deployment, your live URL will look like:

`https://<project-name>.vercel.app`

> Note: Vercel's container runtime is best for this PHP app because it needs SQLite and writable storage for `database/`, `logs/`, and `uploads/`.

---

## Security Checklist Before Sharing with Clients

- [ ] Change admin password immediately
- [ ] Update `FIRM_NAME` and contact details
- [ ] Enable HTTPS (both Render and Railway do this by default)
- [ ] Set strong `ADMIN_PASSWORD` and `TWILIO_TOKEN` if using WhatsApp
- [ ] Review database backups strategy (both platforms auto-backup)

## Sharing with Client

Send your client this link:
```
https://legalflow-demo.onrender.com
```

They can:
1. ✅ Browse lawyer profiles
2. ✅ Book consultations (demo mode)
3. ✅ Upload case documents
4. ✅ Receive booking confirmations

---

## Troubleshooting

**App shows blank page?**
- Check logs in Render dashboard: "Logs" tab
- Ensure `.env` variables are set

**Database errors?**
- SQLite database is created automatically on first run
- Data persists in Render's persistent filesystem

**Need a Custom Domain?**
- Buy a domain (GoDaddy, Namecheap)
- In Render settings, add custom domain
- Update DNS records (Render provides instructions)

---

## Performance Notes

- SQLite works well for up to 1000 concurrent users
- For larger scale, migrate to PostgreSQL (Render offers free tier)
- Static assets are cached for 1 year
- PHP code is optimized for performance

---

For questions, check the main README.md or GUIDE.md
