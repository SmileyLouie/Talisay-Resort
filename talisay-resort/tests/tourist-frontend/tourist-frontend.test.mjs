import { describe, it } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

const rootDir = path.resolve(import.meta.dirname, '..', '..');
const modSource = fs.readFileSync(path.join(rootDir, 'public', 'js', 'tourist-financials.js'), 'utf8');
const sandbox = { globalThis: {} };
sandbox.window = sandbox.globalThis;
sandbox.self = sandbox.globalThis;
vm.runInNewContext(modSource, sandbox, { filename: 'tourist-financials.js' });
const touristMod = sandbox.globalThis.TalisayTourist;
const fixtures = JSON.parse(fs.readFileSync(path.join(import.meta.dirname, 'fixtures.json'), 'utf8'));

describe('Suite A — Financial Contract Parsing & 13-Digit Transaction Reference Validation', () => {
    it('formats centavos accurately and preserves null vs zero', () => {
        assert.equal(touristMod.centavosToPesos(1000000), 10000);
        assert.equal(touristMod.centavosToPesos(0), 0);
        assert.equal(touristMod.centavosToPesos(null), null);
        assert.equal(touristMod.formatCentavos(500000), '₱5,000.00');
        assert.equal(touristMod.formatCentavos(0), '₱0.00');
        assert.equal(touristMod.formatCentavos(null), '—');
    });

    it('normalizes confirmed partially-paid fixture without conflating confirmation with full payment', () => {
        const fin = touristMod.normalizeFinancials(fixtures.confirmed_partial_booking);
        const res = touristMod.reservationStatusMeta(fixtures.confirmed_partial_booking.reservation_status);
        const pay = touristMod.paymentStatusMeta(fixtures.confirmed_partial_booking.payment_status);

        assert.equal(res.label, 'Confirmed');
        assert.equal(touristMod.reservationStatusMeta('paid').label, 'Confirmed');
        assert.equal(pay.label, 'Partially Paid');
        assert.equal(fin.booking_total_centavos, 1000000);
        assert.equal(fin.verified_payments_centavos, 500000);
        assert.equal(fin.remaining_balance_centavos, 500000);
        assert.equal(fin.overpayment_centavos, 0);
    });

    it('validates 13-digit GCash transaction references strictly as strings preserving leading zeroes', () => {
        const leadingZero = touristMod.validateTransactionReference('gcash', '0012345678901');
        assert.equal(leadingZero.valid, true);
        assert.equal(leadingZero.value, '0012345678901');

        assert.equal(touristMod.validateTransactionReference('gcash', '123456789012').valid, false); // 12 digits
        assert.equal(touristMod.validateTransactionReference('gcash', '12345678901234').valid, false); // 14 digits
        assert.equal(touristMod.validateTransactionReference('gcash', 'ABC1234567890').valid, false); // alphabetic
        assert.equal(touristMod.validateTransactionReference('gcash', 'ABC1234567890123').valid, false); // 13 digits + letters MUST FAIL
        assert.equal(touristMod.validateTransactionReference('gcash', '1234 5678 90123').valid, false); // spaces
        assert.equal(touristMod.validateTransactionReference('gcash', '123456789012').message, 'Please enter exactly 13 digits.');
    });

    it('keeps provider-specific alphanumeric rules for non-13-digit methods like GoTyme', () => {
        assert.equal(touristMod.validateTransactionReference('gotyme', 'GTY-2026-99881').valid, true);
        assert.equal(touristMod.validateTransactionReference('gotyme', '123').valid, false);
    });
});

