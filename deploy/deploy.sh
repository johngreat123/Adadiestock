#!/usr/bin/env bash
# ShopStock — deploy from your computer to the server.
#   deploy/deploy.sh root@shop.example.com
# Builds the app, copies backend + built frontend, installs PHP packages,
# migrates, caches config. Your server .env, uploaded photos and backups
# are never overwritten. Takes a backup before migrating.
set -euo pipefail

TARGET="${1:?usage: deploy.sh user@server}"
APP_DIR=/var/www/shopstock
ROOT="$(cd "$(dirname "$0")/.." && pwd)"

echo "▸ Testing and building the app…"
( cd "$ROOT/frontend" && npm ci --silent && npm test --silent && npm run build --silent )

echo "▸ Copying files…"
rsync -az --delete \
  --exclude '.env' --exclude 'vendor/' --exclude 'node_modules/' \
  --exclude 'storage/app/' --exclude 'storage/logs/' --exclude 'storage/framework/' \
  --exclude 'tests/' --exclude '.phpunit*' --exclude 'bootstrap/cache/*.php' \
  "$ROOT/backend/" "$TARGET:$APP_DIR/backend/"
rsync -az --delete "$ROOT/frontend/dist/" "$TARGET:$APP_DIR/frontend/dist/"

echo "▸ Installing and migrating on the server…"
ssh "$TARGET" bash -se <<REMOTE
set -euo pipefail
cd $APP_DIR/backend
mkdir -p storage/app/private storage/app/backups storage/logs storage/framework/{cache,sessions,views} bootstrap/cache
if [ ! -f .env ]; then
  cp .env.production.example .env
  echo "!! Created .env from the template. Fill it in (APP_URL, DB_PASSWORD, BACKUP_KEY …), then deploy again."
  chown -R www-data:www-data $APP_DIR; exit 1
fi
chown -R www-data:www-data $APP_DIR
sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction --quiet
grep -q '^APP_KEY=base64' .env || sudo -u www-data php artisan key:generate --force
if sudo -u www-data php artisan migrate:status >/dev/null 2>&1 && grep -q '^BACKUP_KEY=base64' .env; then
  sudo -u www-data php artisan shopstock:backup || echo "!! pre-deploy backup failed (continuing)"
fi
sudo -u www-data php artisan down --retry=15 || true
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan db:seed --class=RolesAndPermissionsSeeder --force
sudo -u www-data php artisan optimize
sudo -u www-data php artisan up
systemctl reload php8.4-fpm
sudo -u www-data php artisan shopstock:security-check || true
REMOTE

echo "✓ Deployed. First time only, on the server: cd $APP_DIR/backend && sudo -u www-data php artisan shopstock:install"
