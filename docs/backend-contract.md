# Talisay reservation revision — backend contract v1

For Agent B (admin/staff) and Agent C (tourist). Baseline is main at `2e8fcf2`. The revision branch is `revision/backend`. This Phase 1 contract defines the target interface. Entries marked **planned** require backend implementation. Agent C can use the examples below as synthetic fixtures.

## Financial summary

Read `financials` on a reservation, receipt or proposed reservation. For Blade, the controller will pass the same array shape or expose it through the booking model. The reservation view represents the entire booking group once. An item within the group represents its own charges and allocated payments. Use the response values for totals, action decisions and confirmation screens.

All new monetary values are integer Philippine centavos with a `_centavos` suffix. Display them as pesos to two decimal places. Existing peso-valued fields retain their existing types during migration. Null means unavailable or undetermined. Zero represents a known zero amount.

| Field in `financials` | Meaning |
| --- | --- |
| `currency` | `PHP` |
| `accommodation_subtotal_centavos`, `additional_charges_centavos` | Gross amounts at applicable rates |
| `tax_added_centavos`, `tax_exemption_centavos` | Amount added to the quoted price and amount removed as an exemption |
| `promotion_discount_centavos`, `statutory_discount_centavos` | Applied deductions by type |
| `modification_fee_centavos`, `reschedule_fee_centavos`, `cancellation_settlement_centavos` | Applicable fee and settlement amounts |
| `booking_total_centavos` | Current collectible billing value. After cancellation approval, this is the final settlement. Original charges remain available in history. |
| `required_deposit_centavos` | Required deposit under the applicable policy |
| `verified_payments_centavos`, `completed_refunds_centavos`, `net_payments_centavos` | Gross verified receipts, completed disbursements and their difference |
| `remaining_balance_centavos`, `overpayment_centavos` | Positive parts of billing minus net payments and net payments minus billing, respectively |
| `refund_due_centavos` | Outstanding refundable obligation. Approval or decline alone leaves it unchanged. |
| `additional_deposit_centavos` | Positive part of required deposit less eligible net payments, capped at the remaining balance |
| `pending_discounts` | Array of `claim_id`, `booking_id`, `guest_id`, `status`, and nullable `additional_savings_centavos` |
| `projected_remaining_balance_centavos` | Nullable balance after reliably estimated approvals. The current balance remains authoritative. |
| `lines` | Itemized events or charges with `kind`, `label`, nullable `booking_id` and `unit_id`, `quantity`, `unit_rate_centavos`, `amount_centavos`. Deductions use negative line amounts. |

Included VAT is already in the published rate. Pending discounts and unverified payments have separate states. A pending statutory claim against a promoted line shows only the additional eligible savings from replacing the promotion. An unknown qualifying base yields a null estimate. Fee and promotion terms for committed charges are recorded with the transaction.

Expose `reservation_status` as `pending`, `confirmed`, `checked_in`, `completed`, `cancelled` or `no_show`. Map the legacy booking status `paid` to `confirmed`. Expose `payment_status` independently as `unpaid`, `pending_verification`, `partially_paid`, `fully_paid` or `overpaid`. Cancellation and refund have independent lifecycle state. A guest may have a confirmed stay and an outstanding balance.

Fixture for a confirmed ₱10,000 reservation with a verified ₱5,000 deposit and no refunds:

```json
{
  "reservation_status": "confirmed",
  "payment_status": "partially_paid",
  "financials": {
    "currency": "PHP",
    "booking_total_centavos": 1000000,
    "required_deposit_centavos": 500000,
    "verified_payments_centavos": 500000,
    "completed_refunds_centavos": 0,
    "net_payments_centavos": 500000,
    "remaining_balance_centavos": 500000,
    "overpayment_centavos": 0,
    "refund_due_centavos": 0,
    "additional_deposit_centavos": 0
  }
}
```

## Eligibility, availability and quotes

