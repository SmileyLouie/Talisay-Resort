# Phase 1 Audit — Admin & Staff Frontend (`revision/admin-frontend`)

**Agent:** Agent B (Antigravity 1)
**Branch:** `revision/admin-frontend` (baseline `2e8fcf2`)
**Backend contract synced with:** `origin/revision/backend` (`c1b4989`, `6881583`, `ef7ce73`, `95e3502`, `2b61a02`, `docs/backend-contract.md`)

---

## 1. File Ownership & Shared-File Boundaries

- **Agent B owns (will edit):**
  - `talisay-resort/resources/views/refunds/index.blade.php`
  - `talisay-resort/resources/views/finance/refunds.blade.php`
  - `talisay-resort/resources/views/finance/refund-show.blade.php`
  - `talisay-resort/resources/views/bookings/index.blade.php`
  - `talisay-resort/resources/views/bookings/partials/detail-modal-script.blade.php`
  - `talisay-resort/resources/views/bookings/partials/manual-cashier-fields.blade.php`
  - `talisay-resort/resources/views/bookings/partials/manual-guest-roster.blade.php`
  - `talisay-resort/resources/views/bookings/checkins.blade.php`
  - `talisay-resort/resources/views/payments/index.blade.php`
  - `talisay-resort/resources/views/payments/show.blade.php`
  - `talisay-resort/resources/views/partials/price-breakdown.blade.php` (verified: included only by `payments/show.blade.php`)
  - `talisay-resort/resources/views/maintenance/policies.blade.php`
  - `talisay-resort/resources/views/maintenance/downpayment.blade.php`
  - `talisay-resort/resources/views/maintenance/fields.blade.php`
  - `talisay-resort/resources/views/maintenance/vat.blade.php`
  - `talisay-resort/resources/views/settings/index.blade.php`
  - `talisay-resort/resources/views/layouts/app.blade.php` (admin-only layout)
  - `talisay-resort/public/js/admin-revision.js` (new dedicated admin helper script — avoids touching shared `public/js/auto-validate.js`)
  - `talisay-resort/public/css/admin-portal.css` (admin-only stylesheet — additive styles for searchable dropdowns & financial cards)
- **Out of scope (owned by Agent A / Agent C — untouched):**
  - `app/`, `database/`, `routes/`, `tests/` (Agent A — Codex)
  - `resources/views/tourist/`, `resources/views/public/`, `resources/views/pdf/receipt.blade.php`, `resources/views/layouts/tourist.blade.php`, `resources/views/layouts/public.blade.php`, `public/js/auto-validate.js` (Agent C / shared)

---

## 2. Audit Findings, Root Causes & Proposed Solutions

