# Cyber Queen Management System — Closed-Loop BRD and PRD

**Document ID:** CQMS-BRD-PRD-001  
**Version:** 1.0 — self-contained implementation baseline  
**Prepared:** 10 October 2026  
**Audience:** Business owner, implementer, reviewer, and Codex  
**Deployment:** One local host computer serving authorized browsers on the local network

## 0. Document authority and how Codex should use it

This document consolidates the recoverable decisions from the ChatGPT conversation **“System Insights Writeup”**, conversation ID `6aca5177-8a80-83e9-97a1-e347a690dddb`, and the current request. The retrieved user messages contain the decisions below, but the previous assistant BRD/PRD responses are exposed only as content-reference placeholders. Therefore this is a complete reconstructed specification, not a verbatim export of inaccessible responses.

### 0.1 Confirmed decisions

- The system is Cyber Queen Management System (CQMS).
- Use a single, lightweight Laravel Filament application, easy to deploy on a modest host computer.
- Use SQLite and a local-network architecture, as required in the current request.
- Services are dynamic: authorized users can add further services without code changes.
- Service payment is flexible: full before, full after, or deposit/partial before with the remainder later.
- Keep cashier cash sessions separate from employee work shifts and attendance.
- Provide employee schedules; employees can work beyond their scheduled shifts.
- Employees clock themselves in and out.
- Printing is required; the earlier decision says **“both”**, without exposing the options to which it referred.
- Deliver complete business rules, workflows, roles, data model, edge cases, implementation plan, and traceable MVP acceptance tests.

### 0.2 Explicit implementation defaults

The detailed rules below resolve gaps so Codex can implement a consistent MVP. They are **specified defaults**, not claims about the unavailable earlier writeup. Use them unless the owner supplies a replacement decision.

| Topic | Implementation baseline |
| --- | --- |
| Business scope | Customer service orders and their fulfillment, collections, refunds, cash reconciliation, scheduling, attendance, and operational reports. No assumption about the particular service industry. |
| Printing interpretation | Provide both receipt-sized and A4 printable layouts, covering customer receipts/order summaries and internal work orders/reports. This is a provisional interpretation of “both”; keep layouts configurable. |
| Currency/timezone | One configurable currency, integer minor-unit amounts, and one configured business timezone. Initial timezone: `Africa/Cairo`; owner must select currency during setup. |
| Customers | Named customers are required for any order with a deposit, deferred balance, or refund. Anonymous walk-ins are permitted only through an immediate checkout that issues and fully pays the order atomically. |
| Cash drawers | One physical drawer by default; optionally configure more. One open cash session per drawer and per cashier. |
| Payments | Cash and manually recorded noncash methods, such as card or bank transfer; no payment gateway in MVP. |
| Credit balances | Do not accept payments beyond the current order balance. No customer wallet or transferable credit in MVP. |
| Pricing | Fixed service price with authorized order-level price adjustments; no tax engine, packages, subscriptions, commission, or stock costing in MVP. |
| Deposit policy | Store a service's default policy, but explicitly select the actual policy for each order. No automatic deposit forfeiture. |
| Scheduling | Weekly view built from optional shift templates and individually dated assignments, including split shifts and overnight shifts. |
| Attendance | Self clock-in/out using each employee's authenticated account. Overtime/late arrival are reported for review, not automatically paid or deducted. |
| Service delivery | Orders may contain multiple service lines, each with its own status and optional assigned employee. No appointment calendar or capacity reservation in MVP. |

Treat this document as the build specification. Implement confirmed decisions and specified defaults; do not silently introduce business policies or additional modules. Record any necessary deviation in a decision log and identify affected requirement/test IDs. Routine technical choices can be made autonomously. If a business decision cannot be resolved from this baseline, present a concrete proposal with its impact before implementing the dependent behavior.

The application is an operational system, not a statutory accounting, tax, or payroll system. Distinguish service value, cash collected, and customer balances throughout the UI and reports.

## 1. Business Requirements Document (BRD)

### 1.1 Business problem

Cyber Queen needs a compact system that connects customer requests, work performed, money received, remaining balances, cashier responsibility, employee schedules, and actual attendance. Separate records or spreadsheets leave gaps: a service may be completed without a collection trail, a deposit may be confused with full payment, drawer cash may be attributed to the wrong cashier, and scheduled hours may be mistaken for actual hours.

### 1.2 Business objectives

1. Trace every service order from creation through fulfillment, collection, and final closure.
2. Show exactly what each customer owes, how much was collected, and which service lines each collection funded.
3. Reconcile cash by drawer and cashier session independently of employee attendance.
4. Let the business change its service catalog without development work.
5. Plan weekly employee work and record actual attendance, including work beyond a schedule.
6. Provide understandable operational reports, printable documents, and an auditable correction history.
7. Run reliably on one modest computer without mandatory internet access or heavyweight infrastructure.

### 1.3 Closed-loop definition

An order is closed only when its service lines have final outcomes, its amount due is zero, all required refunds have been disbursed, and its payment/adjustment trail balances. Its cash movements remain attributable to the sessions in which they actually occurred, even when those sessions differ from the session that received a deposit.

An open cash session is closed by counting physical cash, comparing it with expected cash, recording the variance and explanation, and submitting an immutable reconciliation.

An attendance interval is closed by recording clock-out or a manager-approved correction. Schedules remain planned records; they are never rewritten to match actual hours.

Closure never deletes history. Reprints, refunds, corrections, cancellations, and later reopening remain traceable.

### 1.4 MVP scope

| Requirement | Business capability | Success condition |
| --- | --- | --- |
| BR-01 | Identity and permissions | Every action is attributable to an authorized account. |
| BR-02 | Dynamic service catalog | Add, edit, or retire services through the application. |
| BR-03 | Customer orders | Capture customers, service lines, quoted prices, delivery status, and balances. |
| BR-04 | Flexible collections | Accept before/after/deposit/partial collections against explicit policies. |
| BR-05 | Allocation and settlement | Trace every payment/refund to service lines and settle without unexplained residuals. |
| BR-06 | Separate cash sessions | Reconcile opening float, cash movements, counts, and variance per cashier/drawer session. |
| BR-07 | Weekly schedules | Plan recurring patterns and dated exceptions without changing actual attendance. |
| BR-08 | Self attendance | Employees record actual work independently of scheduled hours and cashier sessions. |
| BR-09 | Corrections and audit | Preserve original records and reasons for financial/attendance changes. |
| BR-10 | Printing and visibility | Print documents and view reconciled operational reports. |
| BR-11 | Lightweight deployment | Operate on a local host with browsers, SQLite, and no compulsory cloud service. |
| BR-12 | Recovery and verification | Restore backups and demonstrate the traceable acceptance tests. |

### 1.5 Out of scope for MVP

Online booking, appointment capacity, customer mobile apps, public internet access, inventory/purchasing, equipment tracking, subscriptions/packages, loyalty wallets, automatic payment processing, full general ledger, statutory tax calculation, payroll, commissions, biometric devices, geolocation enforcement, messaging integrations, multiple branches, and offline browser synchronization.

Do not add any of these merely because the framework supports them. The database should allow future expansion without requiring their implementation now.

### 1.6 Roles and accountability

A person can have multiple roles; permission checks use the union of explicitly granted permissions. A role must not grant access to another employee's credentials.

| Role | Responsibilities and permitted actions | Restrictions |
| --- | --- | --- |
| Owner/Administrator | Initial setup; users/roles; settings; service catalog; all reports; backups/restores; all manager actions. | Financial history remains protected from deletion even for administrators. |
| Manager | Catalog maintenance; employee schedules; service assignments; approved price changes; policy exceptions; order cancellation; refunds; cash variance review; attendance corrections; reports. | Cannot silently rewrite settled financial records or modify administrator security settings without permission. |
| Cashier | Customer/order entry; payment collection; opening/closing own cash session; receipts; balance lookup; permitted refund disbursement after approval. | Cannot approve their own requested refunds/financial overrides unless separately authorized as manager. Cannot edit closed sessions. |
| Service Employee | View assigned work; start/complete assigned services; self clock-in/out; view own schedule and attendance; request corrections. | No collection/refund/cash drawer actions without a cashier role. No access to coworkers' private attendance or financial reports. |
| Read-only Reviewer | View expressly permitted orders, reports, and audit records. | No mutation, including status changes or printing that records a financial event. |

Managers may perform an absent employee's work update or close an abandoned cashier session only through an explicit override with reason. Manager attendance corrections are approvals, not employee clock events.

### 1.7 Business measures

Track open service orders, completed but unpaid orders, overdue balances, deposits collected, outstanding refund obligations, cash variance, unresolved attendance exceptions, planned versus actual hours, and backup freshness. No numeric business targets were supplied; do not invent them as contractual acceptance thresholds.