- **Planned** `GET /tourist/bookings/{booking}/actions` and `GET /api/bookings/{booking}/actions` use the existing ownership guards. Return `actions` keyed by `modify`, `reschedule`, `request_cancellation`, `submit_payment` and `request_refund`. Each action has `allowed`, nullable `code`, and nullable customer-facing `message`. Rescheduling also returns `used`, nullable `maximum` and nullable `remaining` (null for unlimited). Only committed date changes count. Active cancellation review blocks competing changes.
- **Existing** `GET /booking/availability` returns calendar ranges and unit policy for the current wizard. **Planned** query mode accepts `check_in`, `check_out` (overnight), or `check_in`, `hour_start`, `hours_count` (hourly). It adds `availability`, keyed by unit ID, with `available`, nullable `code` and nullable `message`. For ownership-aware checks use `GET /tourist/accommodations/{unit}/check-availability` with optional `booking_id` when editing that reservation. No conflicting reservation identifiers or guest information appear in responses.
- **Planned** `POST /tourist/bookings/{booking}/modify/preview` and `POST /api/bookings/{booking}/modify/preview` accept `new_accommodation_unit_id`, optional `add_unit_ids[]`, `remove_booking_ids[]`, `activity_ids[]`, and optional paired `reschedule_check_in`, `reschedule_check_out`. Omit `activity_ids` to preserve activities, or send an empty list to clear removable activities. The preview returns `current`, `proposed` (each with dates, unit/charge lines and `financials`), `quote_token` and `expires_at` (ISO 8601). This date-change flow is separate from the existing `schedule/preview` clock-change endpoint and `extend/preview` stay extension endpoint.
- **Planned** existing `POST .../modify` accepts the same selection plus `quote_token` and an `Idempotency-Key` header (or `idempotency_key` in HTML forms). If deposit or approval is necessary, staging leaves the original reservation active until all checks pass. The submit, verification and commit paths revalidate against locked current state. Capacity and discounts are verified for each affected charge. Successful repeats of the same idempotency key return the original result.
- JSON validation uses Laravel's `422` envelope (`message`, `errors` keyed by form field). Planned conflicts use `409` with `code` and `message`, and a replacement `quote` when available. Codes include `room_unavailable`, `stale_quote`, `action_unavailable`, and `duplicate_submission`. Require reconfirmation after `stale_quote`. HTML forms retain redirect and error-bag behavior. Web JSON uses `Accept: application/json` and the existing CSRF rules.
- Manual GCash payment references are strings matching `^[0-9]{13}$`. Preserve leading zeroes. Maintain existing provider-specific rules for other channels. A submission creates evidence for verification and a verified receipt records collected money.

## Cancellation and refund

- **Planned** existing guest `POST /tourist/bookings/{booking}/cancel` and `POST /api/bookings/{booking}/cancel` submit a review request. Accept existing `cancellation_reason` on web or `reason` on API and optional supported payout details. JSON returns `202` with `cancellation_request` (`id`, `status`, `requested_at`, nullable `decided_at` and `decision_reason`). Statuses are `pending_review`, `approved`, `declined`. A pending request preserves the reservation and its inventory. **Planned** staff POST actions are `/bookings/{booking}/cancellation-requests/{cancellationRequest}/approve` and `.../decline`. Decline requires `reason`. Approval releases inventory and records a settlement and any refund obligation in one transaction.
- **Planned** each refund row exposes `status`, `requested_amount_centavos`, `eligible_amount_centavos`, nullable `approved_amount_centavos`, `refunded_amount_centavos`, `outstanding_amount_centavos`, nullable `decision_reason` and nullable `completed_at`. Keep the existing route and filter keys. Map legacy persisted `pending`, `refunded`, `rejected` to contract `pending_review`, `completed`, `declined`. The contract also supports `additional_information_required`, `approved`, `processing`, `failed`. Show available actions from backend eligibility.
- **Existing paths, revised behavior planned** `POST /refunds/{refundRequest}/approve` accepts optional `approved_amount_centavos`, `admin_notes`, and the existing authorized `force_majeure_override`. `POST .../reject` requires `admin_notes`. `POST .../mark-refunded` requires an approved or processing request and `payout_reference`. Accept existing optional `payout_proof_image` and `admin_notes`. It records an already verified payout. **Planned** `POST .../reopen` requires `admin_notes` and transitions a declined or failed request back to review. Reopening retains previous decisions in the audit log and leaves reservation state unchanged.
- Fixture after cancellation approval with ₱4,500 verified and a ₱900 final settlement. `eligible_amount_centavos` and `outstanding_amount_centavos` are `360000`, `approved_amount_centavos` is null, and `refunded_amount_centavos` is zero. The remaining balance is zero. Approval changes the approved amount and status. Only completion reduces the outstanding refund.

