# Going Live Checklist (Sandbox → Production)

## 1. Confirm Sandbox Works End-to-End
- [ ] `php bin/check.php` prints `[PASS]` for every check.
- [ ] `https://pay.example.com/.env` and `https://pay.example.com/storage/app.sqlite` return **404**.
- [ ] Completed at least one sandbox payment and verified `receipt.php?t=...` shows `Completed` and a `TrxID`.
- [ ] Tested cancelling on bKash checkout and confirmed redirect back to `index.php`.

## 2. What to Confirm with bKash
- Your **PGW Merchant Account** is approved for **Tokenized Checkout (`v1.2.0-beta`)** in production.
- Your production `app_key`, `app_secret`, `username`, and `password` have been issued.
- Your callback domain (`https://pay.example.com`) and server IP (if IP whitelisting is required by your bKash onboarding) are approved.

## 3. Switch `.env` to Production
1. Edit `.env`:
   ```env
   BKASH_ENV=production
   BKASH_APP_KEY=your_live_app_key
   BKASH_APP_SECRET=your_live_app_secret
   BKASH_USERNAME=your_live_username
   BKASH_PASSWORD=your_live_password
   APP_URL=https://pay.example.com
   ```
2. Clear the sandbox token cache so a live token is requested:
   ```bash
   rm -f storage/token.json
   ```
3. Run `php bin/check.php` to confirm outbound connectivity to `tokenized.pay.bka.sh`.

## 4. Live Smoke Test
- Perform one small real payment (e.g., `10` BDT).
- Confirm the receipt displays `Completed`, a live `TrxID`, and the exact amount.
- Verify the settlement appears in your bKash Merchant Portal.
