#!/usr/bin/env bash
# ShopStock — one-time server setup on a fresh Ubuntu 24.04 VPS (run as root).
#   bash setup-server.sh shop.example.com you@example.com
# Installs nginx, PHP 8.4 (+FPM), MariaDB, Composer, certbot; creates the
# database and its user; firewall; the scheduler cron. Safe to run again.
set -euo pipefail

DOMAIN="${1:?usage: setup-server.sh <domain> <email-for-certificate>}"
EMAIL="${2:?usage: setup-server.sh <domain> <email-for-certificate>}"
APP_DIR=/var/www/shopstock
DB_NAME=shopstock
DB_USER=shopstock

export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y software-properties-common ca-certificates curl unzip git ufw rsync
add-apt-repository -y ppa:ondrej/php            # PHP 8.4 (the app needs >= 8.4)
apt-get update
apt-get install -y nginx mariadb-server certbot python3-certbot-nginx \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl \
  php8.4-zip php8.4-gd php8.4-bcmath php8.4-intl

# PHP: hide the version, allow photo uploads.
for ini in /etc/php/8.4/fpm/php.ini /etc/php/8.4/cli/php.ini; do
  sed -i 's/^expose_php = .*/expose_php = Off/; s/^upload_max_filesize = .*/upload_max_filesize = 10M/; s/^post_max_size = .*/post_max_size = 12M/' "$ini"
done
systemctl restart php8.4-fpm

# Composer.
if ! command -v composer >/dev/null; then
  curl -fsSL https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
fi

# Database and a dedicated user (password saved for you to copy into .env).
if [ ! -f /root/shopstock-db-password ]; then
  openssl rand -base64 24 | tr -d '/+=' > /root/shopstock-db-password
  chmod 600 /root/shopstock-db-password
fi
DB_PASS="$(cat /root/shopstock-db-password)"
mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
mysql -e "ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
# TRIGGER is needed: the stock ledger and activity log are protected by triggers.
mysql -e "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, TRIGGER, LOCK TABLES, CREATE TEMPORARY TABLES, SHOW VIEW, EVENT, EXECUTE ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"

# Folders.
mkdir -p "$APP_DIR/backend" "$APP_DIR/frontend/dist" /var/backups/shopstock
chown -R www-data:www-data "$APP_DIR" /var/backups/shopstock

# nginx site.
SITE=/etc/nginx/sites-available/shopstock
if [ -f "$(dirname "$0")/nginx-shopstock.conf" ]; then
  sed "s/shop.example.com/$DOMAIN/g" "$(dirname "$0")/nginx-shopstock.conf" > "$SITE"
fi
ln -sf "$SITE" /etc/nginx/sites-enabled/shopstock
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

# Firewall: SSH and web only.
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw --force enable

# HTTPS certificate (domain must already point at this server).
certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos -m "$EMAIL" --redirect || \
  echo "!! certbot failed: point the domain's A record at this server, then run: certbot --nginx -d $DOMAIN"

# Scheduler: nightly backup, stock check, activity-log check.
CRON="* * * * * cd $APP_DIR/backend && php artisan schedule:run >> /dev/null 2>&1"
( crontab -u www-data -l 2>/dev/null | grep -v 'artisan schedule:run' ; echo "$CRON" ) | crontab -u www-data -

echo
echo "Server ready."
echo "  Database: $DB_NAME / user $DB_USER / password in /root/shopstock-db-password"
echo "  Next, from your computer: deploy/deploy.sh root@$DOMAIN"