## First backend changes

- The admin queue requires approval before payout recording and accepts the same completion reference twice as one payout. It records the amount in `approved_amount` and preserves the original payment amount when recording the payout. For the current Blade view use `refund_amount` for the eligible quote and `approved_amount ?? refund_amount` for approved/completed rows. The fallback covers historical approvals without a separate amount.
- Show Approve and Decline on pending rows, Record Refund Completion on approved or processing rows, and Reopen on declined rows. Use the existing `admin_notes` field for the decline and reopen reasons. Laravel validation errors use `refund`, `approved_amount_centavos`, or `payout_reference` as appropriate. Agent B owns the corresponding buttons, modal behavior and messages.
- Manual GCash references are validated on the backend as 13 ASCII digits. A declined receipt by itself contributes zero verified collections. A previously verified collection remains available even if a payment decision later changes.

## Phase 1 audit

| Workflow | Existing behavior and financial impact | Backend change and affected surfaces |
| --- | --- | --- |
| Billing and receipts | `PriceBreakdownService` persists pricing snapshots. `Booking` and web/mobile surfaces also derive balances from a single payment and cached metadata. Group summaries can diverge after a refund or adjustment. | Build the summary from pricing snapshots and verified movements. Wire the tourist, admin, mobile and receipt presenters to it. Preserve legacy peso responses while clients migrate. |
| Payments | `Payment::amountCollected()` can count the invoice for a failed online payment with receipt evidence. GCash validation strips non-digits. Payer and sibling rows have several paths for applying collection. | Require verified collection evidence, validate the raw reference string, preserve original transaction identity and serialize claims by method/provider. Review `Payment`, `PaymentMethod`, `BookingService`, proof services and payment controllers. |
| Discounts and guests | `BookingService` supports claim rows and guest manifests, with legacy single-discount approval and several recalculation branches. The approved base and replacement-promotion savings are not uniformly available. | Preserve per-charge approvals and snapshots. Record the approved qualifying basis, validate beneficiary ownership and unit assignment, and cap overlapping claims at the eligible charge. Audit `BookingGuest`, `BookingDiscountClaim`, `Discount` and pricing code. |
| Modifications and rescheduling | Tourist preview subtracts the discounted total from gross proposed rates, adds positive differences independently, and can assess the same change twice. Date-change count is read before the write transaction. Clock-change requests are a separate module. | Calculate one itemized proposal, reuse it at commit, retain unchanged billing, recheck the allowance under lock and count committed date changes only. Review `WebTouristPortalController`, API `BookingController`, `BookingService` and `CancellationPolicyService`. |
| Availability | Calendar feed exposes date ranges, while booking commit uses a separate overlap check. Allocation lookup starts from the primary unit, which can omit a transfer into another unit. The allocation branch uses date-only overlap. | Use one window conflict rule for quotes and commits, include active allocations, preserve unit locks and cover hourly/overnight and checkout boundaries. Review `Booking`, `PublicPagesController`, and the web/API availability paths. The reported ROOM 2 dates need a laptop database check. |
| Cancellation | Guest cancellation calls the cancellation service directly. Status change and refund request creation are separate operations. Policy preview calculates from verified payments without subtracting previous completed refunds. | Introduce review requests and transactional settlement. Preserve original invoice snapshots and prior paid/refunded amounts. Keep staff direct-cancellation authorization explicit. Review `BookingService`, web/API cancellation controllers and policy settings. |
| Refunds | Web queue and finance service use different status names and amount fields. The queue permits completion before approval, rewrites payment amounts, and can overwrite prior refund metadata. A declined request lacks a distinct recovery operation. The reject modal keyboard issue is owned by Agent B. | Use one locked lifecycle for queue and finance operations. Validate eligible balance during approval and completion, record payout identity and disbursement, and preserve decisions and remaining liability. Review `RefundRequest`, `WebRefundController`, `Finance/RefundRequestService` and `RefundEligibilityService`. |

