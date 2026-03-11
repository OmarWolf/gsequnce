#!/bin/bash

# SSD Enterprise System Deployment Script

set -e

echo "🚀 Starting SSD Enterprise System Deployment..."

# Load environment variables
if [ -f .env ]; then
    export $(cat .env | grep -v '^#' | xargs)
fi

# Variables
DB_NAME="ssd_enterprises_v7"
DB_USER="ssd_app"
DB_PASS="SecurePass123!"
BACKUP_DIR="./backups"
DATE=$(date +%Y%m%d_%H%M%S)

# Create backup directory
mkdir -p $BACKUP_DIR

# Backup existing database
echo "📦 Creating database backup..."
mysqldump -u root -p $DB_NAME > "$BACKUP_DIR/$DB_NAME_backup_$DATE.sql" 2>/dev/null || true

# Run database setup
echo "🗄️ Setting up database..."
mysql -u root -p <<EOF
DROP DATABASE IF EXISTS $DB_NAME;
CREATE DATABASE $DB_NAME CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE $DB_NAME;
SOURCE database/schema_v7.sql;
EOF

# Install PHP dependencies
echo "📦 Installing PHP dependencies..."
composer install --no-dev --optimize-autoloader

# Install Node dependencies
echo "📦 Installing Node dependencies..."
npm install
npm run build

# Set permissions
echo "🔐 Setting permissions..."
chmod 755 -R .
chmod 777 -R uploads/
chmod 777 -R logs/

# Configure Apache/Nginx
echo "⚙️ Configuring web server..."
cp deployment/ssd.conf /etc/nginx/sites-available/ssd
ln -sf /etc/nginx/sites-available/ssd /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx

# Setup cron jobs
echo "⏰ Setting up cron jobs..."
crontab -l > /tmp/cron_backup || true
cat >> /tmp/cron_backup <<EOF
# SSD System Maintenance
0 3 * * * /usr/bin/php /var/www/ssd/system/cron/maintenance.php > /dev/null 2>&1
*/5 * * * * /usr/bin/php /var/www/ssd/system/cron/notifications.php > /dev/null 2>&1
0 2 * * 0 /var/www/ssd/deployment/backup.sh > /dev/null 2>&1
EOF
crontab /tmp/cron_backup

# Enable services
echo "🚀 Enabling services..."
systemctl enable mysql
systemctl enable nginx
systemctl enable php8.1-fpm

# Create systemd service for background jobs
cat > /etc/systemd/system/ssd-worker.service <<EOF
[Unit]
Description=SSD Enterprise System Worker
After=network.target

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/ssd
ExecStart=/usr/bin/php /var/www/ssd/system/worker.php
Restart=always
RestartSec=10

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable ssd-worker
systemctl start ssd-worker

echo "✅ Deployment completed successfully!"
echo ""
echo "📋 Next steps:"
echo "1. Access the system at: https://your-domain.com"
echo "2. Login with: admin / [set password]"
echo "3. Configure SMTP settings in admin panel"
echo "4. Set up backup schedule"
echo ""
echo "🔧 System Information:"
echo "   Database: $DB_NAME"
echo "   PHP Version: $(php -v | head -n1)"
echo "   Node Version: $(node -v)"
echo "   Backup Location: $BACKUP_DIR"