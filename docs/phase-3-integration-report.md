# Phase 3 integration verification

## Revision and database

The integration branch was created from `origin/main` at `2e8fcf2930754214875e7fbdb1a8e9f99cc2f3ac`. The stabilization and regression-test commit is `359e951c2727a68830cd8c067cc49e11e1bd40ca`. Its first-parent history records the three merges in the requested sequence. The branch changes had disjoint file paths and merged without conflicts.

| Source | Exact merged tip | Merge |
| --- | --- | --- |
| `revision/backend` | `829de468053195565abdf54be5278c9308f728f8` | `37d4197` |
| `revision/admin-frontend` | `a8b3cd1f70fc62b8b8339ac43713065f1722e5ed` | `b896db2` |
| `revision/tourist-frontend` | `d04c780139620947f491cbd9c10951828a5f25ea` | `4cc3bfa` |

Laptop 1 ran MySQL 8.0.42 bound to loopback port 33417. Separate disposable schemas held the browser fixtures, the complete MySQL PHPUnit run, the backend baseline and the concurrency harness. All 69 migrations ran successfully on the browser schema. The first four migration checks verified the foreign-key prerequisites and order. The fifth migration also ran successfully against the already populated browser schema before the clean-schema rerun.

| Required migration | Result |
| --- | --- |
| `2026_12_16_130000_create_cancellation_requests_table` | Applied after bookings and users |
| `2026_12_16_131000_create_booking_change_quotes_table` | Applied after bookings, users and payments |
| `2026_12_16_132000_add_discount_verification_basis` | Applied after booking discount claims |
| `2026_12_16_133000_create_refund_payout_references_table` | Applied after refund requests, with unique normalized payout references |
| `2026_12_16_134000_allow_lifecycle_statuses_in_mysql_bookings` | Applied after the backend migrations. MySQL now stores existing `expired` and `no_show` states. Rollback rejects loss of either status if rows use it. |

**Development backup blocked.** The Windows `MySQL80` service was stopped. The current account could neither start it nor read its data directory. A current backup remains required before development or production rollout. All database writes and synthetic payment records were confined to the isolated instance.

## Contract and fixes

[The published backend contract](backend-contract.md) remains compatible. The merged applications use the existing booking details and financial receipt endpoints, quote preview and commit, deposit checkout, guest cancellation, staff cancellation decisions, the active `/refunds` queue, claim verification and policy maintenance. No endpoint or wire-format change was required.

- Booking details and receipts share integer-centavo totals. Unknown pending statutory savings remain null. A zero amount remains zero where the result is known.
- Group receipts include guests and room assignments from sibling accommodations. A shared-room statutory claim requires a documented qualifying charge. Claim approval stores the basis and leaves the proof reference attached. Overlapping deductions use the highest qualifying amount.
- Quote tests cover stale and expired tokens, idempotency, added and removed accommodations, and historical fee snapshots. Browser checkout confirmed that an additional deposit leaves the original reservation active until staff verifies proof and the requested change passes revalidation.
- Cancellation requests keep inventory reserved during review. Approval releases inventory and calculates settlement. Decline leaves the reservation active. Refund approval and payout completion are distinct state transitions. Reopening a declined refund keeps a cancelled reservation cancelled.
- Fixed inherited MySQL issues in booking-list date arithmetic, booking lifecycle status persistence, and the manual-contact field used by global search. Replaced invalid legacy fixture values with canonical booking types and statuses for strict MySQL.
- Restored the selected custom down-payment percentage on the revised receipt. Routed staged change deposits to the existing manual receipt-proof checkout so the ordinary GCash QR screen cannot hide the required upload. Updated UI expectations for the merged labels, shared-room bulk approval restrictions, and the booking wizard's browser URL API. Contained horizontal scrolling within the refund table on narrow screens.

## Automated verification

| Check | Result |
| --- | --- |
| Backend baseline `829de46`, SQLite | 379 passed, 2,922 assertions |
| Backend baseline `829de46`, MySQL | 379 discovered, 11 errors and 8 failures. The same MySQL issues reproduced on the initial merge. |
| Initial ordered merge, SQLite | 379 discovered, 7 failures. Six copy or safety-control expectations and one missing browser API in the test sandbox. Receipt custom-plan text was restored. |
| Initial ordered merge, MySQL | 379 discovered, 11 errors and 15 failures. The 7 merge-time failures reproduced alongside the 19 baseline failures. |
| Final full Laravel suite, SQLite | 381 passed, 3,126 assertions |
| Final full Laravel suite, MySQL 8.0.42 | 381 passed, 3,126 assertions |
| Post-layout focused Laravel rerun | 13 passed, 347 assertions |
| Tourist Node suite | 23 passed |
| Two-worker MySQL reservation race | One committed reservation and one availability conflict |
| Two-worker MySQL payout race | One completion and one cash-flow outflow. The duplicate reference was rejected. |
| Syntax checks | 64 PHP source files, both changed JavaScript files, Blade compilation and lint of 148 compiled Blade files passed. |

## Browser verification