| Area | Existing Behavior | Root Cause | Financial / UX Impact | Proposed Admin Frontend Solution |
| --- | --- | --- | --- | --- |
| **Refunds Queue Modal Input Bug** (`refunds/index.blade.php`) | "Reject Refund #4" reason textarea cannot receive keyboard input. | All per-row Bootstrap modals (`sendRefundModal`, `rejectRefundModal`, `fmOverrideModal`) are rendered **inside `<td>` inside `<table>` inside `.table-responsive`**. `global-auto-search.blade.php` swaps `.table-responsive.innerHTML`, and nested modals inside table cells suffer backdrop/focus-trap/DOM-reparenting failures. | Staff cannot enter a rejection reason and are blocked from processing refunds. | Replace per-row nested modals with dedicated top-level shared modals outside `<table>` and teleported directly to `document.body` on init. Focus the textarea cleanly on `shown.bs.modal`, clear stale backdrops, disable double-submit while processing, and validate inline. |
| **Refund Amounts & Lifecycle** (`refunds/index.blade.php`, `finance/refunds.blade.php`, `finance/refund-show.blade.php`) | Refund amount shows `₱0.00` before approval; pending rows expose `Mark as Refunded`; declined rows expose `Re-Approve` directly to `refunds.approve`. | Web queue only renders `$r->refund_amount` (while finance records populate `requested_amount`/`approved_amount`), bypasses approval before payout, and lacks a distinct reopen workflow. | Eligible refund liability appears erased when pending or declined; payouts can be recorded without prior approval. | Consume Codex contract fields (`eligible_amount_centavos`, `approved_amount_centavos`, `refunded_amount_centavos`, `outstanding_amount_centavos`, with fallback to `refund_amount` / `requested_amount` / `approved_amount ?? refund_amount`). Remove payout action from pending rows. Show **Approve** & **Decline Refund Request** on pending, **Record Refund Completion** on approved/processing, and **Reopen for Review** (`POST /refunds/{id}/reopen`, guarded by `Route::has('refunds.reopen')`) with required `admin_notes` on declined/failed rows. |
| **Admin Booking Modals & Searchable Dropdowns** (`bookings/index.blade.php`, `detail-modal-script.blade.php`) | Manual Booking modal uses multi-step nested dropdowns without search; registered guest lookup hides options until typed and clears on edits; Booking Editor unit/activity menus have no search; Discounts dropdown is a plain `<select>`. | No reusable searchable dropdown component exists for accommodations, customers, activities, or discounts. | Slow front-desk workflow and unnecessary clicks/navigation; risk of picking wrong unit or guest. | Build a lightweight, design-consistent searchable dropdown widget in `public/js/admin-revision.js` applied to registered customer lookup, accommodation (room/cottage) pickers, activity pickers, discount selector, and Booking Editor pickers. Preserve selected values while filtering and show clear empty-search states. |
| **Statuses & Financial Breakdowns** (`bookings/index.blade.php`, `detail-modal-script.blade.php`, `payments/index.blade.php`, `payments/show.blade.php`, `partials/price-breakdown.blade.php`) | Reservation and payment statuses are merged (`Paid` used as booking status). Breakdowns re-derive totals/VAT in Blade & JS, hide overpayments (`Math.max(0, total - paid)`), and do not show completed refunds, net payments, overpayment, refund due, pending discounts, or additional down payment required. | Legacy UI predates the centralized `financials` centavos contract. | Staff confuse confirmed vs fully paid, cannot see overpayments or pending vs approved discounts, and see inconsistent numbers across pages. | Display **Reservation Status** (`Pending`, `Confirmed`, `Checked In`, `Completed`, `Cancelled`, `No-Show`, mapping legacy `paid` → `Confirmed`) and **Payment Status** (`Unpaid`, `Pending Verification`, `Partially Paid`, `Fully Paid`, `Overpaid`) separately. Render all breakdowns from Codex's `financials` centavos contract when present (with exact-centavo compatibility fallback). Never display negative balances — show **Overpayment** distinctly. |
| **Frontend JS Financial & Discount Calculations** (`manual-guest-roster.blade.php`, `detail-modal-script.blade.php`) | `computeManualRosterDiscount()` independently divides room/cottage price by `totalGuests` and sums per-guest claims in JS; `recalcEditorPreview()` recalculates edit totals in JS without discounts/fees/overpayments. | Client-side math was added before backend financial consolidation. | Misleading totals, implied illegal discount stacking or unverified shared-occupancy division, and mismatch with backend billing. | Stop computing authoritative statutory discounts in JS (`manual-guest-roster.blade.php`): flag statutory claims as `Pending verification` / `Backend calculated on save`, prevent duplicate claims per guest or stacking on the same unit, and label editor previews clearly as estimates subject to authoritative backend calculation (showing potential overpayment instead of clamping to ₱0). |
| **Stray Refund File Input & Payment Verification** (`payments/show.blade.php`) | `<input type="file" name="refund_proof">` sits inside the Guest card outside the `#refund` `<form>` (lines 943–946). | HTML markup bug during previous edit. | Refund receipt uploads are never submitted and appear on unrelated payments. | Move `refund_proof` inside the `#refund` `<form>` and hide it when no refund action applies. Add 13-digit GCash `Transaction Reference Number` inline validation on `balance_reference` and `manualPayRef`. |
| **Cancellation Request Review & Discount Review** (`detail-modal-script.blade.php`, `payments/show.blade.php`) | No UI for pending guest cancellation requests (`pending_review` -> Approve / Decline with reason). Discount review does not clearly separate Applied Discount vs Pending Discount / Estimated Additional Savings vs Projected Remaining Balance, and omits decline reason in booking modal. | Cancellation previously cancelled immediately; pending discount UI lacked projected savings & basis review cues. | Staff cannot review pending cancellation requests from booking details or evaluate mixed-occupancy statutory claims safely. | Add a Cancellation Request review panel in Booking Detail Modal consuming `cancellation_request` and posting to `/bookings/{booking}/cancellation-requests/{id}/approve` and `.../decline` (with required `reason`). Upgrade Discount Claim cards to distinguish Applied vs Pending / Pending Basis Review and require a reason when declining. |
| **Charge & Policy Maintenance** (`maintenance/policies.blade.php`, `maintenance/downpayment.blade.php`, `settings/index.blade.php`) | Policies page supports cancellation window, refund tiers, refund admin fee (0–50%), and max reschedules (0–10), but lacks separate configurable Modification Fee %, Rescheduling Fee %, Cancellation Fee %, applicable modification types, active toggles, and effective date. | Policy maintenance predates the separate percentage-based fee architecture. | Resort cannot configure modification/reschedule/cancellation fees separately or validate invalid percentages inline. | Add a structured **Modification, Rescheduling & Cancellation Fee Maintenance** card in `maintenance/policies.blade.php` with percentage inputs (0–100%, inline validation rejecting <0 or >100 and clearing on fix), active toggles, applicable modification types, effective date, and explicit calculation basis notice (net accommodation value before adjustment; historical snapshots preserved). |
| **Wording, Noise & Asset Hygiene** (`layouts/app.blade.php` & all admin views) | `admin-portal.css` is loaded 4 times in `layouts/app.blade.php`. Legacy wording persists (`Downpayment`, `Reject Refund`, `Mark as Refunded`, `Total Balance`, `Transaction Number`, `Paid` booking status). | Incremental patches without terminology pass. | Redundant CSS fetches and inconsistent terminology between staff and tourists. | Load `admin-portal.css` once; load `admin-revision.js` once; standardize all admin labels per Section 17 wording table. |