## 2. Product Requirements Document (PRD)

### 2.1 User experience

Use one Filament application with role-appropriate navigation. Prioritize simple actions: **New Order**, **Receive Payment**, **My Work**, **Open Cash Session**, **Close Cash Session**, **Weekly Schedule**, and **Clock In / Clock Out**.

Dashboards must separate **service value**, **money collected**, **balance due**, and **cash expected**. Show service status and payment status separately. Do not expose framework terminology in business screens. Show amounts in the configured currency and timestamps in the business timezone.

### 2.2 Functional requirement catalog

| ID | Functional requirement | BR mapping |
| --- | --- | --- |
| FR-01 | Authentication, active users, authorization on every server-side action, and own-record restrictions. | BR-01 |
| FR-02 | Maintain service names/codes, categories, prices, durations, active status, and payment-policy defaults. | BR-02 |
| FR-03 | Maintain customers; create draft orders and immutable issued price/service snapshots. | BR-03 |
| FR-04 | Assign and transition service lines; derive aggregate delivery status. | BR-03 |
| FR-05 | Select and enforce before/after/deposit/flexible payment rules, including recorded overrides. | BR-04 |
| FR-06 | Post multiple payments and explicit service-line allocations with concurrency/idempotency protection. | BR-04, BR-05 |
| FR-07 | Approve/post credit adjustments, cancellations, and linked refunds; close/reopen orders safely. | BR-05, BR-09 |
| FR-08 | Open/close sessions, post cash in/out, reconcile counts, and review variances. | BR-06 |
| FR-09 | Configure shift templates and dated weekly employee schedules, including exceptions and overlaps. | BR-07 |
| FR-10 | Self clock-in/out; detect exceptions; request and approve attendance corrections. | BR-08, BR-09 |
| FR-11 | Generate print layouts, operational dashboards, and exports tied to ledger totals. | BR-10 |
| FR-12 | Append audit events; protect historical records; require reasons for sensitive actions. | BR-01, BR-09 |
| FR-13 | Provide modest single-host deployment, local access controls, and bounded SQLite transactions. | BR-11 |
| FR-14 | Perform consistent backups, restore verification, and acceptance-test evidence capture. | BR-12 |

### 2.3 Core concepts

- **Service catalog item:** A configurable reusable service definition, not an order's historical description.
- **Order:** A customer's request containing one or more service lines and a selected payment policy.
- **Service line:** One unit of requested work with a quoted price, assignment, and delivery state. For MVP, separate units are separate lines; default quantity is one.
- **Payment:** An immutable successful receipt of money. A promised or failed collection is not a payment.
- **Allocation:** The portion of a payment applied to a specific service line in its order.
- **Deposit:** Money allocated before delivery. It reduces balance due and is not a second charge or separate product.
- **Credit adjustment:** An authorized reduction in a service line's collectible amount, retaining original price and reason.
- **Refund:** Actual money returned against earlier payments/allocations. Approval alone does not mean the refund was paid.
- **Cash session:** A cashier's period of responsibility for a physical drawer, beginning with an opening count and ending with a reconciliation.
- **Shift template:** A reusable planned timing pattern.
- **Schedule entry:** An employee's dated planned interval, possibly created from a template.
- **Attendance interval:** Actual clock-in/out interval. It is independent of the schedule and of cash sessions.

## 3. Detailed business rules and invariants

### 3.1 Identity, time, and records

**RULE-01 — Authentication.** No shared employee accounts. Users and employees are related but separate records. A user with attendance permissions must be linked to exactly one active employee. Deactivation prevents new login/actions but retains historical relationships.

**RULE-02 — Time.** Store timestamps in UTC; display in the configured business timezone. Use server time for self clock events and money posting. Store explicit start/end timestamps for schedules, including overnight work. Local calendar filters use timezone-aware UTC boundaries. Business date is the local date of posting; attendance date is the local date of clock-in. Currency precision is set before the first financial posting and cannot change while historical records use it.

**RULE-03 — Historical protection.** Posted financial records cannot be edited/deleted. Issued order snapshots, closed-session reconciliations, and attendance corrections retain original values. Drafts may be edited; issued corrections use explicit append-only records or audited nonfinancial changes. Stable human-readable reference numbers are unique and never reused; gaps are acceptable.

### 3.2 Dynamic services and order pricing

**RULE-04 — Catalog.** Authorized users may add any number of services. Require unique service code, name, active flag, nonnegative default price, optional category/duration, and default payment policy. Deactivate instead of deleting referenced services. Deactivation prevents new selection but does not prevent completion/refund of an existing order.

**RULE-05 — Snapshots.** An issued service line preserves service code/name, quoted amount, selected defaults, and optional duration at issuance. Later catalog edits do not alter existing orders or reports. Each line represents one work unit; multiple copies support repeated services.

**RULE-06 — Prices and adjustments.** Draft price changes are permitted only by an authorized role, with a reason when overriding the catalog. After issuance, reductions use approved credit adjustments. No negative line totals and no automatic rewriting of payments. Post-issuance increases require an additional issued service line accepted by the customer and approved by a manager; increase the order's issuance revision. Zero-value service lines are allowed with a recorded reason and need no payment. No hidden fee or tax is inferred.

**RULE-07 — Customer linkage.** Require a named customer with at least one usable contact method for deposits or deferred balances. Collect only needed contact details. An anonymous walk-in cannot issue under an after/deposit policy. For an anonymous immediate checkout, issue and collect the full amount in one transaction; if collection fails, leave only an unissued draft. Otherwise require a named customer before issuance. Do not merge customers or move payments between orders in MVP.

### 3.3 Flexible payment policy

**RULE-08 — Order policy.** At issuance store one actual policy: `before`, `after`, `deposit`, or `flexible`. Copy a default only when applicable; mixed service defaults require explicit order selection. Preserve the selected policy even if catalog defaults later change. An issued policy change requires manager authorization, a reason, and audit history.

| Policy | When collections are allowed | Service start gate |
| --- | --- | --- |
| Before | Collect full amount before starting. More than one receipt may achieve that amount. | Current order balance must be zero. |
| After | Collect after requested work completes; early collection requires an approved policy change. | No financial start gate; named customer required. |
| Deposit | Collect in parts before and after; enforce the chosen minimum deposit. | Net retained payment across the order must meet the stored deposit threshold. |
| Flexible | Collect at any stage in one or more payments. | No financial start gate; named customer required when balance may remain after delivery. |

For `after`, a partial early completion does not permit a collection while any noncanceled requested line remains uncompleted; use a documented policy change when early collection is required. Refunds are permitted regardless of collection timing.

**RULE-09 — Deposit threshold.** At issuance choose fixed amount or percentage, stored together with the computed required amount. Store percentage values as integer basis points (10,000 = 100%). Percentage calculation uses integer arithmetic and rounds upward to the next minor unit: `(charge_minor * basis_points + 9_999) // 10_000`. Threshold cannot exceed issued order value. Credit adjustments may reduce the effective threshold to the lower of the stored threshold and current charge; additions require explicit threshold confirmation in the issuance revision. Deposit start eligibility is evaluated across the order, not separately for each line. Display allocations per line regardless. Managers can override a start gate with reason; employees cannot.

**RULE-10 — Completion and settlement are separate.** Work may finish with a balance due. Delivery completion does not synthesize a payment or close the order. A before/deposit gate is checked when starting each new line; a subsequent refund does not reverse already completed work, but it affects future starts and settlement. No automatic credit limit, overdue penalty, or forfeiture.

### 3.4 Payments, allocations, and balance equations

**RULE-11 — Amounts.** Persist money as signed or unsigned integer minor units appropriate to each record; never use binary floating point for financial calculation. Posted payment/refund amounts must be strictly positive. Use integers for comparison and sum validation. A payment must not exceed the current amount due; tendered cash can exceed it only when change is recorded.

**RULE-12 — Allocation.** Each posted payment belongs to one order. Its allocations must belong to that order's noncanceled lines and sum exactly to the payment amount. Allocation to a line cannot exceed its positive remaining balance. Offer automatic allocation in stable line order, preview it, and allow authorized edits before posting. Every retained cent/minor unit is allocated; no unallocated wallet balances.

For a service line `i`:

```text
original_i       = issued quoted amount
credits_i        = sum of posted credit adjustments
charge_i         = original_i - credits_i                     (>= 0)
receipts_i       = sum of posted payment allocations
refunds_i        = sum of posted refund allocations
retained_i       = receipts_i - refunds_i                     (>= 0)
signed_balance_i = charge_i - retained_i
amount_due_i     = max(signed_balance_i, 0)
refund_due_i     = max(-signed_balance_i, 0)
```

