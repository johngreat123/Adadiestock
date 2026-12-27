#!/usr/bin/env bash
# ShopStock — build ONE zip for cPanel / shared hosting (no terminal needed).
#
#   deploy/build-cpanel.sh            → deploy/shopstock-install.zip  (first upload: includes .env)
#   deploy/build-cpanel.sh --update   → deploy/shopstock-update.zip   (later uploads: keeps the
#                                        server's .env, photos, backups and logs)
#
# Reads deploy/hosting.env (domain, database, keys). Extract the zip INTO the
# subdomain's document root. Layout on the server:
#   index.html, assets/, sw.js …   the app (served directly)
#   .htaccess                      routes /api and /storage to Laravel, blocks attacks
#   backend/                       Laravel (locked: nothing inside is reachable from the web
#                                  except backend/public/index.php)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
MODE="install"; [ "${1:-}" = "--update" ] && MODE="update"
ENV_FILE="$ROOT/deploy/hosting.env"
[ -f "$ENV_FILE" ] || { echo "Missing deploy/hosting.env"; exit 1; }
set -a; # shellcheck disable=SC1090
source "$ENV_FILE"; set +a

OUT="$ROOT/deploy/out"
STAGE="$OUT/stage"
rm -rf "$STAGE"; mkdir -p "$STAGE"

echo "▸ Testing and building the app…"
( cd "$ROOT/frontend" && npm test --silent && npm run build --silent )
cp -R "$ROOT/frontend/dist/." "$STAGE/"

echo "▸ Copying the API…"
rsync -a \
  --exclude '.env' --exclude '.env.*' --exclude 'vendor/' --exclude 'node_modules/' \
  --exclude 'tests/' --exclude '.phpunit*' --exclude 'phpunit.xml' \
  --exclude 'storage/' --exclude 'bootstrap/cache/*.php' \
  "$ROOT/backend/" "$STAGE/backend/"
cp "$ROOT/backend/.env.production.example" "$STAGE/backend/.env.production.example"
# The server announces each new version to every phone (see app/Support/Release.php).
cp "$ROOT/frontend/dist/version.json" "$STAGE/backend/release.json"

echo "▸ Installing PHP packages (production only)…"
( cd "$STAGE/backend" && composer install --no-dev --optimize-autoloader --no-interaction --quiet --no-scripts \
  && composer dump-autoload --optimize --no-dev --quiet --no-scripts )
rm -f "$STAGE/backend/bootstrap/cache/"*.php

# Email settings from hosting.env, sealed with the site's APP_KEY: the server
# takes them up on the first request after the upload, then deletes the file.
if [ -n "${MAIL_HOST:-}" ]; then
  echo "▸ Email settings (encrypted for the server)…"
  php "$ROOT/deploy/seal-mail.php" - "$STAGE/backend/bootstrap/mail-settings.enc"
fi

if [ "$MODE" = "install" ]; then
  # Empty storage tree (Laravel needs it writable).
  for d in app/private app/backups framework/cache/data framework/sessions framework/views logs; do
    mkdir -p "$STAGE/backend/storage/$d"
  done

  cat > "$STAGE/backend/.env" <<EOF
APP_NAME=ShopStock
APP_ENV=production
APP_KEY=${APP_KEY}
APP_DEBUG=false
APP_URL=https://${HOST_DOMAIN}
APP_TIMEZONE=Africa/Accra
APP_LOCALE=en
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=30

DB_CONNECTION=mysql
DB_HOST=${DB_HOST}
DB_PORT=${DB_PORT}
DB_DATABASE=${DB_DATABASE}
DB_USERNAME=${DB_USERNAME}
DB_PASSWORD="${DB_PASSWORD}"

CORS_ALLOWED_ORIGINS=https://${HOST_DOMAIN}
SANCTUM_EXPIRATION=720

# Shared hosting: files, not extra services.
CACHE_STORE=file
SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
MAIL_MAILER=log

# Email (SMTP). Can also be set or changed in the app: Support → Email,
# which stores the mailbox passwords encrypted and overrides these.
MAIL_HOST=${MAIL_HOST:-}
MAIL_PORT=${MAIL_PORT:-465}
MAIL_ENCRYPTION=${MAIL_ENCRYPTION:-ssl}
MAIL_FROM_NAME="${MAIL_FROM_NAME:-ShopStock}"
MAIL_ACCOUNT_ADDRESS=${MAIL_ACCOUNT_ADDRESS:-}
MAIL_ACCOUNT_PASSWORD="${MAIL_ACCOUNT_PASSWORD:-}"
MAIL_INFO_ADDRESS=${MAIL_INFO_ADDRESS:-}
MAIL_INFO_PASSWORD="${MAIL_INFO_PASSWORD:-}"

BACKUP_KEY=${BACKUP_KEY}
BACKUP_METHOD=auto
BACKUP_KEEP=30
# BACKUP_OFFSITE_PATH=/home/<cpanel-user>/shopstock-backups-sync

# The owner registers at https://${HOST_DOMAIN}/register (closed once she has).
# Built-in developer (support) login, created at that moment.
DEVELOPER_NAME="${DEVELOPER_NAME}"
DEVELOPER_EMAIL=${DEVELOPER_EMAIL}
DEVELOPER_PASSWORD=${DEVELOPER_PASSWORD}
SETUP_TOKEN=${SETUP_TOKEN}

# Live notifications: each phone holds one PHP worker while connected.
# Short connections keep workers free on shared hosting.
NOTIFY_STREAM_SECONDS=15

