# CQMS – Findings

Run date: 2026-12-20. Branch `main`. PHP 8.4.27, Laravel 13.35.0, Filament 5.10.1, PHPUnit 12.5.38, Playwright 1.58.

## Summary

| Check | Result |
|---|---|
| PHPUnit | **174 passed**, 4439 assertions, 16.0 s on the merged `main` (includes the 7 new `MutationGuardTest` tests) |
| Playwright E2E | **97 passed, 0 failed** on the merged `main` (10.8 min). An earlier run gave 93 passed, 1 failed because of a port clash, see section 2 |
| PHP syntax lint (app, routes, database, tests) | clean |
| `npm audit` | 0 vulnerabilities |
| `composer audit` | **117 advisories in 25 packages** (Laravel, Filament, Symfony, Livewire…) |
| PHPStan / Larastan (level 5) | **124 errors**, mostly typing noise, see section 5 |
| Pint (style) | **1 file fixed** (`app/Domain/Ledger.php`), the rest already clean |
| Mutation testing (`Operations.php`, 20 mutants) | **first run: 7 caught, 13 survived. After fixes: 20 caught, 0 survived** |
| Performance | E2E five-user load test passed; no profiler or benchmark was run |

## 0. Git branches (everything is now on `main`)

Remote `origin` = `github.com/MohamedYasser343/cqms`. State found at the start of this work:

| Branch | Where | Status |
|---|---|---|
| `main` | local, 33 commits ahead of `origin/main` (`0871ea7`) | already contains all the branches below (merge commits `744b48f`, `0fa6827`, `0c0b000`, then a revert) |
| `coursework/csc411-rubric` | local + origin | fully merged into `main` (0 commits ahead) |
| `coursework/csc411-tdd-replay` | local + origin | fully merged into `main` |
| `coursework/csc411-ci-controlled-failure` | local + origin | fully merged into `main`. It deliberately breaks the payment feedback gate for the CI demo, and `main` ends with `47749a0 Revert "test(ci): deliberately regress…"` |
| `merge/csc411-all` | local only (temporary worktree in a scratchpad) | same commit as `main` (`47749a0`), nothing extra |

So there was nothing left to merge. The work was to publish `main` to the remote. What the merge brought into `main` (76 files): CI workflow changes (pinned PHPStan 2.4.0 level 0 on 4 domain files, PHPUnit with the new `Component` suite, headed E2E), `OverpaymentFeedbackTest`, `CourseworkComponentTest`, `coursework-bdd.spec.js`, the overpayment message change in `Money`, `Operations` and `DailyOperations`, and `docs/CSC411-*` plus `docs/evidence/csc411/`.

The three coursework branches stay as they are on origin; I did not delete them.

## 1. PHPUnit

```
php artisan test --compact
Tests:    141 passed (4373 assertions)     <- after adding MutationGuardTest (7 tests)
Duration: 14.87s
```

First run, before the new tests: 134 passed (4352 assertions), 24.78 s.

16 feature files in `tests/Feature`; `tests/Unit` is empty. The suite uses in-memory SQLite, so it does not touch the real database.

## 2. Playwright E2E

```
npx playwright test
93 passed (15.7m)
1 failed
```

`playwright.config.js` starts `scripts/e2e-server.sh`, which uses its own database (`storage/cqms-e2e.sqlite`) on port 8097. It does not touch the development database.

Failed: `operations.spec.js:45` – *AT-44 consistent online snapshot restores into isolated deployment and permits login*.