For an order, sum each metric over its lines. Display **amount due** and **refund due** separately; do not let an overpaid line silently offset an unpaid line. With no pending refund, `retained + amount_due = charge`. During cancellation/credit adjustment, `retained + amount_due - refund_due = charge`. Refund completion removes the excess retained amount.

**RULE-13 — Atomic posting and duplicates.** Payment plus allocations plus cash movement plus audit event commit together or not at all. Re-read current balances inside the posting transaction. Require a unique idempotency key; repeat submission returns the existing receipt. Competing collections cannot overpay a line/order. A generic server error or browser timeout must not create a duplicate on retry.

**RULE-14 — Methods and evidence.** One payment has one method; split tender means separate payments. For cash, require the collecting cashier's open session and store tender/change. `cash retained = tendered - change = payment amount`. For manually recorded noncash, require method and reference where available; distinguish manual recording from gateway verification. Never store card numbers, CVV, or online banking credentials. Noncash payments need not have a cash session and do not affect expected drawer cash.

**RULE-15 — Reallocation.** MVP does not reassign posted allocations. Before posting, the cashier may choose allocations. Correct a posted allocation through an approved actual refund (or externally verified noncash reversal) followed by a genuine replacement collection with linked references. Do not fabricate money movement to fix a label. If money will remain with the business and only attribution is wrong, record a manager correction note; purely administrative reallocation is outside this MVP and requires an explicit extension design rather than editing history.

### 3.5 Cancellation, refunds, and closure

**RULE-16 — Cancellation.** Drafts may be abandoned without ledger activity. An issued line may be canceled only if work has not completed; in-progress cancellation requires manager approval and a reason. Post a credit adjustment for the entire remaining charge, set delivery state to canceled, and calculate any refund due. Do this atomically. Never delete payments or retain a deposit automatically. Completed work may receive an approved price credit/refund but retains its completed delivery state.

**RULE-17 — Refunds.** Manager approves amount, reason, original payment(s), allocation(s), and method. Only approval is editable before posting. Disbursement posts immutable linked refund records. Total refunds against an original allocation cannot exceed that allocation; line refunds cannot exceed refundable retained amounts. For normal service refunds, limit disbursement to approved credit/cancellation amounts that create refund due. Exception: an approved erroneous-payment correction may return/reverse the original received funds without a service credit; this increases the line amount due again. Record the request purpose as `service_refund` or `payment_error_return` and enforce the appropriate cap for that purpose. A payment-error return is not permitted where money will merely remain with the business; record a correction note instead. Cash disbursement requires the acting cashier's currently open cash session, which may differ from the original collection session. Noncash refunds record external evidence and no cash movement. Pending approvals/reservations reduce the amount available for another approval; failed/canceled requests release reservations. An approval cannot be disbursed twice.

**RULE-18 — Error correction.** An incorrectly posted receipt follows a manager-approved correction workflow: record the erroneous payment reference, return the affected funds or record a verified external noncash reversal under the payment-error-return exception, then post a replacement only if money is genuinely collected again. If no return/recollection occurs, annotate the discrepancy for manager review rather than inventing ledger events. Keep all links and reasons. Do not permit arbitrary signed payments, historical session edits, or a direct “mark paid” button.

**RULE-19 — Closure.** An issued order can close only when all lines are completed/canceled, `amount_due = 0`, `refund_due = 0`, and no pending refund/correction remains. Free orders satisfy financial closure without a receipt. A canceled unpaid order may close with zero charge. A closed order cannot accept new work/payment. A manager may reopen with reason for a legitimate later adjustment; revalidate closure afterward. Outstanding balances cannot be written off in MVP; retain the receivable unless an approved price credit reflects a real business adjustment.

### 3.6 Cash sessions and reconciliation

**RULE-20 — Separate lifecycle.** Clock-in does not open a drawer; opening a drawer does not clock in. Cash session closure does not clock out, finish orders, or settle customer balances. A session can cross midnight and scheduled shifts. Manager reports can flag long sessions but must not auto-close them.

**RULE-21 — Opening.** Select drawer, cashier, opening float/count, and optional note. Atomically enforce one open session per drawer and per cashier. Use partial unique indexes for open sessions. A takeover must close the old session before opening the next; no silent ownership change.

**RULE-22 — Cash movements.** Each cash receipt/refund generates exactly one linked movement. Additional authorized `paid_in`, `paid_out`, and `safe_drop` movements require amount, category, reason, and actor. Opening float is not sales or revenue. Refunds are not expenses; safe drops are not sales reductions. General cash payouts are drawer movements only, not a full expense-accounting module.

```text
expected_cash = opening_float
              + cash_payment_movements
              + paid_in_movements
              - cash_refund_movements
              - paid_out_movements
              - safe_drop_movements
variance      = counted_cash - expected_cash
```

Money is measured in minor units. Changes already reduce a payment's retained amount and must not be subtracted a second time. Noncash methods never enter this equation. Reject an outbound movement exceeding current expected available cash unless a manager first records a real paid-in; do not allow imaginary negative drawer cash.

**RULE-23 — Closing.** Show totals by movement type; enter physical counted cash (optional denomination breakdown), calculate variance, require a reason for nonzero variance, and close atomically. Recompute totals within the close transaction; a concurrent payment either posts before closure and is included, or fails and requires a new session. No tolerance hides variance. Store immutable expected/count/variance snapshots. Manager reviews nonzero variances with actor, timestamp, and comment; review never changes the count.

**RULE-24 — Missing cashier and handover.** Manager may force-close an abandoned session with physical count and reason. Report this as a forced closure. The next cashier opens their own session with the actual funds handed over. The prior session's counted closing amount and next opening float can differ because of a documented safe drop or replenishment. Never reopen a closed cash session to record later payments or refunds.

### 3.7 Weekly schedules and attendance

**RULE-25 — Templates and weekly planning.** Managers configure named shift templates with local start/end, explicit overnight flag, and optional planned unpaid-break minutes. Generate dated entries for chosen employees/days in a Monday–Sunday weekly view; preview before publication. Template edits affect future generated entries only. Publication is explicit; employees see their own published entries. Draft schedules are manager-only.

**RULE-26 — Dated exceptions.** Add/edit/cancel individual dated entries for leave, swaps, absence, extra work, or split shifts, with reason. Reject overlapping active entries for the same employee, including entries crossing a week boundary. Copying/generating a week must not duplicate entries. Store template origin plus actual dated times. Published entry edits retain audit history and immediately become visible to affected employees; no messaging integration is required.

**RULE-27 — Self clock-in.** The employee must be authenticated and active. One open attendance interval per employee, enforced in the database. Server timestamp is authoritative; the browser cannot submit an alternative time. Permit early, late, unscheduled, and extended attendance. Link a unique schedule match when clear; otherwise store null and flag review. Lack of a schedule does not block clock-in.

**RULE-28 — Self clock-out.** Close the employee's open interval using server time; end must be after start. Duplicate/retried actions return the existing result when identifiable. No forced clock-out at planned shift end or midnight. Multiple work intervals in a day are allowed if they do not overlap. For MVP, an unpaid actual break is represented by clock-out and later clock-in; a planned break is never automatically subtracted from actual time.

**RULE-29 — Hours and exceptions.** Actual duration is the sum of closed attendance intervals. Display any currently open interval separately as provisional time. Calculate planned paid minutes as scheduled elapsed minutes minus planned break minutes; actual minutes use recorded intervals. Calculate gross early/late, unscheduled work, and outside-schedule minutes from interval overlap with published schedules. Planned breaks have no exact timing, so outside-schedule minutes do not attempt to place those breaks. Report total actual minus planned as a separate net difference. These indicators do not authorize pay, wage deductions, or statutory overtime.

**RULE-30 — Corrections.** Employees may request correction with desired times and reason; only managers approve/reject. Retain original clock events and append corrected effective values with approver, reason, and timestamp. Reject future end times, end-before-start, and overlapping effective attendance intervals. A missing clock-out remains open and flagged until self clock-out or approved correction. Approved corrections closing an interval release the single-open-interval constraint atomically. Optional alerts flag intervals older than 16 hours; this is a configurable review threshold, not an automatic cutoff.

**RULE-31 — Schedule independence.** Attendance correction does not edit a schedule; schedule editing does not rewrite attendance. Clock-out does not close a cash session. An unscheduled employee can work and use permitted service functions. Attendance status can generate warnings but is not an unstated financial permission gate.

## 4. Complete operational workflows

### WF-01 — Initial setup and start of business

1. Administrator installs the application and completes local setup: organization name, currency/precision, timezone, print layouts, drawer(s), payment methods, backup location, and administrator credentials.
2. Create users/employees and roles; prohibit default/shared passwords.
3. Create active services and default payment policies; optionally create shift templates.
4. Publish the week's schedules.
5. Employees clock in through their own accounts.
6. A cashier opens their own cash session with a physical count before receiving cash.
7. Dashboard shows outstanding orders, refund obligations, open sessions, and attendance exceptions.