Agent A owns `app/`, `database/migrations/`, `routes/` and backend tests. Agent B owns admin Blade/JS (including refund dialogs and maintenance). Agent C owns public/tourist Blade/JS, including printable layouts. Coordinate edits to shared Blade partials, settings forms, route names and any mobile consumers before changing their contracts.

Additive schema candidates are cancellation requests with decision history and a settlement snapshot, immutable billing adjustments and quote idempotency keys, refund payout allocations and reference uniqueness, and payment reference identity enforcement. Profile existing duplicates before choosing unique indexes. Preserve historical data. Before applying schema changes on Laptop 1, export a private development backup outside the repository and verify it. This phase does not apply a migration to the development database.

Resort decisions still required: verified VAT registration and price treatment, approved statutory qualifying base for shared occupancy, cancellation fee basis and treatment of any unpaid fee, rescheduling fee basis, and whether extra deposits require verified payment before applying a change. Existing configured policy is the compatibility baseline. Unknown statutory bases remain under review. Sample percentages in the brief are fixtures.

## Manual integration gates

Run with synthetic guests/payments on an isolated database. Phase 1 source findings and automated results do not certify these manual checks.

| Scenario and initial state | Input | Expected billing / reservation / payment / refund result | Actual |
| --- | --- | --- | --- |
| A. Pending ₱5,000 payment on ₱10,000 booking | Verify valid leading-zero GCash reference, repeat with the same reference | Pending contributes ₱0. Verification produces ₱5,000 paid and ₱5,000 balance. Confirmation is independent. Duplicate contributes ₱0. No refund. | Not run |
| B. ₱5,000 line with ₱500 promotion and two eligible guests | Approve a documented ₱5,000 non-VAT test base at 20% | Applied discount ₱1,000 once. Incremental savings ₱500. Payments and reservation state preserved. | Not run |
| C. ₱9,000 booking with ₱4,500 verified, add ₱3,000 room | Quote and commit with the added room outside promotion scope | Total ₱12,000, balance ₱7,500. Existing nights and paid amount preserved. Repeat request adds no charge. | Not run |
| D. Confirmed reservation with one date change available | Try a blocked hourly overlap, then a valid same-rate/no-fee move | Failure retains original booking and allowance. Success consumes one allowance, keeps the billed and paid amounts. | Not run |
| E. ₱9,000 booking with ₱4,500 verified, test policy yields ₱900 settlement | Request cancellation, then approve | Active and held until approval. Cancelled afterwards with ₱900 collectible settlement, zero remaining balance and ₱3,600 refund due. | Not run |
| F. ₱3,600 cancellation refund due | Decline with reason, reopen, approve, then record one payout | Reservation stays cancelled. Decline and approval preserve ₱3,600 due. Completion records ₱3,600 returned. Duplicate payout has no effect. | Not run |
| G. Current fee maintenance policy | Save 0%, then negative and over-100% values | Accept zero, reject invalid inputs and preserve historical fee snapshots. | Not run |
| H. Same partially paid booking in admin, tourist, printable and mobile | Open all views, then run authentication, check-in/out, housekeeping and report smoke checks | All views agree on price and balance and preserve access controls. | Not run |

## Verification and integration

The backend worktree passed 372 tests and 2,811 assertions with PHP 8.5, in-memory SQLite and the app's offline Gemini placeholder. The coverage includes invalid and leading-zero GCash references, declined unverified evidence, refund approval ceilings, rejection and reopening, idempotent payout recording, and proportional partial payouts across a multi-unit checkout. Group allocations use integer centavos and preserve prior disbursements.

