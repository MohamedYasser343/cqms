# Installation, LAN operation and recovery

## Deployment inventory

Use one Linux application host, PHP 8.4/FPM, Nginx, local SQLite on a local filesystem, and a LAN DNS name such as `cqms.lan`. The measured development host uses PHP 8.4.26, Laravel 13.35.0 and Filament 5.10.1; see lockfiles for exact dependencies. Do not put SQLite on NFS/SMB or run independent replicas against it. WAL, `synchronous=FULL`, foreign keys and a 5-second busy timeout are configured in `config/database.php`.

Only `public/` is web-accessible. Put the application at `/srv/cqms` and its live database outside the web root, for example `/var/lib/cqms/database.sqlite`. Give the FPM application user write access to that directory (SQLite creates WAL/SHM siblings), `storage/` and `bootstrap/cache/`. Keep application source, `.env`, database and backups inaccessible to other host users. No permanent queue worker is needed.

For first installation:

1. Install PHP extensions listed in README, Composer, Nginx/FPM; clone the private repository using an authorized account.
2. Run `composer install --no-dev --optimize-autoloader`. Copy `.env.example` to `.env`, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://cqms.lan`, `SESSION_SECURE_COOKIE=true`, `DB_DATABASE=/var/lib/cqms/database.sqlite`, and `CQMS_BACKUP_DIRECTORY=/mnt/cqms-backups` on a separate mounted disk.
3. Create the empty SQLite file and parent directory under the application user's ownership. Generate the encryption key with `php artisan key:generate`. Retain that key separately and securely; do not regenerate it on upgrades or restoration.
4. Run `php artisan migrate --force`, `php artisan filament:assets`, then `php artisan cqms:install` as the application user. Choose real administrator credentials, currency and precision. No default production password exists. Finish organization, timezone, receipt width, drawers, methods, employees, roles and catalog from Administration.
5. Adapt [Nginx configuration](../deploy/nginx.conf.example), use a local CA certificate trusted by client devices, and allow the site only from the intended LAN. Configure client DNS/hosts for the chosen name. Enable Nginx and PHP-FPM at host startup. Verify time synchronization and the business timezone; employee clock events depend on server time.
6. Add the application user's cron entry `* * * * * cd /srv/cqms && /usr/bin/php artisan schedule:run >> /var/log/cqms-scheduler.log 2>&1`. Ensure the log is writable and rotated. The daily online backup runs at 02:00 Africa/Cairo. Configure disk-space and backup-failure monitoring on the host. Administration shows recent backup success/failure and restore-verification dates.
7. Run and verify an isolated backup restoration before live use. Check Arabic login, a sample order and a non-production printer document on actual client devices. Replace temporary catalog/fixtures with actual business setup; testing seed commands refuse the production environment.

The built-in PHP development server is for local testing; measured performance is not a guarantee for different production hardware. Configure production FPM concurrency and measure the five-user suite on the actual target host. No migration to another database is necessary within the validated single-host MVP; revisit architecture if workload outgrows these limits.

## Upgrades

Notify staff and temporarily stop writes. Run a pre-upgrade backup, retain the deployed release/lockfiles and encryption key, install the new locked dependencies, run forward migrations, publish Filament assets, and restart FPM to clear process caches. Recheck a real operational flow before resuming. The migrations that introduce immutable history are forward-only; use a validated backup plus the matching release for a rollback. Never drop ledger tables or regenerate keys as an upgrade shortcut. Clear and rebuild configuration cache if `.env` changes.

## Backups and retention

`php artisan cqms:backup` uses SQLite's online backup API, validates the standalone snapshot, restricts it to mode 0600, and records timestamp, checksum, size and result. `--directory=/absolute/path` overrides the configured destination. Public-web-root destinations are rejected. The `.sqlite.json` companion is a non-secret inventory; the exact application release/lockfiles, secure deployment configuration and APP_KEY must be retained separately. This release has no uploaded documents; local fonts and images are versioned in Git. Runtime caches and sessions need not be restored; users can sign in again.

Retention defaults to the latest snapshot on each of 7 daily dates plus 4 weekly buckets. `CQMS_BACKUP_DAILY` and `CQMS_BACKUP_WEEKLY` customize it. The newest successfully restore-verified snapshot remains protected even when it is older. Only managed successful snapshots in the specified directory can be pruned; the live database is always protected. Retention behavior is tested. Back up to separate storage: another file on the same disk does not survive disk loss. A daily schedule has up to one day's recovery-point loss; externally known later collections require explicit reconciliation.

## Isolated restore verification

```bash
php artisan cqms:backup
php artisan cqms:restore /mnt/cqms-backups/cqms-TIMESTAMP.sqlite /var/lib/cqms/restore-check.sqlite
```

The target must be new; live overwrite is prohibited. The command validates snapshot integrity, copies it and verifies the restored SQLite file, then records the checksum's verification date in the source deployment. Launch a separate application copy with the **same key and matching code**, `DB_DATABASE` pointing to the restored target, separate file session/cache paths, and a loopback-only test port. Check login, orders, line balances, receipts/refunds, cash reconciliation and attendance against snapshot totals. Do not submit live collections against the restored verification copy.

The automated AT-44 performs an actual isolated-server restore/login, preserving source data. The manual check adds operational knowledge of the selected production recovery point.

## Production recovery

Stop FPM/site writes, preserve the damaged database directory including WAL/SHM files, identify the last validated standalone snapshot, and restore it to a new target. Check the recovery point and all representative balances before switching the production `DB_DATABASE` to that target. Retain the old copy; never copy only an actively written main SQLite file. Clear config cache, restart the site, document all externally known activity after the backup, and reconcile using supported correction/collection/refund records with actual funds evidence. Do not fabricate missing receipts or silently edit immutable history.

## Printing

Print routes are authenticated and role restricted. Payment/refund receipts retain posting-time balance snapshots and the same reference on reprint. Switch between receipt-width and A4 layouts; select the actual paper size in the browser/printer driver. Internal work notes are excluded from customer prints by default. Browser-generated PDFs and both layouts are tested; actual thermal-printer margins, paper feed, driver support and failure recovery need a hardware check on the installed printer. No payment gateway, fiscal-printer certification or payroll integration is claimed.
