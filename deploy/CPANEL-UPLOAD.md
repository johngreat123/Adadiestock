# Putting ShopStock live on cPanel (plug.chrismekrightsfoundation.com)

No terminal needed. About 15 minutes.

## What you need

- `deploy/shopstock-install.zip`: build it with `deploy/build-cpanel.sh`.
- Your developer login (`DEVELOPER_EMAIL` / `DEVELOPER_PASSWORD` in `deploy/hosting.env`).
- cPanel login for the hosting account.

## 1. Set PHP 8.4 for the subdomain (do this first)

cPanel → **MultiPHP Manager** (or **Select PHP Version**) → tick
`plug.chrismekrightsfoundation.com` → choose **PHP 8.4** (or newer) → Apply.

Under **Select PHP Version → Extensions**, make sure these are ticked:
`pdo_mysql`, `mbstring`, `bcmath`, `gd`, `zip`, `sodium`, `fileinfo`, `openssl`.

> The app needs PHP 8.3 or newer (8.4 recommended). The zip's `.htaccess`
> already selects **ea-php84**. If `/api/v1/setup` shows *"Composer detected
> issues in your platform"*, the site is still on an older PHP: open MultiPHP
> Manager, choose PHP 8.4 for the subdomain again and press Apply.

## 2. Upload and extract

1. cPanel → **Domains**: note the **Document Root** of the subdomain
   (for example `/home/YOUR_CPANEL_USER/plug.chrismekrightsfoundation.com`).
2. **File Manager** → open that folder → delete the old placeholder
   `index.html` (if any) → **Upload** `shopstock-install.zip`.
3. Right-click the zip → **Extract** into the same folder → delete the zip.
4. Turn on **Settings → Show Hidden Files** and check you see `.htaccess`,
   `index.html`, `assets/`, `backend/`.
5. The `.htaccess` in the zip already contains the PHP 8.4 line
   (`AddHandler application/x-httpd-ea-php84`). If your host names it
   differently, pressing **Apply** in MultiPHP Manager rewrites it.

Folder permissions: `backend/storage` and `backend/bootstrap/cache` must be
writable (755 is normal on cPanel; use 775 only if the sign-up screen says
they are not writable).

## 3. The owner creates her account

Open **https://plug.chrismekrightsfoundation.com** on the owner's phone. A new
shop goes straight to **Create your account**, a short step-by-step form:

1. Shop name
2. Her name and phone
3. Her email (her login)
4. Her own password (twice)

She is signed in at once. The database tables are created at this moment;
nothing to import in phpMyAdmin.

**Your developer (developer) login is built in.** It is created at the same
moment from `DEVELOPER_EMAIL` and `DEVELOPER_PASSWORD` in `deploy/hosting.env`
(also in `backend/.env` on the server). Sign in with those to reach
**More → Support**.

**More users:** anyone can tap *Create an account* on the sign-in screen,
but after the first person their account **waits for your approval**
(Support → Users → Approve). You can also **Add user** yourself (they get a
temporary password), and **Reset password**, **Unlock**, **Block / Unblock**
and **Remove** any user. Removed users keep their sales in the reports.

**Shop manager access** (Support): switch processes on or off for shop
users (selling, returns, prices, cost prices, reports, settings…) and hide
bottom tabs. Switched-off processes are refused by the server too. Changes
apply the next time they open the app.

## 4. Nightly jobs (backup, stock check, activity-log check)

cPanel → **Cron Jobs** → *Add New Cron Job* → Common settings: **Once Per
Five Minutes** (or every minute), command:

```
cd /home/YOUR_CPANEL_USER/plug.chrismekrightsfoundation.com/backend && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
```

(Use your real document root. If `/usr/local/bin/php` is older than PHP 8.3, use
`/opt/cpanel/ea-php84/root/usr/bin/php`.)

The next day, sign in with your developer login → **More → Support**: the
backup, activity-log and stock checks should be green.

## 5. Check the go-live list

**More → Support → Go-live checklist.** Expected on shared hosting:

| Item | What to do |
|---|---|
| Database has a password | Already set |
| No account uses the demo password | Already true (no demo data is uploaded) |
| Backups are copied off the server | Optional: create a folder outside the document root that your Google Drive / Dropbox desktop app or cPanel's backup copies, and set `BACKUP_OFFSITE_PATH` in `backend/.env`. At least download a backup now and then from `backend/storage/app/backups` (it is encrypted). |