**Outcome:** Independent service, attendance, and cash operations are ready; no step automatically fabricates another step's record.

### WF-02 — Dynamic service maintenance

1. Authorized user adds or edits a service, validating unique code and price/policy fields.
2. New service appears immediately in new-order selection.
3. Existing issued lines retain their snapshots.
4. Deactivate a service to retire it; historical orders remain readable and actionable.

**Outcome:** Catalog changes require no deployment and cannot rewrite financial history.

### WF-03 — Customer intake and order issuance

1. Cashier finds/creates customer; use anonymous walk-in only under permitted conditions.
2. Create draft, add one or more active services, inspect quoted amounts, record notes and optional staff assignments.
3. Confirm payment policy and required deposit; manager authorizes any price override.
4. Review totals and customer acknowledgement; issue with reference and service snapshots.
5. Print work order/summary as needed; requested lines become pending.
6. Collect money using WF-04 when allowed, then begin work using WF-05.

**Outcome:** An issued order with unambiguous line pricing, selected policy, delivery states, and current balance.

### WF-04 — Receive full, deposit, partial, or split payment

1. Open the order and see charge, retained payments, line balances, and refund due.
2. Enter payment amount and method; reject timing-policy violations and overpayment.
3. Preview allocations; choose automatic stable line ordering or explicit amounts.
4. For cash, validate the cashier's open session and tender/change. For noncash, capture external reference/evidence.
5. Submit once with idempotency token; server atomically validates balances and posts payment/allocations/cash movement/audit event.
6. Display/print receipt with amount received, allocation summary, cumulative retained amount, and remaining balance.
7. For split tender, repeat with a different payment method against the new balance.

**Outcome:** A permanent receipt with balanced allocations. A failed attempt leaves no partial records.

### WF-05 — Start and complete work

1. Assigned employee opens My Work; managers can assign/reassign with audit trail.
2. Start a pending line; validate role, assignment, and current order payment gate.
3. If blocked, show exact missing amount; cashier collects it or manager records an explicit override.
4. Mark line in progress, then completed; store actual start/end and completing actor. Manager handles exceptional completion without recorded start, with reason.
5. Order becomes delivery-completed only when all remaining lines are completed/canceled.
6. If balance remains, show **Completed — payment outstanding**; keep it in the balance queue.

**Outcome:** Delivery is documented independently of settlement.

### WF-06 — Final collection and order closure

1. Review completed work and customer balances.
2. Collect remaining amount through WF-04; the cashier/session may differ from the deposit cashier/session.
3. Resolve any pending credits/refunds.
4. Explicit close action validates all RULE-19 conditions and records actor/time.
5. Print final order summary showing services, credits, payments/refunds, and zero balance.

**Outcome:** Closed order with delivery and financial reconciliation.

### WF-07 — Cancellation or service credit

1. Cashier/employee requests cancellation or credit with reason.
2. Manager reviews delivery state and amount, approves or rejects.
3. Cancel uncompleted lines or post credit to completed lines as applicable; preserve original amount and payment trail.
4. The system calculates any refund obligation. An unpaid cancellation needs no payment record.
5. Disburse refund using WF-08; close when all closure conditions hold.

**Outcome:** No automatic deposit retention or historical deletion.

### WF-08 — Refund approval and disbursement

1. Select refund-due line(s), original receipts/allocations, amount, reason, and return method. For an erroneous-payment return, select that explicit purpose and original received funds; no service credit is required, and the return restores amount due.
2. Manager approves and reserves the refundable amounts.
3. Cashier checks physical funds/current session for cash; noncash return is carried out externally and evidence is recorded.
4. Post refund and allocations atomically; generate negative cash movement only for actual cash return.
5. Print refund receipt linked to original receipt(s); reduce refund obligation and re-evaluate closure.
6. If external refund failed, leave it unposted; cancel or retry approval without recording a return that did not occur.

**Outcome:** Every actual refund is linked and cannot exceed available approved amounts.

### WF-09 — Cash close and handover

1. Cashier reviews current session totals and records authorized safe drops/pay-ins/pay-outs as necessary.
2. Count actual physical cash; enter count and variance explanation.
3. Close transaction recomputes expected cash and rejects additional postings after closure.
4. Print close summary; manager reviews nonzero variance or forced closure.
5. Next cashier opens a new session with actual handed-over float; existing customer balances persist.

**Outcome:** Independent, attributable reconciliation per session across service and attendance shifts.

### WF-10 — Plan and publish weekly schedules

1. Manager chooses week/employees and optionally generates entries from templates.
2. Preview dated start/end values, overnight work, breaks, and overlap warnings.
3. Resolve overlaps; publish selected entries.
4. Employees view their own week.
5. Edit dated exceptions with reason; retain template and change history.

**Outcome:** A published plan that does not constrain actual working hours.

### WF-11 — Employee attendance and corrections

1. Employee opens own attendance page; sees current open interval and own published schedule.
2. Clock in/out using server time, including unscheduled or extended work.
3. For an unpaid break, clock out and later clock in.
4. Employee requests correction for a missed/incorrect event.
5. Manager checks requested times, overlap, reason, and history; approves/rejects.
6. Reports use latest approved effective values while retaining original event evidence.

**Outcome:** Accurate actual hours with separate planned-versus-actual exceptions.

### WF-12 — Daily review and recovery

1. Manager reviews orders completed but unpaid, pending refunds, open/closed sessions, variances, and attendance exceptions.
2. Review cash totals by posting date/session, service value by completion date, and balances as of report time.
3. Generate the daily consistent backup and inspect success/failure status.
4. Periodically restore a backup to an isolated copy; validate login, totals, and representative records.
5. If production recovery is necessary, pause writes, preserve the damaged copy, restore a validated backup, inspect the recovery point, and document any externally known activity after that point before resuming.

## 5. State model and action constraints

Do not combine service status, payment status, cash status, and attendance status into a single “shift” or “done” flag.

| Entity/dimension | States | Transitions and constraints |
| --- | --- | --- |
| Order lifecycle | draft, issued, closed | Issue snapshots; close only through settlement checks; manager can reopen to issued with reason. Draft abandonment is separately recorded. |
| Service line | pending, in_progress, completed, canceled | pending → in_progress → completed; pending/in_progress → canceled with required authorization; completed is historical and corrected financially rather than undone. |
| Aggregate delivery | pending, in_progress, completed, canceled | Derived from line states. All canceled → canceled; all final with at least one completed → completed; any work started/completed with unfinished lines → in_progress. |
| Payment status | unpaid, partial, paid, refund_due | Derived from ledger: refund_due takes priority if positive; otherwise paid when amount_due=0, unpaid when retained=0 and charge>0, partial otherwise. Zero-charge orders are paid/settled. Show canceled lifecycle separately. |
| Refund request | requested, approved, rejected, canceled, disbursed | Only approved requests can be disbursed; reservations released on rejection/cancellation; disbursed record immutable. |
| Cash session | open, closed | No reopen; review status is separate: pending/not_required/reviewed. |
| Schedule entry | draft, published, canceled | Publish intentionally; audited changes to published entries preserve employee visibility. |
| Attendance | open, closed | Self close or approved manager correction; no automatic close. |
| Attendance correction | requested, approved, rejected | Requested times do not affect totals until approval. |

Database status constraints and server-side transition services must agree. UI-hidden buttons are not authorization.

## 6. Data model

Use one SQLite database, migrations, foreign keys, explicit indexes, and application-level invariant services. IDs may be integers; public reference numbers are separate. All tables have creation timestamps; immutable tables need no editable update flow. Soft deactivation is preferred for referenced master data. Do not soft-delete financial rows as a substitute for corrections.

