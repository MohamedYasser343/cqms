# Cyber Queen Management System · إدارة سايبر كوين

نظام محلي لإدارة العملاء والخدمات والطلبات والتحصيل والخزنة والورديات والحضور. **العربية هي اللغة الأساسية، والواجهة من اليمين إلى اليسار.** صُممت الإجراءات اليومية بأسماء واضحة، ومبالغ عادية مثل `150.50`، وخطوة تالية ظاهرة في كل طلب. الإنجليزية اختيارية من زر اللغة.

- الطلب يفصل حالة تنفيذ الخدمة عن حالة السداد. الوديعة تتبع الطلب عبر جلسات الخزنة.
- الإلغاء والائتمان والمرتجعات تحتاج أسباباً وصلاحيات، وتبقى السجلات المالية الأصلية محفوظة.
- الحضور مستقل عن الخزنة والجدول. يسجل الموظف وقته بنفسه، ويراجع المدير التصحيحات.
- الخط العربي والأصول محلية؛ لا تحتاج العمليات اليومية إلى الإنترنت.

The original [BRD/PRD](Cyber_Queen_Management_System_BRD_PRD.md) is preserved. [Arabic/usability requirements](docs/REQUIREMENTS-ADDENDUM.md) are mandatory additions from the user. This is a local web application using PHP 8.4, Laravel 13, Filament 5 and SQLite WAL, with integer financial calculations and serialized write transactions.

## Local setup

Requires PHP 8.4 with SQLite3/PDO SQLite, mbstring, intl, OpenSSL, XML and ZIP; Composer 2. Node is required for browser testing, not runtime. Run from this directory:

```bash
composer run setup
composer run dev
```

Setup creates `.env`, generates the encryption key, creates/migrates the local database, publishes local panel assets, and **asks for the first administrator's credentials and business currency**. No production default account is created. Visit `http://127.0.0.1:8000/admin/login`; use another port with `php artisan serve --port=8090` if 8000 is occupied.

For an existing installation, use `composer install`, `php artisan migrate --force`, and `php artisan filament:assets`. Preserve the existing `.env`, encryption key and database. `cqms:install` refuses to run when accounts exist. Choose currency/precision before issuing the first order; they then become immutable.

Read the [Arabic staff guide](docs/STAFF-GUIDE-AR.md) and [deployment/recovery runbook](docs/OPERATIONS.md) before live use. Set a separate mounted backup destination through `CQMS_BACKUP_DIRECTORY`.

## Verification

```bash
npm ci
npx playwright install --with-deps chromium
php artisan test --compact
npm run test:e2e:headed
```

E2E refuses a cached application configuration; run it from a separate, uncached checkout rather than a deployed production directory.

The headed runner uses the current X Server or starts Xvfb automatically. Playwright runs sequentially against a real Laravel server and isolated `storage/cqms-e2e.sqlite`, recreating fixtures for each test. The server uses five workers and PHP opcode caching with timestamp validation. No financial API is mocked. Financial and attendance races use separate PHP processes and SQLite connections. Five browser users measure a 10,000-order dataset on the executing host.

Known credentials exist **only in the guarded testing seed**; do not run testing fixtures against live data. Test output includes HTML/JSON, screenshots, a print PDF, capacity measurements, and failure videos/traces in ignored `test-results/` and `playwright-report/`. CI runs the same headed suite on Xvfb and uploads evidence. Hosted CI results must be checked separately after push.

See [acceptance evidence](docs/ACCEPTANCE.md) for AT-01–AT-50 and Arabic/usability coverage, actual measured limits and printing boundaries. Dependencies are locked in `composer.lock` and `package-lock.json`.

## Local trial preview

For this build, a separate testing instance is available at `http://127.0.0.1:8097/admin/login`, with an Arabic sample order and an explicit trial organization. Sign in as `admin@cqms.test` using `CQMS-testing-only-2026!`. It uses a separate `storage/cqms-preview.sqlite` trial database. Run `CQMS_E2E_PORT=8099 npm run test:e2e:headed` to test alongside the preview, or stop the preview to use the default testing port 8097.

To recreate generic trial fixtures locally, run `bash scripts/e2e-server.sh`. The Arabic sample fixture used in the current preview is a temporary local demonstration; the verified Arabic workflows are reproducible through `tests/e2e/arabic.spec.js`.
