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

| Folder | What it is |
|---|---|
| `backend/` | Laravel 12 API (`/api/v1`), Sanctum, Pest tests on MySQL/MariaDB |
| `frontend/` | React 18 + TypeScript + Vite + Tailwind PWA (works offline) |
| `deploy/` | `build-cpanel.sh` builds the install/update zips — see [CPANEL-UPLOAD.md](deploy/CPANEL-UPLOAD.md) |
| `docs/` | Design notes, training guide, UAT checklist |

**Needs:** PHP 8.3+, MySQL 8 or MariaDB 10.4+, Composer 2, Node 20+.

### Run it locally

```bash
# databases: shopstock and shopstock_test (utf8mb4)
cd backend && composer install && cp .env.example .env
php artisan key:generate && php artisan migrate --seed   # demo shop
php artisan serve                                        # API on :8000

cd frontend && npm install && npm run dev                # app on :5173
```

Open `http://<computer-ip>:5173` on a phone on the same Wi-Fi. Installing the
app, offline mode and the camera need HTTPS: `npm run dev:https`.
Demo logins (`dev@shopstock.test`, `ama@shopstock.test`) come from the seeder
and must never exist on the live site.

### Tests

```bash
cd backend && ./vendor/bin/pest     # API, stock and concurrency tests
cd frontend && npm test             # pricing and CSV
```

### How it stays correct and safe

- Every stock change is a row in an append-only ledger; sales lock rows and
  use idempotency keys, so stock can't be oversold or a sale saved twice.
- Nightly jobs: encrypted backup, stock reconcile, activity-log check
  (cron: `* * * * * php artisan schedule:run`).
- Database updates run by themselves after an upload; phones update themselves.
- Firewall against repeated failed sign-ins and hacking tools, strict CORS and
  security headers. Run `php artisan shopstock:security-check` before going live.
- **No secrets in git:** keep passwords and keys in `backend/.env` only.