The development MySQL schema was not changed. Laptop 1's database concurrency checks, the December 17 ROOM 2 availability report and the manual matrix remain open. The canonical pricing and actions responses, cancellation review, modification and reschedule quotes, and consolidation of the separate finance refund entry point remain planned.

Agents B and C can fetch this branch for the contract and use the fixture without a database. Integrate through the reviewed `revision/integration` branch in backend, admin and tourist order. Confirm the open resort policy choices before deploying changes that depend on them.

## Phase 2 integration status

- `ef7ce73` added the canonical summary. Booking API responses include centavo values and separate reservation and payment statuses. `legacy_payment_status` preserves the prior persisted code for transition. Blade receipt and admin payment-detail controllers pass the same data. Use `GET /api/bookings/{booking}/receipt?format=financials` for the API receipt figures. The ordinary API receipt URL continues to download a PDF for the mobile app.
- `95e3502` enabled guest cancellation review and staff approve/decline routes. The booking detail API exposes `cancellation_request`. Blade consumers can retrieve it with `$booking->cancellationRequest()?->payload()`. Public cancellation, including external mobile sync, preserves inventory until approval.
- `2b61a02` enabled both quote and action URLs. Send the preview's `quote_token` and an `Idempotency-Key` on submit. JSON changes can return `202` with `status=awaiting_payment`, `payment_id` and `checkout_url`. A staged deposit uses the existing manual payment-proof and verification flow. If the quote becomes stale after money was sent, the verified deposit stays on the reservation and the change requires a fresh review. Existing tokenless clients still have their previous modification flow during integration.
- `e26252f` enabled claim-specific review. For a shared stay, send `qualifying_amount_centavos` and `note` to the existing discount-claim approval route. The amount must fit the verified charge. The strongest applicable deduction wins on an overlapping charge. Staff can approve a single-guest claim using its existing qualifying charge. The legacy single-discount workflow remains available for existing records.
- An overpayment appears in `financials.overpayment_centavos`. `POST /tourist/bookings/{booking}/refund` or `POST /api/bookings/{booking}/refund` queues a review with `refund_method` and optional `reason`, `recipient_name` and `recipient_account`. The booking API exposes the individual request's eligible, approved, completed and outstanding amounts in `refund_request`.
- Public calendar ranges expose availability and dates without other reservations' identifiers. To exclude the caller's own inventory, use the authenticated unit availability check with `booking_id`. The old `exclude_booking_id` input still works for the owner. Admin calendars keep their authenticated detail.
- Policy settings accept `modification_fee_percent`, `reschedule_fee_percent`, `cancellation_fee_percent` and `modification_fee_types[]`. Omitted percentages preserve current settings, which start at zero. Modifications and date changes use the pre-change accommodation value after discounts. The committed amount and applied basis are saved with the reservation so later setting changes do not reprice them. The configured cancellation fee reduces the policy refund within the money still available to refund.

The contract fixtures can be used independently of the test database. The API and Blade controllers expose the canonical data for the frontend agents to consume. Existing receipt templates and tokenless clients need their frontend integration review.

### Isolated MySQL checks

Use a disposable MySQL 8 instance bound to `127.0.0.1:33417` with an empty schema named `talisay_phase2_test`. The standalone harness `php tests/Integration/MySqlReservationConcurrency.php` refuses other schemas and resets only that isolated schema. Set the application environment to testing, database connection to MySQL and broadcaster to `log`. It runs two independent PHP workers against the same room and two independent payout requests carrying the same reference. It checks for one winning reservation, one conflicting reservation, one completed payout and one cash-flow outflow. The existing legacy migration index names were shortened where MySQL disallows names longer than 64 characters.

Phase 2 verification on MySQL 8.0.42 passed 99 focused tests and 864 assertions. The standalone MySQL concurrency harness passed both races. The full SQLite suite passed 377 tests and 2,890 assertions. Database migrations were applied only on the isolated test instance. Manual frontend and printable-layout integration are outside these results.

## Phase 2 completion review

Backend review starts at `9e79525`. The comparison uses admin `cc3ceb3` and tourist `0f6a014`, both originally audited at backend `2b61a02`. The three branch diffs touch disjoint file paths. No branches were merged during this review.