| Table/entity | Principal fields | Relationships/constraints |
| --- | --- | --- |
| `users` | id, name, login/email, password_hash, active | Role assignments; optional unique employee relation. |
| `roles`, `permissions`, joins | role/permission identifiers | Can use an appropriate lightweight library or explicit policy mapping; seed baseline roles. |
| `employees` | id, user_id, employee_code, display_name, active | Unique employee code and user_id; historical references retained. |
| `customers` | id, name, phone/email, notes, active | Orders belong to customer; nullable customer only for allowed walk-ins. |
| `service_categories` | id, name, active | Optional grouping; deleting referenced category prohibited. |
| `services` | id, code, name, category_id, default_price_minor, duration_minutes, policy_default, deposit_kind/value, active | Unique code; nonnegative price; validated defaults. |
| `orders` | id, reference, customer_id, lifecycle, payment_policy, deposit_kind/value, required_deposit_minor, currency_code/precision_snapshot, issued_at, issuance_revision, closed_at, created_by, notes | Financial totals derived; snapshots verified on close. |
| `order_lines` | id, order_id, service_id, line_sequence, service_code/name_snapshot, quoted_minor, duration_snapshot, state, assigned_employee_id, started_at, completed_at, completed_by | Unique order/sequence; quoted value immutable after issue; service reference plus snapshot. |
| `order_revisions` | id, order_id, revision_no, reason, approved_by, issued_at, policy/deposit_snapshot | Tracks post-issue additions and approved policy/threshold changes; unique order/revision. |
| `credit_adjustments` | id, reference, order_line_id, amount_minor, kind, reason, approved_by, posted_at, correction_group_id | Positive reductions; total cannot exceed quoted value; append-only. |
| `payments` | id, receipt_reference, order_id, method_id, amount_minor, tendered_minor, change_minor, external_reference, collected_by, cash_session_id, posted_at, idempotency_key, correction_group_id | Unique receipt/key; session required for cash; one method/order. |
| `payment_allocations` | id, payment_id, order_line_id, amount_minor | Positive; same order as payment; unique payment/line; sums equal payment. |
| `refund_requests` | id, order_id, purpose, amount_minor, method_id, reason, status, requested_by, approved_by/at, disbursed_at | Reservation lifecycle; authorization and no self approval by cashier-only role. |
| `refund_request_lines` | id, request_id, payment_allocation_id, amount_minor | Reservations against actual original allocations; amount cap enforced transactionally. |
| `refunds` | id, refund_reference, request_id, amount_minor, method_id, cash_session_id, external_reference, disbursed_by, posted_at, idempotency_key, correction_group_id | Unique request for MVP one full disbursement/request; immutable. |
| `refund_allocations` | id, refund_id, payment_allocation_id, amount_minor | Original line/order derived through original allocation; positive and capped. |
| `financial_corrections` | id, reference, type, reason, requested_by, approved_by, state, created_at | Links erroneous records, reversing records, and replacements; no direct mutation. |
| `payment_methods` | id, code, label, kind(cash/noncash), active, reference_required | Deactivation preserves historical use. |
| `cash_drawers` | id, code, name, active | Unique code; deactivate only without an open session. |
| `cash_sessions` | id, reference, drawer_id, cashier_id, opened_at, opening_float_minor, closed_at, counted_minor, expected_minor, variance_minor, close_reason, closed_by, forced_close, review_status | Partial unique indexes on drawer and cashier where closed_at is null. |
| `cash_movements` | id, session_id, direction, kind, amount_minor, payment_id/refund_id, category, reason, posted_by, posted_at, idempotency_key | Positive amount and explicit direction; unique source payment/refund; append-only. |
| `cash_session_reviews` | id, session_id, reviewed_by, reviewed_at, comment | Reviews closure without modifying reconciliation. |
| `cash_count_lines` | id, session_id, denomination_minor, quantity | Optional; sum must equal submitted count if used. |
| `shift_templates` | id, name, local_start_time, local_end_time, overnight, planned_break_minutes, active | No implicit date; future generation only. |
| `schedule_entries` | id, employee_id, template_id, starts_at, ends_at, planned_break_minutes, status, note, created_by, published_at | Actual dated UTC intervals; active overlaps rejected; generation fingerprint prevents duplicates. |
| `attendance_intervals` | id, employee_id, original_in_at, original_out_at, effective_in_at, effective_out_at, matched_schedule_id, in_event_key, out_event_key, flags | Partial unique employee index where effective_out_at is null; original events retained. |
| `attendance_corrections` | id, interval_id, requested_in/out_at, reason, status, requested_by, reviewed_by/at, previous_effective_values | Append approved versions; current effective values updated transactionally with immutable correction history. |
| `audit_events` | id, actor_id, action, entity_type/id, timestamp, reason, sanitized_before/after, request_id | Append-only; never store password/payment secrets; indexed entity/time. |
| `settings` | key, typed_value | Organization/timezone/currency/printing/review threshold; sensitive values outside printable reports. |
| `backup_runs` | id, started_at, finished_at, status, location, checksum, size, error_summary, last_restore_verified_at | Access restricted; logs must not expose secrets. |

### 6.1 Essential relationships

```text
Customer → Orders → Order Lines → Catalog Service (plus immutable snapshot)
Order → Payments → Payment Allocations → Order Lines
Order Line → Credit Adjustments
Refund Request → Reserved Original Allocations
Refund → Refund Allocations → Original Payment Allocations
Cash Drawer → Cash Sessions → Cash Movements → Cash Payment / Cash Refund
Employee ↔ User
Employee → Schedule Entries ← Shift Template
Employee → Attendance Intervals → Attendance Corrections
Business action → Audit Event
```

### 6.2 Constraints and derived values

- Enable SQLite foreign-key enforcement on every connection.
- Use database check constraints where feasible: positive amounts, valid enums, end after start, nonnegative count/float, and matching nullable cash fields.
- Use partial unique indexes for open cash sessions and attendance intervals, and unique indexes for source movement IDs and idempotency keys.
- Validate cross-row sums, overlap checks, refund reservations, allocation ownership, and closure conditions inside transactions; a SQL check constraint alone cannot enforce aggregate sums.
- Index order/customer/status/issued date, line order/state/employee, payment order/post date, session movement time, employee schedule/attendance time, and audit entity/time.
- Monetary totals and derived statuses come from one shared query/domain service. Caches are optional and must be reproducible; stored close snapshots are historical evidence, not live balances.
- Cancellation is a credit plus final delivery state; cash movement is not duplicated on a credit adjustment.
- Use half-open intervals `[start, end)` for schedule and attendance overlap calculations so adjacent intervals are allowed.

## 7. Screens, reports, and printing

### 7.1 MVP navigation

1. **Dashboard:** role-specific outstanding balances, active work, refund obligations, cash sessions, and attendance exceptions.
2. **Customers / Orders:** search, draft/issue, line details, delivery history, policy, ledger, allocations, receipts, close/reopen.
3. **My Work:** assigned lines with permitted start/complete actions.
4. **Payments / Refunds:** collections, approval queue, disbursement evidence, linked receipts.
5. **Cash Sessions:** own active session, movements, close count; manager all-session view and variance review.
6. **Service Catalog:** editable catalog, categories, active status, default policies.
7. **Weekly Schedule:** manager planner and employee own schedule.
8. **My Attendance:** self clock action, own history, correction request.
9. **Attendance Review:** manager exception and correction queue.
10. **Reports / Administration:** restricted reports, users, settings, backup status, and audit search.

### 7.2 Reports and date semantics

| Report | Contents | Reconciliation rule |
| --- | --- | --- |
| Order balance list | Customer, order, delivery/payment states, charge, retained, amount due, refund due, age. | Matches line ledger at as-of time; no netting away refund obligations. |
| Collections | Gross receipts, actual refunds, net collections by method/cashier/session/date. | Sum payment/refund records, excluding float and paid-in. |
| Delivered service value | Completed line quoted value and posted credits, employee/service breakdown. | Clearly labeled operational value, distinct from receipts. |
| Deposit view | Receipts collected before delivery, current applied amount and remaining order balance. | Classification derives from work state/time; deposit never added twice. |
| Cash reconciliation | Opening float, receipt/refund cash, paid-in/out, drops, expected/count/variance. | Exact session ledger equation; no noncash inclusion. |
| Weekly staffing | Published dated intervals, break plans, exceptions. | Planned data only. |
| Attendance | Effective intervals, actual/planned minutes, outside-schedule work, lateness, open flags/corrections. | Actual time is independently calculated; open time labeled provisional. |
| Audit/corrections | Actor, action, original/corrected values, reasons, linked records. | Traceable without exposing secrets. |

All date-filtered reports state their basis: issuance, completion, posting, or clock-in date. Historical as-of financial reports include only postings up to the selected timestamp. Refunds after the date appear later rather than rewriting earlier collections. For delivered-value as-of reports, include lines completed by the cutoff and credits posted by the cutoff. Export CSV uses the same filters/totals and neutralizes spreadsheet formula-like text in user-entered fields.

### 7.3 Print artifacts

- Receipt: organization, unique reference, date/cashier, order/customer, method, amount collected, cash tender/change where applicable, allocations, cumulative retained, amount due.
- Order/work summary: order reference, service snapshots, staff assignment/status, charge/credits/balance; internal notes appear only on an internal work order.
- Refund receipt: refund reference, original receipt references, amount/method, reason, date/actor, remaining refund obligation.
- Cash close summary: session/drawer/cashier, times, opening/movement totals, expected/count/variance, reason, review status.
- Schedule/attendance/reports: readable A4 layout and consistent applied filters.

