# CSC411 verification and validation

The system under test is CQMS on the coursework branch, based on 0871ea7. Its repeatable environment is PHP 8.4, Laravel 13, SQLite and Chromium. The functional command is `bash scripts/csc411/test-functional.sh`. See the [README](../README.md) for prerequisites and the guarded reset. Test fixture data is isolated from normal application records. [Execution artifacts](evidence/csc411/README.md) index the saved runs.

## Scope, requirements and responsibilities

| ID | Expected capability | Component or module |
| --- | --- | --- |
| R01 | Only active catalog services can be added; issued quotes preserve the original snapshot | Catalog |
| R02 | Save an order and its selected lines without duplicate posting | Orders |
| R03 | Assigned staff can start and complete permitted work; restricted transitions are rejected | Orders and work |
| R04 | Validate allocations and amounts, record each payment once, and disclose the maximum when payment exceeds the balance | Payment ledger |
| R05 | Post cash against the cashier's open drawer and reconcile each movement | Cash drawer |

Catalog → service ID and price → Orders/Work → issued line and amount due → Ledger → cash allocation and session → Cash Drawer. The modules share SQLite tables, with transactional writes for financial changes. The presentation contains the architecture diagram.

Objective: evaluate scoped cashier workflows, including successful and rejected operations. Exclusions: production-host sizing, real gateway processing, and physical peripherals. Entry: agreed requirements, reproducible checkout and fixture reset, dependencies installed. Exit: required suites, evidence and traceability, high-risk defect confirmation, measured performance gates and stakeholder sign-off. Sequence: scope and review, design, baseline, remediate, regress, report. The confirmed split is Mohamed Yasser for implementation and Feature testing, and Mai Emad for browser E2E and automation.

## Risk register

| Risk | Likelihood | Impact | Priority | Response |
| --- | --- | --- | --- | --- |
| Stale service quote | Medium | High | P1 | Update catalog after issue and verify snapshot |
| Retired service selectable | Medium | Medium | P2 | Attempt to add it after deactivation |
| Duplicate order | High | High | P1 | Replay key and compare order IDs |
| Overpayment | Medium | High | P1 | Pay exactly due and one minor unit above |
| Duplicate payment | High | High | P1 | Replay matching request and count receipts |
| Partial financial write | Medium | High | P1 | Fail checkout and inspect transactional result |
| Cash without drawer | Medium | High | P1 | Reject direct cash without a session |
| Wrong drawer ownership | Low | High | P1 | Assert cashier/session association |
| Invalid work transition | Medium | Medium | P2 | Try a blocked start and a terminal cancellation |
| High peak latency | Medium | High | P1 | Run repeated authenticated load levels |

## Static review

| Location | Finding | Proposed resolution |
| --- | --- | --- |
| BRD rule 13 | “Repeat submission” does not state what happens if the payload changes under the same key | Specify matching request returns original and conflicting request rejects |
| BRD rule 14 | “Where available” makes the noncash-reference rule difficult to test | Specify which methods require a reference and its validation |
| BRD rule 14 / daily checkout | Existing-session rule does not explicitly describe the one-save drawer opening path | Document that the guarded checkout can open the session atomically |

Static analysis: PHP parser syntax check of 54 application files on baseline 0871ea7. PHPStan 2.4.0 level 0 checks Money, SaleDiscount, DailyOperations and Operations. The PHPStan step is required in [CI](../.github/workflows/verify.yml). Scope is deliberately limited to the business logic selected here.

## Black-box cases

All BVA values below are minor currency units, with a valid authenticated cashier and all independent conditions satisfied.

| ID | Requirement | Technique and input | Expected and executed outcome |
| --- | --- | --- | --- |
| BVA-P01–P06 | R04 | Amount at due 1,000: 0, 1, 2, 999, 1,000, 1,001 | Reject, accept, accept, accept, accept, reject. Each rejection leaves zero payment rows in its fixture. |
| BVA-F01–F06 | R05 | Float: −1, 0, 1, 99,999,999,999, 100,000,000,000, 100,000,000,001 | Reject, accept, accept, accept, accept, reject. Each rejection leaves zero session rows. |

The samples represent the below, within and above partitions for amount and float, using adjacent units to detect inclusive-limit mistakes. Payment limit equals the due on a positive-balance issued order. The float upper limit is the documented implementation limit. Automated cases are in [OverpaymentFeedbackTest.php](../tests/Feature/OverpaymentFeedbackTest.php), with results in component-boundaries.log.

| Decision | Valid amount? | Cash? | Own session? | Expected |
| --- | --- | --- | --- | --- |
| D1 | No | Any | Any | Reject without collection |
| D2 | Yes | Yes | Yes | Post with cash movement |
| D3 | Yes | Yes | No | Reject direct collection |
| D4 | Yes | No | Any | Post without cash movement |

The table assumes an issued flexible order and valid reference/tender when applicable. Inactive methods, after-payment policies and inline opening have separate conditions. Trace D1 to AT-12 and BVA-P, D2 to the daily cashier flow, D3/D4 to AT-16.

| State case | Event | Outcome | Existing evidence |
| --- | --- | --- | --- |
| ST1 | Start pending after required payment | In progress | AT-07/09 |
| ST2 | Start pending while required payment is missing | Reject | AT-07/09 |
| ST3 | Complete authorized in-progress work | Completed | AT-08 and AT-23 |
| ST4 | Cancel eligible pending work | Canceled | AT-19–23 |
| ST5 | Cancel completed work | Reject | AT-19–23 |

The manager override and finished-on-entry shortcut are separate paths, exercised by AT-10 and the daily workflow. In-progress cancellation requires a guarded path and remains outside this selected state matrix.

