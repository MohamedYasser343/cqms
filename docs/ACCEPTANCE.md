# Acceptance evidence

The BRD/PRD acceptance identifiers are retained. Browser test groups live in `tests/e2e/*.spec.js`; supporting exact-arithmetic/time/recovery assertions are in `tests/Feature/`. Each browser flow uses real application writes and a persisted isolated SQLite database. “Native” actions use rendered forms; invariant/denial checks use authenticated browser requests to the same routes; race checks use separate PHP processes. No business endpoint is mocked.

Final execution summary and representative screenshots are under `docs/evidence/`. The locally generated detailed HTML report, JSON and failure traces are in ignored `playwright-report/` and `test-results/`. These contain testing fixtures, not business data.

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

| Additional criterion | Evidence |
| --- | --- |
| AR-01 / AR-02 | Default Arabic login; RTL navigation/operations; Arabic customer/service; local font and local avatar; optional English tests; Arabic receipts. |
| UX-01 / UX-02 / UX-03 | Native customer intake, normal Arabic-digit amount input, 30% deposit, exact cash change, next-action guidance, staff fulfillment and final closure. |
| UX-04 | Headed Arabic desktop and 390px mobile self-attendance; no whole-page horizontal overflow. |
| Safe installation | Explicit administrator/currency; no default production account; repeated install denied. |
| Backup retention | Latest daily/weekly buckets, last verified snapshot preserved, live database untouched. |
| Read-only reviewer | Arabic search/order/print permitted; mutation rejected; no mutation forms rendered. |

## Practical limits

The browser/PDF layout and repeatable receipt identity were validated. No physical thermal printer was available; paper feed, margins and printer-driver failure recovery remain installation checks. Generated screenshots verify the implemented workflow; they are not a claim that the business owner has personally completed a usability trial.

The five-user performance measurements identify the executing host running the PHP development server with five workers and SQLite WAL. The server enables opcode caching with timestamp validation, matching the compiled-code caching used by production PHP-FPM. Measurements cover selected screens and a posting action, not sustained unlimited load. Repeat on the production host. Capacity evidence includes 10,000 orders, 30,000 lines and 20,000 payments; mutations reconcile after the load test.

CI runs the same headed suite on Xvfb and retains output. NFR-02/AT-45 define a provisional two-second sizing target on the actual LAN host. Local runs enforce that target. CI sets `CQMS_CAPACITY_ENFORCE_TARGET=0` because its shared runner is not the deployment host: it records all timings and warns when the target is exceeded, while still enforcing successful responses and persisted financial invariants. A green CI run does not imply its host achieved the sizing target. Production deployment, physical printer checks, LAN certificates/DNS and actual business currency/account choices belong to installation rather than this code build.
