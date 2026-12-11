# IMS deployment (root terminal)

This release contains IMS and its Accounting bridge. It includes the earlier draft journal compact edit fix through main history. It does not deploy pending PMS, Time Tracker, Canteen or Attendance changes. No demonstration seed is run on the server.

Run this complete block on the ERP server. It checks the PHP decimal dependency before maintenance, takes a fresh full PostgreSQL backup, pulls the release, applies additive migrations and builds the frontend. A failure stops the script; if it occurs after maintenance begins, keep the terminal output for diagnosis before bringing the application back.

```bash
bash <<'IMS_DEPLOY'
set -euo pipefail
php -r 'if (!extension_loaded("bcmath")) { fwrite(STDERR, "STOP: enable BCMath for PHP ".PHP_VERSION." before deploying IMS.\n"); exit(1); }'
sudo -u devmaster -H php /var/www/judibas/artisan down
systemctl stop judibas-queue judibas-reverb
install -d -o root -g devmaster -m 0750 /var/backups/judibas
umask 027
ims_backup="/var/backups/judibas/judibas-before-ims-$(date +%Y%m%d-%H%M%S).dump"
sudo -u postgres pg_dump -Fc judibas > "$ims_backup"
pg_restore --list "$ims_backup" > "$ims_backup.list"
chgrp devmaster "$ims_backup"
chmod 0640 "$ims_backup"
sha256sum "$ims_backup"
sudo -u devmaster -H bash -c 'cd /var/www/judibas && git pull --ff-only origin main && composer dump-autoload --optimize && php artisan migrate --force && npm ci --include=dev && npm run build && php artisan optimize:clear'
systemctl start judibas-queue judibas-reverb
sudo -u devmaster -H php /var/www/judibas/artisan up
systemctl is-active judibas-queue judibas-reverb
IMS_DEPLOY
```

If BCMath is missing, the script stops before maintenance. Check the server PHP version and enable the matching CLI and PHP-FPM BCMath extension; do not assume the distribution's default PHP package matches the running application.

After deployment: hard-refresh Products, open IMS > Bedizen or Judibas Store. Only an authorized inventory admin with the corresponding Accounting rights configures Settings > Accounting integration. Review the six mappings, or create dedicated standard IMS accounts. Existing books, balances, customer accounts and posted documents are not reset. No GOC mappings are created.

Existing opening inventory must be reconciled before generating new opening entries. Standard setup does not repost historical stock or automatically enable itself. Financial documents remain drafts until the existing Accounting posting checks are satisfied.

POs remain IMS operational commitments; receipt and billing create Accounting drafts. Web store connectors and automatic courier/COD remittance are not part of this deployment.