## 6. Install on the phone

Open the address in Chrome (Android) → ⋮ → **Install app**. On iPhone /
iPad: Safari → Share → **Add to Home Screen**. The new ShopStock bag icon
appears on the home screen. Computers see a "use your phone or tablet" page.

## Updating later

1. Build the update zip: `deploy/build-cpanel.sh --update` → `deploy/shopstock-update.zip`.
   It does **not** contain `.env`, photos, backups or logs, so nothing on the
   server is overwritten.
2. File Manager → upload it into the same document root → Extract →
   **overwrite** when asked → delete the zip.
3. Sign in as developer → **More → Support**. If *Database up to date* is red,
   tap **Update database** (a backup is made first).
4. Open the app on the phone. From this version on, a pop-up shows
   *Update available* (version on the phone → new version) whenever you
   upload a new zip; **More → Check for updates** checks at any time.
   (The phone's first switch onto this version happens quietly: the older
   app on it did not have the pop-up yet.)

### Devices and direct messages (24 Dec 2026, late)

- Every phone/tablet gets a permanent id the first time it opens the app and a
  short code (**D-0007**); every person has a code (**U-0002**). Both show at the
  bottom of More, so a user can read them to you.
- **More → Developer tools → Devices**: each person and their devices — type
  (phone/tablet), make and model (e.g. Samsung SM-A145F; iPhones only say
  "iPhone"), Android/iOS version, browser, installed app or browser, app
  version, last seen. **Message** a person (all their devices) or one device
  (yellow button): it pops up live, or when the app is next opened. **×** forgets
  a lost or replaced phone.
- New table `devices` and a `device_id` column on `app_notifications` — applied
  by itself after upload.

### Customers (24 Dec 2026, late)

- New sale → **Add customer (optional)**: name and/or phone, with suggestions of
  earlier customers. Works offline too (saved with the sale).
- **More → Customers**: everyone who bought with a name or phone — purchases,
  total bought, credit taken and still owed; tap one for the full history
  (each receipt and credit sale). Same phone number in any format
  (024…, +233…, 233…) counts as the same customer. The developer can view it.
- Adds two columns to `sales` (customer_name, customer_phone) — applied by
  itself on the first visit after upload.

### Automatic updates for everyone (24 Dec 2026, night)

- **Upload `shopstock-update.zip` and that is all.** On the first visit after the
  upload the server sees the new version, updates the database (backup first)
  and sends every phone a live "ShopStock x is ready" notification. Each open
  app shows "Updating in 10 s", then updates and reloads by itself — every
  screen and figure is fresh, and it says "Updated ✓" afterwards.
- It never updates in the middle of a sale (items in the cart), an open form,
  an open window or while typing: it waits ("updates after this sale"). Apps in
  the background update straight away; closed apps update when next opened.
- **More → Developer tools → App updates**: version on the server, which version
  each person's phone runs (Latest / Older), the "Update phones automatically"
  switch (off = people tap Update now), a "What's new" line sent with the next
  update, **Update everyone** (send it again) and **Refresh all screens**
  (reload figures everywhere without a new version).
- Fixed: after approving a sign-up, the "… is waiting for your approval" alert
  stayed in the bell. It now turns into "… was approved ✓" (read) at once, and
  old ones are cleaned up by themselves after this upload.
- Sign out sits next to refresh at the top of every screen.

### Newest update (24 Dec 2026, evening)

- **The developer monitors and configures only.** John Seglah's account can no
  longer sell, make credit sales, add stock, add or edit products, change prices
  or adjust stock. He still sees stock, sales, reports and activity, and keeps
  users, access, categories, look, email, news, backups and the danger zone.
  (Applied by itself on the first visit after upload: a small database update
  re-applies the role permissions.)
- **More → Developer tools** (yellow section) opens Users, **Email settings**
  (type the it@ and info@ mailbox passwords here), Backups and **Clear data**.
- Email settings are not a table of their own: after you press Save they are one
  row in the `settings` table, key `mail`, with the passwords encrypted.
- Danger zone: if the backup fails first, a switch appears to continue without one.

### Latest additions (24 Dec 2026, later)

- **Database updates now run by themselves**: on the first visit after you upload
  (backup first), when the update pop-up's **Update now** is tapped (it shows
  "Database updated ✓ N changes"), and if a screen ever finds a table missing
  (it repairs and retries by itself). Support → Update database still works.
