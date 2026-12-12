# Frequently Asked Questions (FAQ)

### Can I use a personal bKash account?
No. You must have an approved **bKash Payment Gateway (PGW) Merchant Account** with Tokenized Checkout API credentials.

### Why is `public/` separate from `src/` and `storage/`?
Keeping `.env`, `src/`, `bin/`, and `storage/` outside the web server's document root ensures your API keys, SQLite database, and logs can never be downloaded over HTTP.

### How do I share a prefilled or fixed-amount payment link?
- **Editable prefill:** `https://pay.example.com/?amount=500&ref=ORDER-1042`
- **Fixed (locked) amount:** Set `SIGN_SECRET` in `.env` and append `&sig=<hmac>` generated from `hash_hmac('sha256', '500.00|ORDER-1042', $secret)`.

### What happens if a customer's internet drops after paying on bKash?
`bin/reconcile.php` (run every 5 minutes via cron) queries `/payment/status` for `initiated`, `processing`, `failed`, and `cancelled` payments created between 3 minutes and 24 hours ago and marks verified payments as `completed`.

### Why do I need to reload after a failed form submit with Turnstile?
Cloudflare Turnstile tokens are single-use. When `create.php` redirects back to `index.php` on an error, the page reloads and issues a fresh Turnstile widget and token.
