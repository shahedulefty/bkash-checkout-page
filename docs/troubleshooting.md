# Troubleshooting

## Content Security Policy (CSP) Console Errors
- **`img-src` / `data:,` blocked:** Ensure `src/helpers.php` includes `img-src 'self' data:;` in `send_security_headers()`.
- **`static.cloudflareinsights.com/beacon.min.js` blocked:** Cloudflare Web Analytics is auto-injecting its beacon script. Disable Web Analytics for your payment subdomain in the Cloudflare dashboard.
- **`challenges.cloudflare.com` blocked:** Ensure `script-src`, `frame-src`, and `connect-src` include `https://challenges.cloudflare.com`.

## Token or Credential Errors
- Check `storage/logs/app.log` for messages from `/token/grant` or `/token/refresh`.
- Verify `BKASH_ENV` matches your credentials (`sandbox` vs `production`).
- If you switched between sandbox and production, delete `storage/token.json` (`rm -f storage/token.json`) so a fresh token is granted.
- Ensure `storage/` is writable by the PHP process (`chown -R www-data:www-data storage && chmod 750 storage`).

## Payments Stuck in `initiated` or `processing`
- `initiated` means the customer went to bKash checkout (or closed the tab) or `/payment/status` had a temporary network error during callback.
- `processing` means a callback is currently executing the payment.
- Ensure `bin/reconcile.php` is running every 5 minutes via cron to resolve `initiated`/`processing` rows older than 3 minutes.
- Check `storage/logs/app.log` for `Stale processing payment older than 24h` errors.

## Payments Marked `review`
- `review` means bKash reported `statusCode == "0000"` and `transactionStatus == "Completed"`, **but** the returned amount (in poisha) or `merchantInvoiceNumber`/`merchantInvoice` did not match the database row.
- Check `storage/logs/app.log` for the `expected_amount` vs `returned_amount` and `expected_invoice` vs `returned_invoice`, then verify in the bKash Merchant Portal before fulfilling the order.

## Cloudflare & Rate Limiting (`TRUST_CLOUDFLARE`)
- If your domain is proxied through Cloudflare and `TRUST_CLOUDFLARE=false`, `REMOTE_ADDR` is a Cloudflare edge IP, causing all users to share the same rate-limit bucket.
- Set `TRUST_CLOUDFLARE=true` in `.env` **only** when traffic is strictly routed through Cloudflare so `client_ip()` reads `HTTP_CF_CONNECTING_IP`.
