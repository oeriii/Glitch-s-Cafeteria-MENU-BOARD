# Whoow Sabaw Glitch's Cafeteria: Ordering & POS System

This is the online ordering and counter POS for the cafeteria on the 9th floor of CIIT (Glitch Tower).
**PHP 8 · MySQL/MariaDB · PDO · HTML/CSS/vanilla JS.** It is one web application with three role-based experiences:

| Experience | Who | Entry point |
|---|---|---|
| Student storefront | CIIT students (Google sign-in) | `/login.php` → `/index.php` |
| Staff POS (tablet) | Counter staff | `/staff-login.php` → `/pos/index.php` |
| Manager dashboard | Cafeteria manager | `/staff-login.php` → `/admin/index.php` |

There is **no online payment**. Students order online, then pay in cash and claim their food at the counter within **60 minutes**.

---

## 1. Quick start (local)

### Requirements
- PHP 8.1+ with `pdo_mysql`, `curl`, `fileinfo`, `mbstring`
- MySQL 8 or MariaDB 10.6+

### Option A: XAMPP (Windows/macOS)
1. Copy the `glitchs-cafeteria` folder into `htdocs/`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open phpMyAdmin and create a database named `glitchs_cafeteria` (collation `utf8mb4_unicode_ci`).
4. Import `sql/schema.sql`, then `sql/seed.sql`.
5. Copy `.env.example` to `.env` and set:
   ```
   APP_URL=http://localhost/glitchs-cafeteria
   DB_USER=root
   DB_PASS=
   ```
6. Visit `http://localhost/glitchs-cafeteria/`. The root `.htaccess` sends requests into `/public` and blocks `src/`, `sql/`, `bin/` and `.env`.

### Option B: PHP built-in server
```bash
cp .env.example .env              # edit DB_* if needed
mysql -u root -e "CREATE DATABASE glitchs_cafeteria CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php bin/install.php --yes         # creates tables + seed data (DROPS existing tables)
php -S localhost:8000 -t public
```
Open http://localhost:8000

### Demo accounts (local only)
| Role | Email | Password |
|---|---|---|
| Staff | staff.demo@glitchscafeteria.test | StaffDemo123! |
| Manager | manager.demo@glitchscafeteria.test | ManagerDemo123! |

**Manager deletion authorization code (default): `GLITCH-DELETE-2026`.** Change it before any real use:
```bash
php bin/hash-code.php "YOUR-NEW-CODE"     # paste the output line into .env
```
Only the bcrypt hash lives in `.env`. The code never appears in frontend code or the database.

---

## 2. Google sign-in for students