---

## 3. Backend Contract Verification Against `origin/revision/backend` (`829de46`)

1. **Verified & directly wired (live in `revision/backend` `829de46`):**
   - `Booking::financialSummary(true)` returning `financials` (`*_centavos` keys), `reservation_status`, and `payment_status` — consumed in `bookings/index.blade.php`, `detail-modal-script.blade.php`, `payments/show.blade.php`, and `partials/price-breakdown.blade.php`.
   - `Booking::cancellationRequest()` + `POST /bookings/{booking}/cancellation-requests/{cancellationRequest}/approve` and `.../decline` (`reason`, guarded by `permission:bookings,cancel`).
   - `POST /bookings/{booking}/discount-claims/{claim}/verify` (`decision`, `qualifying_amount_centavos`, `note`) — wired into both `bookings/partials/detail-modal-script.blade.php` (fixing sibling-unit `booking_id` and `BookingDiscountClaim::$status`/`$discount_name`) and `payments/show.blade.php` with live client-side validation (`AdminRev.validateDiscountClaimApproval` / `bindDiscountClaimApprovalForm`) enforcing shared-accommodation qualifying charge + required calculation basis note, charge-bucket eligibility ceiling, guest assignment checks, and non-stacking duplicate-bucket confirmation. Bulk `bookings.discount-claims-approve-all` is restricted to single-guest, non-overlapping eligible claims.
   - `POST /refunds/{refundRequest}/approve` (`approved_amount_centavos`, `admin_notes`, `force_majeure_override`), `POST .../reject` (pending only, requires `admin_notes`), `POST .../mark-refunded` (approved/processing only, requires `payout_reference`, optional `payout_proof_image` & `admin_notes`), and `POST .../reopen` (`refunds.reopen`, declined/failed without payout only, requires `admin_notes`).
   - Replaced all unregistered legacy `finance.refunds.*` route calls in `finance/refund-show.blade.php`, `finance/refunds.blade.php`, `finance/hub.blade.php`, and `finance/overview.blade.php` with the canonical registered `refunds.*` and `payments.show` routes.
   - Policy fee persistence in `WebFileMaintenanceController::savePolicySettings`: `modification_fee_percent`, `reschedule_fee_percent`, `cancellation_fee_percent` (0..100, required), `modification_fee_types[]` (`upgrade`, `downgrade`, `add_unit`, `remove_unit`, `activity`, JSON-encoded in `SystemSetting`, supporting empty selection clearing), `max_reschedules_per_booking`, and `refund_admin_fee_percent`.
   - 13-digit ASCII GCash reference validation.
2. **Remaining Phase 3 integration items (not owned by Agent B):**
   - Merge `revision/backend` + `revision/admin-frontend` + `revision/tourist-frontend` into `revision/integration`.
   - Run additive backend migrations (`2026_12_16_130000_create_cancellation_requests_table.php`, `2026_12_16_131000_create_booking_change_quotes_table.php`, `2026_12_16_132000_add_verification_basis_to_booking_discount_claims.php` if present) on the development/testing database.
   - Execute full PHPUnit suite and live browser QA on `http://127.0.0.1:8001` (with `vendor/` and DB available).

## 4. Open Resort Business Policy Decisions (Documented, Not Hardcoded)

- Confirmed VAT registration & VAT-exempt treatment for Senior/PWD mixed-occupancy bookings.
- Approved qualifying-charge calculation basis for mixed-occupancy Senior/PWD claims (held as pending review until verified by authorized staff).
- Whether modification fees apply to upgrades/additions (UI defaults to unchecked for upgrades/additions, configurable by admin).
- Whether unpaid cancellation fees exceeding verified payments are capped at amount received or billed as collectible balance.