describe('Suite B — Guest Information & Statutory Discount Validation', () => {
    const twoUnits = [
        { id: 1, name: 'Room 1', totalOccupancy: 2 },
        { id: 2, name: 'Room 2', totalOccupancy: 2 },
    ];

    it('requires no ID documents for regular guests', () => {
        const res = touristMod.validateGuestManifest([
            { first_name: 'Juan', last_name: 'Dela Cruz', classification: 'regular', assigned_unit_id: '1' },
            { first_name: 'Maria', last_name: 'Santos', classification: 'regular', assigned_unit_id: '1' },
        ], twoUnits, 2, { bookerIsStaying: true });
        assert.equal(res.valid, true);
    });

    it('rejects non-staying booker claiming statutory discount', () => {
        const res = touristMod.validateGuestManifest([
            { first_name: 'Booker', last_name: 'User', classification: 'senior_citizen', requires_id: true, id_number: 'SC-101', has_proof: true, is_booker: true, assigned_unit_id: '1' },
        ], [twoUnits[0]], 1, { bookerIsStaying: false });
        assert.equal(res.valid, false);
        assert.match(res.errors[0].message, /Only guests staying/i);
    });

    it('prevents duplicate statutory discount ID numbers and duplicate claims for the same guest', () => {
        const res = touristMod.validateGuestManifest([
            { first_name: 'Elena', last_name: 'Reyes', age: '65', classification: 'senior_citizen', requires_id: true, id_number: 'SC-9001', has_proof: true, assigned_unit_id: '1' },
            { first_name: 'Pedro', last_name: 'Reyes', age: '67', classification: 'senior_citizen', requires_id: true, id_number: 'sc-9001', has_proof: true, assigned_unit_id: '1' },
        ], [twoUnits[0]], 2, { bookerIsStaying: true });
        assert.equal(res.valid, false);
        assert.ok(res.errors.some((e) => /Duplicate ID number/i.test(e.message)));
    });

    it('prevents assigning the same guest to conflicting accommodations and enforces capacity', () => {
        const conflict = touristMod.validateGuestManifest([
            { first_name: 'Ana', last_name: 'Cruz', classification: 'regular', assigned_unit_id: '1' },
            { first_name: 'Ana', last_name: 'Cruz', classification: 'regular', assigned_unit_id: '2' },
        ], twoUnits, 2, { bookerIsStaying: true });
        assert.equal(conflict.valid, false);
        assert.ok(conflict.errors.some((e) => /multiple accommodations/i.test(e.message)));

        const overCap = touristMod.validateGuestManifest([
            { first_name: 'G1', last_name: 'A', classification: 'regular', assigned_unit_id: '1' },
            { first_name: 'G2', last_name: 'B', classification: 'regular', assigned_unit_id: '1' },
            { first_name: 'G3', last_name: 'C', classification: 'regular', assigned_unit_id: '1' },
        ], twoUnits, 3, { bookerIsStaying: true });
        assert.equal(overCap.valid, false);
        assert.ok(overCap.errors.some((e) => /allows up to 2 guests/i.test(e.message)));
    });

    it('rejects Senior Citizen claim when age is below 60', () => {
        const res = touristMod.validateGuestManifest([
            { first_name: 'Mark', last_name: 'Lim', age: '45', classification: 'senior_citizen', requires_id: true, id_number: 'SC-44', has_proof: true, assigned_unit_id: '1' },
        ], [twoUnits[0]], 1, { bookerIsStaying: true });
        assert.equal(res.valid, false);
        assert.ok(res.errors.some((e) => /age 60 or above/i.test(e.message)));
    });

    it('enforces multi-unit explicit guest-to-room assignments and adult-per-unit rules matching 829de46', () => {
        // Missing adult in Room 2 (both guests put in Room 1)
        const noAdultRoom2 = touristMod.validateGuestManifest([
            { first_name: 'Mara', last_name: 'Reyes', age: '34', classification: 'regular', assigned_unit_id: '1' },
            { first_name: 'Lina', last_name: 'Cruz', age: '68', classification: 'senior_citizen', requires_id: true, id_number: 'OSCA-123', has_proof: true, assigned_unit_id: '1' },
        ], twoUnits, 2, { bookerIsStaying: false, requireFullMatch: true, requireAdultPerUnit: true });
        assert.equal(noAdultRoom2.valid, false);
        assert.ok(noAdultRoom2.errors.some((e) => /at least one adult to Room 2/i.test(e.message)));

        // Valid assignment across Room 1 and Room 2 with senior claimant in Room 2
        const validSplit = touristMod.validateGuestManifest([
            { first_name: 'Mara', last_name: 'Reyes', age: '34', classification: 'regular', assigned_unit_id: '1' },
            { first_name: 'Lina', last_name: 'Cruz', age: '68', classification: 'senior_citizen', requires_id: true, id_number: 'OSCA-123', has_proof: true, assigned_unit_id: '2' },
        ], twoUnits, 2, { bookerIsStaying: false, requireFullMatch: true, requireAdultPerUnit: true });
        assert.equal(validSplit.valid, true);
    });

    it('formats pending statutory discounts with undetermined bases without treating them as zero or approved', () => {
        const fin = touristMod.normalizeFinancials(fixtures.group_pending_undetermined_statutory);
        const summary = touristMod.formatPendingDiscountSummary(fin.pending_discounts, fin.projected_remaining_balance_centavos);
        assert.equal(summary.hasPending, true);
        assert.equal(summary.hasUndetermined, true);
        assert.equal(summary.isApplied, false);
        assert.equal(summary.items.length, 1);
        assert.equal(summary.items[0].undetermined, true);
        assert.equal(summary.items[0].isApproved, false);
        assert.equal(summary.items[0].additional_savings_centavos, null);
        assert.doesNotMatch(summary.items[0].displaySavings, /₱0\.00/);
        assert.match(summary.items[0].displaySavings, /to be determined upon verification/i);
        assert.match(summary.projectedBalanceLabel, /to be determined after verification/i);

        // Known estimate contrast
        const known = touristMod.formatPendingDiscountSummary(
            [{ claim_id: 15, booking_id: 202, guest_id: 9, status: 'pending', additional_savings_centavos: 50000 }],
            335000
        );
        assert.equal(known.hasUndetermined, false);
        assert.equal(known.items[0].displaySavings, 'Est. −₱500.00');
        assert.equal(known.projectedBalanceLabel, '₱3,350.00');
    });
});

