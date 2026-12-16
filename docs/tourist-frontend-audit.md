# Talisay Beach Resort — Phase 1 Audit Report (Tourist Frontend)

**Agent:** Agent C — Antigravity 2  
**Branch:** `revision/tourist-frontend` (baseline `main` at `2e8fcf2`)  
**Backend Contract Reference:** `origin/revision/backend:docs/backend-contract.md` (v1)  
**Environment Note:** This workstation has no project database. Findings are derived from source code audit and aligned to the published backend contract. Database-backed integration testing will run on Laptop 1 during Phase 3.

---

## 1. File Ownership & Coordination

- **Agent C owns (edited on `revision/tourist-frontend`):**
  - `public/js/tourist-financials.js` (new shared tourist contract, validation & formatting module)
  - `public/css/client-resort.css` (unavailability card readability fix — dimming without unreadable blur)
  - `resources/views/tourist/bookings.blade.php`
  - `resources/views/tourist/accommodation-detail.blade.php`
  - `resources/views/public/booking.blade.php`
  - `resources/views/public/booking-receipt.blade.php`
  - `resources/views/public/pay-send.blade.php`
  - `resources/views/public/pay-checkout.blade.php`
  - `resources/views/public/gcash-qr-pay.blade.php`
  - `resources/views/public/terms.blade.php`
  - `resources/views/pdf/receipt.blade.php`
  - `resources/views/partials/guest-manifest-fields.blade.php`
  - `resources/views/partials/guest-payment-fields.blade.php`
  - `resources/views/partials/confirm-receipt.blade.php`
  - `tests/tourist-frontend/` (Node.js isolated mock-fixture tests for tourist frontend logic)
- **Untouched (owned by Agent A / Agent B):**
  - `app/`, `database/migrations/`, `routes/`, backend PHP tests (Agent A)
  - Admin/staff Blade views, `partials/price-breakdown.blade.php`, refund management UI, maintenance views (Agent B)

---

## 2. Root-Cause Audit Summary