Support receipt-sized and A4 CSS print layouts through browser printing, without requiring a printer SDK. Printer widths/margins are configurable and require testing on the actual printer. A preview or print failure never rolls back or duplicates a payment. Reprint the same reference with a **Reprint** label; printing is not financial posting. The exact original meaning of “both” remains an interpretation note, not an invented historical decision.

## 8. Lightweight local-network architecture

### 8.1 Deployment topology

```text
Authorized LAN browsers
        │ HTTP(S), authenticated requests
        ▼
Local host web server → PHP / Laravel / Filament (one application)
                                     │
                                     ├── Local SQLite database file
                                     ├── Local application storage/logs
                                     └── Scheduled consistent backups → separate backup destination
```

Clients access the application through the host's LAN address or local hostname. The SQLite file stays on the host's local disk; browsers never open it and it must not live on an SMB/NFS/network share. Internet is needed for initial dependency acquisition/maintenance where applicable, not for routine operation.

### 8.2 Technical baseline

- Laravel monolith, Filament resources/custom pages, Eloquent, server-side policies, and dedicated business action services.
- Pick mutually compatible maintained Laravel/Filament/PHP versions at implementation time; pin actual versions in dependency lockfiles and installation notes. This specification does not assert a particular latest version.
- SQLite with foreign keys and local-disk WAL mode where deployment supports it, a configured bounded busy timeout, short transactions, and one host serving all requests.
- Avoid Redis, Docker, microservices, mandatory Node runtime in production, WebSockets, external auth, and separate frontend hosting for MVP. Build frontend assets once and serve locally.
- Use synchronous posting for finance/attendance. Use the scheduler for backups/maintenance; no permanent queue worker is required unless a later feature justifies one.
- Keep custom domain logic out of Filament button callbacks. Filament calls tested actions for posting, cancellation, closure, and attendance corrections.
- Use server-rendered paginated lists, indexed queries, limited dashboard queries, and on-demand exports. Avoid rapid polling and large eager-loaded histories.
- Local UI assets must work without CDNs or external fonts/scripts. No browser-side offline queue: show disconnected state and prevent ambiguous offline financial submissions.

### 8.3 Transaction and concurrency strategy

SQLite supports a bounded write workload, so assume short serialized mutations, not an unlimited concurrent-write deployment. Obtain the write lock before reading mutable balance/overlap state, using a tested immediate transaction strategy supported by the chosen connection implementation. Do not rely on read-then-write outside a transaction or an unsupported row-lock abstraction.

Set a bounded busy timeout and retry only safe/idempotent actions. On sustained lock contention, display a retriable message; never claim success before commit. Transaction includes authorization-sensitive state checks, current ledger sums, mutation, and audit event. Printing, external noncash processing, and long report generation occur outside the write transaction. Verify this approach with real separate database connections/processes; an in-memory database test cannot demonstrate deployment concurrency behavior.

WAL files are part of live database operation. Do not copy only the main database file while it is being written. Use the SQLite online backup mechanism or a controlled application maintenance backup that produces a consistent standalone snapshot. Do not enable dirty reads or weaken durability merely for speed.

### 8.4 Security and host operations

- Bind LAN access to the intended private interface; restrict host firewall access to the trusted subnet. Do not expose this MVP directly to the internet.
- Keep database/backups outside the public web root and restrict filesystem access to the application/backup operator.
- Use hashed passwords, session expiry, CSRF protection, server-side policies, and login throttling. No secrets in repository or reports; use production environment settings with debug disabled.
- Use HTTPS on LAN where feasible; document the certificate/trust setup. If a deployment temporarily uses plain HTTP, explicitly document that credentials/data can be observed on that network and restrict access accordingly.
- A restore is an administrator-only operational action with confirmation of target and maintenance mode; it must not be an unrestricted web upload that overwrites a live database.
- Maintain reliable server clock/timezone configuration, host startup services, disk-space monitoring, and clear backup failure status.
- Use a supported production web server/PHP setup, not the development server as the permanent host. Select the exact OS/web server during deployment; do not require a specific OS without owner input.

### 8.5 Backup and recovery baseline

Create a daily backup, plus a pre-upgrade backup. Keep the latest 7 daily and 4 weekly successful snapshots by default, configurable to available space. Retention cleanup must never delete the only validated backup or operate on the live database path. Copy at least one recent backup to separate storage; a second file on the same disk alone does not protect against disk loss.

Back up the consistent database, necessary storage, configuration inventory, and securely retained application encryption key. Store keys/secrets separately with restricted access. Record checksum, timestamp, size, success, and last restore verification. Test restoration before production use and after material upgrade changes. Daily backup implies up to one day's data loss after host failure unless backups are more frequent; restoring cannot recover unbacked-up collections automatically.

### 8.6 Nonfunctional acceptance baseline

| ID | Target | Verification |
| --- | --- | --- |
| NFR-01 | Routine operation works without internet. | Disconnect internet while keeping LAN; exercise order, payment, print, clock, and reports. |
| NFR-02 | Common indexed screens/actions target ≤2 seconds under normal LAN use. | Measure on the actual host with 5 concurrent browser users and a representative dataset of 10,000 orders / 30,000 lines / 20,000 payments; record achieved results and bottlenecks. This is a provisional sizing target, not known host capacity. |
| NFR-03 | Concurrent mutations preserve all ledger/session/attendance invariants. | Separate-connection race tests and failed-transaction tests. |
| NFR-04 | Reconciliation uses exact amounts with no floating-point drift. | Minor-unit calculations, randomized allocation sums, and reference examples. |
| NFR-05 | Authorization applies beyond UI controls. | Direct request tests for each restricted action and own-record access. |
| NFR-06 | Recovery is demonstrated before use. | Isolated restore reproduces financial totals, users, and representative orders/attendance. |
| NFR-07 | Nontechnical staff can execute principal flows. | Owner walkthrough of order/deposit/completion/collection/session close/self attendance. |

If the actual host cannot meet the provisional latency/load target, document measurements and discuss reduced concurrency or a future database migration. Do not silently add a second database/server or claim capacity without testing.

## 9. Worked ledger and attendance examples

All amounts below are in illustrative currency units; storage uses the configured minor units.

### EX-01 — Deposit and collection in different sessions

- Order has Service A = 600 and Service B = 400; charge = 1,000.
- Deposit threshold = 300. Cashier X collects 300 in Session S1, allocating A 200 and B 100.
- Line due: A 400, B 300. Order retained 300, amount due 700; start gate satisfied.
- Work completes. S1 can already be closed independently.
- Cashier Y collects 700 in Session S2, allocating A 400 and B 300.
- Retained = 1,000; amount due = 0; order can close. S1 contains only its 300 collection; S2 contains only its 700 collection.

### EX-02 — Cancel one deposited line

- Begin with EX-01 after the deposit, before Service B starts.
- Cancel B: credit 400, new B charge = 0, retained B = 100, refund due B = 100.
- A charge = 600, retained A = 200, amount due A = 400.
- Show amount due 400 **and** refund due 100; never display only net 300 as a substitute.
- Approve and return B's 100 against its original allocation, using the current session if cash.
- Collect A's remaining 400. Final charge/retained = 600; no due/refund due; complete A and close order.

### EX-03 — Cash reconciliation

Opening float 200 + retained cash collections 1,000 + paid-in 50 − cash refunds 100 − paid-out 30 − safe drop 600 = expected cash 520. Counted cash 510 → variance −10 with required explanation. A noncash collection of 400 does not affect the 520 expectation.

### EX-04 — Work beyond schedule

Published schedule 09:00–17:00, planned unpaid break 30 minutes: planned paid time 450 minutes. Employee clocks 08:50–13:00 and 13:30–18:00: actual time 520 minutes. Outside-schedule time is 70 minutes (10 before, 60 after); actual-minus-planned is also 70 here. These metrics can differ when actual breaks differ from planned breaks. No attendance action opens/closes the employee's cashier session.

## 10. Edge cases and required responses

