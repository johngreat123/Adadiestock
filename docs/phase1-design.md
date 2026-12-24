# ShopStock — Phase 1 Design

Status: **approved 2026-12-23** — single shop.

> ## Current decisions (supersede anything below that conflicts)
>
> | Date | Decision |
> |---|---|
> | 2026-12-24 | **No sender anywhere.** Stock is counted in (*Add stock*: date, products, quantity, damaged); sales deduct automatically. The `senders` table, `sender_id` columns and the sender portal were removed. |
> | 2026-12-24 | **Owner only.** No cashier or other logins. Roles: `developer`, `seller` (owner). No adjustment approvals: every adjustment applies at once with a mandatory reason. `sales.cashier_id` is now `sales.sold_by`. |
> | 2026-12-24 | **Boxes.** Products have `units_per_box` and an optional `box_price`. A sale line is priced `boxes × box_price + loose × selling_price` (no box price: `qty × selling_price`) by `App\Support\Pricing`; sale lines snapshot `units_per_box`, `box_price`, `returned_amount`. Price history includes `box_price`. |
> | 2026-12-24 | **Only stock can be sold**: Items lists products with stock > 0 (server `stock=available`, offline cache filtered too). Confirmation pop-ups before creating a sale and before adding stock. |
> | Phase 3 | PWA with offline selling (IndexedDB queue, idempotent sync, conflicts kept), camera barcode scanning. |
> | Phase 4 | Encrypted nightly backups (mysqldump, or pure PHP on shared hosting), daily audit-chain check, firewall (login-attempt bans, hacking-tool and probe blocking), production hardening, developer Support screen, PDF reports. |
> | Phase 5 | Phones and tablets only (desktops see a notice); responsive tablet layout; cPanel one-zip deployment with token-protected browser setup (`/setup`); training guide and UAT checklist. Hosting: PHP 8.4+, MySQL/MariaDB. |

**Workflow decision (2026-12-23):** the shop owner **receives goods and sells them**. There are no parcels, shipments or transit tracking. When goods arrive she records a *goods receipt* (sender, date, items, quantity and damaged); the good units go straight into stock. The app is named **ShopStock**. This replaces the brief's parcel workflow (In Transit → Arrived → Received), its Sent / In Transit figures and the parcel screens.

**Scope decision:** one business, one owner (seller), no other logins (cashiers and senders were dropped 2026-12-24). No multi-tenancy, no business_id columns. The developer supports the owner: monitoring, password resets, account unlocks, backups.

## 0. Environment and layout

| Item | Decision |
|---|---|
| Backend | `stock/backend` — Laravel 12, PHP 8.3+ (Herd PHP 8.5 available; XAMPP PHP 8.2 is too old for some deps) |
| Database | MySQL 8 in production. Locally: XAMPP MariaDB 10.4 (Laravel 12 supports it; CHECK constraints are enforced). Tests: MariaDB test DB, not SQLite, so `lockForUpdate()` and CHECK constraints really run |
| Frontend | `stock/frontend` — React 18 + TS strict + Vite + Tailwind |
| Dev servers | `php artisan serve` (API) + `npm run dev` (proxy `/api` → Laravel). XAMPP Apache not used |
| Money | `DECIMAL(12,2)`, cast with a `Money` value object (brick/money) — never float |
| Quantities | `INT` (signed in the ledger, unsigned elsewhere) |

## 1. Migrations

Conventions: `id` BIGINT UNSIGNED PK, `timestamps()` unless noted, every FK indexed and `restrictOnDelete()` (nothing cascades into stock or sales history).

### 1.1 Identity and access
**users** — id, name, email UNIQUE, phone NULL, password, must_change_password BOOL default 0, role ENUM(`developer`,`seller`,`cashier`,`sender`), is_active BOOL default 1, failed_logins TINYINT, locked_until TIMESTAMP NULL, last_login_at NULL, remember_token, timestamps.
*Role column is the primary switch; spatie/laravel-permission holds fine-grained permissions (`categories.manage`, `products.manage`, `prices.change`, `cost.view`, `sales.create`, `goods.receive`, …) seeded per role.*

`personal_access_tokens` (Sanctum, `expires_at` used — 12 h tokens), spatie `roles/permissions/model_has_*` tables.