## Evidence by test level

- **18 component cases** in [CourseworkComponentTest.php](../tests/Unit/CourseworkComponentTest.php) for the public money parser and discount calculator. Component cases exercise pure calculations or validation with framework bootstrap and no persisted fixtures.
- **15 coursework Laravel integration cases** in [OverpaymentFeedbackTest.php](../tests/Feature/OverpaymentFeedbackTest.php): 3 feedback cases plus 12 parameterized boundary cases. Further existing checks cover transaction rollback and replay in [DailyWorkflowTest.php](../tests/Feature/DailyWorkflowTest.php).
- **5 system exemplars** in [daily-workflow.spec.js](../tests/e2e/daily-workflow.spec.js): completed cash service, partial payment and finish, catalog cards and totals, English/Arabic service and payment interactions, and service choices on compact layouts.
- **At least 3 acceptance exemplars** in [acceptance.spec.js](../tests/e2e/acceptance.spec.js): AT-03/04, AT-07–10 and AT-11/12/14. These are three automated Playwright cases, each grouping multiple acceptance requirements. AT-16 covers R05 independently.
- **3 executable Given–When–Then scenarios** in [coursework-bdd.spec.js](../tests/e2e/coursework-bdd.spec.js), mapped to [ATDD-01–03](CSC411-ATDD.md).

| Requirement | Tests and methods | Result evidence | Defect reference |
| --- | --- | --- | --- |
| R01 | AT-03/04, catalog and historical snapshot | acceptance.spec.js results | — |
| R02 | Daily cashier system case and Feature replay | browser and feature results | — |
| R03 | ST1–ST5 and completed counter service | browser results | — |
| R04 | D1–D4, BVA-P, AT-11/12/14, ATDD-01–03 | feature and BDD results | DEF-02 |
| R05 | BVA-F, AT-16 and cash-session Feature replay | browser and feature results | — |

## White-box coverage

The two targets are Money::parse and SaleDiscount::calculate. Initial tests are DomainIntegrityTest and SaleDiscountTest. The final run adds CourseworkComponentTest (18 cases); both runs use the same application code, PHP 8.4, Xdebug 3.5.3 and the same source filter. Raw reports record executable source lines and branch coverage.

| Function | Executable lines before → after | Branches before → after |
| --- | --- | --- |
| Money::parse | 8/9 → 9/9 | 12/16 → 14/16 |
| SaleDiscount::calculate | 28/28 → 28/28 | 23/24 → 24/24 |

New cases target currency limits, precision, zero subtotal and invalid discount values. The two unhit Money::parse branches remain visible in the Xdebug branch view on lines 11 and 13. The explicit report scope is these two functions, and these coverage numbers alone do not establish correctness.

## Defects and regression

| ID | Severity/status | Reproduction, expected and actual | Root cause and confirmation |
| --- | --- | --- | --- |
| DEF-01 | Medium, historical test defect, fixed | In prior hosted CI open the redesigned print view. Existing specs expected a removed A4/receipt toggle and failed. | Selector and width assertions had drifted. d82496a changed the test interaction; CI 47791588998 passed. |
| DEF-02 | Medium, R04 usability gap, fixed | In local fixtures, pay more than the due through either payment flow. Expect the allowed maximum; the original response rejected without that amount. | Both guards emitted only generic feedback. Three red/green pairs and the confirmation/BDD runs show the amount, localized copy and unchanged ledger behavior. A separate CI branch restores the original generic message to verify the failure gate. |

The local coursework regression passed 167 PHPUnit tests and 24 headed browser scenarios. PHPUnit includes integration and boundary tests. Playwright covers acceptance, workflows and the three new BDD cases. The intentionally failing branch is independent of the coursework baseline. [The TDD replay branch](https://github.com/MohamedYasser343/cqms/commits/coursework/csc411-tdd-replay/) repeats the three red–green–refactor cycles from the ATDD commit and reaches the same application code.

## Individual reflections

Drafts based on the confirmed contributions: [Mohamed Yasser](CSC411-Reflection-Mohamed.md) and [Mai Emad](CSC411-Reflection-Mai.md). Each member should verify the first-person challenge and lesson before submission.


## Performance outcome and interpretation

Locust 2.48.0 ran three 12-second trials per level after a separate warm-up. The same five-worker PHP server and seeded SQLite data were used for all runs. The dataset included 10,000 orders, 30,000 service lines and 20,000 reconciled payments, plus the existing synthetic commerce fixture. The request mix was authenticated reads against Orders and Today. The figures use the median of each trial's p95 and throughput, with worst trial p95 and total requests also reported.

| Users | Median p95 | Worst trial p95 | Median requests/s | Requests | Error rate |
| --- | --- | --- | --- | --- | --- |
| 1 | 64 ms | 76 ms | 4.04 | 143 | 0.00% |
| 5 | 70 ms | 72 ms | 20.27 | 727 | 0.00% |
| 10 | 92 ms | 93 ms | 40.52 | 1,434 | 0.00% |

All repeats met the pre-established limits of p95 ≤ 2,000 ms and errors below 1%. The chart is in the presentation. This benchmark does not cover write contention, assets, browser rendering, or production response time. The existing AT-45 benchmark is a different workload with its own limits. On hosted CI it reached 3.289 s, while the 2-second target was advisory. The full hosted Playwright suite still completed with 97 passing cases under that configuration.

## Completion and retrospective

Go for a classroom demonstration of the scoped workflows in isolated fixtures. Production release requires intended-host measurements, role-owner walkthrough and production data validation. The strongest evidence was checking the transaction at the browser, API and ledger layers. Keep local fixture reset and synthetic datasets explicit, and measure a longer profile with writes if production is the next milestone.