| Area | Existing Behavior | Root Cause | Financial / UX Impact | Planned Fix |
| --- | --- | --- | --- | --- |
| **Reservation Cards (`/tourist/bookings`)** | Shows only `Total Cost` and raw `booking->status` (`paid`), plus redundant `Downpayment` / `Pay Now` pills. | Template does not consume unified `financials`, separates neither reservation vs payment status, nor surfaces `remaining_balance`, `overpayment`, `pending_discounts`, or cancellation request state. | Customers cannot identify remaining balance or overpayment; partially paid confirmed stays look either fully `PAID` or ambiguous. | Consume `financials` (`*_centavos`) with safe legacy fallback; display `Confirmed` + separate `Payment Status`; highlight Booking Total, Total Paid, Remaining Balance, Overpayment, Pending Discounts, and active requests only when present. |
| **Modification & Rescheduling Modal** | Independently recomputes stay diffs in JS (`liveTotal - modifyCurrentCost`), labels booking total as `"Paid total"`, lacks remove-unit support, lacks review confirmation dialog, lacks discard-changes dialog, uses browser `alert()`. | Frontend duplicated backend math and subtracted discounted/paid totals from gross rates; never called `POST .../modify/preview` or sent `quote_token` / `Idempotency-Key`. | Wrong totals on discounted/partial-paid bookings; accidental double submissions; stale prices silently accepted; closing modal silently wipes edits. | Integrate `POST /tourist/bookings/{booking}/modify/preview` + `quote_token` + `Idempotency-Key`; handle `409 stale_quote` and `409 room_unavailable`; add review confirmation dialog and exact `"Discard unsaved changes?"` modal; support `remove_booking_ids[]`; consume `GET .../actions` for Layer 1 early validation. |
| **Availability Validation (`/booking`)** | Calls `GET /booking/availability` without date/time query params; blurs unavailable cards with `filter: blur(2px)`; typo `paintBar()` prevents pick-bar sync when a selected room becomes unavailable. | Frontend did not pass `check_in`/`check_out`/`hour_start`/`hours_count` or read `data.availability[unitId]`; CSS applied `blur(2px)` over entire card content. | Unavailable rooms (e.g., ROOM 2 overnight/hourly conflicts) can be mis-shown or unreadable; customers hit errors late in the flow. | Query `GET /booking/availability` with selected dates/hours immediately on change; read `data.availability[unitId]`; visually dim unavailable cards while preserving text readability; disable controls; display `Unavailable` label and customer-friendly message without exposing other bookings. |
| **Guest Information & Discounts** | Guest manifest is hidden behind an optional toggle; Guest #1 is always forced as Primary Booker; no room assignment per guest; statutory ID discounts say `"ID proof ready · Applied"`; hardcoded `"50% Downpayment"` lock copy. | No `booker_is_staying` toggle; no automatic row sync with declared guest count; no per-unit capacity or duplicate-claim checks; statutory discounts not distinguished as Pending Review. | Booker who is not staying could claim discount; regular guests confused; duplicate statutory discounts on same person/unit possible; customers think pending ID discount is already applied. | Auto-display authenticated account info with `"I am joining this reservation"` toggle; auto-generate rows for declared guest count; collect name, classification (Regular / Senior / PWD), assigned accommodation, and ID only when required; validate counts/capacity/duplicates inline; clearly separate Applied vs Pending discounts. |
| **13-Digit Transaction Reference** | `guest-payment-fields.blade.php` and `tourist/bookings.blade.php` use `<input type="number" name="reference_number">`; JS strips non-digits (`raw.replace(/\D+/g, '')`) before checking length. | Numeric input drops leading zeroes and ignores `maxlength`; digit-stripping allows alphabetic characters like `ABC1234567890123`. | Corrupts leading-zero GCash references; accepts malformed references client-side. | Change all reference inputs to `type="text" inputmode="numeric"`; validate strictly `/^[0-9]{13}$/` for GCash (preserving leading zeroes and keeping provider-specific rules for other channels); show exact label, helper, and inline error that clears immediately on correction. |
| **Cancellation & Refund Tracking** | Cancel modal claims immediate room release; refund tracker displays single `refund_amount` which can show ₱0.00 before approval; lacks recovery/reconsideration messaging. | UI assumed direct cancellation instead of review lifecycle, and lacked distinct eligible/approved/refunded/outstanding display fields. | Customers think booking is cancelled before approval, or think ₱0 refund is owed while pending approval; unclear next steps on declined refunds. | Implement cancellation review request UI (`pending_review` / `approved` / `declined`), lock competing actions while pending, and render full refund breakdown (`eligible`, `approved`, `refunded`, `outstanding`, status message, decline reason, next step). |
| **Receipts & Printable Documents** | `booking-receipt.blade.php` has no Back button; `confirm-receipt.blade.php` says `"Official Booking Receipt"`; `pdf/receipt.blade.php` and web receipt recompute VAT/balance ad hoc and omit refunds, overpayment, pending discounts, and fees. | Templates predated unified `financials` contract and lacked print-hidden Back button and BIR non-invoice disclaimer consistency. | Discrepancies across booking summary, web receipt, and printable PDF; misrepresents internal summary as official receipt. | Align all receipt/summary templates to `financials` (with safe fallback), distinguish Booking Summary vs Payment Receipt, clearly mark non-official tax invoice, and add print-hidden Back button. |
| **Wording & Noise** | Uses `Downpayment`, `Balance at check-in`, `Paid total`, `Maximum allowed reschedules (1) reached`, `Dates Unavailable / Conflict`, `Txn / reference`, browser `alert()`. | Inconsistent terminology across historical templates. | Confuses customers and leaks awkward/technical labels. | Standardize all tourist-facing terminology to the Section 17 standard across all owned templates. |

---

## 3. Dependencies & Unresolved Business Policies

- **Backend dependencies (Agent A — `revision/backend`):**
  - `financials` object (`*_centavos`, `pending_discounts`, `projected_remaining_balance_centavos`, `lines`), `reservation_status`, `payment_status` on Blade booking/receipt data.
  - `GET /tourist/bookings/{booking}/actions`
  - `GET /booking/availability` query-param mode returning `availability[unitId]`
  - `POST /tourist/bookings/{booking}/modify/preview` returning `current`, `proposed`, `quote_token`, `expires_at`
  - `POST /tourist/bookings/{booking}/modify` accepting `quote_token`, `Idempotency-Key` / `idempotency_key`, `remove_booking_ids[]`, returning `409` (`stale_quote`, `room_unavailable`, `action_unavailable`, `duplicate_submission`)
  - `POST /tourist/bookings/{booking}/cancel` returning `202` with `cancellation_request`
  - Refund row fields: `eligible_amount_centavos`, `approved_amount_centavos`, `refunded_amount_centavos`, `outstanding_amount_centavos`, normalized statuses
  - **Backward Compatibility Guarantee:** All Agent C Blade templates and JS modules read the new backend contract fields first and gracefully fall back to existing `main` fields/endpoints so there are zero runtime errors before or after branch merge.
- **Unresolved resort business policies (documented for management sign-off, NOT hardcoded):**
  1. Verified resort VAT registration status and inclusive vs exclusive price treatment.
  2. Approved statutory discount qualifying base for mixed-occupancy shared rooms/cottages (kept as `Pending Discount` with undetermined estimate when basis is unconfigured).
  3. Cancellation fee basis and handling when fee exceeds amount paid.
  4. Rescheduling fee basis and whether adding/upgrading rooms incurs zero modification fee.
  5. Whether additional down payment requires verified payment before committing a modification.
