# LegalFlow - Quick Start to Production

## ✅ What's Been Fixed

1. **✓ SQLite Extensions Enabled** - PHP now has sqlite3 and pdo_sqlite
2. **✓ Login Pages Display** - Admin, Lawyer, and Client portals all working
3. **✓ Router Configured** - Direct URLs like `/admin/login.php` now work
4. **✓ Production Ready** - Docker, nginx, and environment configs ready

---

## 🚀 Deploy in 5 Minutes

### Option A: Deploy to Render (Recommended - Free Tier)

```bash
# 1. Initialize git (if not already)
git init
git add .
git commit -m "LegalFlow initial commit"

# 2. Create GitHub repository and push
git remote add origin https://github.com/YOUR_USERNAME/legalflow.git
git push -u origin main

# 3. Go to https://render.com
#    - Sign up (free)
#    - New Web Service
#    - Connect GitHub
#    - Select this repository
#    - Set to Docker
#    - Deploy!

# 4. Your app is live at: https://legalflow-xxxx.onrender.com
```

### Option B: Deploy to Railway

```bash
# 1. Same git setup as above
# 2. Go to https://railway.app
# 3. New project → Deploy from GitHub
# 4. Select repository and deploy
# 5. Your app is live at: https://your-project.up.railway.app
```

---

## 🔐 First Login - Change Passwords!

After deployment, immediately change these:

**Admin Portal:** `https://your-app.onrender.com/admin/login.php`
- Email: `admin@legalflow.co.za`
- Password: `SecurePassword123!` (CHANGE THIS!)

**Demo Lawyer:** `https://your-app.onrender.com/lawyer/login.php`
- Email: `demo@legalflow.co.za`
- Password: `demopass` (CHANGE THIS!)

---

## 📋 Files Created for Production

```
✓ Dockerfile          - Docker containerization
✓ nginx.conf          - Production web server config
✓ .env.production     - Environment template
✓ render.yaml         - Render deployment config
✓ DEPLOYMENT.md       - Full deployment guide
✓ CLIENT_DEMO.md      - Demo guide for clients
✓ router.php          - URL routing for dev
✓ .dockerignore       - Exclude files from Docker
```

---

## 🔗 Share with Client

Send them this link (after deployment):
```
https://your-app.onrender.com
```

They can:
- Browse lawyer profiles
- Check availability
- Book consultations
- Upload documents
- Get confirmations

---

## 🎯 What Your Client Will See

### Client Booking Page
- Professional lawyer directory
- Real-time availability calendar
- Document upload area
- Booking confirmation email

### Admin Dashboard
- Booking management
- Lawyer admin
- Pricing settings
- Report generation

### Lawyer Portal
- Appointment calendar
- Client case details
- Document access
- Case journal

---

## 📊 Environment Variables (Set in Render Dashboard)

```
ADMIN_EMAIL=admin@legalflow.co.za
ADMIN_PASSWORD=YourSecurePassword123!
FIRM_NAME=Mafikeng Legal Practice
FIRM_PHONE=+27181234567
FIRM_EMAIL=info@legalflow.co.za
APP_ENV=production
APP_DEBUG=false
```

---

## ✨ Key Features Ready

✅ Client booking interface
✅ Admin management dashboard
✅ Lawyer appointment calendar
✅ Document upload
✅ Email notifications
✅ Real-time availability
✅ Professional design
✅ Mobile responsive
✅ Secure authentication
✅ Database with SQLite

---

## 📝 Next Steps

1. **Deploy to Render/Railway** (5 min)
2. **Test all 3 portals** (2 min)
3. **Change default passwords** (1 min)
4. **Share link with client** (immediate)
5. **Customize with your branding** (optional)

---

## 🆘 Troubleshooting

**App not loading after deploy?**
- Check Render logs: Dashboard → Logs
- Ensure environment variables are set

**Login page blank?**
- Clear browser cache
- Check console for errors (F12)

**Database errors?**
- SQLite auto-initializes on first run
- Check app logs for details

**Need to run locally?**
- Use: `php -S localhost:8000 router.php`
- From the app directory

---

## 🎉 You're Done!

Your LegalFlow app is production-ready and shareable!

**Deployment link for client:**
```
https://your-app.onrender.com
```

For full details, see DEPLOYMENT.md