Microsoft Edge used the actual tourist portal on port 8000 and admin portal on port 8001 with separate authenticated contexts and synthetic fixtures. Browser results were checked against the same isolated MySQL records and combined across runs.

| Portal | Observed behavior |
| --- | --- |
| Admin bookings | Manual booking search found the typed room. Booking detail displayed ₱1,000.00 billed and ₱500.00 remaining. Cancellation approval and decline used the booking detail form and persisted the intended statuses. |
| Admin statutory discount | Shared-room form accepted ₱650.55 and a required basis note. The stored basis was 65,055 centavos and the approved deduction was 13,011 centavos. The original proof reference was retained. |
| Admin refunds | Approved a partial ₱125.25 refund, recorded one completed payout, typed the decline reason using keyboard input, and reopened a second request into Pending Review. |
| Admin maintenance | Saved and reloaded 1.25% modification, 5% rescheduling and 2% cancellation rates. These values are QA fixtures. |
| Tourist booking and receipt | Confirmed status and remaining balance were visible. The group receipt showed three guests across two rooms, with room assignments and a pending discount. Edge produced an A4 PDF. The Back control was hidden in print media and returned to My Bookings on screen. |
| Tourist modification and rescheduling | The upgrade quote showed an extra ₱250.00 deposit. Staff approval completed the synthetic proof workflow and the amended receipt showed ₱1,500.00 total and ₱750.00 verified. A separate date change showed a ₱50.00 fee and persisted a ₱1,050.00 total and the selected dates. |
| Tourist cancellation and availability | Submitted a cancellation request. The booking stayed confirmed, the change action was blocked and the request showed Pending Review. The public wizard showed an occupied room as unavailable. |
| Responsive check | The refund queue and tourist receipt fit a 390 px viewport. |
| Tourist early action eligibility | Browser HTTP confirmed the disabled early-arrival policy returns 422. The current UI retires this add-on. The enabled early-arrival calculation, request and staff approval ran in PHPUnit. |

## Financial scenarios

All amounts in this table are integer centavos. Each row reports the expected amounts matched by the listed automated or browser-backed checks. In the amount tuple, the order is **total / verified / completed refunds / balance / overpayment / discount / fee**. The first five refer to the canonical financial summary. Discount is the applied promotion or statutory deduction. A retained cancellation settlement is the fee when identified as such. A dash indicates an unmeasured field in that scenario. Refund status `none` indicates that the fixture has no refund request.

