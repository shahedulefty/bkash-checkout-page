# Installing on cPanel / Shared Hosting

1. **Create a Subdomain:**
   - In cPanel → **Domains**, create a subdomain (e.g., `pay.example.com`).
   - Set its **Document Root** to `/home/<cpanel_user>/bkash-pay/public` (so `src/`, `storage/`, and `.env` remain outside the web root).
2. **Upload Files:**
   - Upload the project files into `/home/<cpanel_user>/bkash-pay/` using File Manager, SFTP, or Git.
3. **Create `.env`:**
   - Copy `.env.example` to `.env` inside `/home/<cpanel_user>/bkash-pay/.env` and fill in your `BKASH_*` credentials, `APP_URL=https://pay.example.com`, and `STORE_NAME`.
4. **Set Permissions:**
   - In File Manager or Terminal:
     ```bash
     chmod 750 storage storage/logs
     chmod 640 .env
     ```
5. **Verify PHP Version & Extensions:**
   - In cPanel → **Select PHP Version** (or MultiPHP Manager), choose **PHP 8.1** or higher and ensure `curl`, `pdo_sqlite`, `mbstring`, and `json` are enabled.
6. **Enable SSL (HTTPS):**
   - In cPanel → **SSL/TLS Status**, run **AutoSSL** for `pay.example.com`.
7. **Set Up Cron Jobs:**
   - In cPanel → **Cron Jobs**, add:
     ```cron
     */5 * * * * php /home/<cpanel_user>/bkash-pay/bin/reconcile.php
     0 3 * * * php /home/<cpanel_user>/bkash-pay/bin/backup.php
     ```
   - **Important:** `bin/backup.php` writes daily snapshots to `storage/backups/` (or `BACKUP_DIR` from `.env`) and prunes files older than 14 days. Copy backups off the server regularly (e.g., via SFTP, `rsync`, or remote storage) so a server failure does not lose your records.
8. **Run Diagnostics:**
   - Run `php /home/<cpanel_user>/bkash-pay/bin/check.php` via cPanel Terminal or SSH to confirm all checks pass.
