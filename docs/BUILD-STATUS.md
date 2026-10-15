# CQMS build status

Project goal: implement the BRD/PRD and create cqms on GitHub, with headed Playwright on X Server as the primary workflow verification. Arabic-first and ease of use for staff with minimal software experience are mandatory requirements, added by the user on 11 October 2026.

## Current delivery scope — 14 October 2026

Owner-approved BRD/PRD version 1.2 replaces the service-only MVP delivery boundary. Inventory, purchasing and product sales are required before delivery. Inventory includes both retail products and materials consumed during services, as confirmed by the owner.

- Phases 1–5: established service, finance, cash and staffing implementation with recorded automated evidence.
- Phase 6: inventory, purchasing and product sales implemented locally under the baseline approved in this chat on 14 October 2026. New acceptance criteria are AT-59–AT-74. Final automated verification passed: 50 headed Playwright tests on Xvfb/X11 and 24 PHP tests with 311 assertions. Evidence: `docs/evidence/inventory-commerce-verification.json`.
- Phase 7: former Phase 6 reports, printing, visual usability, deployment and recovery. Existing work is retained; reports, prints, walkthroughs, backups and regression coverage must also include Phase 6.
- Delivery is blocked until both Phase 6 and Phase 7 are complete and accepted. Historical test results do not prove inventory, purchasing or product sales coverage.
- Next work: resolve the open two-second complete-scope capacity target, then complete owner/staff walkthrough, production installation and representative printer/production workload acceptance.

## Phase 7 implementation — 15 October 2026

- Extended role-filtered reporting with separate product/supplier cashiers, methods, drawer sessions, posted settlement records and CSV exports. Dashboard obligations are separated; report rows and stock/service selection are paginated/searchable without dropping export history or employee permissions.
- Stock, commerce balances and activity sections are included in A4 printing. Service and commerce documents share dynamic per-job A4/receipt, 58–100 mm receipt width and 0–20 mm margin controls. Browser/OS printer selection supports multiple printer models. Changes to print layout do not change organization defaults or post money.
- Restore checks recorded/inventory checksums, foreign keys and stock reconciliation, uses exclusive isolated targets, rejects symlinks and removes incomplete copies. `cqms:check` provides read-only configuration/key, migration, installation, reconciliation and recovery checks; it never certifies manual acceptance.
- Extended the synthetic five-user capacity fixture to inventory, purchasing, sales, service materials and commerce money histories. The full headed run recorded 58 passes and 3 failures: the enforced capacity target and two legacy six-chart expectations. The latter were updated for the seventh commerce chart; all 6 final focused print/chart tests passed on the final visual changes. PHP: 49 passed, 500 assertions. Pint and whitespace checks passed. The capacity target remains failed: pages 2.466–4.777 seconds, payment posting 167 ms; backend response 227–1,690 ms. No clean final full-suite baseline is claimed. Production-host sizing remains pending.
- [Final source fingerprint, per-case outcomes and scope](evidence/phase7-verification.json); [complete-scope capacity measurements](evidence/phase7-host-capacity.json). A source bundle with lockfiles, migrations, safe environment example and evidence is saved as `storage/app/private/cqms-phase7-source-20261015.tar.gz`, with a SHA-256 companion. It excludes live configuration, databases and runtime dependencies; follow OPERATIONS.md for installation.
- Owner/staff sign-off, production installation and calibration on representative installed printer types remain pending. The owner requested dynamic printer support instead of binding the system to a printer model. Phase 7 is not closed by local software verification.

## Phase 6 verification — 14 October 2026

- 50 headed Playwright cases passed on a dedicated Xvfb display with Chromium explicitly using X11; no failures, skips or flaky cases. Real file-backed SQLite operations, original service/staffing regressions, separate-process races and native Arabic purchase/sale/material workflows are included.
- 24 PHP tests passed, 311 assertions; Pint and whitespace checks passed. Independent scoped correctness review found no actionable findings.
- Arabic/English at 360/768/1440 pixels; no page overflow. Arabic A4 and receipt-sized output were rendered and visually reviewed. Automatic product totals, review/Back and retained-input failed multi-line sale recovery are verified.
- Five concurrent browsers, 10,000 orders/30,000 service lines/20,000 payments: every sampled screen met the enforced two-second target on Xvfb. New module workflows use smaller operational fixtures; repeat sizing with the actual complete-system production workload during Phase 7.
- Local database migrated after an online backup. The isolated restore regression includes new stock and product money records and verifies foreign-key/database integrity.
- Source is local/uncommitted. Current source fingerprint, per-case outcomes and the outer-session shutdown signal/follow-up successful lifecycle check are recorded in `docs/evidence/inventory-commerce-verification.json`. No production or hosted-CI verification is claimed.

## Mandatory language and usability acceptance
- Arabic is the initial/default language for login, navigation, operations, errors, reports and customer print documents. English is optional.
- Right-to-left layouts, locally hosted Arabic font, readable responsive forms, and correctly displayed amounts/references.
- Normal currency amounts and ordinary percentage inputs, with exact integer arithmetic on the server.
- Clear next steps and plain Arabic explanations for blocked actions.
- Headed Arabic end-to-end workflows and screenshots must verify the primary experience.

