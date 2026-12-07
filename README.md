# pc_za_whatsapp_crm_lite

Zero-dependency PHP 8.2+ WhatsApp Business CRM for South African SMEs on Afrihost cPanel hosting. Features shared inbox, ZAR-cent deal pipeline, POPIA Section 11 consent ledger with Fernet encryption and SHA-256 blind indexing, and WooCommerce webhook bridge.

## Stack

- **PHP 8.2+** with bcmath, gmp, pdo_sqlite, pdo_mysql, openssl, mbstring
- **Database**: SQLite (testing) or MySQL 8 (production)
- **WordPress 6.6+** plugin for WooCommerce integration
- **Zero Composer dependencies** - PHP stdlib only
- **Zero CDN** - self-contained HTML5 admin UI

## Quick Start

### 1. Standalone (PHP built-in server)

```bash
# Create data directory
mkdir -p data

# Generate Fernet key (32 bytes base64)
php -r "echo base64_encode(random_bytes(32)) . PHP_EOL;" > .fernet_key

# Start server
FERNET_KEY=$(cat .fernet_key) DB_PATH=data/crm.sqlite php -S localhost:8000 -t public
```

Open http://localhost:8000 for the admin UI and JSON API.

### 2. WordPress Plugin

```bash
# Copy to WordPress plugins directory
cp -r wordpress/pc-za-whatsapp-crm /path/to/wp-content/plugins/

# Activate in WP Admin > Plugins
# Configure at WP Admin > WhatsApp CRM > Settings
```

**Shortcodes:**
- `[pc_za_consent_form]` - POPIA opt-in form
- `[pc_za_inbox]` - Shared inbox (admin only)
- `[pc_za_deals]` - Deal pipeline (admin only)

**REST API:** `/wp-json/pc-za-whatsapp-crm/v1/`

### 3. cPanel Deployment

1. Upload `src/`, `public/`, `wordpress/` to your hosting
2. Create MySQL database in cPanel
3. Set environment variables in `.htaccess` or cPanel:
   ```
   SetEnv FERNET_KEY "your-base64-32-byte-key"
   SetEnv DB_HOST "localhost"
   SetEnv DB_NAME "your_db"
   SetEnv DB_USER "your_user"
   SetEnv DB_PASS "your_pass"
   ```
4. Point subdomain to `public/` directory

## API Endpoints

| Method | Path | Description |
|--------|------|-------------|
| GET | `/api/health` | Health check |
| POST | `/api/consents` | Create consent `{user, pii}` |
| GET | `/api/consents` | List consents |
| GET | `/api/consents/{id}` | Get consent |
| POST | `/api/consents/{id}/opt-out` | Opt out consent |
| POST | `/api/messages` | Add WhatsApp message |
| GET | `/api/messages` | List messages |
| PATCH | `/api/messages/{id}` | Update status |
| POST | `/api/deals` | Create deal `{name, amount_cents, contact_id?}` |
| GET | `/api/deals` | List deals |
| PATCH | `/api/deals/{id}` | Update deal |
| POST | `/api/webhook/woocommerce` | WooCommerce webhook |

## ZAR Cents Invariant

All monetary values use **64-bit integer ZAR cents** (`[INV-ZAR-CENTS]`):

```php
$amount = ZarMoney::fromRands(1499.95);  // 149995 cents
$amount = ZarMoney::fromString('R 1 500.00');  // 150000 cents
$total = $deal1->add($deal2);  // Integer arithmetic
```

Never use floats for money.

## POPIA Consent Ledger

Section 11 compliant opt-in/opt-out with Fernet encryption (`[INV-PII-FERNET]`):

```php
$consent = PopiaConsent::create('user@example.com', '+27821234567', $fernetKey);
$store->saveConsent($consent);

// Blind index lookup (no PII decryption)
$consent = $store->findConsentByPhone('+27821234567');

// Opt-out
$optedOut = $consent->optOut();
$store->saveConsent($optedOut);
```

- Fernet: AES-128-CBC + HMAC-SHA256 (BSD-3-Clause)
- Blind index: SHA-256 of ciphertext
- TTL: 10 years default

## WooCommerce Bridge

Order webhooks sync to CRM pipeline automatically:

```php
// In WordPress plugin - automatic on order creation/status change
$store->saveWooWebhook($orderId, $status, $totalCents, $payloadJson);

// Creates deal linked to consent via phone match
```

## Testing

```bash
# Syntax check
find src public wordpress tests -name '*.php' -exec php -l {} +

# Run tests (SQLite in-memory)
php tests/run_tests.php
```

**Exit codes:** 0 = pass, 1 = fail

## Project Structure

```
pc_za_whatsapp_crm_lite/
├── src/
│   ├── ZarMoney.php       # 64-bit integer ZAR cents
│   ├── PopiaConsent.php   # POPIA consent + Fernet + blind index
│   └── CrmStore.php       # PDO persistence (SQLite/MySQL)
├── public/
│   └── index.php          # JSON API + zero-CDN HTML5 admin UI
├── wordpress/
│   └── pc-za-whatsapp-crm/
│       └── pc-za-whatsapp-crm.php  # WP plugin
├── tests/
│   └── run_tests.php      # Standalone test runner
└── README.md
```

## Hexagonal Architecture

```
Driver Ports (initiate)          Driven Adapters (satisfy)
┌─────────────────────┐          ┌─────────────────────┐
│ WhatsAppGateway     │◄────────►│ MySQLAdapter        │
│ WordPressPlugin     │          │ POPIALedger         │
│ ConfigService       │          │ WebhookAdapter      │
└─────────────────────┘          └─────────────────────┘
```

All interfaces pure PHP, no framework coupling. DI in `config/db.php`.

## Environment Variables

| Variable | Required | Description |
|----------|----------|-------------|
| `FERNET_KEY` | Yes | 32-byte base64 encryption key |
| `DB_PATH` | SQLite only | Path to SQLite file |
| `DB_HOST` | MySQL only | Database host |
| `DB_NAME` | MySQL only | Database name |
| `DB_USER` | MySQL only | Database user |
| `DB_PASS` | MySQL only | Database password |

## License

MIT - see LICENSE file.