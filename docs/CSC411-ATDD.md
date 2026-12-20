# ATDD for clearer overpayment feedback

The approved public seams are the existing issue-payment and service checkout HTTP actions used in the V&V demo. The change concerns rejection feedback. Amount limits, idempotency and cash rules stay as defined by BRD RULE-13 and RULE-14.

| ID | Given | When | Then |
| --- | --- | --- | --- |
| ATDD-01 | An issued order has EGP 10.00 due | The cashier submits EGP 10.01 through the payment action in English | The response rejects the payment and identifies EGP 10.00 as the maximum. |
| ATDD-02 | A new order totals EGP 10.00 | The cashier enters EGP 10.01 as a partial payment | Checkout is rejected with the same limit and no order or payment is saved. |
| ATDD-03 | The cashier uses Arabic | Either payment action rejects an overpayment | The message is Arabic and retains the exact currency and amount. |
