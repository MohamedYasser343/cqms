# CSC411 execution artifacts

- [Functional run](phpunit-final.log), [JUnit results](phpunit-final.xml), [component and boundary check](component-boundaries.log), and [BDD result](bdd.log).
- [Local headed regression](regression.log) passed 24 cases across acceptance, daily workflow and coursework BDD with no retries, skips or failures.
- [PHPStan](phpstan.log) covers four scoped files. The previous system-wide PHP syntax check is linked in the submission guide.
- [Original syntax check](php-syntax-baseline.log). [Initial coverage](coverage/before/summary.txt) and [final coverage](coverage/after/summary.txt). Each folder also includes the report XML for Money and SaleDiscount and the invocation result.
- [TDD chronology](tdd-git.log). The original red and green logs and the shared refactor confirmation sit in this directory. The [auditable replay chronology](tdd-replay-git.log) repeats each failure, fix and refactor from the ATDD baseline. Its final application code matches the coursework implementation.
- [Repeated Locust measurements](performance/runs.csv), including nine raw aggregate/per-route CSV pairs, dataset description and tool version.
- [Controlled CI failure](https://github.com/MohamedYasser343/cqms/actions/runs/50608530107) with the [failing step log](ci-controlled-failure.log). The runner passed PHPStan, failed PHPUnit on the intended assertion and skipped Playwright.
- [Coursework CI run](https://github.com/MohamedYasser343/cqms/actions/runs/50608711107) for the passing code revision, with logs and evidence artifacts attached by the workflow.
- The full Playwright result was **97 passed, zero failed, skipped or flaky**. See the [parsed hosted artifact counts](ci-playwright-stats.json). The [separate hosted capacity sample](ci-host-capacity.json) exceeded its advisory 2-second limit (maximum 3.289 s); that limit was not enforced on the shared CI runner.