describe('Suite C & D — Modifications, Overpayments, Stale Quotes & Availability', () => {
    it('detects unchanged vs changed modification selections accurately', () => {
        const initial = { unit_id: 2, activity_ids: [1, 3], check_in: '2026-12-20', check_out: '2026-12-22' };
        assert.equal(touristMod.hasModificationChanges(initial, {
            unit_id: '2', activity_ids: ['3', '1'], add_unit_ids: [], remove_booking_ids: [],
            extend_on: false, reschedule_on: false,
        }), false);
        assert.equal(touristMod.hasModificationChanges(initial, {
            unit_id: '2', activity_ids: ['1', '3'], add_unit_ids: ['4'], remove_booking_ids: [],
            extend_on: false, reschedule_on: false,
        }), true);
        assert.equal(touristMod.hasModificationChanges(initial, {
            unit_id: '2', activity_ids: ['1', '3'], add_unit_ids: [], remove_booking_ids: ['102'],
            extend_on: false, reschedule_on: false,
        }), true);
    });

    it('preserves overpayment credit and additional deposit distinctions from backend fixtures', () => {
        const down = touristMod.normalizeFinancials(fixtures.downgrade_overpayment);
        assert.equal(down.remaining_balance_centavos, 0);
        assert.equal(down.overpayment_centavos, 180000);
        assert.equal(touristMod.paymentStatusMeta(fixtures.downgrade_overpayment.payment_status).label, 'Overpaid');

        const up = touristMod.normalizeFinancials(fixtures.upgrade_additional_deposit.proposed);
        assert.equal(up.additional_deposit_centavos, 90000);
        assert.equal(up.remaining_balance_centavos, 630000);
        assert.equal(up.pending_discounts.length, 1);
        assert.equal(up.projected_remaining_balance_centavos, null);
    });

    it('parses 409 stale_quote and sanitizes technical / other-booking error messages', () => {
        const stale = touristMod.parseApiError(409, {
            code: 'stale_quote',
            message: 'Quote expired. Please review the updated total.',
            quote: fixtures.upgrade_additional_deposit,
        });
        assert.equal(stale.code, 'stale_quote');
        assert.equal(stale.quote.quote_token, 'qt-mock-upgrade-001');

        const openDeposit = touristMod.parseApiError(409, {
            code: 'duplicate_submission',
            message: 'This reservation already has a change awaiting its deposit.',
        });
        assert.equal(openDeposit.code, 'duplicate_submission');
        assert.equal(openDeposit.message, 'This reservation already has a change awaiting its deposit.');

        const leaked = touristMod.sanitizeCustomerMessage(
            'SQLSTATE[23000]: Integrity constraint violation on booking TBR-998812',
            'Room 2 is unavailable for your selected dates.'
        );
        assert.equal(leaked, 'Room 2 is unavailable for your selected dates.');
    });

    it('blocks ROOM 2 Dec 17-18 via backend availability map and handles hourly/overnight fallback', () => {
        const room2 = { id: 2, name: 'Room 2', isAvailable: true, ranges: fixtures.availability_room2_blocked.units['2'] };
        const res = touristMod.evaluateUnitAvailability(room2, fixtures.availability_room2_blocked.availability, {
            check_in: '2026-12-17', check_out: '2026-12-18', stay_type: 'night',
        });
        assert.equal(res.available, false);
        assert.equal(res.label, 'Unavailable');
        assert.equal(res.message, 'Room 2 is unavailable for your selected dates. Please choose another room or change your dates.');

        // Hourly overlap before checkout boundary (10:00 < 12:00 checkout on Dec 18)
        const morningOverlap = touristMod.evaluateUnitAvailability(room2, {}, {
            check_in: '2026-12-18', check_out: '2026-12-19', stay_type: 'hour', hour_start: '10:00', hours_count: 2, check_out_time: '12:00',
        });
        assert.equal(morningOverlap.available, false);

        // Hourly booking after checkout boundary (14:00 >= 12:00 on Dec 18)
        const afternoonFree = touristMod.evaluateUnitAvailability(room2, {}, {
            check_in: '2026-12-18', check_out: '2026-12-19', stay_type: 'hour', hour_start: '14:00', hours_count: 2, check_out_time: '12:00',
        });
        assert.equal(afternoonFree.available, true);
    });
});

