# CQMS build status

Active goal: implement the BRD/PRD and create cqms on GitHub, with headed Playwright on X Server as the primary workflow verification. Arabic-first and ease of use for staff with minimal software experience are mandatory requirements, added by the user on 11 October 2026.

## Mandatory language and usability acceptance
- Arabic is the initial/default language for login, navigation, operations, errors, reports and customer print documents. English is optional.
- Right-to-left layouts, locally hosted Arabic font, readable responsive forms, and correctly displayed amounts/references.
- Normal currency amounts and ordinary percentage inputs, with exact integer arithmetic on the server.
- Clear next steps and plain Arabic explanations for blocked actions.
- Headed Arabic end-to-end workflows and screenshots must verify the primary experience.

## Baseline
- Source: `Cyber_Queen_Management_System_BRD_PRD.md`, preserved unchanged.
- Repository: https://github.com/MohamedYasser343/cqms (private).
- No existing application or relevant CQMS memory.
- PHP 8.4, Composer, Node, GitHub CLI and Xvfb available.

## Work sequence
1. Laravel/Filament installation, SQLite schema, permissions, setup.
2. Transactional order, collection/refund, cash, scheduling and attendance actions.
3. Role-aware operational pages, reports, printing, recovery commands.
4. Headed Playwright flows with persisted SQLite; invariants, races and recovery tests.
5. AT-01–AT-50 evidence matrix, deployment instructions, commit and push.

## Verification rules
Do not describe the MVP as complete until all mandatory acceptance tests have evidence. Browser tests must use real application/database operations. Test databases are isolated from deployment data. Currency must be chosen during setup. No production default passwords.

## Completed verification
- Arabic-first and usability criteria verified in native headed browser flows, including Arabic-digit amounts, next actions, RTL receipts and 390px self-attendance.
- Final full headed Playwright run: 31 passed, 0 skipped/flaky/failed, 6.9 minutes, DISPLAY=:0.
- PHP tests: 7 passed, 204 assertions, including exact money, DST dates, historical cutoff, backup retention, and first installation.
- Strengthened AT-44 rerun: isolated restore/login, receipt totals and cash-session/movement snapshots passed; source preserved.
- Five concurrent browser users, 10,000 orders / 30,000 lines / 20,000 payments: key pages 1.477–1.598 seconds; posting 89 ms.
- Source, lockfiles, Arabic guide, deployment/recovery runbook, acceptance matrix and curated evidence ready for GitHub publication.
- Production deployment and physical printer setup are documented installation steps.
