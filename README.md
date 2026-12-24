# Adadiestock — ShopStock

**Stock and sales app for one shop in Ghana.** The shop owner counts goods in
(**Add stock**), sells them herself, and every sale takes the right number of
boxes or pieces out of stock by itself. It runs on phones and tablets as an
installable app (PWA), works offline, and the developer looks after the
system (users, email, updates, backups) without touching the shop's stock.

> **No secrets in this repository.** Passwords, mailbox passwords, keys and the
> deploy zips are never committed (see `.gitignore`). Copy
> `backend/.env.example` to `backend/.env` and fill in your own values.

---

## How to use the app

### 1. Sign in and install

Sign in with your **email or phone number** and password. *Forgot password?*
sends a 6-digit code to your email. New people can **create an account**; the
developer approves it. Then install the app on the phone: browser menu →
*Install app / Add to Home screen* — it opens in one tap and works offline.

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/01-login.jpg" width="220" alt="Sign in"><br><sub>Sign in</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/03-register.jpg" width="220" alt="Create an account"><br><sub>Create an account</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/04-install.jpg" width="220" alt="Install on the phone"><br><sub>Install on the phone</sub></td></tr></table>

### 2. Home — how the shop is doing

Sales today and for the period, a sales chart, stock status (in stock, low,
out of stock) and products that sell fast. **Low stock is blue, out of stock
is red.** The bell shows live notifications.

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/05-home.jpg" width="220" alt="Home"><br><sub>Home</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/06-home-stock.jpg" width="220" alt="Stock status"><br><sub>Stock status</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/27-notifications.jpg" width="220" alt="Notifications"><br><sub>Notifications</sub></td></tr></table>

### 3. Add stock (goods coming in)

Stock → **Add stock** → pick the product → type how many **boxes** and how
many **pieces in a box** (or loose pieces) → confirm. A new product can be
added on the way (name, price per piece, optional box price, photo).

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/18-add-stock-howto.jpg" width="220" alt="How to add stock"><br><sub>How to add stock</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/19-add-stock-lines.jpg" width="220" alt="Boxes × pieces"><br><sub>Boxes × pieces</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/19b-add-stock-confirm.jpg" width="220" alt="Confirm"><br><sub>Confirm</sub></td></tr></table>

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/16-stock.jpg" width="220" alt="Stock: received, sold, remaining"><br><sub>Stock: received, sold, remaining</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/20-new-product.jpg" width="220" alt="New product"><br><sub>New product</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/21-new-category.jpg" width="220" alt="Categories"><br><sub>Categories</sub></td></tr></table>

### 4. Sell

**Items** shows only products that are in stock. Tick what the customer takes
→ **Create Sale** → set quantities (by piece, or *boxes & pieces*: full boxes
at the box price, loose pieces at the piece price) → optional **customer**
name/phone → **Complete Sale** → confirm. Stock goes down by itself and a
receipt is ready to share. Out-of-stock products cannot be sold.

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/07-items.jpg" width="220" alt="Items in stock"><br><sub>Items in stock</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/08-items-ticked.jpg" width="220" alt="Tick what is sold"><br><sub>Tick what is sold</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/09-cart.jpg" width="220" alt="The sale"><br><sub>The sale</sub></td></tr></table>

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/10-boxes-pieces.jpg" width="220" alt="Boxes and pieces"><br><sub>Boxes and pieces</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/11-confirm-sale.jpg" width="220" alt="Confirm the sale"><br><sub>Confirm the sale</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/12-receipt.jpg" width="220" alt="Receipt"><br><sub>Receipt</sub></td></tr></table>

**Credit sales** (More → Credit sales): a customer or company takes goods now
and pays in parts — the balance is tracked and a payment can never be more
than what is owed. **Customers** (More → Customers) shows who bought what and
who still owes.

### 5. Sales, reports and sharing

