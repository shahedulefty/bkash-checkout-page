# Changelog

All notable changes to this project will be documented in this file.

## [1.0.0] - 2026-12-13

### Added
- Standalone plain PHP 8.1+ bKash Tokenized Checkout (`v1.2.0-beta`) payment-link page with zero Composer dependencies.
- SQLite (`PDO`) payment persistence with atomic callback claiming, idempotent completion, mismatch `review` flagging, and whole-poisha amount verification.
- Cached `id_token` management (`storage/token.json`, `flock`, `0600` permissions) with `/token/refresh` and `/token/grant` fallback.
- Optional HMAC-SHA256 signed payment links (`SIGN_SECRET`) to lock the payment amount.
- Optional Cloudflare Turnstile bot protection (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`) and `TRUST_CLOUDFLARE` client IP support.
- SQLite-backed per-IP rate limiting, CSRF protection, strict CSP and security headers, and printable DB-backed receipts (`public/receipt.php`).
- CLI reconciliation cron script (`bin/reconcile.php`) and environment diagnostic script (`bin/check.php`).
