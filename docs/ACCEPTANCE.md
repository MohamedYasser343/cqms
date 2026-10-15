# Acceptance evidence


## Phase 7 local software verification — 15 October 2026

Role-filtered commerce reports/exports, dashboard obligations, dynamic browser printing, read-only `cqms:check`, and hardened isolated restoration are implemented locally. Printing supports per-job A4/receipt, 58–100 mm receipt width and 0–20 mm margins without changing defaults, receipt references or financial history. Arabic/English responsive screens and Arabic A4/58 mm PDF output were checked.

- PHP: **49 passed, 500 assertions**. Pint and whitespace checks passed.
- Full headed Xvfb/X11 run: **58 passed, 3 failed, 0 skipped/flaky**. One failure is the enforced complete-scope two-second capacity target. Two legacy tests expected six charts; Phase 7 adds a seventh commerce chart. Their counts/selectors were updated.
- Final focused rerun after print-label/page-break refinements and chart-test updates: **6 passed, 0 failed/skipped/flaky**. This covers native checkout/printing, historical reports/export/reprints, new bilingual commerce reports, dynamic service receipts including a 58 mm PDF, chart reconciliation/drill-through and real report-read failure recovery. It is not a new full-suite result.
- Capacity remains **unaccepted**: five concurrent browser pages took **2.466–4.777 s**, against an enforced **2 s** target; actual payment posting took **167 ms**. All sampled responses were HTTP 200. Backend response times were 227–1,690 ms; browser work is material. These are synthetic local-host measurements, not production sizing.
- Complete-system isolated restore/login and viewing stock, product money, reports and receipts passed in the full run. Restore integrity/checksum/foreign-key/stock checks and unsafe-target rejection passed in PHP.

[Per-case evidence and final source fingerprint](evidence/phase7-verification.json). [Capacity evidence](evidence/phase7-host-capacity.json). Phase 7 remains open for the capacity target, owner/representative inexperienced-staff acceptance, production installation/workload sizing and representative printer-driver calibration. Source remains local/uncommitted; no push, hosted CI or production verification is claimed.

## Expanded delivery scope — 14 October 2026

BRD/PRD v1.2 adds mandatory Phase 6 inventory, purchasing and product sales (BR-14–BR-16 / FR-18–FR-20). The former Phase 6 is now Phase 7. Existing AT-01–AT-58 IDs and historical evidence are unchanged. They do not establish coverage of the new modules. The owner-approved Phase 6 baseline is in section 0.4 with AT-59–AT-74 criteria. Phase 6 is implemented locally and automated verification passed: **50 headed Playwright cases on Xvfb/X11 and 24 PHP tests, 311 assertions**. [Current source and per-case evidence](evidence/inventory-commerce-verification.json). Delivery requires both phases to be implemented and accepted, including the complete-system owner/staff walkthrough and deployment checks.

The BRD/PRD acceptance identifiers are retained. Browser test groups live in `tests/e2e/*.spec.js`; supporting exact-arithmetic/time/recovery assertions are in `tests/Feature/`. Each browser flow uses real application writes and a persisted isolated SQLite database. “Native” actions use rendered forms; invariant/denial checks use authenticated browser requests to the same routes; race checks use separate PHP processes. No business endpoint is mocked.

Final execution summary and representative screenshots are under `docs/evidence/`. The locally generated detailed HTML report, JSON and failure traces are in ignored `playwright-report/` and `test-results/`. These contain testing fixtures, not business data.

Previous full version 1.1 regression verification: **40 headed Playwright tests passed on X Server, with no failures/skips/flaky tests; 11 PHP tests passed, 240 assertions**. The five-user capacity check met the enforced two-second target. Results and source fingerprint: [Latest step-form verification](evidence/step-workflow-verification.json). Arabic desktop/mobile screenshots and the reviewed A4 chart PDF are saved alongside that evidence. The full run includes three native step-form tests, all existing business workflows, and the prior print overlay fix. [Arabic step-form screenshot](evidence/arabic-order-steps.png); [mobile error recovery](evidence/arabic-order-step-recovery.png).

Latest shared-component verification: **11 focused headed checks passed**, covering desktop/mobile RTL/LTR arrow spacing, stable help expansion, Arabic inline validation and existing visual/step workflows. One new test used an incorrect Arabic label; its corrected focused rerun passed. [Component evidence](evidence/component-ui-verification.json).

AT-54 automated workflow mechanics are verified. Owner/representative inexperienced-staff usability acceptance is still pending, so Phase 7 (formerly Phase 6) remains open.

