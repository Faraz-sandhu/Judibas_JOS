# Reset one Accounting company

Local implementation only: deploy this command before using it on the server. Do not run all-company deletion loops. Judibas GOC/head company is blocked in code.

Reset removes the selected company's Accounting chart, books, vouchers, invoices, payments, contacts, approvals, budgets and related history, then creates the default COA. Company identity, users, permissions and other products are preserved. IMS stock is preserved; links to deleted Accounting invoices are removed. Existing attachment files remain on disk. Intercompany dependencies stop the operation for review.

## 1. Maintenance and full PostgreSQL backup (root terminal)

Confirm the database name from the deployed configuration first; commands below assume `judibas`. Keep the terminal open so the backup variable remains available.

```bash
sudo -u devmaster -H php /var/www/judibas/artisan down
systemctl stop judibas-queue judibas-reverb
install -d -o root -g www-data -m 0750 /var/backups/judibas
umask 027
accounting_backup="/var/backups/judibas/judibas-before-reset-$(date +%Y%m%d-%H%M%S).dump"
if sudo -u postgres pg_dump -Fc judibas > "$accounting_backup"; then
  if sudo -u postgres pg_restore --list "$accounting_backup" > "$accounting_backup.list"; then
    chown root:www-data "$accounting_backup"
    chmod 0640 "$accounting_backup"
    sha256sum "$accounting_backup"
    printf 'Backup ready: %s\n' "$accounting_backup"
  else
    echo 'STOP: backup archive validation failed.'
  fi
else
  echo 'STOP: database backup failed. Do not reset anything.'
fi
```

Copy the backup off-server as well. A listing validates archive readability; a restore to a separate temporary database is the stronger recovery check. Do not restore over the live database. Back up storage/uploads separately if complete file recovery is required.

## 2. Preview one company

```bash
sudo -u devmaster -H php /var/www/judibas/artisan accounting:reset-company "Cruxlo"
```

Preview does not delete anything. Confirm the company and counts. Then reset only that exact company using the verified dump path:

```bash
sudo -u devmaster -H php /var/www/judibas/artisan accounting:reset-company "Cruxlo" --apply --confirm="Cruxlo" --backup="$accounting_backup"
```

Expect exit code 0, default_accounts >= 16, books_setup_required true and all_non_target_tables_unchanged true. On failure the database transaction rolls back. Do not bypass errors or disable constraints manually. Runtime database role must own the Accounting tables because posted-record guard triggers are suspended transactionally during reset; foreign keys remain enabled.

Change both company arguments to the next exact name only after reviewing the previous result. Other service companies include Skyinfinit, Suivillion, Corzella, Sincwell, True North and Oxyien; verify their exact deployed spelling instead of copying guessed names. Judibas GOC must never be selected. Do not reset ecommerce companies until reviewing retained IMS stock and their invoice links.

Each reset also writes a company JSON snapshot under storage/app/private/accounting-reset-backups. This supplements the full database backup.

## 3. Bring the application back

```bash
systemctl start judibas-queue judibas-reverb
sudo -u devmaster -H php /var/www/judibas/artisan up
```

Open the reset company: starter COA only, no Accounting transactions, books setup required. Check Judibas GOC balances against the pre-reset record. The full database backup covers all companies and products, not only Accounting. Restoring it would revert all subsequent database changes, so recovery requires a separate deliberate procedure.