describe('Suite E & F — Cancellation Request & Refund Lifecycle Statuses', () => {
    it('maps cancellation request statuses with clear customer messages', () => {
        const pending = touristMod.cancellationStatusMeta('pending_review');
        assert.equal(pending.label, 'Cancellation Pending Review');
        assert.equal(pending.message, 'Your cancellation request has been submitted. Your reservation remains active until the request is approved.');
        assert.equal(touristMod.cancellationStatusMeta('declined').label, 'Cancellation Declined');
    });

    it('maps legacy and contract refund states and preserves non-zero eligible amount before approval', () => {
        assert.equal(touristMod.refundStatusMeta('pending').key, 'pending_review');
        assert.equal(touristMod.refundStatusMeta('refunded').key, 'completed');
        assert.equal(touristMod.refundStatusMeta('rejected').key, 'declined');
        assert.equal(touristMod.refundStatusMeta('approved').message, 'Your refund has been approved and is awaiting processing.');
        assert.equal(touristMod.refundStatusMeta('completed').message, 'Your refund has been completed.');
        assert.equal(touristMod.refundStatusMeta('additional_information_required').label, 'Additional Information Required');
        assert.equal(touristMod.refundStatusMeta('failed').label, 'Transfer Failed');

        const rf = fixtures.cancellation_refund_pending;
        assert.equal(touristMod.formatCentavos(rf.eligible_amount_centavos), '₱3,600.00');
        assert.equal(touristMod.formatCentavos(rf.approved_amount_centavos, 'Pending'), 'Pending');
        assert.equal(touristMod.formatCentavos(rf.refunded_amount_centavos), '₱0.00');
        assert.equal(touristMod.formatCentavos(rf.outstanding_amount_centavos), '₱3,600.00');
    });
});

