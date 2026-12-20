# Individual reflection draft — Mai Emad

**Contribution.** I worked on end-to-end and automated testing for CQMS. The browser tests exercise the cashier workflow in a repeatable environment: start from a known fixture, sign in, create the order, collect payment and inspect what the application shows after saving. This complements the backend tests by exercising the controls and steps a cashier actually uses.

**Example to discuss.** The daily workflow test opens a cashier browser context, selects a service and drawer, enters the opening float and saves a finished order. It checks that the order page shows a zero balance. Database checks provide a second point of evidence for completed work, one payment and one drawer movement. The automation includes acceptance cases for cash-session behavior, payment limits and retry behavior, as well as executable Given–When–Then cases.

**Technical challenge and lesson demonstrated by the work.** Browser results depend on consistent starting data and clear user-facing assertions. The fixture reset removes data coupling between scenarios. Pairing a visible success condition with a business-state check makes it possible to distinguish a successful interaction from a correctly persisted transaction. The automated CI stages give the team a repeatable way to run checks on a new revision.

**Evidence to open during the discussion.** [Cashier browser workflow](../tests/e2e/daily-workflow.spec.js), [acceptance cases](../tests/e2e/acceptance.spec.js), [executable BDD](../tests/e2e/coursework-bdd.spec.js) and [automation configuration](../.github/workflows/verify.yml).

This draft uses the confirmed E2E and automation contribution. Review the challenge and lesson wording against your personal experience before submission.
