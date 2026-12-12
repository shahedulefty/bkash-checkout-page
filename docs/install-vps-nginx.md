# Installing on a VPS with Nginx + PHP-FPM

1. **Install PHP 8.1+ and extensions (Ubuntu/Debian):**
   ```bash
   sudo apt update
   sudo apt install -y nginx php-fpm php-sqlite3 php-curl php-mbstring sqlite3
   ```
2. **Deploy the code:**
   ```bash
   sudo mkdir -p /var/www/bkash-pay
   # Upload or git clone into /var/www/bkash-pay
   cd /var/www/bkash-pay
   cp .env.example .env
   sudo chown -R www-data:www-data storage
   sudo chmod 750 storage storage/logs
   sudo chmod 640 .env
   ```
3. **Configure Nginx (`/etc/nginx/sites-available/pay.example.com.conf`):**
   ```nginx
   server {
       listen 80;
       server_name pay.example.com;
       return 301 https://$host$request_uri;
   }

   server {
       listen 443 ssl http2;
       server_name pay.example.com;

       ssl_certificate /etc/letsencrypt/live/pay.example.com/fullchain.pem;
       ssl_certificate_key /etc/letsencrypt/live/pay.example.com/privkey.pem;

       root /var/www/bkash-pay/public;
       index index.php;

       location / {
           try_files $uri $uri/ =404;
       }

       location ~ \.php$ {
           include fastcgi_params;
           fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
           fastcgi_pass unix:/run/php/php8.2-fpm.sock;
       }

       location ~ /\.(?!well-known) {
           deny all;
       }
   }
   ```
   Test and reload:
   ```bash
   sudo nginx -t && sudo systemctl reload nginx
   ```
4. **Verify and schedule cron:**
   ```bash
   sudo -u www-data php /var/www/bkash-pay/bin/check.php
   sudo crontab -u www-data -e
   ```
   Add:
   ```cron
   */5 * * * * php /var/www/bkash-pay/bin/reconcile.php
   0 3 * * * php /var/www/bkash-pay/bin/backup.php
   ```
   > **Off-server backups:** `bin/backup.php` stores daily SQLite snapshots in `storage/backups/` (or `BACKUP_DIR` from `.env`) and deletes backups older than 14 days. Always copy backups off the server (e.g., via `rsync`, `rclone`, or object storage).