FIREWALL_ENABLED=true
# FIREWALL_ALLOW_IPS=your.office.ip
EOF
  chmod 600 "$STAGE/backend/.env"
fi

echo "▸ Web server rules…"
cat > "$STAGE/.htaccess" <<'EOF'
# ShopStock (Apache / LiteSpeed).

# Run PHP 8.4 for this site (same line cPanel's MultiPHP Manager writes).
# php -- BEGIN cPanel-generated handler, do not edit
<IfModule mime_module>
  AddHandler application/x-httpd-ea-php84 .php .php8 .phtml
</IfModule>
# php -- END cPanel-generated handler, do not edit

Options -Indexes -MultiViews
DirectoryIndex index.html
# The PDF viewer's worker is a .mjs file; it must be served as JavaScript.
AddType text/javascript .mjs

<IfModule mod_rewrite.c>
RewriteEngine On

# Pass the sign-in token through to PHP.
RewriteCond %{HTTP:Authorization} .
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

# Force HTTPS.
RewriteCond %{HTTPS} !=on
RewriteCond %{HTTP:X-Forwarded-Proto} !https
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]

# Hacking tools and probes: refused before PHP runs.
RewriteCond %{HTTP_USER_AGENT} (sqlmap|nikto|nmap|masscan|zgrab|acunetix|nessus|openvas|wpscan|dirbuster|gobuster|feroxbuster|ffuf|wfuzz|hydra|nuclei|whatweb|w3af|havij|netsparker|commix|arachni|skipfish|xsstrike|httrack|libwww-perl) [NC]
RewriteRule ^ - [F,L]
RewriteCond %{REQUEST_URI} (^|/)\.(env|git|svn|hg|ht|ds_store|aws|ssh)|wp-(admin|login|content|includes|config)|xmlrpc\.php|phpmyadmin|/cgi-bin/|\.\./|/etc/passwd [NC,OR]
RewriteCond %{QUERY_STRING} (union.*select|sleep\(|benchmark\(|information_schema|load_file\(|<script|\$\{jndi:|/etc/passwd) [NC]
RewriteRule ^ - [F,L]

# Never serve the API's files directly (only through the rewrite below).
RewriteCond %{THE_REQUEST} \s/+backend[/\s?] [NC]
RewriteRule ^ - [F,L]

# API and product photos → Laravel.
RewriteRule ^(api|storage)(/.*)?$ backend/public/index.php [L]

# Everything else is a screen of the app.
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.html [L]
</IfModule>

<IfModule mod_headers.c>
Header always set X-Content-Type-Options "nosniff"
Header always set Referrer-Policy "no-referrer"
Header always set X-Frame-Options "DENY"
Header always set Permissions-Policy "geolocation=(self), microphone=(), camera=(self)"
Header always set Strict-Transport-Security "max-age=31536000"
Header unset X-Powered-By
<FilesMatch "^(sw\.js|index\.html|manifest\.webmanifest|registerSW\.js|version\.json)$">
Header set Cache-Control "no-cache"
</FilesMatch>
# Every page may only load its own files and talk to its own server
# (blocks injected scripts, scripts from other sites, foreign forms,
# <base> tricks and being framed). Private page rules may follow below.
<FilesMatch "\.html?$">
Header set Content-Security-Policy "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; media-src 'self' blob:; worker-src 'self'; manifest-src 'self'; frame-src 'none'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'"
Header set Cross-Origin-Opener-Policy "same-origin"
</FilesMatch>
<FilesMatch "\.(js|mjs|css|woff2|png|svg)$">
Header set Cache-Control "public, max-age=31536000, immutable"
</FilesMatch>
</IfModule>

<FilesMatch "\.(env|log|sql|sh|bak|ssbk|lock|md)$">
Require all denied
</FilesMatch>
EOF

# Optional private additions (kept on this computer only): extra page rules
# placed before the app's catch-all, and extra headers at the end.
if [ -f "$ROOT/deploy/private/rewrite.conf" ]; then
  awk -v f="$ROOT/deploy/private/rewrite.conf" '/^# Everything else is a screen of the app\./ { while ((getline l < f) > 0) print l; print ""; } { print }' "$STAGE/.htaccess" > "$STAGE/.htaccess.tmp" && mv "$STAGE/.htaccess.tmp" "$STAGE/.htaccess"
fi
if [ -f "$ROOT/deploy/private/headers.conf" ]; then
  { echo; cat "$ROOT/deploy/private/headers.conf"; } >> "$STAGE/.htaccess"
fi

# backend/: closed to the web; backend/public/: open (only index.php matters).
cat > "$STAGE/backend/.htaccess" <<'EOF'
<IfModule mod_authz_core.c>
Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
Order deny,allow
Deny from all
</IfModule>
EOF
{ printf '<IfModule mod_authz_core.c>\nRequire all granted\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nAllow from all\n</IfModule>\n\n'; cat "$ROOT/backend/public/.htaccess"; } > "$STAGE/backend/public/.htaccess"

echo "▸ Zipping…"
mkdir -p "$OUT"
ZIP="$ROOT/deploy/shopstock-$MODE.zip"
rm -f "$ZIP"
( cd "$STAGE" && zip -qr -X "$ZIP" . -x '.DS_Store' '*/.DS_Store' )
rm -rf "$STAGE"
echo "✓ $ZIP ($(du -h "$ZIP" | cut -f1))"