describe('Suite G — Blade Templates, CSS & Wording Integrity Audit', () => {
    const ownedViews = [
        'resources/views/tourist/bookings.blade.php',
        'resources/views/tourist/accommodation-detail.blade.php',
        'resources/views/public/booking.blade.php',
        'resources/views/public/booking-receipt.blade.php',
        'resources/views/public/pay-send.blade.php',
        'resources/views/public/pay-checkout.blade.php',
        'resources/views/public/gcash-qr-pay.blade.php',
        'resources/views/public/terms.blade.php',
        'resources/views/pdf/receipt.blade.php',
        'resources/views/partials/guest-manifest-fields.blade.php',
        'resources/views/partials/guest-payment-fields.blade.php',
        'resources/views/partials/confirm-receipt.blade.php',
    ];

    it('contains zero numeric reference_number inputs and zero misrepresented official receipts', () => {
        for (const rel of ownedViews) {
            const content = fs.readFileSync(path.join(rootDir, rel), 'utf8');
            assert.doesNotMatch(content, /<input[^>]+type="number"[^>]+name="reference_number"/i, `Found type="number" reference_number in ${rel}`);
            assert.doesNotMatch(content, /Official Booking Receipt/i, `Found "Official Booking Receipt" in ${rel}`);
            assert.doesNotMatch(content, /Dates Unavailable \/ Conflict/i, `Found conflict wording in ${rel}`);
        }
    });

    it('includes Back buttons and @media print hiding on printable receipt views', () => {
        for (const rel of ['resources/views/public/booking-receipt.blade.php', 'resources/views/pdf/receipt.blade.php']) {
            const content = fs.readFileSync(path.join(rootDir, rel), 'utf8');
            assert.match(content, /@media print/, `Missing @media print in ${rel}`);
            assert.match(content, /window\.history\.back\(\)/, `Missing Back button navigation in ${rel}`);
            assert.match(content, /not an official BIR/i, `Missing non-official invoice disclaimer in ${rel}`);
        }
    });

    it('includes modification contract hooks and exact discard dialog text in tourist/bookings.blade.php', () => {
        const content = fs.readFileSync(path.join(rootDir, 'resources/views/tourist/bookings.blade.php'), 'utf8');
        assert.match(content, /Discard unsaved changes\?/);
        assert.match(content, /Your changes have not been saved\. Your original reservation will remain unchanged\./);
        assert.match(content, /\/modify\/preview/);
        assert.match(content, /Idempotency-Key/);
        assert.match(content, /quote_token/);
        assert.match(content, /\/actions/);
        assert.match(content, /remove_booking_ids\[\]/);
        assert.match(content, /awaiting_payment/);
        assert.match(content, /checkout_url/);
        assert.match(content, /buildModifyContractSelection/);
        assert.doesNotMatch(content, /Paid total/i);
    });

    it('preserves readability of unavailable accommodation cards in client-resort.css (no blur on .lp-room-row.is-unavailable)', () => {
        const css = fs.readFileSync(path.join(rootDir, 'public/css/client-resort.css'), 'utf8');
        const match = css.match(/\.lp-room-row\.is-unavailable>\*:not\(\.lp-unavailable-badge\)\s*\{[^}]*\}/);
        assert.ok(match, 'Expected .lp-room-row.is-unavailable rule');
        assert.doesNotMatch(match[0], /blur\(/i, 'Unavailable room cards must not blur accommodation details unreadable');
    });

    it('renders multi-unit group guests, room assignments, single group total, and undetermined pending discounts across receipt views', () => {
        for (const rel of [
            'resources/views/public/booking-receipt.blade.php',
            'resources/views/pdf/receipt.blade.php',
            'resources/views/partials/confirm-receipt.blade.php',
        ]) {
            const content = fs.readFileSync(path.join(rootDir, rel), 'utf8');
            assert.match(content, /groupSiblings/, `Expected groupSiblings() resolution in ${rel}`);
            assert.match(content, /flatMap\(/, `Expected group-wide guest aggregation via flatMap in ${rel}`);
            assert.match(content, /Registered Guest List/, `Expected Registered Guest List heading in ${rel}`);
            assert.match(content, /unit_label/, `Expected per-guest accommodation assignment display in ${rel}`);
            assert.match(content, /to be determined upon verification/i, `Expected undetermined pending discount wording in ${rel}`);
            assert.doesNotMatch(content, /\$booking->guests\(\)->with/, `Must not query lead-only $booking->guests() in ${rel}`);
        }

        // Verify My Bookings collapses groups by group_reference_no first so group totals are never duplicated
        const myBookings = fs.readFileSync(path.join(rootDir, 'resources/views/tourist/bookings.blade.php'), 'utf8');
        const refPos = myBookings.indexOf("if (! empty($bItem->group_reference_no))");
        const payPos = myBookings.indexOf("elseif ($leadPayId > 0");
        assert.ok(refPos > 0 && payPos > refPos, 'group_reference_no must take precedence over paid_with when collapsing group booking cards');
        assert.match(myBookings, /formatPendingDiscountSummary/, 'Modify review modal should use formatPendingDiscountSummary');
    });

    it('has balanced @if/@endif and @foreach/@endforeach directives across all modified Blade files', () => {
        for (const rel of ownedViews) {
            const content = fs.readFileSync(path.join(rootDir, rel), 'utf8');
            const ifs = (content.match(/@if\s*\(/g) || []).length;
            const endifs = (content.match(/@endif\b/g) || []).length;
            assert.equal(ifs, endifs, `Unbalanced @if/@endif in ${rel}: ${ifs} vs ${endifs}`);

            const fore = (content.match(/@foreach\s*\(/g) || []).length;
            const endfore = (content.match(/@endforeach\b/g) || []).length;
            assert.equal(fore, endfore, `Unbalanced @foreach/@endforeach in ${rel}: ${fore} vs ${endfore}`);
        }
    });
});