| Case | Required response |
| --- | --- |
| Catalog price/name edited after issue | Preserve issued snapshots and all existing balances. |
| Service deactivated with unfinished work | Prevent new selection; allow historical fulfillment/refund. |
| Mixed default payment policies | Require explicit order policy at issuance; do not silently pick one. |
| Deposit below threshold | Save valid receipt but block new work until threshold met or approved override. |
| Customer pays after shift/session change | Post to current cashier session; retain original deposit session linkage. |
| Multiple service lines complete at different times | Derive aggregate state; show remaining work and independent balances. |
| Partial delivery under after policy | Collection blocked until all remaining requested work finishes unless policy changed with approval. |
| Catalog-free/zero-value line | Require reason; allow financial settlement without fabricated payment. |
| Overpayment or incorrect allocation sum | Reject atomically; tendered cash change is separately valid. |
| Cancel paid or partially paid line | Create credit and refund obligation; preserve original receipt. |
| Refund from a closed original session | Use current session; never edit/reopen old reconciliation. |
| Drawer lacks cash for refund | Block disbursement; allow real documented replenishment or another permitted method. |
| Double click/network timeout | Return existing result via idempotency key, with no duplicate receipt/event. |
| Payment races with another payment or closure | Serialize validation/posting; losing action retries against new state or is rejected safely. |
| Cashier forgets session close | Manager performs counted forced closure with reason; attendance remains independent. |
| Session crosses midnight | Keep one session; cash report posting dates and session report dates remain explicit. |
| Employee has no schedule or works extra | Permit clock event and flag exception; never infer zero attendance. |
| Employee forgets clock-out | Keep open; manager-approved correction, preserving original event. |
| Employee attempts second clock-in | Return current open state or reject without a second interval. |
| Overnight/split shifts/week boundary | Store explicit dated intervals; reject overlap across boundaries. |
| Schedule changed after attendance | Audit planned change; do not rewrite clock events. Reports use current published plan; historic audit reveals changes. |
| User/employee deactivated | Stop new actions; manager resolves existing work/open intervals/sessions without deleting history. |
| Host time changes or DST transition | UTC event storage; timezone-aware display; reject invalid local scheduled times and require explicit offset for ambiguous ones. |
| Printer failure | Preserve committed transaction and offer same-reference reprint. |
| Host unavailable | No offline posting; recover host, verify existing references, then retry safely. |
| SQLite busy/disk full/write failure | Roll back full action; clear failure; no success receipt until commit. |
| Backup/restore failure | Keep existing files, surface failure and last valid snapshot, do not resume from an unverified overwrite. |

## 11. Implementation plan for Codex

### Phase 1 — Foundations and executable invariants

- Create the single Laravel/Filament application, compatible pinned dependencies, migrations, login, roles/policies, settings, and administrator bootstrap.
- Implement minor-unit money helpers, timezone handling, references, audit writer, idempotency storage, and tested transaction strategy.
- Define model relationships, partial unique indexes, foreign keys, and immutable-record guards.
- Deliver setup notes and test database strategy. Seed development/demo data separately from production bootstrap.

**Exit:** FR-01, FR-12, FR-13 foundations pass; unauthorized requests fail and database constraints are active.

### Phase 2 — Catalog, customers, and order delivery

- Build catalog/customer/order resources, issuance snapshots, selected payment policy/deposit calculation, line assignment, and state actions.
- Build My Work and separated delivery/payment indicators.
- Implement revised issuance for additional lines and explicit policy changes.

**Exit:** Dynamic services and issued-price history work; order gates and delivery transitions are tested.

### Phase 3 — Payments, allocations, corrections, refunds

- Implement atomic posting services, allocation preview/validation, cash/noncash methods, duplicate prevention, balance queries, credits, cancellation, refund approvals/reservations, and disbursement.
- Implement order closure/reopening and linked correction workflows.
- Keep UI actions thin; use the same actions in tests.

**Exit:** EX-01 and EX-02 reconcile; races cannot overpay/refund; canceled deposits remain traceable.

### Phase 4 — Cash responsibility

- Implement drawers, open sessions, immutable movements, pay-in/out/drop, closing count, variance reviews, and forced handover.
- Integrate cash payments/refunds so financial/session records commit together.

**Exit:** EX-03 reconciles and no closed-session posting is possible. Phase 3 cash collection can remain disabled until this phase is complete; do not ship an unlinked interim cash path.

### Phase 5 — Schedule and self attendance

- Build templates, weekly generation/preview/publication, exceptions/overlap checks, own-schedule page, self clock actions, correction queue, and actual/planned reports.
- Test overnight/adjacent/split intervals, unscheduled work, and attendance/session independence.

**Exit:** EX-04 and attendance constraints pass, with original events preserved.

### Phase 6 — Reports, printing, deployment, and recovery

- Build role-filtered dashboards, report/export queries, receipt/A4 layouts, backup/status tooling, production setup and restore runbook.
- Execute traceable tests below, race tests using file-backed SQLite, actual-host load measurements, and owner walkthrough.
- Package the runnable application, lockfiles, migrations, environment example without secrets, setup notes, backup/restore instructions, and test evidence.

**Exit:** All mandatory acceptance tests pass or any business-approved scope change is explicitly documented. Do not call MVP complete with unexplained ledger differences or untested restore.

### Implementation discipline

Use integration tests for domain invariants, authorization, transactions, and concurrency; use focused UI walkthroughs for print/layout/usability. Do not build tests that merely mirror display code. Keep service boundaries simple: order issuance/transition, payment posting, refund posting, cash close, schedule publication, attendance clock/correction, and reporting. No event bus or microservices required.

Deliver a short decision log listing actual dependency versions, OS/server choice, printing interpretation, currency, transaction implementation, backup mechanism, and measured host limits. Preserve project `sources/` as read-only reference material.

## 12. Traceable MVP acceptance tests

All tests are mandatory for this baseline. “Authorized” means the server grants the corresponding permission, not merely that a button is shown. Use persisted file-backed SQLite for concurrency/durability scenarios. Record pass/fail, evidence, build revision, tester, and date in an implementation test-results file.

