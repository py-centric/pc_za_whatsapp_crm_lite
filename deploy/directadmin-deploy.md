# DirectAdmin / Afrihost Deployment Guide

**pc_za_whatsapp_crm_lite** - PHP 8.2+ WordPress/WhatsApp CRM

Generated: `deploy/directadmin-deploy.md`

---

## Server Requirements

- PHP **8.2** or higher with `pdo`, `mbstring`, `openssl`, `json` extensions
- MySQL 5.7+ / MariaDB 10.3+ or SQLite 3 (for local/dev)
- Apache 2.4+ with `.htaccess` support (DirectAdmin default)
- DirectAdmin control panel (shared or VPS) - Afrihost-optimized settings

---

## Step 1: File Upload

Upload all files from the `src/`, `public/`, and `wordpress/` directories to your DirectAdmin home folder (typically `public_html/` or a subdomain document root).

> **Do not** upload `tests/` or `deploy/` to production; these are for local development only.

---

## Step 2: Apache `.htaccess` Configuration

Create `/public_html/.htaccess` with the following security headers, tuned for HostAfrica / Afrihost DirectAdmin environments:

```apache
# === pc_za_whatsapp_crm_lite Security Headers ===
# Prevent MIME-type sniffing
Header set X-Content-Type-Options "nosniff"

# Prevent XSS via reflection in older IE
Header set X-XSS-Protection "1; mode=block"

# Referrer policy - send only origin, no path
Header set Referrer-Policy "strict-origin-when-cross-origin"

# Content Security Policy - restrict inline, allow same-origin resources
Header set Content-Security-Policy "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-src 'self'"

# Frame Options - prevent clickjacking
Header set X-Frame-Options "SAMEORIGIN"

# === Afrihost / DirectAdmin optimisation ===
# Disable directory listing
Options -Indexes

# Enable KeepAlive for WhatsApp API persistence
KeepAlive On
MaxKeepAliveRequests 100
KeepAliveTimeout 5

# === Error handling - fail-closed ===
# Redirect PHP errors to generic page (avoid leaking path info)
php_value log_errors On
php_value error_reporting "E_ALL & ~E_DEPRECATED"
php_value display_errors Off
php_value display_startup_errors Off
```

> **Note:** If your DirectAdmin installation uses `httpd.conf` overrides, ensure `AllowOverride All` is set for the domain directory.

---

## Step 3: PHP Optimisation (opcache)

Create or edit `php.ini` (or via DirectAdmin PHP Config):

```ini
[opcache]
opcache.enable=1
opcache.enable_cli=1
opcache.memory_consumption=128
opcache.max_accelerated_files=10000
opcache.validate_timestamps=1
opcache.revalidate_freq=2
opcache.save_comments=1
```

---

## Step 4: Database Setup (Afrihost MySQL / MariaDB)

If using MySQL/MariaDB (default for Afrihost cPanel/ DirectAdmin):

1. Create a database user with full privileges.
2. Ensure `utf8mb4` collation for POPIA-compliant PII storage.
3. Import the schema via the CrmStore `createMysql()` method or phpMyAdmin.

For SQLite (local/dev only):

```bash
php tests/run_tests.php
```

The runner will auto-create an in-memory SQLite store if `pdo_sqlite` is available.

---

## Step 5: Cron / Scheduled Tasks (WhatsApp Webhook Polling)

If you have outgoing webhooks or scheduled syncs, add a DirectAdmin cron job:

```bash
# Run the PHP test runner each minute (adjust path as needed)
* * * * * /usr/bin/php /home/username/domain/public_html/tests/run_tests.php >/dev/null 2>&1
```

Or use the Taskfile:

```bash
task test-fast
```

---

## Step 6: Verification

After upload, verify:

```bash
# Check PHP syntax of all src/ files
find src/ -name '*.php' -exec php -l {} +

# Run the test suite
php tests/run_tests.php
# Expected: Passed: X, Failed: 0, ✅ ALL TESTS PASSED
```

---

## Step 7: Rollback / Backup

- Keep a backup of the previous `public_html/` tree.
- The `.htaccess` file includes `display_errors Off` - if a white screen appears, remove `.htaccess` temporarily and check logs via DirectAdmin `Error Log`.

---

## References

- [POPIA Act (South Africa)] - Section 11 consent ledger implemented in `src/PopiaConsent.php`
- [ZAR integer-cents invariant] - `src/ZarMoney.php` enforces integer-cent storage
- [Fernet encryption (AES-128-CBC + HMAC-SHA256)] - `src/PopiaConsent.php`