**senders** — id, user_id FK NULL UNIQUE (login is created on invite), name, country CHAR(2) (`GB`), phone NULL, email NULL, is_active, timestamps.

**settings** — key VARCHAR(100) PK, value JSON, updated_by FK users NULL, updated_at.
Seeded keys: `show_sales_values_to_sender` = false, `cashier_adjustment_approval_threshold` = 5, `currency` = "GHS", `business_name`.

**Password resets & account support** (developer-run):
- Developer can reset any user's password (temporary password, `must_change_password = 1`), unlock a locked account, deactivate/reactivate a user, and revoke all their tokens. Every action is audit-logged.
- Seller can do the same for her own cashiers and senders (not for herself or the developer).
- A user with `must_change_password = 1` can only call `me`, `logout` and `change-password` until they set a new one.
- Self-service "forgot password" by email is not in Phase 1 (no mail setup); the user contacts the developer.

### 1.2 Catalogue
**categories** — id, name VARCHAR(80) UNIQUE, slug UNIQUE, icon VARCHAR(40), colour VARCHAR(20), sort_order INT default 0, is_active BOOL default 1, timestamps.
Index: (is_active, sort_order).

**products** — id, category_id FK, sender_id FK, name VARCHAR(150), brand VARCHAR(100) NULL, description TEXT NULL, size VARCHAR(50) NULL, unit ENUM(`piece`,`pack`,`bottle`,`carton`), sku VARCHAR(40) UNIQUE, barcode VARCHAR(64) NULL UNIQUE, selling_price DECIMAL(12,2), cost_price DECIMAL(12,2) NULL, reorder_level INT UNSIGNED default 5, **stock_on_hand INT default 0 CHECK (stock_on_hand >= 0)**, is_active BOOL default 1, archived_at TIMESTAMP NULL, created_by FK users, timestamps.
Indexes: (category_id, is_active), sender_id, (name, brand, size) for the duplicate check.
*No delete column / no soft-deletes: a product with history is archived; one without history may be hard-deleted.*

**product_images** — id, product_id FK, path (random name, private disk), sort_order TINYINT, timestamps. Max 3 per product (enforced in the service).

**product_price_history** — id, product_id FK, field ENUM(`selling_price`,`cost_price`), old_price DECIMAL(12,2) NULL, new_price DECIMAL(12,2) NULL, changed_by FK users, created_at. *Append-only.*