**Sales** lists every sale by day; tap one for its items. **Reports** gives
totals, charts, best sellers and stock value as **PDF** (opens in the app) or
**Excel/CSV**, and can **email** them.

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/14-sales.jpg" width="220" alt="Sales"><br><sub>Sales</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/15-sale-detail.jpg" width="220" alt="Sale detail"><br><sub>Sale detail</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/22-reports.jpg" width="220" alt="Reports"><br><sub>Reports</sub></td></tr></table>

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/23-pdf.jpg" width="220" alt="PDF in the app"><br><sub>PDF in the app</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/13-send.jpg" width="220" alt="Send / share"><br><sub>Send / share</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/17-stock-send.jpg" width="220" alt="Send the stock list"><br><sub>Send the stock list</sub></td></tr></table>

### 6. Corrections and counting

Damaged goods and stock counts go through **Adjust stock** and **Stock count**
(a reason is always kept). Sales made offline are sent by themselves when the
phone is back online (**Sync**).

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/24-adjust.jpg" width="220" alt="Adjust stock"><br><sub>Adjust stock</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/25-count.jpg" width="220" alt="Stock count"><br><sub>Stock count</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/26-sync.jpg" width="220" alt="Offline sales sync"><br><sub>Offline sales sync</sub></td></tr></table>

### 7. More, share and sign out

**More** has products, categories, credit sales, customers, reports, email
settings, help and the user guide. **Share app** shows a QR code. **Sign out**
is also next to the refresh button at the top of every screen; it checks that
every sale was sent first.

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/28-more.jpg" width="220" alt="More"><br><sub>More</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/29-share.jpg" width="220" alt="Share the app"><br><sub>Share the app</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/30-signout.jpg" width="220" alt="Sign out"><br><sub>Sign out</sub></td></tr></table>

### 8. For the developer (monitor and configure)

The developer **does not sell or add stock** — he monitors and configures.
More → **Developer tools**: users (approve sign-ups, reset passwords, block),
access, look & layout, **email settings**, **devices** (every phone with its
code, model and version; message one person or one device), **app updates**
(phones update themselves after an upload), news, backups and the danger zone.

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/31-support-users.jpg" width="220" alt="Users"><br><sub>Users</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/32-support-access.jpg" width="220" alt="Access"><br><sub>Access</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/33-support-layout.jpg" width="220" alt="Look & layout"><br><sub>Look & layout</sub></td></tr></table>

<table><tr><td align="center" width="33%"><img src="frontend/public/guide/img/34-support-security.jpg" width="220" alt="Security"><br><sub>Security</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/35-add-user.jpg" width="220" alt="Add a user"><br><sub>Add a user</sub></td><td align="center" width="33%"><img src="frontend/public/guide/img/02-login-phone.jpg" width="220" alt="Sign in with a phone number"><br><sub>Sign in with a phone number</sub></td></tr></table>