1. Go to [Google Cloud Console](https://console.cloud.google.com/) → APIs & Services → **Credentials** → *Create credentials* → **OAuth client ID** → *Web application*.
2. **Authorized redirect URI:** `{APP_URL}/auth/google-callback.php`
   (e.g. `http://localhost:8000/auth/google-callback.php`).
3. On the OAuth consent screen, add the scopes `openid`, `email` and `profile`. If CIIT uses Google Workspace, choose **Internal** so only school accounts can sign in.
4. Put the credentials in `.env`:
   ```
   GOOGLE_CLIENT_ID=xxxx.apps.googleusercontent.com
   GOOGLE_CLIENT_SECRET=xxxx
   ALLOWED_EMAIL_DOMAINS=ciit.edu.ph,ciit.ehu.ph
   ```

How the server verifies a sign-in (see `src/auth.php`):
- Authorization Code flow with **PKCE**, plus `state` (CSRF) and `nonce` checks.
- The ID token is checked with Google: audience, issuer, expiry, nonce and `email_verified`.
- The email domain must be in `ALLOWED_EMAIL_DOMAINS`. This check runs on the server; the `hd` parameter is only a UI hint.
- On first sign-in the student must enter a **unique student number** (`/register.php`). After that they go straight to the storefront.

**Testing without Google credentials:** when `APP_ENV=local`, `GOOGLE_CLIENT_ID` is empty and `DEV_STUDENT_LOGIN=true`, the login page shows a clearly labelled *"Local testing only"* form. It simulates a verified Google identity and applies the same domain rules. It switches itself off as soon as Google credentials are set or `APP_ENV=production`.

---

## 3. Scheduled jobs (recommended)

Orders expire **on the server**. Every order has an `expires_at` timestamp set by the database (`NOW() + 60 min`). Expiry runs on every order-related request (storefront, POS polling, dashboard), so the POS tablet alone keeps it running. Also add a cron job so expiry still happens when nobody has the site open:

```cron
* * * * *  php /path/to/glitchs-cafeteria/bin/expire-orders.php  >/dev/null 2>&1
0 3 * * *  php /path/to/glitchs-cafeteria/bin/purge-student-data.php >/dev/null 2>&1
```
On Windows, use Task Scheduler with `C:\xampp\php\php.exe C:\xampp\htdocs\glitchs-cafeteria\bin\expire-orders.php`.

---

## 4. Features

### Student storefront (reference video 0:40–1:05)
- Top navigation, left category sidebar, large promotional banner, product cards with photos, search, and a **persistent cart on the right**. On phones the cart becomes a bottom bar.
- **Only three categories: Meals, Snacks, Drinks.** Party Tray, Catering, Sizzling and Paluto do not exist anywhere in the app.
- **₱80 Student Meal:** rice, two ulam, one slice of fruit and one drink. The ulam picker requires **exactly two different, available ulam**. The server checks this again when an item is added to the cart and again at checkout.
- Checkout drawer slides in from the right, with the order summary, a notes field and a pay-at-counter agreement.
- **Confirmation page:** a very large order number (e.g. `K440`), a large 60:00 countdown kept in sync with the server clock, order details, the total, how-to-claim steps and live status steps (Received → Ready → Claimed).
- My Orders history. A student can cancel only while the order is still **NEW**.

### Staff POS (tablet-first)
- New orders appear **automatically, without refreshing** (it polls every 3 s and plays an optional chime).
- Each card shows the order number, student name, masked student number (`••••0123`), items, selected ulam, total, time submitted, a live countdown and the status.
- **CANCEL ORDER · READY FOR PICKUP · CLAIMED** are always visible on every card. They are never inside menus or modals.
- **CLAIMED** needs a second tap: "CONFIRM ₱200 PAID". The payment record is always the order total. Staff cannot edit the amount.
- Cancel asks for an optional reason inline. The record is kept and reserved stock is restored.
- Tabs for Active / New / Ready / Today's history / **Availability** (one-tap AVAILABLE ⇄ SOLD OUT for products and ulam).
- Orders under 3 minutes left turn red. Expired orders leave the queue automatically.

### Manager dashboard (reference video 0:00–0:20)
- **Overview:** daily sales, total orders, pending orders, claimed orders, live orders, top sellers, most-chosen ulam, low stock.
- **Orders:** status filters, date range, search (order no. / name / student no.), pagination, a details drawer with timeline, **CSV export** (Excel-friendly, protected against formula injection).
- **Menu:** add/edit products, image upload (JPG/PNG/WEBP ≤ 3 MB, MIME-checked, random filenames, PHP execution blocked in `/uploads`), prices, stock, featured items, availability toggles, ulam management, and category name/description/order/visibility.
- **Availability:** quick toggles and stock updates.
- **Settings:** branch details, notification preferences, order rules (accepting orders, expiry minutes, max units per product, checkout rate limit, cancellation cooldown), staff management (create, deactivate, reset password), data retention and secure removal, and a recent audit log.
- **Permanent deletion** needs the manager role, the separate authorization code and a reason. It is written to `audit_logs` with the manager, time, order number, reason and a full snapshot of the order.

### Abuse prevention (all enforced on the server)
| Rule | Where |
|---|---|
| One active (NEW/READY) order per student | `checkout()` and a DB unique key on `orders.active_user_id` |
| Max 5 units per product per checkout (configurable) | `cart_add`, `cart_set_qty`, `checkout` |
| Checkout rate limit (5 per 10 min, configurable) | `rate_limits` table |
| Cooldown after 3 cancellations in 24 h (configurable) | `cancellation_cooldown()` |
| Duplicate submission protection | `idempotency_key` (UUID per checkout, unique in DB) |
| Students cannot modify submitted orders | No such endpoint exists. Cancel is NEW-only. |
| Stock and availability checked at checkout | `SELECT … FOR UPDATE` inside a transaction |
| Stock reserved on order, restored on cancel/expire | `restore_stock()` (idempotent) |

### Staff vs manager permissions
Staff can view orders, cancel, mark ready, mark claimed and change availability.
Staff **cannot** delete orders, change completed transactions, edit payment amounts, open `/admin/*`, export, or call manager APIs. Every one of these returns **403**, including direct API requests.

---

## 5. Security
- `password_hash` (bcrypt) with rehash on login. Staff login is rate-limited to 5 failures per 15 min per email/IP.
- Secure sessions: `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, strict mode, ID regeneration on login, 2-hour idle timeout.
- A CSRF token is required on every POST (forms and the JSON API).
- PDO prepared statements everywhere (`ATTR_EMULATE_PREPARES=false`).
- Server-side validation and role checks on every route (`require_role()`).
- Security headers: `X-Frame-Options`, `nosniff`, `Referrer-Policy`.
- Student data access is limited: the POS shows masked student numbers, and full numbers appear only to the manager and to the student.
- The audit log covers logins, order lifecycle, price changes, availability, settings, staff changes, exports, deletions and purges.

## 6. Student data retention (pilot condition)
Settings → *Student data retention* stores the **pilot end date** and a **retention period**.
*Secure removal* (manager code + typing `PURGE`) deletes student accounts and profiles and anonymises their past orders (name → "Removed student", student number and notes cleared). Sales totals stay for reporting. Active orders are never purged.
CLI: `php bin/purge-student-data.php` (inactive students) or `--all` (end of pilot; runs only after pilot end + retention days unless `--force`).
> Set the dates and period to match the school's approval letter.

---

## 7. Testing
An end-to-end test covers the full workflow plus the security rules (69 checks):
```bash
php -S 127.0.0.1:8000 -t public &
php tests/e2e.php            # WARNING: resets the database
```
It covers: domain-restricted sign-in → registration → browsing → ₱80 meal with two ulam (rejects 1, 3 or duplicate ulam) → cart limits → checkout → order number → duplicate-submit protection → staff POS feed → READY → CLAIMED with payment → expiry after 60 min (simulated by moving the timestamp back) with stock restore → cooldown, rate limits, login lockout → role isolation, CSRF and direct-API bypass attempts → manager reports, CSV, protected deletion with audit.

---

## 8. Project structure
```
public/                 ← web root
  index.php             student storefront
  order.php orders.php  confirmation + history
  login.php register.php staff-login.php logout.php
  auth/                 google.php, google-callback.php, dev-login.php (local only)
  pos/index.php         staff POS
  admin/                index (overview), orders, menu, availability, settings, export
  api/                  cart, checkout, my-order, pos-orders, pos-action, availability, admin-order
  assets/               css (app, store, pos), js, img
  uploads/products/     manager-uploaded images (PHP execution disabled)
src/                    bootstrap, db, auth, orders (business rules), settings, retention, views
sql/schema.sql          tables, FKs, indexes, constraints
sql/seed.sql            roles, demo accounts, categories, menu, ulam, settings
bin/                    install, expire-orders, purge-student-data, hash-code, generate-menu-art
tests/e2e.php           end-to-end workflow test
```

### Database tables
`roles` (staff roles) · `users` · `student_profiles` · `menu_categories` · `products` · `inventory` · `meal_components` (ulam) · `cart_items` / `cart_item_components` · `orders` · `order_items` (historical price snapshot) · `order_item_components` (selected ulam) · `payments` · `audit_logs` · `system_settings` · `login_attempts` · `rate_limits`

## 9. Notes before going live
- The seeded menu images are **illustrated placeholders**. Replace them with real food photos in Menu → Edit → Image.
- Set `APP_ENV=production`, serve over **HTTPS**, change the manager deletion code, and replace or deactivate the demo accounts (Settings → Staff management).
- Fonts (Montserrat, Playfair Display) load from Google Fonts. The system fallback fonts are used offline.