| Surface | Verified backend endpoint |
| --- | --- |
| Financial details and receipts | `GET /api/bookings/{booking}`, `GET /api/bookings/{booking}/receipt?format=financials`, `GET /tourist/bookings/{booking}/receipt`. Ordinary API receipt downloads still return a PDF. |
| Modification and rescheduling | `POST /api/bookings/{booking}/modify/preview` and `.../modify`, plus the equivalent `/tourist/bookings` routes. Reschedule dates are part of the quote. An additional deposit uses existing proof and staff-verification routes. |
| Cancellation | Guest `POST /api/bookings/{booking}/cancel` or `POST /tourist/bookings/{booking}/cancel`, and staff `POST /bookings/{booking}/cancellation-requests/{request}/approve` or `.../decline`. |
| Refunds | `GET /refunds`, `POST /refunds/{request}/approve`, `.../reject`, `.../mark-refunded`, and `.../reopen`. Guest overpayment review uses `POST /api/bookings/{booking}/refund` or its tourist equivalent. |
| Fee settings and discount review | `POST /file-maintenance/policies/settings`, `POST /bookings/{booking}/discount-claims/{claim}/verify`, and `POST /bookings/{booking}/discount-claims/approve-all`. |
| Eligibility and availability | `GET /booking/availability`, `GET /tourist/accommodations/{unit}/check-availability`, and `GET /api/bookings/{booking}/actions` or its tourist equivalent. |

The public v1 names and shapes remain compatible. The completion fixes preserve fractional pesos when converting to centavos, include settled change deposits when calculating cancellation refunds, freeze the cancellation fee and retained amount, and keep one open change deposit per reservation. The tourist form’s explicit room assignments now drive per-room party counts and discount claim ownership. The fee settings form can clear all applicable modification types.

Phase 3 browser checks must include the shared-room admin approval form. At `cc3ceb3`, its approve button submits the decision without `qualifying_amount_centavos` or the required basis note. The backend keeps these claims pending. Wire both inputs into the per-claim form and keep bulk approval limited to eligible claims. At `0f6a014`, the receipt’s registered-guest section queries the lead booking only. Render the roster across the active booking group when showing the group receipt. Connect a guest overpayment action to the existing refund request route if it is exposed in the tourist UI.

The old `finance.refunds.*` screens reference unregistered route names. The active `/refunds` queue is the supported workflow. A separate finance refund console and automatic shared-occupancy discount projections remain outside the verified endpoint set. Unknown statutory savings continue to return null pending staff review.

### Migration and rollout checklist

Apply the following on the authorized integration database, after backup and before browser testing:

- `2026_12_16_130000_create_cancellation_requests_table.php`
- `2026_12_16_131000_create_booking_change_quotes_table.php`
- `2026_12_16_132000_add_discount_verification_basis.php`
- `2026_12_16_133000_create_refund_payout_references_table.php`

Once Phase 3 is authorized, start `revision/integration` from the reviewed backend head and integrate the pinned admin and tourist commits there. The review confirmed that the paths changed by those commits do not overlap the backend or each other. Check the admin basis fields, the printable group roster, the stale-quote and deposit redirects, and the existing refund queue before requesting a merge to main.

Management still needs to approve the shared-occupancy Senior/PWD qualifying basis and confirm VAT registration and exemption treatment, the cancellation fee basis and treatment of any amount above collected funds, which changes should incur a fee, and the deposit verification policy. The backend keeps shared-room deductions pending without a verified basis, caps retained cancellation fees at collectible funds, and waits for an additional deposit to be verified before applying the quoted change.

Final review verification: 379 SQLite tests and 2,922 assertions passed. The isolated MySQL 8.0.42 run passed 46 focused tests and 503 assertions. The two-worker MySQL harness again produced one reservation and one availability conflict for the same room, plus one payout and one cash-flow entry for the same payout reference. The tourist commit's standalone Node suite passed 20 tests. MySQL migrations ran only in the isolated schema. No integration or main merge was performed.
