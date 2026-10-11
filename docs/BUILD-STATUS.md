# CQMS build status

Project goal: implement the BRD/PRD and create cqms on GitHub, with headed Playwright on X Server as the primary workflow verification. Arabic-first and ease of use for staff with minimal software experience are mandatory requirements, added by the user on 11 October 2026.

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
- Source implementation and automated verification are complete. Production installation, physical printer calibration and the owner usability walkthrough remain deployment/handoff activities.