- The backup, restore and database checks passed. The failure is in the last step: the second server on port 8098 returned **404** for `/admin/orders?order=…`, so `[data-metric="due"]` was not found.
- The test starts that server with `spawn('php', ['artisan','serve',…])`. On this machine `php` is a Docker wrapper (`~/.local/bin/php`) that does not pass environment variables into the container, and `artisan serve` runs inside it.
- **Not an app bug**: see the update below.
- **Update:** the root cause is a port clash. Another worktree (`/home/mohamed/Documents/CQMS-CSC411`) already had a PHP server listening on `127.0.0.1:8098`, the port this test uses for the restored copy. The test then talked to that other app and got its 404. I re-ran E2E with `CQMS_E2E_PORT=8197` (restore port 8198). The wrapper problem below is real but separate.
- Setup problem found on the way: the real wrapper drops `APP_ENV`, `DB_DATABASE` and similar, so `cqms:test-seed` refuses to run and `npx playwright test` cannot start at all. I ran E2E with a temporary shim that forwards these variables. The shim is in the scratchpad and is not part of the repo.

Performance-related E2E: `capacity.spec.js` (AT-45, five concurrent users with service and commerce histories) passed in 13.6 s.

**Re-run on merged `main` with `CQMS_E2E_PORT=8197`: 97 passed, 0 failed (10.8 min)**, including AT-44. The new `coursework-bdd.spec.js` is part of the 97.

## 3. Dependency audit

```
composer audit     -> 117 advisories (severity mostly not specified by the feed)
npm audit          -> found 0 vulnerabilities
```

Advisories per package: laravel/framework 29, symfony/http-foundation 13, symfony/html-sanitizer 9, symfony/http-kernel 9, symfony/routing 6, symfony/mime 6, guzzlehttp/guzzle 6, filament/actions 5, filament/forms 5, filament/filament 4, symfony/mailer 4, league/commonmark 3, and others with 1–2 each (livewire, carbon, phpdotenv, pint, laravel/mcp…).

- The Filament advisories (e.g. "Mounted action authorization can be bypassed", "Malformed login input can disclose registered email addresses") are fixed in Filament **5.12.1**. This app has 5.10.1.
- `composer.json` was not changed. Upgrading needs your approval.

## 4. Mutation testing (single script, `Operations.php` only)

Script: `scratchpad/mutate.py`. For each mutant it edits one line, runs only the related tests, records the result, and restores the file.

```
php artisan test --compact tests/Feature/DomainIntegrityTest.php tests/Feature/SaleDiscountTest.php \
  tests/Feature/DailyWorkflowTest.php tests/Feature/CommerceSimplificationTest.php tests/Feature/InventoryCommerceTest.php
```

One run takes about 7–9 s, so all 20 mutants were run.

**20 mutants: 7 caught, 13 survived** (mutation score 35 %) on the first run. After `git diff` the code in `app/` was unchanged.

Survived on the first run (the five test files above still passed):

| Line | Mutation | What was not tested |
|---|---|---|
| 497 | `$a->amount - $returned - $reserved` → `+ $returned` | refund limit against the original receipt allocation |
| 504 | `$cap - $other` → `$cap + $other` | refund limit against service obligation / retained funds |
| 98 | `$value <= price` → `<` | fixed deposit exactly equal to price |
| 202 | `$threshold <= $charge` → `<` | deposit threshold exactly equal to order value |
| 67 | check removed | order must be issued and open |
| 83 | check removed | employee is inactive |
| 128 | check removed | retired service cannot be added |
| 169 | check removed | only drafts can be edited |
| 214 | check removed | only a draft can be issued |
| 218 | check removed | add a service line before issuing |
| 366 | check removed | after-payment policy blocks collection |
| 369 | check removed | payment method is inactive |
| 546 | check removed | only an approved refund can be disbursed |

### Fix: new `tests/Feature/MutationGuardTest.php` (7 tests)

| Test | Kills lines |
|---|---|
| `test_only_a_draft_can_be_edited_or_issued_and_it_needs_a_service_line` | 169, 214, 218 |
| `test_retired_services_and_inactive_employees_are_rejected` | 128, 83 |
| `test_payments_need_an_open_order_an_active_method_and_finished_work_for_after_policy` | 67, 369, 366 |
| `test_deposit_may_equal_but_never_exceed_the_price_or_order_value` | 98, 202 |
| `test_a_refund_cannot_exceed_what_is_left_of_the_original_receipt` | 497 |
| `test_approved_refunds_together_cannot_exceed_the_service_refund_obligation` | 504 |
| `test_only_an_approved_refund_can_be_disbursed` | 546 |