| Criterion | Executable evidence |
| --- | --- |
| AT-01 | acceptance: authorization |
| AT-02 | acceptance: own-record restrictions |
| AT-03 | acceptance: dynamic catalog |
| AT-04 | acceptance: issued snapshots and deactivation |
| AT-05 | acceptance: anonymous atomic checkout |
| AT-06 | acceptance: authorized quote override + invariants: immutable quote |
| AT-07 | acceptance: before gate |
| AT-08 | acceptance: after gate |
| AT-09 | acceptance: rounded deposit |
| AT-10 | acceptance: audited gate override |
| AT-11 | acceptance: multiple allocations |
| AT-12 | acceptance: invalid/foreign/canceled allocation and overpayment |
| AT-13 | operations: EX-03 + workflows: cash tender/change |
| AT-14 | acceptance: replay + workflows: replay cash movement |
| AT-15 | invariants: separate-process payment race |
| AT-16 | acceptance: session/noncash independence |
| AT-17 | operations: completed work with 200 outstanding |
| AT-18 | workflows: EX-01 across S1 and S2 |
| AT-19 | acceptance: EX-02 cancellation and separate obligations |
| AT-20 | acceptance: unpaid cancellation and completed-line protection |
| AT-21 | operations: approval reservation race + acceptance: repeated disbursement rejection |
| AT-22 | extended: original cash session closed, current session refund |
| AT-23 | acceptance: actual drawer replenishment required |
| AT-24 | operations: linked error return/replacement |
| AT-25 | operations: explicit closure and reasoned reopen |
| AT-26 | invariants: drawer race and same-cashier constraint |
| AT-27 | operations: EX-03 expected 520, variance -10 |
| AT-28 | invariants: cash collection/closure race |
| AT-29 | invariants: immutable closed session and review + extended: forced closure |
| AT-30 | staffing: draft generation/publication/template snapshot |
| AT-31 | staffing: overnight/adjacent/overlapping shifts + extended: dated audit |
| AT-32 | staffing: server-time unscheduled clock |
| AT-33 | invariants: separate-process clock race + staffing: replay |
| AT-34 | extended: past midnight open attendance |
| AT-35 | operations: EX-04 + DomainIntegrity: hours/exceptions |
| AT-36 | staffing: requested vs approved correction |
| AT-37 | staffing: future/negative/overlap/self approval denial |
| AT-38 | extended: schedule/attendance/cash independence |
| AT-39 | operations: report/export + extended: breakdowns and classification |
| AT-40 | operations: same reference/layout/PDF + arabic: receipt |
| AT-41 | invariants: protected SQL history |
| AT-42 | operations: all external network blocked |
| AT-43 | invariants: payment fault + extended: refund/close fault |
| AT-44 | operations: online backup/isolate/restore/login/balances |
| AT-45 | capacity: actual-host five-browser load |
| AT-46 | extended: inactive login and manager resolution |
| AT-47 | operations: zero charge and issuance revision + extended: complimentary anonymous checkout and named-customer requirement before later debt |
| AT-48 | extended: native DST validation + DomainIntegrity: 23/25-hour date boundaries |
| AT-49 | operations: CSV + DomainIntegrity: later refund cutoff/formula neutralization |
| AT-50 | operations: threshold capped after credit/revision |

| AT-51 | visual-management: Arabic calendar add/edit/cancel, explicit publication, overlap recovery, and overnight/week continuity; staffing: template generation. |
| AT-52 | visual-management: own published calendar on desktop/390px; coworker requests and employee mutations denied. |
| AT-53 | visual-management: EX-04 timeline, preserved original events, manager-approved corrections, and provisional open interval; VisualManagementTest: immediate open marker and privacy. |
| AT-54 | Automated mechanics: native Arabic flows and shared guided forms across orders, collections/refunds, cash, scheduling, corrections and reports. Representative inexperienced staff/owner walkthrough remains pending. |
| AT-55 | visual-management: review before persistence, Back retains inputs, overlap failure retains values/key, retry succeeds, and one receipt posts. Native `step-workflows.spec.js` verifies actual one-step-at-a-time forms, mobile Arabic multi-service draft retry, payment evidence/back navigation, and account/shift creation. |
| AT-56 | visual-management: Arabic/RTL and optional English, 390px layouts, keyboard help, chart data/links, and local assets. |
| AT-57 | visual-management: collection/refund/service-value/variance totals, status drill-through and CSV; VisualManagementTest: Cairo date grouping and historical ledger equivalence. |
| AT-58 | visual-management: empty/zero states, actual report read failure and recovery, denied report/export access and A4 charts; VisualManagementTest: historical cutoff semantics. |

