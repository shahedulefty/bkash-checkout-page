# bKash Tokenized Checkout PHP — Standalone Payment Link

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![PHP >= 8.1](https://img.shields.io/badge/PHP-%3E%3D8.1-777BB4.svg)](https://www.php.net/)
[![PHP Lint](https://github.com/shahedulefty/bkash-checkout-page/actions/workflows/lint.yml/badge.svg)](https://github.com/shahedulefty/bkash-checkout-page/actions/workflows/lint.yml)

**A lightweight, zero-dependency PHP 8.1+ payment-link page for bKash Tokenized Checkout (`v1.2.0-beta`) with SQLite receipts and built-in security.**

> **Disclaimer:** This is an **unofficial, independent open-source project**. It is **not affiliated with, endorsed by, or supported by bKash Limited**. bKash is a trademark of bKash Limited. See [DISCLAIMER.md](DISCLAIMER.md).

[বাংলা সংস্করণ পড়ুন (README.bn.md)](README.bn.md)

---

## bKash payment link

Share a single URL (`https://pay.example.com/`) or prefilled link (`?amount=500&ref=ORDER-1042`) so customers can pay you directly via bKash and receive an instant, printable receipt.

### Screenshots

<!-- Replace with actual screenshots in docs/screenshots/ -->
| Payment Form | Payment Receipt |
| --- | --- |
| ![Payment Form](docs/screenshots/payment-form.png) | ![Payment Receipt](docs/screenshots/receipt.png) |

## How It Works

1. **Form:** The customer opens `index.php`, enters (or reviews) an amount and optional reference, and submits.
2. **bKash page:** `create.php` records an `initiated` row in SQLite, calls bKash `/create`, and redirects the customer to the official bKash checkout page.
3. **Callback verifies with bKash:** After payment, bKash redirects to `callback.php`, which atomically claims the row, executes/queries `/payment/status`, and verifies the status, whole-poisha amount, and invoice ID.
4. **Receipt from the database:** The customer is redirected to `receipt.php?t=<receipt_token>`, which renders the receipt strictly from the SQLite database.

## Who This Is For

- **For:** Businesses and merchants who already have an approved **bKash Payment Gateway (PGW) Merchant Account** and API credentials (`app_key`, `app_secret`, `username`, `password`).
- **Not for:** Personal bKash accounts. Personal accounts cannot access the bKash PGW Tokenized Checkout API.

## Features

- **bKash custom amount payment:** Customers enter any amount within `MIN_AMOUNT`–`MAX_AMOUNT`, or open a prefilled/signed link.
- **bKash tokenized checkout PHP:** Pure PHP 8.1+ with no framework and no Composer dependencies.
- **Token caching:** Caches `id_token` in `storage/token.json` (`0600`, `flock`) and refreshes via `/token/refresh` ~5 minutes before expiry.
- **Race-safe callback & reconciliation:** Atomic `processing` claim, idempotent completion, whole-poisha amount verification, `review` flagging on mismatches, and `bin/reconcile.php` cron recovery.
- **Printable DB-only receipts:** `receipt.php?t=<64-hex-token>` reads strictly from SQLite—never from URL parameters.
- **Hardened out of the box:** CSRF protection, SQLite rate limiting, optional Cloudflare Turnstile, strict CSP & security headers, and HTTPS enforcement.

## Requirements

- **PHP 8.1+** with extensions: `curl`, `pdo_sqlite`, `mbstring`, `json`
- **HTTPS** (SSL certificate)
- **Web server** pointing document root to `public/` (cPanel/Apache or Nginx + PHP-FPM)
- **Cron** (recommended for `bin/reconcile.php` and `bin/backup.php`)

## 5-Minute Quick Start

1. **Get the code** (place it outside your public folder—only `public/` is web-accessible):
   - **Option A — Git clone:**
     ```bash
     git clone https://github.com/shahedulefty/bkash-checkout-page.git
     cd bkash-payment-link
     ```
   - **Option B — Download ZIP from Releases:**
     Download the latest release archive from [GitHub Releases](https://github.com/shahedulefty/bkash-checkout-page/releases), extract it to your server directory, and `cd` into it.
2. **Create `.env`** from `.env.example`:
   ```bash
   cp .env.example .env
   ```
   Fill in your bKash credentials, `APP_URL`, and `STORE_NAME`.
3. **Set permissions**:
   ```bash
   chmod 750 storage storage/logs
   chmod 640 .env
   ```
4. **Point your domain's Document Root** to `public/`.
   - Shared hosting / cPanel: [docs/install-cpanel.md](docs/install-cpanel.md)
   - VPS / Nginx + PHP-FPM: [docs/install-vps-nginx.md](docs/install-vps-nginx.md)
5. **Run the environment check**:
   ```bash
   php bin/check.php
   ```
6. **Set up cron jobs** (reconciliation every 5 minutes + daily SQLite backup):
   ```cron
   */5 * * * * php /path/to/bin/reconcile.php
   0 3 * * * php /path/to/bin/backup.php
   ```
   > Remember to also copy backups off the server regularly.

## Configuration (`.env`)

| Variable | Required | Default | Description |
| --- | --- | --- | --- |
| `BKASH_ENV` | Yes | `sandbox` | `sandbox` for testing or `production` for live payments |
| `BKASH_APP_KEY` | Yes | — | bKash PGW App Key |
| `BKASH_APP_SECRET` | Yes | — | bKash PGW App Secret |
| `BKASH_USERNAME` | Yes | — | bKash PGW API Username |
| `BKASH_PASSWORD` | Yes | — | bKash PGW API Password |
| `APP_URL` | Yes | `https://pay.example.com` | Public HTTPS base URL (no trailing slash) |
| `STORE_NAME` | Yes | `"My Store"` | Store name displayed on the form and receipt |
| `MIN_AMOUNT` | No | `10` | Minimum allowed payment in BDT |
| `MAX_AMOUNT` | No | `50000` | Maximum allowed payment in BDT |
| `SIGN_SECRET` | No | — | HMAC-SHA256 secret for fixed-amount signed links |
| `TRUST_CLOUDFLARE` | No | `false` | Set `true` only behind Cloudflare so `HTTP_CF_CONNECTING_IP` is used |
| `TURNSTILE_SITE_KEY` | No | — | Cloudflare Turnstile site key (leave empty to disable) |
| `TURNSTILE_SECRET_KEY` | No | — | Cloudflare Turnstile secret key (leave empty to disable) |
| `BACKUP_DIR` | No | `storage/backups` | Optional custom directory for `bin/backup.php` |

## How Signed Links Work

If you set `SIGN_SECRET` in `.env`, you can generate tamper-proof payment links where the `amount` input is locked (`readonly`) on `index.php` and verified via `hash_equals()` in `create.php`.

> **Note:** Signed links are **reusable** and **carry no expiry**—anyone with the link can pay the signed `amount|ref` multiple times unless you rotate `SIGN_SECRET`.

```bash
php -r '
$secret = "your_sign_secret";
$amount = number_format(500, 2, ".", "");
$ref = "ORDER-1042";
$sig = hash_hmac("sha256", $amount . "|" . $ref, $secret);
echo "https://pay.example.com/?amount=" . urlencode($amount) . "&ref=" . urlencode($ref) . "&sig=" . $sig . PHP_EOL;
'
```

## Security Model

- **Server-side verification:** `callback.php` atomically claims the row, executes/queries `/payment/status`, checks `statusCode == "0000"`, `statusMessage == "Successful"`, `transactionStatus == "Completed"`, whole-poisha amount equality, and `merchantInvoiceNumber ?? merchantInvoice` equality. Mismatches are flagged as `review`.
- **DB-only receipts:** `receipt.php` looks up the 64-character hex `receipt_token` in SQLite and ignores URL parameters for payment details.
- **Bot & abuse protection:** Per-IP SQLite rate limiting (`10` creates per `10` minutes), CSRF tokens, strict CSP (`frame-ancestors 'none'`), and optional Cloudflare Turnstile (fail-closed, single-use tokens).
- **Web-root isolation:** `.env`, `src/`, `bin/`, and `storage/` live outside `public/`.

## Privacy and Data Stored

Each payment row in `storage/app.sqlite` stores:
- Client **IP address** (used for rate limiting and audit)
- Optional **reference** text entered by the customer or prefilled in the link
- **Payer bKash number** (`customer_msisdn`) returned by bKash after payment completion (masked on `receipt.php`)
- Unguessable **`receipt_token`**, `invoice_id`, `payment_id`, and `trx_id`

Merchants should set and document a **data retention policy** (for example, periodically pruning or archiving old rows and backups in `storage/backups/`).

## Testing Status

Tested against bKash production with real payments (Dec 2026). The sandbox flow has not been tested.

## Known Limitations

- Single-currency (`BDT`) only.
- Uses SQLite (`storage/app.sqlite`), suited for single-server deployments (not multi-node horizontal scaling).
- Does not implement bKash refunds or webhooks/IPN beyond the Tokenized Checkout callback and `bin/reconcile.php` polling.

## Documentation & FAQ

- [cPanel / Shared Hosting Install](docs/install-cpanel.md)
- [VPS + Nginx + PHP-FPM Install](docs/install-vps-nginx.md)
- [Going Live Checklist](docs/going-live.md)
- [Troubleshooting](docs/troubleshooting.md)
- [FAQ](docs/faq.md)

## Support

This is a community open-source project with **no guaranteed support or SLA**.
- Report bugs via **GitHub Issues**.
- Ask setup or usage questions in **GitHub Discussions**.

## License

MIT License — see [LICENSE](LICENSE).
