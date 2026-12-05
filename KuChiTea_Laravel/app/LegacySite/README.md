# Ku Chí Tea Café — Ordering and Sales Management System

PHP + MySQL + Bootstrap 5, built to run on XAMPP.

## Set up (5 minutes)
1. Copy the `kuchitea` folder into `C:\xampp\htdocs\`.
2. Open the XAMPP Control Panel and **Start** Apache and MySQL.
3. Visit **http://localhost/kuchitea/install.php**. It creates the database `kuchi_tea`, the tables, a menu, 6 sample branches, demo staff/admin/owner accounts and about 60 days of sample sales so the dashboard has data.
4. Open **http://localhost/kuchitea/** and **delete install.php**.

The pages load Bootstrap, Bootstrap Icons, Google Fonts and Chart.js from CDNs, so the computer needs internet.

## Demo accounts
Customers have **no account**: they open the site, pick a branch and order. See “Ordering without an account” below.

| Portal | URL | Email | Password |
|---|---|---|---|
| Admin, one per branch | /admin/login.php | adminbauan@kuchitea.test, admincandelaria@…, adminrosario@…, adminlipa@…, adminalangilan@…, adminsanjuan@… | Admin@123 |
| Owner | /admin/login.php | owner@kuchitea.test | Owner@123 |
| Staff (branch 1–6) | /staff/login.php | staff1@kuchitea.test … staff6@kuchitea.test | Staff@123 |

## Sign-in and identity verification (staff, admin, owner only)
Customers never sign in, upload an ID or use face recognition. They order and pay at the cashier.

**First sign-in (account not verified yet)**
`Email + password (+ reCAPTCHA) → ID type + upload → OCR scan → face registration → face matching → personal information → final verification → dashboard`
Pages: `staff/verify.php`, `admin/verify.php` (shared view `includes/idv_view.php`, logic `api/idv.php`, `assets/js/idv.js`).

**Next sign-ins**
`Email + password (+ reCAPTCHA) → face recognition → dashboard`
Pages: `staff/face.php`, `admin/face.php` (`api/face_login.php`, `assets/js/facelogin.js`). No ID upload, no OCR.

* The login page sends the person to the right step automatically (`users.id_verified` + registered face).
* The person is **not signed in** until the last step passes; Staff cannot open the Admin/Owner dashboards (separate sessions + `require_role`).
* The face captured during verification is saved as the registered face (`users.face_data`, 128 numbers per pose, no photo). The ID photo is deleted when verification ends.
* Records: `identity_verifications` (linked by `user_id`), shown in **Admin → Identity checks** (a branch admin sees their branch, the owner sees all).
* Admin → Branch users → **Re-verify** makes a staff member do the full verification again. For an admin/owner see the SQL at the bottom of `database/upgrade_face_login.sql`.
* The camera needs `http://localhost` or `https://`.
* Existing database? The new columns are added automatically at the next staff/admin/owner sign-in, or run `database/upgrade_face_login.sql`.

See `IDENTITY_VERIFICATION.md` for the details and the limitations.

## What maps to your prof's requirements
| Requirement | Where |
|---|---|
| Eye-catching landing page, carousel, featured, sticker card promo | `index.php` (slides are stored in the `slides` table) |
| Branches on the landing page, menu only after choosing a branch | `index.php#branches` → `menu.php?branch=ID` |
| Exact location of the customer, nearest branch | “Find the closest to me” button (browser geolocation, `assets/js/app.js`). Needs `localhost` or HTTPS |
| Ordering without an account (kiosk style) | `menu.php` → `checkout.php` (optional name only). Each order gets a **queue number** (no tracking number) |
| Dashboard with graphs and categories, total revenue | `admin/index.php` |
| Data analytics with insights, generate reports | `includes/analytics.php`, `admin/reports.php` (CSV download + print to PDF) |
| System logs | `admin/logs.php` (everything calls `log_action()`; each branch admin sees only their branch) |
| User management | `admin/users.php` (staff of the admin's own branch) |
| Separate sessions, staff cannot enter admin and vice-versa | `portal_start()` + `require_role()` in `includes/bootstrap.php`: three different session cookies |
| Dark brown palette | `assets/css/app.css` (CSS variables at the top) |
| Queue number, order status | `order.php` (queue number only) and `staff/index.php` (queue board for the crew) |

## Ordering without an account (the pager is the tracking)
There is **no tracking number, no order status and no waiting time on the customer's screen**. The cashier hands out a wireless buzzer/pager and that is how the customer knows the order is ready.
1. The customer picks a branch, adds items and checks out. Only an optional **name** is asked. No sign-up, no password.
2. The order page (`order.php`) shows the **queue number** and "go to the cashier and pay". Nothing else.
3. The customer pays at the cashier. The cashier/staff presses **Payment received** in `staff/index.php` and gives the customer a pager.
4. Crew presses Start preparing, then Mark ready (ring the pager), then Handed over.
5. The customer can cancel their own order only while it is still unpaid.

**Sticker card (replaces coupons).** Because customers have no account, there are no coupon codes (they could not be limited per person and could be reused). Instead the landing page tells customers to **ask the cashier for a sticker card**. When the card is full they get one free drink. The cards are handled by the cashier at the counter, nothing is stored in the system.

**No estimated waiting time.** It was removed from the customer pages, the staff screen and the admin menu form (no more "Prep time" field).

**Already installed an older version?** Run `database/upgrade_remove_coupons_eta.sql` in phpMyAdmin (drops the coupons table and the prep-time column and updates the Promo slide), or open `install.php?reset=1` to reinstall with demo data.

## Things to replace before presenting
- Branch names, addresses and coordinates are **placeholders** (Admin → My branch).
- Menu items and prices are sample data (Admin → Menu & prices).
- Change the demo passwords.

## Roles
- **Customers** (no account): browse available products, place orders through the web-based platform, and get a queue number, pay at the cashier, and take a pager that buzzes when the order is ready. They can ask the cashier for a sticker card (full card = one free drink).
- **Staff**: manage incoming orders, update order statuses, monitor queues, and update product availability (own branch only).
- **Administrators**: maintain product information, prices, user accounts, and branch records. **Every branch has its own administrator and each one only sees and changes their own branch**, never the others:
  - their branch's staff accounts,
  - their branch's menu: own price or hide for shared items, and add/edit/delete items that exist only at that branch,
  - their branch record (name, address, hours, coordinates),
  - their branch's dashboard, sales reports and activity log.
- **Owner**: reviews sales reports filtered by branch and date range to monitor sales and support decision-making (all branches, view only).

An admin's branch is the `branch_id` on their account (set when the account is created, see `install.php`).
- A sale is recorded automatically when staff mark an order **completed**. Payment is handled at the cashier, as in the proposal.
