# CQMS – Findings

Review date 2026-12-20. Local `main`, based on `7aa9b1a`. PHP 8.4.27, Laravel 13.48.0, Filament 5.12.7, PHPUnit 12.5.38 and Playwright 1.64.0.

## Summary

| Check | Result |
|---|---|
| PHPStan 2.4.0 and Larastan 3.16.0 | **0 errors**, down from 124 at level 5 |
| Composer security audit | **0 advisories**, down from 117 in 25 packages |
| npm security audit | **0 vulnerabilities** |
| PHPUnit | **174 passed**, 4,439 assertions, 23.4 s |
| Headed Playwright | **96 passed** in the full run. The remaining case passed after its test setup was fixed and rerun |
| AT-44 restore regression | **1 passed** with the former restore port occupied |
| AT-45 local capacity | **Passed** with a 2,000 ms limit. Slowest sample 1,271 ms |
| Pint and PHP syntax | **Passed** on changed PHP files and 94 parsed PHP files |
| Mutation testing | Historical result of **20 caught, 0 survived** for 20 selected mutations |

## 1. Static analysis and formatting

The level 5 check covers `app`, `routes` and `database`. The fixes make query results and missing-row checks explicit, check the authenticated model on Filament pages and in the login listener, remove redundant conditions and pluck ledger aggregates directly from the query builder. The explicit query guards preserve 404 responses for missing records.

The GitHub workflow now uses the Composer-locked PHPStan and Larastan configuration for the complete level 5 check. The analysis ran with the existing strictness and scope.

```bash
php vendor/bin/phpstan analyse --memory-limit=1G --no-progress --no-ansi
vendor/bin/pint --dirty --format agent
find app routes database tests -name '*.php' -print0 |
  xargs -0 php -r 'foreach (array_slice($argv, 1) as $file) { token_get_all(file_get_contents($file), TOKEN_PARSE); }' --
```

PHPStan reported `[OK] No errors`, Pint reported `passed`, and the syntax parser exited successfully for 94 PHP files. Hosted execution of the updated workflow remains unverified.

## 2. Dependency audit

| Package | Baseline | Reviewed lock |
|---|---|---|
| Laravel Framework | 13.35.0 | 13.48.0 |
| Filament | 5.10.1 | 5.12.7 |
| Livewire | 4.4.7 | 4.4.13 |
| Pint | 1.32.1 | 1.33.0 |

The Composer update targeted the 25 packages listed by the baseline audit. Composer updated 31 packages and added two transitive Symfony polyfills under the existing `composer.json` constraints.

```bash
composer audit --locked --format=json > /tmp/cqms-review-audit.json
jq -r '.advisories | keys[]' /tmp/cqms-review-audit.json |
  xargs composer update --with-all-dependencies --minimal-changes --no-interaction
composer audit --locked
composer validate --strict
composer check-platform-reqs
npm audit
```

The first command captured 117 advisories. After updating, Composer found zero advisories and confirmed the manifest and PHP platform requirements. npm found zero vulnerabilities.

## 3. PHPUnit

```bash
php vendor/bin/phpunit --colors=never
```

**174 tests passed with 4,439 assertions in 23.4 seconds.** The run used in-memory SQLite and covered both the Component and Feature suites, including the seven mutation regression tests.

## 4. Playwright and backup restore

```bash
CQMS_E2E_PORT=8297 npm run test:e2e:headed
CQMS_E2E_PORT=8299 npx playwright test tests/e2e/operations.spec.js -g AT-44
```

The full headed run reported 96 passes and one failure in 10.2 minutes. The dark-mode test wrote the legacy Filament storage key and timed out waiting for dark mode. The corrected test selects **Enable dark theme** from the user menu and still checks readability and contrast across four screens.

```bash
CQMS_E2E_PORT=8397 npm run test:e2e:headed -- tests/e2e/brand-ui.spec.js -g 'dark entry'
```

The corrected case passed in 12.0 seconds. All 97 scenarios passed across the full run and the targeted rerun.

The earlier full run reported 93 passes and one AT-44 failure while another checkout occupied port 8098. A subsequent run of the merged baseline reported 97 passes on a different port. AT-44 now starts the restore server on an OS-assigned loopback port and reads the address from that PHP process, which prevents it from accepting another server as the restored instance.

The targeted AT-44 regression passed in 13.4 seconds with a listener deliberately occupying port 8300, the old adjacent port for that run. It verified sign-in and the restored order balance, inventory, reports and settlement printout.

Both runs used separate temporary app copies with dedicated SQLite fixtures. The local Docker PHP launcher requires forwarding the test environment to the container. The commands used a temporary launcher for that purpose.

## 5. Performance

The headed suite ran AT-45 against the synthetic SQLite fixture with 10,000 orders, 30,000 service lines, 20,000 payments, and commerce history. All five role-specific navigation samples and the payment write returned HTTP 200. The 2,000 ms limit was enforced for every sample.

| Route or action | Elapsed (ms) | HTTP status |
|---|---:|---:|
| `/admin/inventory` | 1,041 | 200 |
| `/admin/purchasing` | 1,007 | 200 |
| `/admin/product-sales` | 1,184 | 200 |
| `/admin/orders` | 802 | 200 |
| `/admin/reports` | 1,271 | 200 |
| `payment posting` | 51 | 200 |

The repository also records nine previous Locust trials with 1, 5 and 10 users over authenticated order and dashboard reads. Trial p95 ranged from 59 to 93 ms with zero request failures. The browser capacity test also covers rendering and payment posting. The Locust benchmark was reviewed from recorded evidence. Production-host timings remain unverified.

See [the Locust protocol](docs/CSC411-Performance.md) and [trial CSV](docs/evidence/csc411/performance/runs.csv).

## 6. Mutation testing


The mutation results below were recorded at the baseline commit `7aa9b1a`. The temporary script edited one line in `Operations.php` per mutant, ran the related tests and restored the line. The line numbers refer to that revision.

```
php artisan test --compact tests/Feature/DomainIntegrityTest.php tests/Feature/SaleDiscountTest.php \
  tests/Feature/DailyWorkflowTest.php tests/Feature/CommerceSimplificationTest.php tests/Feature/InventoryCommerceTest.php
```

One run takes about 7–9 s, so all 20 mutants were run.

**20 mutants: 7 caught, 13 survived** (mutation score 35 %) on the first run. The original run restored the application source after the mutations.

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

The second run used the same mutations and added `MutationGuardTest.php` to the test command.

**20 mutants, 20 caught, 0 survived.** The current PHPUnit run includes the seven regression tests. The mutation campaign result is historical.

The score applies to these 20 changes in `Operations.php`.

## 7. Scope and baseline

The reviewed changes are based on `7aa9b1a`, which contains the previously merged CSC411 branches. Historical E2E results, the original mutation line numbers and the Locust trials refer to earlier revisions. The current checks used local fixtures. Hosted CI, production deployment, physical receipt printing and staff acceptance remain unverified by this review.