| Additional criterion | Evidence |
| --- | --- |
| AR-01 / AR-02 | Default Arabic login; RTL navigation/operations; Arabic customer/service; local font and local avatar; optional English tests; Arabic receipts. |
| UX-01 / UX-02 / UX-03 | Native customer intake, normal Arabic-digit amount input, 30% deposit, exact cash change, next-action guidance, staff fulfillment and final closure. |
| UX-04 | Headed Arabic desktop and 390px mobile self-attendance; no whole-page horizontal overflow. |
| Safe installation | Explicit administrator/currency; no default production account; repeated install denied. |
| Backup retention | Latest daily/weekly buckets, last verified snapshot preserved, live database untouched. |
| Read-only reviewer | Arabic search/order/print permitted; mutation rejected; no mutation forms rendered. |


## Phase 6 executable coverage

The approved rules are in BRD section 0.4. `tests/e2e/inventory-commerce.spec.js` runs real persisted browser workflows; `tests/Feature/InventoryCommerceTest.php` checks exact arithmetic, historical cutoffs, money/stock protection and denied actions. Final full verification passed: 50 headed browser cases, no failures/skips/flaky cases; 24 PHP tests, 311 assertions. [Evidence](evidence/inventory-commerce-verification.json).

| Criterion | Executable coverage |
| --- | --- |
| AT-59 | Native item creation; PHP catalog snapshot/retirement and stock-unit protection. |
| AT-60 | Native supplier/purchase creation and bounded partial goods receipts; duplicate receipt and separate-process receipt race. |
| AT-61 | Native supplier partial payment, goods return and original-payment refund; PHP goods-vs-money and rounding reconciliation. |
| AT-62 | Native multi-product sale and Arabic atomic walk-in checkout; PHP anonymous-debt rollback. |
| AT-63 | Native cash collection/tender/change; PHP overpayment, noncash reference and session-fund checks. |
| AT-64 | Native manager-confirmed restock; PHP bounded fractional restock/discard and proportional original-price credit. |
| AT-65 | Native original-payment disbursement; PHP original-method, closed/current-session, drawer funding and replay checks. |
| AT-66 | PHP weighted cost, fractional consumption/returns, complete return rounding and large supported integer values. |
| AT-67 | Browser duplicate/changed-key rejection; independent PHP-process stock/receipt races; native multi-line failed sale rollback. |
| AT-68 | Native Arabic assigned-service use/unused return; PHP assignment limits and waste rejection. |
| AT-69 | Native Arabic multi-product total, full-payment review/Back/single save; RTL/LTR 360/768/1440 screenshots. |
| AT-70 | Native insufficient-stock recovery retains both rows, customer and request key; correction persists exactly once. |
| AT-71 | Native employee and reviewer/cashier screens; denied stock/purchase/sale/return/export mutations and reads. |
| AT-72 | PHP direct history/balance/unit mutation rejection, unchanged service histories through full regression; isolated snapshot restore includes new ledgers. |
| AT-73 | Native customer-payment and cash-session print labels; Arabic A4 product receipt; PHP original catalog and payment snapshots. |
| AT-74 | Native Arabic report and CSV download; PHP as-of stock/debt, next-day negative returns and CSV formula neutralization. |


## Practical limits

The browser/PDF layout and repeatable receipt identity were validated. No physical thermal printer was available; paper feed, margins and printer-driver failure recovery remain installation checks. Generated screenshots verify the implemented workflow; they are not a claim that the business owner has personally completed a usability trial.

The five-user performance measurements identify the executing host running the PHP development server with five workers and SQLite WAL. The server enables opcode caching with timestamp validation, matching the compiled-code caching used by production PHP-FPM. Measurements cover selected screens and a posting action, not sustained unlimited load. Repeat on the production host. Capacity evidence includes 10,000 orders, 30,000 lines and 20,000 payments; mutations reconcile after the load test.

CI runs the same headed suite on Xvfb and retains output. NFR-02/AT-45 define a provisional two-second sizing target on the actual LAN host. Local runs enforce that target. CI sets `CQMS_CAPACITY_ENFORCE_TARGET=0` because its shared runner is not the deployment host: it records all timings and warns when the target is exceeded, while still enforcing successful responses and persisted financial invariants. A green CI run does not imply its host achieved the sizing target. Production deployment, physical printer checks, LAN certificates/DNS and actual business currency/account choices belong to installation rather than this code build.