| Test ID | Requirement / rules | Given / When / Then |
| --- | --- | --- |
| AT-01 | FR-01; RULE-01 | Given an employee-only user, when requesting cashier/manager routes or mutation endpoints directly, then access is denied and no records change. |
| AT-02 | FR-01; RULE-01 | Given two employees, when one queries the other's private attendance/schedule endpoint, then own-record restrictions deny access; manager access succeeds. |
| AT-03 | FR-02; RULE-04 | Given an authorized catalog user, when creating an active service, then it appears in new-order selection without code/deployment changes; duplicate code fails. |
| AT-04 | FR-02/03; RULE-04/05 | Given an issued line, when its catalog price/name changes or service is deactivated, then its quote/snapshot stays unchanged, historical completion works, and new selection of the retired service is blocked. |
| AT-05 | FR-03/05; RULE-07/08 | Given a deposit/after order without named/contactable customer or mixed defaults without explicit policy, when issuing, then validation fails; anonymous checkout issues and fully collects atomically or remains a draft. |
| AT-06 | FR-03; RULE-06 | Given a draft price override, when cashier lacks permission, then it fails; authorized override with reason succeeds; issued quote cannot be directly rewritten. |
| AT-07 | FR-04/05; RULE-08/09 | Given charge 1,000 and before policy, when retained is 900, then starting fails; a further 100 receipt allows start. |
| AT-08 | FR-05/06; RULE-08 | Given after policy, when work remains uncompleted, then early collection fails; delivery can begin unpaid and collection succeeds after all remaining work completes. |
| AT-09 | FR-05/06; RULE-09 | Given charge 1,001 minor units and deposit 30%, then threshold is 301; retained 300 blocks start and 301 allows it. |
| AT-10 | FR-05/12; RULE-09 | Given unmet start gate, when manager overrides with reason, then work starts and actor/reason are audited; employee-only override fails. |
| AT-11 | FR-06; RULE-11/12 | Given an issued multi-line order, when collecting multiple partial payments, then each allocation sum equals its receipt and order/line balances reconcile exactly. |
| AT-12 | FR-06; RULE-11/12 | Given a payment exceeding due, wrong-order allocation, canceled-line allocation, or sum mismatch, when submitting, then all posting records are rejected atomically. |
| AT-13 | FR-06/08; RULE-14/22 | Given cash payment amount 150 with tender 200, then change is 50 and drawer inflow is 150 exactly once; invalid tender/change fails. |
| AT-14 | FR-06; RULE-13 | Given a posted request key, when repeated after double-click or simulated lost response, then the original receipt is returned with one payment, allocation set, and cash movement. |
| AT-15 | FR-06/13; RULE-13 | Given due 500, when two separate connections attempt 400 each concurrently, then at most one 400 posts and remaining due is 100; no partial/orphan posting exists. |
| AT-16 | FR-06/08; RULE-14/20 | Given no open cash session, when collecting cash, then reject; permitted noncash receipt succeeds, does not open attendance/session, and adds no cash movement. |
| AT-17 | FR-04/07; RULE-10/19 | Given completed work with balance 200, then delivery shows completed/payment outstanding; closure fails until payment or valid credit resolves the balance. |
| AT-18 | FR-06/08; RULE-20 | Execute EX-01 across S1 and S2: order retained is 1,000; session receipts are 300 and 700; closing S1 neither closes order nor clocks anyone out. |
| AT-19 | FR-07; RULE-16/17 | Execute EX-02: after cancellation display due 400 and refund due 100 separately; after refund/collection/completion final charge/retained are 600 and closure succeeds. |
| AT-20 | FR-07; RULE-16 | Given an unpaid canceled line, when manager cancels, then charge becomes zero with credit history and no fabricated payment/refund; completed line cannot be rewritten as canceled. |
| AT-21 | FR-07/12; RULE-17 | Given original allocation 100, when approving/refunding 101 or concurrently reserving too much, then reject excess; disbursement twice is impossible. |
| AT-22 | FR-07/08; RULE-17/24 | Given original cash session closed, when refunding, then use a current open session; prior session totals remain unchanged and receipt links original allocation. |
| AT-23 | FR-07/08; RULE-17/22 | Given drawer expected cash 20 and approved cash refund 30, then disbursement fails until actual paid-in is recorded or a permitted noncash refund is selected. |
| AT-24 | FR-07/12; RULE-18 | Given erroneous posted payment, when correcting, then original stays immutable and reversing/replacement records have actor, reason, and linked references reflecting actual funds movement. |
| AT-25 | FR-07; RULE-19 | Given all final lines and zero due/refund due with no pending request, then close succeeds; pending refund or unfinished line prevents close; manager reopening requires reason. |
| AT-26 | FR-08; RULE-21 | Given an open session, when another opens the same drawer or same cashier concurrently, then unique constraints permit only one; no silent takeover occurs. |
| AT-27 | FR-08; RULE-22/23 | Execute EX-03: expected 520 and variance −10; nonzero reason required; noncash 400 and float are excluded from sales collections. |
| AT-28 | FR-08/13; RULE-23 | Given close and cash posting racing on separate connections, then payment is either included before closure or rejected after it; stored count/expectation cannot become stale. |
| AT-29 | FR-08/12; RULE-23/24 | Given a closed/forced-closed session, then direct edits/new movements fail; review records reason/manager/time and leaves original reconciliation unchanged. |
| AT-30 | FR-09; RULE-25 | Given templates, when generating/publishing a week then dated entries appear in employee own view; template changes leave existing entries unchanged; repeated generation creates no duplicates. |
| AT-31 | FR-09; RULE-26 | Given overnight or split assignments, then adjacent intervals succeed, overlaps across midnight/week boundary fail, and dated exception changes retain audit history. |
| AT-32 | FR-10; RULE-27 | Given active employee without schedule, when self clocking in then a server-timed open interval is created with unscheduled flag; supplied alternative clock time is ignored/rejected. |
| AT-33 | FR-10/13; RULE-27/28 | Given simultaneous/retried self clock-ins, then only one open interval exists; repeated clock-out returns existing completion or clear no-open state without corrupting records. |
| AT-34 | FR-10; RULE-28/31 | Given employee working past scheduled end/midnight, then interval remains open until explicit close/correction; session and schedule are unchanged. |
| AT-35 | FR-10; RULE-28/29 | Execute EX-04: planned paid minutes 450, actual 520, outside-schedule 70, net difference 70; planned break is not deducted again and no payroll entry is created. |
| AT-36 | FR-10; RULE-30 | Given missed clock-out, when employee requests correction, then original/report effective state stays unchanged until approval; authorized approval closes interval and preserves original/request/approval evidence. |
| AT-37 | FR-10/12; RULE-30 | Given future/negative/overlapping corrected intervals, when approving then reject atomically; employee cannot self approve. |
| AT-38 | FR-09/10; RULE-31 | Given attendance and a cash session, when editing schedule or clocking out, then neither cash session nor historical clock events are rewritten; planned/actual differences recalculate. |
| AT-39 | FR-11; RULE-11/22 | Given deposits, refunds, noncash, float, and safe drop in date range, then collection/balance/delivery/cash reports follow distinct semantics and reconcile with posted ledger totals. |
| AT-40 | FR-11; RULE-03 | Given issued payment/refund, when printing receipt-sized/A4 and reprinting after printer failure, then same reference/totals appear, no new financial posting occurs, and internal notes stay off customer receipt. |
| AT-41 | FR-12; RULE-03 | Given sensitive posted entities, when direct update/delete is attempted even as administrator, then protected fields/records reject mutation; supported corrections are audited without secret values. |
| AT-42 | FR-13/14; NFR-01 | Given internet disconnected and LAN working, when running order/payment/attendance/print flows, then application assets and operations work locally without remote dependencies. |
| AT-43 | FR-13; NFR-03 | Given injected write failure/busy/disk-full equivalent during payment/refund/close, then no partial rows/success receipt remain; safe retry preserves idempotency. |
| AT-44 | FR-14; NFR-06 | Given recent consistent backup, when restoring to isolated deployment, then schema/login/order balances/session totals/attendance match snapshot; live database is untouched. |
| AT-45 | FR-13; NFR-02 | Given representative dataset and 5 users on actual host, when measuring key screens/actions, then record latency vs ≤2-second target and evidence of no broken invariants; limitations are documented. |
| AT-46 | FR-01/10/12; RULE-01 | Given a deactivated employee/user with open work/attendance/session, then new login fails and manager can resolve outstanding records with audit trail without deleting history. |
| AT-47 | FR-03/07; RULE-06/19 | Given zero-charge order with approved reason, then fulfillment and closure succeed without a payment; post-issue added line requires issuance revision and updates balance/gate without changing prior snapshots. |
| AT-48 | FR-11/13; RULE-02 | Given overnight/DST-adjacent records, then UTC storage and business-local dates produce correct durations/filters; ambiguous/nonexistent local schedule times require resolution rather than silent shifting. |
| AT-49 | FR-11; RULE-03 | Given report cutoff before a later refund, then historical collections omit later refund and current report includes it; export equals screen filters/totals and neutralizes formula-like customer text. |
| AT-50 | FR-05/07; RULE-08/09 | Given credit reducing charge below deposit threshold, then effective threshold is capped at charge; a policy change/addition records revision/approval and cannot rewrite earlier receipts. |

### 12.1 Coverage matrix

| Business requirement | Acceptance coverage |
| --- | --- |
| BR-01 Identity | AT-01, AT-02, AT-10, AT-37, AT-41, AT-46 |
| BR-02 Catalog | AT-03, AT-04 |
| BR-03 Orders/delivery | AT-04–AT-08, AT-17, AT-20, AT-25, AT-47 |
| BR-04 Flexible collections | AT-07–AT-16, AT-18, AT-50 |
| BR-05 Allocations/settlement | AT-11–AT-15, AT-17–AT-25, AT-47, AT-50 |
| BR-06 Cash sessions | AT-13, AT-16, AT-18, AT-22, AT-23, AT-26–AT-29 |
| BR-07 Weekly schedules | AT-30, AT-31, AT-38, AT-48 |
| BR-08 Self attendance | AT-32–AT-38, AT-46, AT-48 |
| BR-09 Corrections/audit | AT-06, AT-10, AT-19–AT-24, AT-29, AT-36, AT-37, AT-41 |
| BR-10 Reports/printing | AT-39, AT-40, AT-49 |
| BR-11 Local architecture | AT-15, AT-28, AT-33, AT-42, AT-43, AT-45, AT-48 |
| BR-12 Recovery/verification | AT-14, AT-43–AT-45 |

## 13. Definition of done and handoff checklist

The MVP is ready when:

- All confirmed decisions and functional requirements are implemented under this baseline or documented owner-approved changes.
- Tests AT-01 through AT-50 have evidence; arithmetic, concurrency, access control, cash closure, and restore checks pass.
- Owner walkthrough demonstrates new dynamic service, deposit, completion, later collection in a different session, cancellation/refund, cash reconciliation, weekly scheduling, self clock events, and approved attendance correction.
- Production configuration has no default passwords/debug exposure; SQLite/storage/backups are outside web root; startup and LAN access are documented.
- Actual currency, printer layout interpretation, OS/server, compatible dependency versions, and measured host capacity are recorded.
- A consistent backup is restored successfully into an isolated copy and the operational runbook is delivered.
- There are no unexplained ledger differences, phantom collections/refunds, editable closed cash totals, or hidden attendance changes.

### Suggested instruction when giving this file to Codex

> Implement Cyber Queen Management System using this document as the self-contained BRD/PRD baseline. Preserve all confirmed decisions and implement the specified defaults. Build a single lightweight Laravel Filament application using local SQLite, with dynamic service orders, flexible before/after/deposit/partial payments and allocations, separate cashier cash sessions, weekly schedules, and employee self clock-in/out. Follow the phased plan, enforce invariants server-side and in database constraints where applicable, and capture evidence against AT-01 through AT-50. Keep synchronized project reference files read-only. Record any proposed business deviation before implementing it; choose routine technical details autonomously. Deliver runnable code, installation and recovery instructions, and test results.

---

**End of specification.** This Markdown file is intended to stand alone; no earlier chat response is required to understand or implement its baseline.