The full illustrated guide is also inside the app at **/help** and **/guide/**.

---

## For developers

- `backend/` — Laravel 12 JSON API (`/api/v1`), Sanctum, spatie/laravel-permission, Pest (MySQL/MariaDB)
- `frontend/` — React 18 + TypeScript (strict) + Vite + Tailwind 4, Zustand, Dexie (offline), Workbox (PWA)
- `deploy/` — `build-cpanel.sh` makes the install/update zips; see [deploy/CPANEL-UPLOAD.md](deploy/CPANEL-UPLOAD.md)
- `docs/` — design notes, training guide, UAT checklist

## Requirements

- PHP 8.3+ with pdo_mysql, bcmath, gd (WebP), intl, fileinfo
- MySQL 8 or MariaDB 10.4+ (XAMPP's MariaDB is fine locally)
- Composer 2, Node 20+

## Install (local)

```bash
# 1. Databases (XAMPP MariaDB shown)
/Applications/XAMPP/xamppfiles/bin/mysql -uroot -e "
  CREATE DATABASE shopstock CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE DATABASE shopstock_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. API
cd backend
composer install
cp .env.example .env          # then check DB_* values
php artisan key:generate
php artisan migrate --seed    # roles, demo accounts and a demo shop
php artisan serve             # http://localhost:8000

# 3. App (second terminal)
cd frontend
npm install
npm run dev                   # http://localhost:5173 and http://<mac-ip>:5173 on your Wi-Fi
```

Open the app on a phone on the same Wi-Fi at `http://<mac-ip>:5173` (e.g.
`http://192.168.1.100:5173`). Vite forwards `/api` and `/storage` to Laravel.

Installing the app, offline mode and the camera scanner need **HTTPS**:
`npm run dev:https` (or a second server: `HTTPS=1 npx vite --port 5174 --bypass-lock`)
and open `https://<mac-ip>:5174`. The certificate is self-signed, so the phone
shows a warning once: tap *Advanced → Proceed*. Then use the browser menu →
*Install app / Add to Home screen*.

## Demo accounts

All demo accounts use the password **`Shop@2026`**. They are created by
`php artisan db:seed` and must never exist in production.

| Role | Email |
|---|---|
| Developer (support) | dev@shopstock.test |
| Owner (sells herself) | ama@shopstock.test |

There are no cashier or other logins: the owner sells herself (decision 2026-12-24).

The demo shop has 5 categories, 20 products from Grace (UK), 3 goods
receipts and about three weeks of sales.

## How stock works

- Stock **only** enters through *Receive goods* (quantity − damaged per product)
  and leaves through sales (later: returns and approved adjustments).
- Every change is a row in the append-only `stock_movements` ledger; the
  product's `stock_on_hand` is a cached balance updated in the same transaction.
- Sales lock product rows, read prices from the database and use the client's
  idempotency key, so two tills can't oversell and retries never duplicate.
- `php artisan shopstock:reconcile-stock` (scheduled nightly at 02:00) checks
  the cache against the ledger and alerts on any mismatch.

## Running tests

Tests run against the `shopstock_test` MySQL/MariaDB database (set in
`backend/phpunit.xml`), not SQLite, so row locks, CHECK constraints and
triggers behave exactly as in production. The `Concurrency` suite starts real
parallel PHP processes to prove the last unit can't be sold twice.

```bash
cd backend && ./vendor/bin/pest            # all suites (~45 s)
cd backend && ./vendor/bin/pest --testsuite=Feature
cd frontend && npm test                    # pricing + CSV unit tests (vitest)
cd frontend && npm run build               # type-checks in strict mode
```

## Account support (developer)

The owner can reset her own password with a 6-digit email code (Forgot password?), or the developer does it.

| Task | In the app (developer: More → Support) | From the server terminal |
|---|---|---|
| Reset a password | `POST /api/v1/users/{id}/reset-password` → one-time temporary password | `php artisan shopstock:reset-password ama@example.com` |
| Unlock after 5 failed logins | `POST /api/v1/users/{id}/unlock` | `php artisan shopstock:unlock ama@example.com` |
| Disable / enable an account | `POST /api/v1/users/{id}/deactivate` · `/activate` | — |

- A reset gives a temporary password, signs the user out on every device and
  forces them to choose a new password at next login.
- There are no other logins and no way to create one through the API.
- Every action is written to the hash-chained, append-only activity log.

## API conventions

```json
{ "success": true,  "data": {}, "meta": {} }
{ "success": false, "message": "…", "code": "STOCK_INSUFFICIENT", "errors": { "field": ["…"] } }
```

Error codes: `VALIDATION_FAILED`, `UNAUTHENTICATED`, `FORBIDDEN`, `NOT_FOUND`,
`TOO_MANY_REQUESTS`, `INVALID_CREDENTIALS`, `ACCOUNT_LOCKED`, `ACCOUNT_DISABLED`,
`PASSWORD_CHANGE_REQUIRED`, `CATEGORY_HAS_PRODUCTS`, `CATEGORY_LIST_CHANGED`,
`POSSIBLE_DUPLICATE`, `PRODUCT_HAS_HISTORY`, `PRODUCT_IMAGE_LIMIT`,
`STOCK_INSUFFICIENT`, `IMPORT_INVALID`, `IMPORT_EXPIRED`, `BACKUP_FAILED`,
`SERVER_ERROR`.

Main endpoints: `auth/*`, `users/*` (developer), `dashboard`, `categories`
(+ `reorder`), `products` (+ `lookup`, `archive`, `restore`, `price-history`,
`images`, `import/*`), `goods-receipts`, `sales` (+ `returns`),
`stock-adjustments`, `stock-counts`, `reports/sales` and `reports/stock`
(+ `/pdf`), `settings`, `activity-logs`, `system/*` (developer), `health`.

## Operations (Phase 4)

Nightly jobs (needs one cron line: `* * * * * cd /path/backend && php artisan schedule:run`):

| Time | Command | What it does |
|---|---|---|
| 01:30 | `shopstock:backup` | Encrypted backup of the database (with triggers) and product photos; copy off the server; keeps the newest 30 |
| 02:00 | `shopstock:reconcile-stock` | Cached stock must equal the ledger |
| 02:15 | `shopstock:verify-audit` | Recomputes the activity-log hash chain; any edited/removed entry is reported |

Failures are logged as `critical` and shown on **More → Support** (developer).

**Backups**

```bash
php artisan shopstock:backup-key            # once: put BACKUP_KEY in .env AND in your password manager
php artisan shopstock:backup                # make one now
php artisan shopstock:backup --list
php artisan shopstock:backup --verify=shopstock-20261224-013000.ssbk
# Restore drill (does not touch live data):
php artisan shopstock:restore shopstock-20261224-013000.ssbk --database=shopstock_drill
# Real restore (asks you to type the database name):
php artisan shopstock:restore shopstock-20261224-013000.ssbk
```

- Format: `.ssbk` = libsodium secretstream (XChaCha20-Poly1305) over a zip of
  `database.sql.gz`, `photos/…` and `manifest.json`. A wrong key, edited or
  cut-off file is refused.
- Off-site copy: `BACKUP_OFFSITE_PATH` (a folder synced by rclone / Google
  Drive / Dropbox, or a mounted drive) or `BACKUP_OFFSITE_DISK` (any Laravel
  disk, e.g. `s3` after `composer require league/flysystem-aws-s3-v3`).
- Without `BACKUP_KEY` no backup can be restored. Keep it off the server.

**Go-live checklist:** `php artisan shopstock:security-check` (also on the
Support screen). It fails until: production mode, debug off, HTTPS `APP_URL`,
`CORS_ALLOWED_ORIGINS` set, database password, no account on the demo
password, sign-in expiry, backup key, off-site copy, and a recent backup and
audit check. Start from `backend/.env.production.example`.

Firewall (`App\Services\Firewall`, settings `FIREWALL_*` in `.env`): blocks
addresses after repeated failed sign-ins, known hacking tools and attack
probes; bans expire on their own and are listed on Support. Allow your own
IP with `FIREWALL_ALLOW_IPS`.

Hardening in place: strict CORS (only the app's origin, no credentials),
`Content-Security-Policy: default-src 'none'` and other security headers on
every API response, HSTS over HTTPS, `https` forced for generated links in
production, `TRUSTED_PROXIES` for a reverse proxy, rate limits on login,
API, PDFs and backups. Also set `expose_php=Off` in php.ini.

## Deployment notes

- HTTPS only (also required for the PWA, offline mode and the camera).
- The migrations create database triggers. On MySQL with binary logging on,
  set `log_bin_trust_function_creators=1` or run migrations as a user with
  the `TRIGGER` privilege.
- Run `php artisan db:seed --class=RolesAndPermissionsSeeder` on every deploy
  (idempotent). Do **not** run the full `DatabaseSeeder` in production.
- Create the owner's login once with tinker or a seeder, then reset her
  password from Support so she chooses her own.
- Serve `/storage/*` (signed product-photo URLs) through Laravel, like `/api`.
- `php artisan config:cache route:cache view:cache` after each deploy.