- Server errors now show a short reference (ref ABC123) that is also written
  in `backend/storage/logs/laravel.log`, so the cause can be found.
- **Email**: Support → Email. Server `mail.chrismekrightsfoundation.com`, SSL 465.
  Account mailbox `it@…` (welcome, approval, sign-in alerts, password codes);
  info mailbox `info@…` (reports, exports, news). Type each mailbox password
  there once (stored encrypted), Save, then **Send a test email**. Until then no
  email goes out (nothing breaks).
- **Forgot password** by 6-digit email code (15 minutes, 5 tries).
- **Email reports** from Reports / Stock (PDF with chart, CSV for Excel).
- **Credit sales**: goods taken now, paid in parts, never above the balance;
  More → Credit sales. Stock shows received − sold − on credit − damaged = left ✓.
- **Developer**: shop overview, news email, backup download, danger zone
  (needs your password + CLEAR; backup first).
- Selling by box or piece: boxes come off boxes, pieces off loose pieces first.
- In-app **Help & guide** (More → Help, or /help from the sign-in screen).

### This update (24 Dec 2026)

- Needs **Update database** (step 3): adds live notifications and phone-number sign-in.
- Everyone can sign in with **email or phone number** + password. New sign-ups
  must give a phone number. Accounts made before this update without a phone
  number keep signing in with their email. Each phone number can belong to
  one account only.
- The developer account is now named **John Seglah**, role **Developer**
  (Update database renames the existing account).
- Light / Dark / Auto mode: each person picks it in **More → Appearance**.
- **Support → Look & layout** (developer): product cards (grid, large,
  compact, list), card corners and style, font and text size for everyone.
- Light mode only (dark mode was removed). Phones set to dark mode still show the app light.
- ShopStock opens only on real phones and tablets: computers and computer
  browsers in phone/simulator mode see a notice instead.
  This cannot be switched off on the live site. To test in a phone simulator
  (for example a Chrome mobile-view extension), use the app on the Mac
  (`http://localhost:5173` with `npm run dev`) before uploading.
- **Turning the screen**: the installed app on a phone stays upright like a
  native app; tablets turn freely (sidebar on the left, and the sale stays open
  beside the products in landscape). A phone turned sideways in a browser shows
  the normal app centred, never a warning.
- **Guest tour**: people who are not signed in see the real app with sample
  figures and can move between the tabs. Any button, box or action asks them
  to sign in or create an account first; nothing is saved.
- **More → Share app**: QR code, copy link, WhatsApp, SMS, printable QR poster.
- **User guide** with screenshots: More → User guide, or `https://plug.chrismekrightsfoundation.com/guide/`.
- Add stock: Boxes × Pieces in each box + Loose pieces (e.g. 5 × 12 = 60).

## If something goes wrong

| You see | Fix |
|---|---|
| 500 error on every page | PHP version below 8.3 (*Composer detected issues*), or a `.htaccess` option not allowed: check `backend/storage/logs/` and cPanel → Errors |
| Setup says *storage not writable* | File Manager → `backend/storage` → Permissions 775 (and its sub-folders) |
| Sign-in works but every screen says *Please log in* | The host strips the Authorization header: the first lines of `.htaccess` must be kept |
| "Access from your network is blocked" | The firewall blocked an address (too many wrong passwords or an attack). Sign in from another network as developer → Support → Unblock, or add your IP to `FIREWALL_ALLOW_IPS` in `backend/.env` |
| The owner forgot her password | Developer: More → Support → **Reset password** |
| You (developer) forgot yours | cPanel → **Terminal** (if offered): `cd ~/plug.chrismekrightsfoundation.com/backend && php artisan shopstock:reset-password you@example.com`. No Terminal: add a one-off Cron Job with that command, wait a minute, read the temporary password in the cron email, then delete the cron job |

## Security notes

- `backend/.env` holds the database password and the backup key. It cannot be
  downloaded (blocked twice: `.htaccess` and the firewall), but never put the
  zip or `deploy/hosting.env` anywhere public.
- The database password was sent in a chat while setting this up. Once the
  shop is live, consider changing it in cPanel → MySQL Databases and updating
  `DB_PASSWORD` in `backend/.env` with File Manager.
- Keep the `BACKUP_KEY` from `deploy/hosting.env` in your password manager.