### 1.3 Goods received
**goods_receipts** — id, reference VARCHAR(30) UNIQUE (`GRN-2026-0001`), sender_id FK, received_on DATE, notes TEXT NULL, photo_path NULL (e.g. the sender's delivery list), received_by FK users, timestamps.
Indexes: (sender_id, received_on), received_on.

**goods_receipt_items** — id, goods_receipt_id FK, product_id FK, quantity INT UNSIGNED CHECK (>0), damaged INT UNSIGNED default 0 CHECK (damaged <= quantity).
UNIQUE (goods_receipt_id, product_id).

### 1.4 Sales
**sales** — id, number VARCHAR(30) UNIQUE (`RCT-2026-000001`), idempotency_key CHAR(36) UNIQUE, cashier_id FK users, payment_method ENUM(`cash`,`momo`,`card`), momo_ref VARCHAR(50) NULL, subtotal DECIMAL(12,2), total DECIMAL(12,2), status ENUM(`completed`,`partially_returned`,`returned`), sold_at TIMESTAMP, timestamps.
Index: sold_at, cashier_id.

**sale_items** — id, sale_id FK, product_id FK, qty INT UNSIGNED CHECK (>0), unit_price DECIMAL(12,2), unit_cost DECIMAL(12,2) NULL *(snapshot for profit reports; never exposed to cashier/sender)*, line_total DECIMAL(12,2), returned_qty INT UNSIGNED default 0 CHECK (returned_qty <= qty).

**sale_returns** — Phase 2 (table created now): id, sale_id FK, sale_item_id FK, qty, reason, restock BOOL, created_by, created_at.

**document_sequences** — name VARCHAR(30) + year SMALLINT composite PK, next_value INT UNSIGNED. Read with `lockForUpdate()` inside the sale transaction → gap-free numbers.

### 1.5 Stock ledger
**stock_movements** — id, product_id FK, qty INT (signed, never 0), type ENUM(`goods_in`,`sale`,`return`,`damage`,`adjustment`,`reversal`), source_type VARCHAR, source_id BIGINT (morph to goods_receipt_item / sale_item / sale_return / stock_adjustment / stock_movement), balance_after INT, user_id FK, note VARCHAR(255) NULL, created_at only.
Indexes: (product_id, created_at), (source_type, source_id).
*Append-only, enforced three ways: model throws on update/delete; no update/delete routes; DB triggers `BEFORE UPDATE`/`BEFORE DELETE` raise SIGNAL.*

**stock_adjustments** — Phase 2 (table created now): id, product_id FK, type ENUM(`damage`,`count_correction`,`found`,`other`), qty INT signed, reason VARCHAR(255) NOT NULL, status ENUM(`pending`,`approved`,`rejected`), created_by, approved_by NULL, approved_at NULL, timestamps.

### 1.6 Audit
**activity_logs** — id, user_id NULL, action VARCHAR(60) (`product.price_changed`, `goods.received`, …), subject_type, subject_id, old_values JSON NULL, new_values JSON NULL, ip VARCHAR(45), user_agent VARCHAR(255) NULL, prev_hash CHAR(64), hash CHAR(64), created_at.
Phase 1 writes entries and the hash chain; the verification job comes in Phase 4. Same append-only triggers as the ledger.

## 2. Category rules
1. Only seller (and developer, logged) can create/rename/reorder/(de)activate.
2. `name` unique case-insensitively; slug generated from name, regenerated on rename.
3. **Delete only when `products_count = 0`** (archived products count too). Otherwise `409 CATEGORY_HAS_PRODUCTS` with the count; UI offers "Reassign" or "Deactivate".
4. Deactivated categories: hidden from POS chips and new-product dropdown; their products stay sellable if themselves active (they appear under "All").
5. Reorder: `PUT /categories/reorder` with the full ordered id list, applied in one transaction.

## 3. Product rules
1. Only seller creates/edits/archives. Cashier and sender: read-only, through Resources that omit `cost_price`.
2. **No opening-stock field.** `stock_on_hand` is not fillable; it changes only inside `StockLedger::record()`.
3. SKU: auto `{CAT3}-{BRAND3}-{000123}` (e.g. `COS-CER-000014`), editable, unique, uppercase.
4. Barcode: optional, unique, digits/letters only, trimmed.
5. Duplicate warning: same lower(name)+lower(brand)+lower(size) → `422` with `code: POSSIBLE_DUPLICATE` unless the request has `confirm_duplicate: true`.
6. Price change (selling or cost): one `product_price_history` row per changed field + one `activity_logs` entry, in the same transaction.
7. Delete: allowed only if no stock_movements, sale_items, goods_receipt_items or price history reference it; otherwise `409 PRODUCT_HAS_HISTORY` → archive (`archived_at`, `is_active = 0`). Archived products can be restored.
8. `sender_id` can change only while no goods of the product have been received (otherwise the sender's history would move with it).
9. Images: jpg/png/webp ≤ 5 MB, resized to max 1200 px + 400 px thumbnail, WebP, random names, private disk served via signed route.

## 4. Receive goods rules
1. One screen, one save: sender, date received (default today, not in the future), optional note/photo, and lines of product + quantity + damaged.
2. Every product on a receipt must belong to the receipt's sender and not be archived. Each product appears once per receipt.
3. `0 ≤ damaged ≤ quantity`, `quantity ≥ 1`.
4. Saving (one transaction): lock the products in id order; create the receipt and lines; write one `goods_in` movement of **quantity − damaged** per line (skipped if 0); audit log. Saving is final.
5. Mistakes are corrected with a stock adjustment (Phase 2) that references the receipt, never by editing it, so the ledger stays complete.

## 5. Sale rules (online, Phase 1)
`SaleService::create()` inside `DB::transaction`:
1. If `idempotency_key` already exists → return that sale (HTTP 200, `meta.replayed: true`).
2. Merge duplicate product lines; lock products `WHERE id IN (...) ORDER BY id FOR UPDATE`.
3. Each product active and `stock_on_hand ≥ qty`, else `422 STOCK_INSUFFICIENT` listing every short line.
4. Price = `products.selling_price` from DB (client price ignored).
5. Next number from `document_sequences` (locked) → create sale, items, one `sale` movement (−qty) per line.
6. Catch duplicate-key on idempotency_key (two simultaneous retries) → return existing sale.

## 6. Stock calculations (per product)

All values come from the source tables, so they can be checked against each other:

| Figure | Formula | Source |
|---|---|---|
| **Received** | Σ (quantity − damaged) on goods receipts | goods_receipt_items |
| **Damaged on arrival** | Σ damaged on goods receipts | goods_receipt_items |
| **Sold** | Σ −qty of `sale` movements − Σ `return` movements | stock_movements |
| **Shop damaged** | Σ −qty of `damage` movements | stock_movements |
| **Adjustments net** | Σ qty of `adjustment` + `reversal` movements | stock_movements |
| **Damaged** | Damaged on arrival + Shop damaged | |
| **Available** | Σ qty of all movements = `stock_on_hand` | stock_movements |

Invariants (checked by test #14 and the nightly reconcile job):
- **A.** `Available = Received − Sold − Shop damaged + Adjustments net`
- **B.** `stock_on_hand = Σ stock_movements.qty` and equals the last `balance_after`
- **C.** `Received = Σ goods_in movements` for every product
- **D.** `Available ≥ 0` (DB CHECK + service check)

Stock status (donut / pills): Out of stock = 0; Low stock = 1…reorder_level; In stock > reorder_level. "High demand" = units sold in last 30 days ≥ 2 × stock_on_hand and ≥ 10 units sold (tunable in settings later).

## 7. UI — mapping the reference image (`image/in.jpg`)

The reference image is the source of truth for the look of the app. Where it and the brief differ:

| Image shows | Brief says | Proposal |
|---|---|---|
| Title "ParcelStock Dashboard" | — | **ShopStock Dashboard** |
| "Orders" card: Overdue / Returns / In progress / Completed | Sales card: today, month, count | Keep the image's layout (yellow card, big numbers + bar chart) with sales figures: **Today GHS**, **Sales count**, **Returns**, **This month GHS** |
| "All Storage ▾" chip | "All Senders ▾" | All Senders |
| Legend "Dead stock" | Damaged/Missing | Damaged |
| Bottom nav "Products" | "Items" | **Items** (matches the screen title in the image) |
| "Parcel Arriving" screen (route UK → Ghana, In transit) | Parcels tab | **No parcels.** The tab becomes **Receive**: a "Goods received" overview (last receipts, "+ Receive goods" button) followed by **Reorders** with the dark High-demand card, as in the image. The route art is not used |
| Chips "Food ▾", "Essentials ▾" | plain category chips | Plain chips; the first 3 are shown and "More ▾" opens the rest |
| "$HS 85" (typo) | GHS | Always `GHS 85` |

Tokens: bg `#F6F2E9`, yellow `#F9E26B`, orange `#F59A5B`, dark `#1C1C1C`, success `#DFF0C8`/`#3F6B1F`, danger `#D94B3B`; radius 24 px cards, full pills; Inter; hourglass logo mark.

## 8. Phase 1 build order (each step ships with Pest tests)
1. ✅ Laravel + React scaffold, DB, Sanctum auth (login/logout/me, lockout), roles & permissions, response envelope + error codes.
2. Categories API + tests 7, 8. ✅
3. Products API (images, SKU, barcode lookup, price history, archive) + tests 6, 9, 10, 13 (cashier half).
4. Stock ledger service + triggers + reconcile command.
5. Receive goods API + test 4 (only good units enter stock; damaged recorded). Test 5 (parcel status) no longer applies.
6. Sales API + tests 1, 2 (real concurrent processes), 3, 14.
7. Seeders (Ama, UK sender, 5 categories, 20 products, 3 goods receipts, sample sales) + README.
8. Seller mobile screens: Login, Dashboard, Receive (list, detail, new), Items + Cart + Receipt (screen only), Sales, Categories, Products/Form/Detail.

Tests 11, 12 and the sender half of 13 land with the sender portal in Phase 2.