| # | Initial state and action | Expected and observed amount tuple | Observed reservation, payment and refund states | Evidence |
| --- | --- | --- | --- | --- |
| 1 | Regular room booked, with a verified 50% deposit | 100000 / 50000 / 0 / 50000 / 0 / 0 / 0 | Confirmed, partially paid, none | Browser and MySQL summary |
| 2 | Room plus cottage, cottage-only promotion with 20000 cap | 380000 / 0 / 0 / 380000 / 0 / 20000 / 0 | Pending, unpaid, none. Promotion affected only the cottage. | `DiscountIdVerificationFlowTest` persisted unit totals |
| 3 | Shared accommodation with pending ID, staff verifies 65055 qualifying charge at 20% | 276989 / 0 / 0 / 276989 / 0 / 13011 / 0 | Pending, unpaid, none. Claim approved with basis. | Browser and MySQL summary |
| 4 | Ten rooms with three senior claims, approve two and decline one | 1920000 / 1000000 / 0 / 920000 / 0 / 80000 / 0 | Partially paid, no refund. Two approvals, one decline. | `DiscountIdVerificationFlowTest` persisted room totals and payment balances |
| 5 | Room and cottage group, verify down-payment | 650000 / 325000 / 0 / 325000 / 0 / 0 / 0 | Confirmed, partially paid, none | `UnifiedMultiUnitPaymentTest` and separate browser room fixture |
| 6 | Collect the remaining group balance | 650000 / 650000 / 0 / 0 / 0 / 0 / 0 | Confirmed, fully paid, none | `UnifiedMultiUnitPaymentTest` |
| 7 | Start with 100000 cash reservation, add two rooms | 275000 / 0 / 0 / 275000 / 0 / 0 / 0 | Pending, unpaid, none | `BookingChangeQuoteTest` compared quote, commit and MySQL |
| 8 | Add a 123456 cottage to the three-room group | 398456 / 0 / 0 / 398456 / 0 / 0 / 0 | Pending, unpaid, none | `BookingChangeQuoteTest`, including persisted cottage row |
| 9 | Upgrade 100000 room to 150000 after verifying the required extra deposit | 150000 / 75000 / 0 / 75000 / 0 / 0 / 0 | Confirmed, partially paid, none | Browser checkout, proof, verification and MySQL |
| 10 | Downgrade 100000 room to 25000 after collecting 50000 | 25000 / 50000 / 0 / 0 / 25000 / 0 / 0 | Existing verified collection preserved | `BookingChangeQuoteTest` |
| 11 | Remove the 123456 cottage from the active group | 275000 / 0 / 0 / 275000 / 0 / 0 / 0 | Group pending and unpaid. Removed row cancelled. No refund. | `BookingChangeQuoteTest`, including persisted rows |
| 12 | Request the 25000 excess after the downgrade, then repeat | 25000 / 50000 / 0 / 0 / 25000 / 0 / 0 | Overpaid. Same pending refund ID on retry. | `BookingChangeQuoteTest`, single stored refund |
| 13 | Upload 25000 proof after staging the upgrade, then verify | 100000 / 50000 / 0 / 50000 / 0 / 0 / 0 before verification. Scenario 9 after verification. | Original confirmed until verification. Then the upgrade commits once. | Browser and `BookingChangeQuoteTest` |
| 14 | Confirmed 100000 reservation, reschedule at 5% | 105000 / 50000 / 0 / 55000 / 0 / 0 / 5000 | Confirmed, partially paid, none. One date change consumed. | Browser receipt and MySQL summary. PHPUnit also checked fee snapshot after maintenance changes. |
| 15 | Pending cash booking, zero rate, first token expires before confirm | 100000 / 0 / 0 / 100000 / 0 / 0 / 0 | Pending, unpaid, none. Failed commit consumed no allowance. Fresh token moved the date once. | `BookingChangeQuoteTest` |
| 16 | Submit guest cancellation for a confirmed and partially paid booking | 100000 / 50000 / 0 / 50000 / 0 / 0 / 0 | Confirmed, partially paid, no refund. Cancellation pending. | Browser and MySQL. PHPUnit also checked retained inventory and duplicate request. |
| 17 | Approve a confirmed booking cancellation under a zero-fee test policy | 0 / 50000 / 0 / 0 / 50000 / 0 / 0 | Cancelled, overpaid, refund pending. | Browser and MySQL. PHPUnit also verified release of inventory and a nonzero retained settlement. |
| 18 | On a cancelled 50000-paid fixture, approve and complete 12525 | 0 / 50000 / 12525 / 0 / 37475 / 0 / 0 | Cancelled, overpaid, payout completed. Booking still reports 37475 refund due. | Browser, MySQL summary and persisted payout reference |
| 19 | Cancel group with 325000 verified and pay all eligible funds | 0 / 325000 / 325000 / 0 / 0 / 0 / 0 | Group cancelled, refund completed. No refundable balance. | `UnifiedPaymentAndRefundFlowTest` |
| 20 | Decline the cancelled 50000-paid fixture's refund, then reopen | 0 / 50000 / 0 / 0 / 50000 / 0 / 0 | Cancelled, overpaid, reopened refund pending. | Browser and MySQL summary |
| 21 | Race two refund payouts using one reference | Paid out 0 / 100000 / 100000 / 0 / 0 / 0 / 0. Duplicate 0 / 100000 / 0 / 0 / 100000 / 0 / 0. | Both cancelled. One payment fully refunded and one overpaid. Requests completed and approved, respectively. One outflow. | MySQL two-worker harness and partial-refund regression tests |
| 22 | Race two overlapping attempts for the same 100000 room | Winner 100000 / 0 / 0 / 100000 / 0 / 0 / 0. No second booking. | Pending, unpaid, none. One availability conflict. | MySQL two-worker harness |
| 23 | Repeat a committed date change and attempt a second staged upgrade | Committed quote replay preserved 190000 total and 5000 fee. Duplicate stage created no additional payment. | One committed change and one pending deposit for their respective fixtures. | `BookingChangeQuoteTest` |

The financial table uses synthetic policy settings and test rates. Its browser and automated evidence cover the 23 priorities across the two surfaces. It does not assert every field in every scenario. A–H master-suite evidence includes payment reference validation, role and permission checks, personal and mobile API regressions, guest roster and claim persistence, availability boundaries, historical fees, unpaid cancellation and full or partial refunds. The following master-suite combinations lack dedicated end-to-end evidence in this run.

- Live gateway transfers, matching a real provider statement, failed external disbursement and its retry.
- Concurrent approvals of distinct refund requests against one shared cap with independent workers. The suite checked that cap sequentially and exercised duplicate payout completion concurrently.
- Same-person Senior/PWD combined eligibility, every promotion and statutory overlap after a stay change, and proof reassignment after removing a guest.
- Separate browser journeys for each payment reference variant, every upgrade and downgrade payment state, and layout across additional device sizes.
- Management-approved tax, discount and fee outcomes, plus applying the migrations to data from the original development database. This requires a current backup and an authorized snapshot.

## Release assessment

The integration branch is suitable for review and synthetic staging QA. Production rollout remains gated on a verified development backup, an upgrade rehearsal on an authorized snapshot, and management decisions on the following.

- VAT registration, price treatment and statutory exemptions.
- The qualifying accommodation charge for shared-room Senior/PWD benefits.
- Cancellation fee basis and capping, including a fee above verified funds.
- Which modifications incur fees and the approved rescheduling fee basis.
- Acceptable evidence and verification timing for additional deposits.

Live transfers were outside the authorized test scope. Phase 3 ends at the integration branch. A merge to main requires explicit authorization.