Only tests were added; no application code was changed for this. I re-ran the same script with the new file included (`scratchpad/mutate2.py`):

**20 mutants: 20 caught, 0 survived.** `git diff -- app` afterwards shows only the Pint change in `Ledger.php`.

Limits: this covers `Operations.php` only, with these 20 mutants. It is a spot check, not a full mutation score for the project. The new tests were written against these specific mutants, so the 100 % is expected and does not mean the whole file is fully covered.

## 6. Test documentation

A one-line explanation of what each test file covers was added at the top of all 16 feature test classes (PHPDoc) and all 20 E2E specs (`//` comment). No test logic changed; PHPUnit was re-run afterwards (134 passed) and every spec passes `node --check`.

## 5. PHPStan / Larastan and Pint

Added `larastan/larastan` ^3.16 as a dev dependency (approved by you) and a `phpstan.neon` (level 5, paths `app`, `routes`, `database`). `composer.json` and `composer.lock` changed.

```
vendor/bin/phpstan analyse --memory-limit=1G
[ERROR] Found 124 errors
```

Errors by level: level 5 = 124, level 6 = 222, level 8 = 615, level 9 = 755.

Level 5 breakdown:

| Count | Cause | Real bug? |
|---|---|---|
| 53 | `Cannot access property` on `array<mixed>|object` (query-builder `find()` result), mostly in `PrintController`, `CommercePrintController`, `Corrections` | No, type noise; the code fetches a row and reads columns |
| 23 | `User::$active` / `User::$roles` undefined property (no `@property` docblock or cast hint) | No, type noise; fix by declaring them on `User` |
| 15 | `abort_unless()` given `array|object|null` | No, same cause as the first row |
| 14 | nullsafe `?->` where the left side is never null | Cosmetic |
| 10 | `Expression on left side of ?? is not nullable` in 11 Filament pages (same line pattern) | Probably redundant fallback; worth a look |
| 3 | Strict comparison `'sale' === 'sale'` / `'inventory' === 'inventory'` always true (`CommerceSettlement:38,43`, `CommerceWorkspace:68`) | **Worth checking:** the condition never varies, so a branch is dead or a variable was hard-coded |
| 3 | `Ledger.php:16-18` `pluck` on a collection instead of the query | Performance hint |
| 1 | `AppServiceProvider.php:20` passes `Authenticatable` where `User` is expected | Minor |
| 1 | `CommerceWorkspace.php:86` wrong generic return type | Type noise |

Nothing in this list is a confirmed bug. No errors were fixed, and no baseline was generated, so `phpstan` currently exits non-zero. You decide whether to fix them or add `--generate-baseline`.

Pint:

```
vendor/bin/pint --format agent
{"tool":"pint","result":"fixed","files":[{"path":"app/Domain/Ledger.php","fixers":["method_argument_space","unary_operator_spaces","not_operator_with_successor_space"]}]}
```

Only `app/Domain/Ledger.php` needed formatting (whitespace only). Tests still pass after it.

## Not covered

- **PHPStan fixes**: the 124 level-5 errors are reported, not fixed.
- **Mutation testing beyond `Operations.php`**: other domain files, controllers and middleware were not mutated.
- **Real performance profiling**: no benchmark, query-count or large-data test was run. Only the five-user E2E load test.
- **Browser coverage of the live development database**: all E2E ran on the separate E2E database.

## Other things done in this session

- Closed the stale cash session `CS-20261024-000005` (opened 2026-10-24 by nour.hassan, drawer 1, no movements, counted 10000 = expected, variance 0) through `closeSession`, so a new shift can be opened.
- The development server now runs in Docker container `cqms-live` (`http://127.0.0.1:8000`, restart policy `unless-stopped`). Stop it with `docker rm -f cqms-live`.
