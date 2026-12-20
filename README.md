# Cyber Queen Management System · إدارة سايبر كوين

## CSC411 coursework

The [coursework submission guide](docs/CSC411-Submission.md) maps the rubric to requirements, tests and evidence. After the normal setup, run all functional tests with `bash scripts/csc411/test-functional.sh`. [ATDD cases](docs/CSC411-ATDD.md) and the [local performance protocol](docs/CSC411-Performance.md) are included.

| Team member | Contribution |
| --- | --- |
| Mohamed Yasser | CQMS implementation and Laravel Feature testing |
| Mai Emad | Browser end-to-end testing and test automation |

نظام محلي لإدارة العملاء والخدمات والطلبات والتحصيل والخزنة والورديات والحضور والمخزون والمشتريات ومبيعات المنتجات. **العربية هي اللغة الأساسية، والواجهة من اليمين إلى اليسار.** صُممت الإجراءات اليومية بأسماء واضحة، ومبالغ عادية مثل `150.50`، وخطوة تالية ظاهرة في كل طلب. الإنجليزية اختيارية من زر اللغة.

- الطلب يفصل حالة تنفيذ الخدمة عن حالة السداد. الوديعة تتبع الطلب عبر جلسات الخزنة.
- الإلغاء والائتمان والمرتجعات تحتاج أسباباً وصلاحيات، وتبقى السجلات المالية الأصلية محفوظة.
- الحضور مستقل عن الخزنة والجدول. يسجل الموظف وقته بنفسه، ويراجع المدير التصحيحات.
- الخط العربي والأصول محلية؛ لا تحتاج العمليات اليومية إلى الإنترنت.

The [BRD/PRD](Cyber_Queen_Management_System_BRD_PRD.md) version 1.2 requires inventory, purchasing and product sales as Phase 6, followed by final reports, printing, usability acceptance, deployment and recovery in Phase 7. Phase 6 inventory, purchasing and product sales are implemented locally under the owner-approved section 0.4 rules, with Arabic guided forms and real stock/payment histories. Recorded Phase 6 verification: 50 headed Playwright cases on Xvfb/X11 and 24 PHP tests (311 assertions). Phase 7 reporting, dynamic printing and recovery/readiness changes are implemented locally: 49 PHP tests (500 assertions) and the final 6 focused print/chart tests passed. The complete-scope capacity target remains failed; owner/staff and production acceptance remain required. See [current Phase 7 status](docs/BUILD-STATUS.md#phase-7-implementation--15-october-2026) for full-run failures, follow-up checks and delivery boundaries. Existing service and staffing functionality is retained. [Arabic/usability requirements](docs/REQUIREMENTS-ADDENDUM.md) are mandatory additions from the user. This is a local web application using PHP 8.4, Laravel 13, Filament 5 and SQLite WAL, with integer financial calculations and serialized write transactions.

## Local setup

Requires PHP 8.4 with SQLite3/PDO SQLite, mbstring, intl, OpenSSL, XML and ZIP; Composer 2. Node is required for browser testing, not runtime. Run from this directory:

```bash
composer run setup
composer run dev
```

Setup creates `.env`, generates the encryption key, creates/migrates the local database, publishes local panel assets, and **asks for the first administrator's credentials and business currency**. No production default account is created. Visit `http://127.0.0.1:8000/admin/login`; use another port with `php artisan serve --port=8090` if 8000 is occupied.

For an existing installation, use `composer install`, `php artisan migrate --force`, and `php artisan filament:assets`. Preserve the existing `.env`, encryption key and database. `cqms:install` refuses to run when accounts exist. Choose currency/precision before issuing the first order; they then become immutable.

Read the [Arabic staff guide](docs/STAFF-GUIDE-AR.md) and [deployment/recovery runbook](docs/OPERATIONS.md) before live use. Set a separate mounted backup destination through `CQMS_BACKUP_DIRECTORY`. Run `php artisan cqms:check --json --no-interaction` for read-only technical readiness checks; staff, physical-printer and production-workload acceptance remain separate.

## Verification

```bash
npm ci
npx playwright install --with-deps chromium
php artisan test --compact
env -u DISPLAY -u WAYLAND_DISPLAY npm run test:e2e:headed
```

E2E refuses a cached application configuration; run it from a separate, uncached checkout rather than a deployed production directory.

The headed runner uses the current X Server or starts Xvfb automatically. Playwright runs sequentially against a real Laravel server and isolated `storage/cqms-e2e.sqlite`, recreating fixtures for each test. The server uses five workers and PHP opcode caching with timestamp validation. No financial API is mocked. Financial and attendance races use separate PHP processes and SQLite connections. Five concurrent browser users measure the complete synthetic service/commerce workload: 10,000 service orders, 5,000 purchases, 5,000 product sales, 1,000 stock items and their money/material histories on the executing host.

Known credentials exist **only in the guarded testing seed**; do not run testing fixtures against live data. Test output includes HTML/JSON, screenshots, a print PDF, capacity measurements, and failure videos/traces in ignored `test-results/` and `playwright-report/`. CI runs the same headed suite on Xvfb and uploads evidence. Hosted CI results must be checked separately after push.

See [acceptance evidence](docs/ACCEPTANCE.md) for AT-01–AT-74 and Arabic/usability coverage, actual measured limits and printing boundaries. Dependencies are locked in `composer.lock` and `package-lock.json`.

## Local trial preview

Run `bash scripts/e2e-server.sh` to start a separate fixture preview at `http://127.0.0.1:8097/admin/login`. Sign in as `admin@cqms.test` using `CQMS-testing-only-2026!`. This guarded testing instance uses `storage/cqms-e2e.sqlite`, separate from the configured local application database, and recreates fixtures on startup. It is not left running after automated verification.

Stop the fixture preview before running the E2E suite: changing the port alone does not isolate the shared testing database. The verified Arabic workflows are reproducible through `tests/e2e/arabic.spec.js` and `tests/e2e/inventory-commerce.spec.js`.
