# Ku Chi Tea Café — Laravel 12 Migration

This package moves the existing Ku Chi Tea Café application behind Laravel 12 routing **without redesigning the original pages**. The original PHP templates, CSS, JavaScript, images, wording, database schema, and business workflows are retained in `app/LegacySite` and `public/assets`.

## Important migration status

This is a compatibility-first Laravel migration. Laravel now owns the application entry point, route dispatch, environment configuration, and deployment structure. The existing feature modules still use their original PDO/helper implementation so that ordering, QR gate, staff/admin portals, identity verification, face-login flow, reports, and UI are not silently changed. They can be refactored into native Laravel controllers, Eloquent models, Form Requests, and Blade templates in a later phase, one module at a time with regression checks.

## Requirements

- PHP 8.2 or newer
- Composer 2
- MySQL 8 / MariaDB compatible with the supplied schema
- PHP extensions: PDO, pdo_mysql, mbstring, fileinfo, openssl, tokenizer, xml, ctype, json

## XAMPP / Windows setup

1. Extract this folder into a workspace, for example `C:\xampp\htdocs\KuChiTea_Laravel`.
2. Open a terminal in that folder and run `composer install`.
3. Copy `.env.example` to `.env`.
4. Create a MySQL database named `kuchi_tea` in phpMyAdmin.
5. Edit `.env` and confirm `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=kuchi_tea`, `DB_USERNAME=root`, and your MySQL password.
6. Run `php artisan key:generate`.
7. Run `php artisan kuchitea:install` to create the database, tables, sample branches, menu, demo accounts, and sample sales data. The installer is now available only as an Artisan CLI command; it is not exposed as a public web page.
8. Run `php artisan optimize:clear`.
9. Start the app with `php artisan serve` and open `http://127.0.0.1:8000`.

For Apache/XAMPP deployment, configure the virtual host document root to this project's `public` directory. Do not point Apache at the project root.

## reCAPTCHA security

The original archive contained a reCAPTCHA secret key directly in `config.php`. It has deliberately not been copied into this Laravel package. Rotate/revoke that exposed secret in the reCAPTCHA admin console, then put the new site and secret keys in `.env`. For local development, `CAPTCHA_MODE=auto` is the safe default; configure valid keys and `CAPTCHA_MODE=google` only when the domain is registered with Google.

## File locations

- `app/Http/Controllers/LegacyPageController.php` — Laravel compatibility controller
- `routes/web.php` — Laravel routes for the original public, admin, staff, and API pages
- `app/LegacySite/` — original PHP feature files and includes, preserved
- `public/assets/` — original CSS, JavaScript, and images, preserved
- `app/Console/Commands/InstallKuChiTea.php` — safe CLI wrapper for the original one-time database/demo-data installer
- `database/schema.sql` — original database schema
- `database/upgrade_*.sql` — original optional schema upgrade scripts

## Notes

- The legacy portal intentionally manages its own separate guest/staff/admin PHP sessions and CSRF tokens. The compatibility routes bypass Laravel's session and CSRF middleware to avoid breaking the original flows. Do not remove that exception until those flows are migrated to Laravel authentication and CSRF protection.
- Only an explicit allowlist of original PHP routes is callable. `install.php` is not exposed.
- Face login and identity verification may require their existing external/browser-side dependencies and must be tested on the target PHP environment.
- The Laravel app uses `.env` for database and CAPTCHA settings. Never commit `.env` or real secrets.

### Reinstalling the sample database

If you intentionally want to wipe and rebuild the sample database, run `php artisan kuchitea:install --reset`. This replaces the current Ku Chi Tea tables and records. Do not use it on a database containing real business data.
