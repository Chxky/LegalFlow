#!/bin/bash
###############################################################################
# LegalFlow - Deployment Script
# 
# Automates deployment to cPanel / SSH hosting environments.
# Run: bash deploy.sh
# 
# This script:
#   1. Checks PHP version (requires 8.0+)
#   2. Creates necessary directories with correct permissions
#   3. Creates .env from .env.example if not exists
#   4. Installs Composer dependencies (if composer.json exists)
#   5. Sets up cron job instructions
#   6. Tests SQLite connectivity
###############################################################################

set -e

echo "============================================"
echo "  LegalFlow Deployment Script v1.0.0"
echo "============================================"
echo ""

# ─── Colors ────────────────────────────────────────────────────────────────
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# ─── Configuration ─────────────────────────────────────────────────────────
LEGALFLOW_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$LEGALFLOW_DIR"

# ─── 1. Check PHP Version ──────────────────────────────────────────────────
echo -e "${BLUE}[1/6] Checking PHP version...${NC}"

if command -v php &> /dev/null; then
    PHP_VERSION=$(php -r "echo PHP_VERSION;")
    PHP_MAJOR=$(php -r "echo PHP_MAJOR_VERSION;")

    if [ "$PHP_MAJOR" -ge 8 ]; then
        echo -e "  ${GREEN}✓ PHP $PHP_VERSION detected${NC}"
    else
        echo -e "  ${RED}✗ PHP 8.0+ required (detected: $PHP_VERSION)${NC}"
        echo "    Please upgrade PHP or contact your hosting provider."
        exit 1
    fi
else
    echo -e "  ${RED}✗ PHP not found in PATH${NC}"
    echo "    Please ensure PHP is installed and available."
    exit 1
fi

# ─── 2. Check Required PHP Extensions ─────────────────────────────────────
echo -e "${BLUE}[2/6] Checking PHP extensions...${NC}"

EXTENSIONS=("sqlite3" "pdo_sqlite" "curl" "json" "mbstring" "fileinfo")
MISSING_EXT=0

for ext in "${EXTENSIONS[@]}"; do
    if php -m | grep -qi "$ext"; then
        echo -e "  ${GREEN}✓ $ext loaded${NC}"
    else
        echo -e "  ${YELLOW}⚠ $ext not found (may be needed)${NC}"
        MISSING_EXT=$((MISSING_EXT + 1))
    fi
done

# ─── 3. Create Directories with Permissions ────────────────────────────────
echo -e "${BLUE}[3/6] Setting up directories...${NC}"

DIRECTORIES=("database" "uploads" "uploads/invoices" "logs")

for dir in "${DIRECTORIES[@]}"; do
    if [ ! -d "$LEGALFLOW_DIR/$dir" ]; then
        mkdir -p "$LEGALFLOW_DIR/$dir"
        echo -e "  ${GREEN}✓ Created $dir/${NC}"
    else
        echo -e "  ${GREEN}✓ $dir/ exists${NC}"
    fi
done

# Set permissions
echo ""
echo "  Setting permissions..."
chmod 777 "$LEGALFLOW_DIR/database" 2>/dev/null || echo -e "  ${YELLOW}⚠ Could not set 777 on database/ (set manually)${NC}"
chmod 755 "$LEGALFLOW_DIR/uploads" 2>/dev/null
chmod 755 "$LEGALFLOW_DIR/logs" 2>/dev/null
echo -e "  ${GREEN}✓ Permissions set${NC}"

# ─── 4. Create .env File ──────────────────────────────────────────────────
echo -e "${BLUE}[4/6] Setting up environment file...${NC}"

if [ ! -f "$LEGALFLOW_DIR/.env" ]; then
    if [ -f "$LEGALFLOW_DIR/.env.example" ]; then
        cp "$LEGALFLOW_DIR/.env.example" "$LEGALFLOW_DIR/.env"
        echo -e "  ${GREEN}✓ .env created from .env.example${NC}"
        echo -e "  ${YELLOW}⚠ PLEASE EDIT .env WITH YOUR CONFIGURATION!${NC}"
    else
        echo -e "  ${RED}✗ .env.example not found${NC}"
        exit 1
    fi
else
    echo -e "  ${GREEN}✓ .env already exists${NC}"
fi

# ─── 5. Composer Dependencies ──────────────────────────────────────────────
echo -e "${BLUE}[5/6] Checking Composer dependencies...${NC}"

if [ -f "$LEGALFLOW_DIR/composer.json" ]; then
    if command -v composer &> /dev/null; then
        echo "  Installing dependencies..."
        composer install --no-dev --optimize-autoloader
        echo -e "  ${GREEN}✓ Composer dependencies installed${NC}"
    else
        echo -e "  ${YELLOW}⚠ Composer not found. Install manually if needed:${NC}"
        echo "    cd $LEGALFLOW_DIR && composer install"
    fi
else
    echo -e "  ${GREEN}✓ No composer.json (vanilla PHP - no dependencies needed)${NC}"
fi

# ─── 6. Test SQLite Connectivity ───────────────────────────────────────────
echo -e "${BLUE}[6/6] Testing SQLite connectivity...${NC}"

TEST_RESULT=$(php -r "
try {
    \$pdo = new PDO('sqlite:$LEGALFLOW_DIR/database/test.db');
    \$pdo->exec('CREATE TABLE IF NOT EXISTS test (id INTEGER PRIMARY KEY)');
    \$pdo->exec('DROP TABLE test');
    unlink('$LEGALFLOW_DIR/database/test.db');
    echo 'OK';
} catch (Exception \$e) {
    echo 'FAIL: ' . \$e->getMessage();
}
")

if [ "$TEST_RESULT" = "OK" ]; then
    echo -e "  ${GREEN}✓ SQLite working correctly${NC}"
else
    echo -e "  ${RED}✗ SQLite test failed: $TEST_RESULT${NC}"
    echo "    Check that database/ is writable (777)."
fi

# ─── Summary ───────────────────────────────────────────────────────────────
echo ""
echo "============================================"
echo -e "  ${GREEN}✅ Deployment Setup Complete${NC}"
echo "============================================"
echo ""
echo "  Next steps:"
echo "  1. Edit the .env file with your settings:"
echo "     nano $LEGALFLOW_DIR/.env"
echo ""
echo "  2. Visit your site:"
echo "     https://yourdomain.com/legalflow/"
echo ""
echo "  3. Admin login:"
echo "     https://yourdomain.com/legalflow/admin/login.php"
echo "     Email: admin@legalflow.co.za"
echo "     Password: admin123"
echo ""
echo "  4. Set up cron jobs (in cPanel or terminal):"
echo "     Reminders (daily 8am):"
echo "     php $LEGALFLOW_DIR/cron/send_reminders.php"
echo "     Data cleanup (monthly):"
echo "     php $LEGALFLOW_DIR/cron/anonymize_old_data.php"
echo ""
echo "  For more details, see README.md"
echo "============================================"