## Baseline
- Source: `Cyber_Queen_Management_System_BRD_PRD.md`, version 1.2 updated at the owner’s request on 14 October 2026. Version 1.1 verification below remains historical evidence for the established scope.
- Repository: https://github.com/MohamedYasser343/cqms (private).
- Existing service, finance and staffing application retained; historical results below remain scoped to their source revision.
- PHP 8.4, Composer, Node, GitHub CLI and Xvfb available.

## Work sequence
1. Laravel/Filament installation, SQLite schema, permissions, setup.
2. Transactional order, collection/refund, cash, scheduling and attendance actions.
3. Role-aware operational pages, reports, printing, recovery commands.
4. Headed Playwright flows with persisted SQLite; invariants, races and recovery tests.
5. AT-01–AT-50 evidence matrix, deployment instructions, commit and push.

## Verification rules
Do not describe the system as ready for delivery until all mandatory acceptance tests have evidence. Browser tests must use real application/database operations. Test databases are isolated from deployment data. Currency must be chosen during setup. No production default passwords.

## Phase 7 closure requirements — pending (formerly Phase 6)

Owner feedback on 11 October 2026 adds CHG-01–CHG-03 in the closed-loop BRD/PRD version 1.1: interactive visual schedules and planned/actual attendance, simpler guided workflows for staff with minimal computer experience, and operational charts. Requirements FR-15–FR-17 and acceptance tests AT-51–AT-58 are required before final Phase 7 closure and delivery; these do not block the newly inserted Phase 6.

The requirements are implemented locally: a visual shift calendar and attendance timeline, shared guided confirmation/help, and operational charts with drill-through. Automated verification passed; owner/representative-staff usability acceptance remains pending. The historical results below apply to the earlier scope.

## Current local verification — 11 October 2026
- Full headed Playwright regression on X Server (`DISPLAY=:0`): 40 passed, zero failures, skips or flaky tests, 9.7 minutes. Real persisted workflows cover AT-51–AT-58 alongside the existing suite.
- PHP: 11 passed, 240 assertions; Laravel Pint and whitespace checks passed.
- Five concurrent browser users with 10,000 orders / 30,000 lines / 20,000 payments: pages 1.273–1.744 seconds and payment posting 92 ms, meeting the enforced two-second target on this local host.
- Final print styling fix: five headed visual workflow tests passed on the final source, including the hidden-sidebar-overlay assertion. Visual review includes Arabic desktop/mobile calendars, attendance timelines, report charts and A4 print output.
- Evidence: `docs/evidence/step-workflow-verification.json`; curated screenshots/PDF alongside it. Current changes are local and uncommitted; previous GitHub/CI references below do not certify this revision.
- Every multi-step operational form now uses one task group at a time, numbered progress, Next/Back and final review. Native order/payment/account/shift tests verify validation, retained inputs, multi-service server rejection recovery and one persisted posting.
- AT-54 owner/representative inexperienced-staff walkthrough and sign-off remain required before Phase 7 closure.

## Completed verification of the earlier scope
- Arabic-first and usability criteria verified in native headed browser flows, including Arabic-digit amounts, next actions, RTL receipts and 390px self-attendance.
- Final full headed Playwright run: 32 passed, 0 skipped/flaky/failed, 7.1 minutes, DISPLAY=:0.
- PHP tests: 7 passed, 205 assertions, including exact money, DST dates, historical cutoff, backup retention, and first installation.
- Strengthened AT-44 rerun: isolated restore/login, receipt totals and cash-session/movement snapshots passed; source preserved.
- Five concurrent browser users, 10,000 orders / 30,000 lines / 20,000 payments: key pages 1.375–1.526 seconds; posting 103 ms (final capacity recheck).
- Source, lockfiles, Arabic guide, deployment/recovery runbook, acceptance matrix and curated evidence published to the private GitHub repository.
- Production deployment and physical printer setup are documented installation steps.

## Handoff
- GitHub headed CI: [run 38110360944](https://github.com/MohamedYasser343/cqms/actions/runs/38110360944), application/test revision `56f0c24`, passed.
- CI records provisional sizing results on its shared host; local capacity validation retains the two-second assertion. Hosted screens measured 1.848–2.018 seconds and posting 52 ms; the reviewer screen exceeded the provisional target by 18 ms. Results are in `docs/evidence/github-host-capacity.json`.
- Arabic screenshots and receipt PDF refreshed through three passing native browser tests.
- Local Arabic trial preview: http://127.0.0.1:8097/admin/login, isolated `storage/cqms-preview.sqlite`. Trial account: `admin@cqms.test` / `CQMS-testing-only-2026!`.
- Earlier-scope implementation and automated verification are recorded above. The version 1.1 implementation and local automated verification are complete; owner/staff usability acceptance remains pending. Phase 7 is not ready for closure. Production installation, physical printer calibration, and owner/staff walkthrough acceptance also remain outstanding.

## Shared-component refinement — 11 October 2026
- Dropdown arrows have a consistent inset with reserved text space; RTL/LTR layouts are verified at 888px and 390px.
- Help expansion keeps the icon and title in place and places the explanation beneath the heading.
- Operational field validation uses localized inline errors with accessible field references; required, email, password-length and minimum/maximum recovery are verified in Arabic.
- 11 focused headed checks passed across the component, step and visual workflow suites. An incorrect Arabic label in the new test was corrected and that test rerun successfully. Previous 40-test full regression evidence is retained for the preceding source revision.
- Results and current source fingerprint: `docs/evidence/component-ui-verification.json`. Owner/staff usability acceptance remains pending.
