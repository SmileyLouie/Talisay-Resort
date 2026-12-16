/*
 * Talisay Beach Resort — Tourist Frontend Financial Contract, Status Mapping & Early Validation
 * Shared UMD module (browser: window.TalisayTourist, Node tests: module.exports).
 *
 * IMPORTANT: Authoritative financial calculations live in the backend (Agent A).
 * This module formats backend `financials` (`*_centavos`) payloads, maps statuses
 * and terminology consistently, and performs client-side Layer 1 / Layer 2 input validation.
 */
(function (root, factory) {
    const api = factory();
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    }
    if (root) {
        root.TalisayTourist = api;
    }
}(typeof globalThis !== 'undefined' ? globalThis : (typeof self !== 'undefined' ? self : this), function () {
    'use strict';

    const THIRTEEN_DIGIT_METHODS = new Set(['gcash', 'gcash_manual']);

    const CUSTOMER_MESSAGES = {
        cancellation_requested: 'Your cancellation request has been submitted. Your reservation remains active until the request is approved.',
        payment_submitted: 'Your payment has been submitted for verification.',
        payment_verified: 'Your payment has been verified.',
        discount_pending: 'Your discount request is under review.',
        refund_approved: 'Your refund has been approved and is awaiting processing.',
        refund_completed: 'Your refund has been completed.',
        modification_failed: 'Your reservation could not be updated. Your original reservation remains unchanged.',
        accommodation_unavailable: 'This accommodation is unavailable for your selected dates.',
        action_unavailable: 'This action is currently unavailable.',
        reschedule_limit_reached: 'You have used your available date changes.',
        discard_title: 'Discard unsaved changes?',
        discard_message: 'Your changes have not been saved. Your original reservation will remain unchanged.',
        ref_label: 'Transaction Reference Number',
        ref_helper_13: 'Enter the 13-digit reference number shown on your payment receipt.',
        ref_error_13: 'Please enter exactly 13 digits.',
    };

    function centavosToPesos(centavos) {
        if (centavos === null || centavos === undefined || centavos === '') return null;
        const n = Number(centavos);
        if (!Number.isFinite(n)) return null;
        return Math.round(n) / 100;
    }

    function formatPeso(amount, fallback) {
        if (amount === null || amount === undefined || amount === '') {
            return fallback !== undefined ? fallback : '—';
        }
        const n = Number(amount);
        if (!Number.isFinite(n)) return fallback !== undefined ? fallback : '—';
        const sign = n < 0 ? '−' : '';
        return sign + '₱' + Math.abs(n).toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function formatCentavos(centavos, fallback) {
        const pesos = centavosToPesos(centavos);
        if (pesos === null) return fallback !== undefined ? fallback : '—';
        return formatPeso(pesos, fallback);
    }

    function normalizeFinancials(raw) {
        if (!raw || typeof raw !== 'object') return null;
        const f = raw.financials && typeof raw.financials === 'object' ? raw.financials : raw;
        const readC = (key) => {
            if (f[key] === null || f[key] === undefined) return null;
            const n = Number(f[key]);
            return Number.isFinite(n) ? Math.round(n) : null;
        };
        return {
            currency: f.currency || 'PHP',
            accommodation_subtotal_centavos: readC('accommodation_subtotal_centavos'),
            additional_charges_centavos: readC('additional_charges_centavos'),
            tax_added_centavos: readC('tax_added_centavos'),
            tax_exemption_centavos: readC('tax_exemption_centavos'),
            vat_waived_centavos: readC('vat_waived_centavos'),
            vat_exempt_sales_centavos: readC('vat_exempt_sales_centavos'),
            promotion_discount_centavos: readC('promotion_discount_centavos'),
            statutory_discount_centavos: readC('statutory_discount_centavos'),
            modification_fee_centavos: readC('modification_fee_centavos'),
            reschedule_fee_centavos: readC('reschedule_fee_centavos'),
            cancellation_settlement_centavos: readC('cancellation_settlement_centavos'),
            booking_total_centavos: readC('booking_total_centavos'),
            required_deposit_centavos: readC('required_deposit_centavos'),
            verified_payments_centavos: readC('verified_payments_centavos'),
            completed_refunds_centavos: readC('completed_refunds_centavos'),
            net_payments_centavos: readC('net_payments_centavos'),
            remaining_balance_centavos: readC('remaining_balance_centavos'),
            overpayment_centavos: readC('overpayment_centavos'),
            refund_due_centavos: readC('refund_due_centavos'),
            additional_deposit_centavos: readC('additional_deposit_centavos'),
            pending_discounts: Array.isArray(f.pending_discounts) ? f.pending_discounts : [],
            projected_remaining_balance_centavos: readC('projected_remaining_balance_centavos'),
            lines: Array.isArray(f.lines) ? f.lines : [],
        };
    }

    function formatPendingDiscountSummary(pendingDiscounts, projectedRemainingCentavos) {
        const list = Array.isArray(pendingDiscounts) ? pendingDiscounts : [];
        const items = list.map((pd, idx) => {
            const hasKnownSavings = pd
                && pd.additional_savings_centavos !== null
                && pd.additional_savings_centavos !== undefined
                && Number.isFinite(Number(pd.additional_savings_centavos));
            const savingsCentavos = hasKnownSavings ? Math.round(Number(pd.additional_savings_centavos)) : null;
            return {
                claim_id: pd && pd.claim_id != null ? pd.claim_id : null,
                booking_id: pd && pd.booking_id != null ? pd.booking_id : null,
                guest_id: pd && pd.guest_id != null ? pd.guest_id : null,
                label: (pd && pd.label) || (pd && pd.claim_id != null ? 'Pending Discount Claim #' + pd.claim_id : 'Pending Discount #' + (idx + 1)),
                status: 'pending',
                statusLabel: 'Pending Discount (Under Review)',
                isApplied: false,
                isApproved: false,
                undetermined: !hasKnownSavings,
                additional_savings_centavos: savingsCentavos,
                displaySavings: hasKnownSavings
                    ? ('Est. −' + formatCentavos(savingsCentavos))
                    : 'Under review — amount to be determined upon verification',
            };
        });
        const hasUndetermined = items.some((item) => item.undetermined);
        const hasProjected = projectedRemainingCentavos !== null
            && projectedRemainingCentavos !== undefined
            && Number.isFinite(Number(projectedRemainingCentavos));
        return {
            count: items.length,
            hasPending: items.length > 0,
            hasUndetermined,
            isApplied: false,
            items,
            projectedRemainingCentavos: hasProjected ? Math.round(Number(projectedRemainingCentavos)) : null,
            projectedBalanceLabel: hasProjected
                ? formatCentavos(projectedRemainingCentavos)
                : 'To be determined after verification',
        };
    }

    function reservationStatusMeta(status) {
        const key = String(status || 'pending').toLowerCase().trim();
        switch (key) {
            case 'paid':
            case 'confirmed':
                return { key: 'confirmed', label: 'Confirmed', tone: 'emerald' };
            case 'checked_in':
            case 'check_in':
                return { key: 'checked_in', label: 'Checked In', tone: 'sky' };
            case 'checked_out':
            case 'completed':
                return { key: 'completed', label: 'Completed', tone: 'slate' };
            case 'cancelled':
                return { key: 'cancelled', label: 'Cancelled', tone: 'rose' };
            case 'no_show':
                return { key: 'no_show', label: 'No Show', tone: 'rose' };
            case 'expired':
                return { key: 'expired', label: 'Expired', tone: 'slate' };
            default:
                return { key: 'pending', label: 'Pending', tone: 'amber' };
        }
    }

    function paymentStatusMeta(status) {
        const key = String(status || 'unpaid').toLowerCase().trim();
        switch (key) {
            case 'fully_paid':
                return { key: 'fully_paid', label: 'Fully Paid', tone: 'emerald' };
            case 'partially_paid':
            case 'downpayment':
                return { key: 'partially_paid', label: 'Partially Paid', tone: 'sky' };
            case 'overpaid':
                return { key: 'overpaid', label: 'Overpaid', tone: 'indigo' };
            case 'pending_verification':
                return { key: 'pending_verification', label: 'Pending Verification', tone: 'amber' };
            default:
                return { key: 'unpaid', label: 'Unpaid', tone: 'amber' };
        }
    }

    function cancellationStatusMeta(status) {
        const key = String(status || '').toLowerCase().trim();
        switch (key) {
            case 'pending_review':
            case 'pending':
                return {
                    key: 'pending_review',
                    label: 'Cancellation Pending Review',
                    tone: 'amber',
                    message: CUSTOMER_MESSAGES.cancellation_requested,
                };
            case 'approved':
                return {
                    key: 'approved',
                    label: 'Cancellation Approved',
                    tone: 'rose',
                    message: 'Your cancellation request has been approved.',
                };
            case 'declined':
            case 'rejected':
                return {
                    key: 'declined',
                    label: 'Cancellation Declined',
                    tone: 'slate',
                    message: 'Your cancellation request was declined. Your reservation remains active.',
                };
            case 'withdrawn':
                return {
                    key: 'withdrawn',
                    label: 'Cancellation Withdrawn',
                    tone: 'slate',
                    message: 'Your cancellation request was withdrawn. Your reservation remains active.',
                };
            default:
                return null;
        }
    }

    function refundStatusMeta(status) {
        const key = String(status || '').toLowerCase().trim();
        switch (key) {
            case 'pending':
            case 'pending_review':
                return {
                    key: 'pending_review',
                    label: 'Pending Review',
                    tone: 'amber',
                    message: 'Your refund request is under review. Approval is separate from disbursement.',
                    nextStep: 'Wait for resort review. No action is needed right now.',
                };
            case 'additional_information_required':
                return {
                    key: 'additional_information_required',
                    label: 'Additional Information Required',
                    tone: 'amber',
                    message: 'We need updated payout details to process your refund.',
                    nextStep: 'Please contact the resort with your updated bank or e-wallet account details.',
                };
            case 'approved':
                return {
                    key: 'approved',
                    label: 'Approved',
                    tone: 'sky',
                    message: CUSTOMER_MESSAGES.refund_approved,
                    nextStep: 'Your refund has been approved and will be disbursed shortly.',
                };
            case 'processing':
                return {
                    key: 'processing',
                    label: 'Processing',
                    tone: 'sky',
                    message: 'Your refund transfer is currently being processed.',
                    nextStep: 'You will receive a payout reference once disbursement is completed.',
                };
            case 'refunded':
            case 'completed':
                return {
                    key: 'completed',
                    label: 'Completed',
                    tone: 'emerald',
                    message: CUSTOMER_MESSAGES.refund_completed,
                    nextStep: 'Please check your receiving account for the completed transfer.',
                };
            case 'declined':
            case 'rejected':
                return {
                    key: 'declined',
                    label: 'Declined',
                    tone: 'rose',
                    message: 'This refund request was declined.',
                    nextStep: 'If you believe a refund is still owed, please contact the resort to request reconsideration.',
                };
            case 'failed':
                return {
                    key: 'failed',
                    label: 'Transfer Failed',
                    tone: 'rose',
                    message: 'The refund transfer could not be completed. Your eligible refund balance remains protected.',
                    nextStep: 'Contact the resort to verify your payout details so the transfer can be retried.',
                };
            default:
                return {
                    key: 'pending_review',
                    label: 'Pending Review',
                    tone: 'amber',
                    message: 'Your refund request is under review.',
                    nextStep: '',
                };
        }
    }

    /**
     * Validates a transaction reference number strictly as a string.
     * Preserves leading zeroes and never strips alphabetic characters for 13-digit methods.
     */
    function validateTransactionReference(method, rawValue) {
        const channel = String(method || '').toLowerCase().trim();
        const raw = rawValue === null || rawValue === undefined ? '' : String(rawValue);
        const trimmed = raw.trim();

        if (THIRTEEN_DIGIT_METHODS.has(channel)) {
            if (trimmed === '') {
                return { valid: false, value: '', message: CUSTOMER_MESSAGES.ref_error_13 };
            }
            if (!/^[0-9]{13}$/.test(trimmed)) {
                return { valid: false, value: trimmed, message: CUSTOMER_MESSAGES.ref_error_13 };
            }
            return { valid: true, value: trimmed, message: '' };
        }

        if (trimmed === '') {
            return { valid: false, value: '', message: 'Enter the transaction reference number shown on your receipt.' };
        }
        if (!/^[A-Za-z0-9][A-Za-z0-9 \-]{4,38}[A-Za-z0-9]$/.test(trimmed)) {
            return {
                valid: false,
                value: trimmed,
                message: 'Enter a valid transaction reference number (6 to 40 letters or numbers).',
            };
        }
        return { valid: true, value: trimmed, message: '' };
    }

    /**
     * Validates guest roster, accommodation capacity assignments, and statutory discount eligibility.
     */
    function validateGuestManifest(guests, selectedUnits, declaredTotal, options) {
        const opts = options || {};
        const bookerIsStaying = opts.bookerIsStaying !== false;
        const requireFullMatch = Boolean(opts.requireFullMatch);
        const requireAdultPerUnit = Boolean(opts.requireAdultPerUnit);
        const list = Array.isArray(guests) ? guests : [];
        const units = Array.isArray(selectedUnits) ? selectedUnits : [];
        const errors = [];

        const unitMap = new Map();
        const unitAssignedCounts = new Map();
        const unitAdultCounts = new Map();
        units.forEach((u) => {
            const id = String(u.id);
            unitMap.set(id, u);
            unitAssignedCounts.set(id, 0);
            unitAdultCounts.set(id, 0);
        });

        const seenIdNumbers = new Map();
        const seenNameUnits = new Map();
        const seenPersonDiscounts = new Set();
        let populatedCount = 0;

        list.forEach((g, idx) => {
            const num = idx + 1;
            const first = String(g.first_name || '').trim();
            const middle = String(g.middle_name || '').trim();
            const last = String(g.last_name || '').trim();
            const fullName = [first, middle, last].filter(Boolean).join(' ').replace(/\s+/g, ' ').trim();
            const normName = fullName.toLowerCase();
            const classification = String(g.classification || 'regular').toLowerCase();
            const discountId = g.discount_id ? String(g.discount_id) : '';
            const requiresId = Boolean(g.requires_id) || classification === 'senior_citizen' || classification === 'pwd';
            const idNum = String(g.id_number || '').trim();
            const hasProof = Boolean(g.has_proof);
            const age = g.age !== null && g.age !== undefined && String(g.age).trim() !== ''
                ? parseInt(g.age, 10)
                : null;
            const assignedUnitId = g.assigned_unit_id ? String(g.assigned_unit_id) : (units.length === 1 ? String(units[0].id) : '');

            const isPopulated = Boolean(first || last || discountId || classification !== 'regular' || idNum || hasProof);
            if (!isPopulated) {
                return;
            }
            populatedCount++;

            if (!bookerIsStaying && g.is_booker && (requiresId || discountId)) {
                errors.push({
                    index: idx,
                    field: 'classification',
                    message: 'Only guests staying at the resort may claim a statutory discount.',
                });
            }

            if (assignedUnitId && unitMap.has(assignedUnitId)) {
                unitAssignedCounts.set(assignedUnitId, (unitAssignedCounts.get(assignedUnitId) || 0) + 1);
                if (age === null || !Number.isFinite(age) || age >= 18) {
                    unitAdultCounts.set(assignedUnitId, (unitAdultCounts.get(assignedUnitId) || 0) + 1);
                }
            } else if (units.length > 1 && isPopulated) {
                errors.push({
                    index: idx,
                    field: 'assigned_unit_id',
                    message: 'Guest #' + num + ': Select an assigned accommodation from your reservation.',
                });
            }

            if (normName && assignedUnitId) {
                const prevUnit = seenNameUnits.get(normName);
                if (prevUnit && prevUnit !== assignedUnitId) {
                    errors.push({
                        index: idx,
                        field: 'assigned_unit_id',
                        message: fullName + ' cannot be assigned to multiple accommodations during the same stay.',
                    });
                } else {
                    seenNameUnits.set(normName, assignedUnitId);
                }
            }

            if (classification === 'senior_citizen' && age !== null && Number.isFinite(age) && age < 60) {
                errors.push({
                    index: idx,
                    field: 'age',
                    message: 'Guest #' + num + ': Senior Citizen discount requires age 60 or above.',
                });
            }

            if (requiresId) {
                if (!first || !last) {
                    errors.push({
                        index: idx,
                        field: 'first_name',
                        message: 'Guest #' + num + ': Enter first and last name to claim a discount.',
                    });
                }
                if (!idNum) {
                    errors.push({
                        index: idx,
                        field: 'id_number',
                        message: 'Guest #' + num + ': Enter a valid ID number for this discount claim.',
                    });
                } else {
                    const normId = idNum.toUpperCase();
                    if (seenIdNumbers.has(normId)) {
                        errors.push({
                            index: idx,
                            field: 'id_number',
                            message: 'Guest #' + num + ': Duplicate ID number (' + idNum + '). Each guest may claim only one statutory discount.',
                        });
                    } else {
                        seenIdNumbers.set(normId, num);
                    }
                }
                if (!hasProof) {
                    errors.push({
                        index: idx,
                        field: 'proof_image',
                        message: 'Guest #' + num + ': Upload a clear photo of the supporting ID.',
                    });
                }
                if (normName) {
                    if (seenPersonDiscounts.has(normName)) {
                        errors.push({
                            index: idx,
                            field: 'classification',
                            message: fullName + ' already has a statutory discount claim on this reservation.',
                        });
                    } else {
                        seenPersonDiscounts.add(normName);
                    }
                }
            }
        });

        const declared = Math.max(1, parseInt(declaredTotal || 1, 10) || 1);
        if (populatedCount > declared) {
            errors.push({
                index: -1,
                field: 'guests',
                message: 'Guest details (' + populatedCount + ') exceed the declared guest count (' + declared + ').',
            });
        } else if (requireFullMatch && populatedCount > 0 && populatedCount !== declared) {
            errors.push({
                index: -1,
                field: 'guests',
                message: 'Please enter details for all ' + declared + ' declared guests (currently ' + populatedCount + ').',
            });
        }

        unitAssignedCounts.forEach((count, unitId) => {
            const u = unitMap.get(unitId);
            if (!u) return;
            const cap = Number(u.totalOccupancy || u.occupancy || u.max_occupancy || 0);
            if (cap > 0 && count > cap) {
                errors.push({
                    index: -1,
                    field: 'assigned_unit_id',
                    message: (u.name || 'Accommodation') + ' allows up to ' + cap + ' guests (' + count + ' assigned).',
                });
            }
            if (requireAdultPerUnit && units.length > 1 && populatedCount > 0 && (unitAdultCounts.get(unitId) || 0) < 1) {
                errors.push({
                    index: -1,
                    field: 'assigned_unit_id',
                    message: 'Assign at least one adult to ' + (u.name || 'each selected accommodation') + '.',
                });
            }
        });

        return {
            valid: errors.length === 0,
            errors,
            populatedCount,
            declaredCount: declared,
        };
    }

    function toMinutes(hhmm) {
        const parts = String(hhmm || '00:00').split(':').map(Number);
        return (parts[0] || 0) * 60 + (parts[1] || 0);
    }

    /**
     * Evaluates accommodation availability preferring backend query-mode availability map.
     * Never exposes conflicting reservation references or other guests' personal information.
     */
    function evaluateUnitAvailability(unit, backendAvailabilityMap, range) {
        const unitId = String(unit.id);
        const name = unit.name || unit.unit_number || 'This accommodation';
        const defaultUnavailableMsg = name + ' is unavailable for your selected dates. Please choose another room or change your dates.';

        if (unit.isAvailable === false) {
            return {
                available: false,
                code: 'unit_unavailable',
                label: unit.unitStatusLabel || 'Unavailable',
                message: sanitizeCustomerMessage(unit.statusReason, name + ' is currently unavailable.'),
                mgmtUnavailable: true,
            };
        }

        const serverRow = backendAvailabilityMap && backendAvailabilityMap[unitId];
        if (serverRow && typeof serverRow.available === 'boolean') {
            if (serverRow.available) {
                return { available: true, code: null, label: 'Available', message: '', mgmtUnavailable: false };
            }
            return {
                available: false,
                code: serverRow.code || 'room_unavailable',
                label: 'Unavailable',
                message: sanitizeCustomerMessage(serverRow.message, defaultUnavailableMsg),
                mgmtUnavailable: false,
            };
        }

        const start = range && range.check_in;
        const end = range && range.check_out;
        if (!start || !end) {
            return { available: false, code: 'dates_required', label: 'Select dates', message: '', mgmtUnavailable: false };
        }

        const ranges = Array.isArray(unit.ranges) ? unit.ranges : [];
        const stayType = range.stay_type === 'hour' ? 'hour' : 'night';
        const checkOutTime = range.check_out_time || '12:00';

        const hasConflict = ranges.some((r) => {
            if (!r || !r.check_in || !r.check_out) return false;
            if (stayType === 'hour') {
                const reqStart = toMinutes(range.hour_start || '14:00');
                const reqEnd = reqStart + Math.max(1, Number(range.hours_count || 1)) * 60;
                if (r.hourly && r.check_in === start) {
                    const rStart = toMinutes(r.hour_start || '00:00');
                    const rEnd = rStart + Math.max(1, Number(r.hours_count || 1)) * 60;
                    return rStart < reqEnd && rEnd > reqStart;
                }
                if (!r.hourly) {
                    if (r.check_in <= start && start < r.check_out) return true;
                    if (r.check_out === start && reqStart < toMinutes(checkOutTime)) return true;
                }
                return false;
            }
            return r.check_in < end && r.check_out > start;
        });

        if (hasConflict) {
            return {
                available: false,
                code: 'room_unavailable',
                label: 'Unavailable',
                message: defaultUnavailableMsg,
                mgmtUnavailable: false,
            };
        }

        return { available: true, code: null, label: 'Available', message: '', mgmtUnavailable: false };
    }

    function generateIdempotencyKey(prefix) {
        const p = prefix || 'tbr';
        if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
            return p + '-' + crypto.randomUUID();
        }
        return p + '-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    function hasModificationChanges(initial, current) {
        if (!initial || !current) return false;
        if (String(initial.unit_id || '') !== String(current.unit_id || '')) return true;
        const normIds = (arr) => (Array.isArray(arr) ? arr : []).map(String).filter(Boolean).sort().join(',');
        if (normIds(initial.activity_ids) !== normIds(current.activity_ids)) return true;
        if (normIds(current.add_unit_ids) !== '') return true;
        if (normIds(current.remove_booking_ids) !== '') return true;
        if (Boolean(current.extend_on) && String(current.new_check_out || '') !== '') return true;
        if (Boolean(current.reschedule_on) && (
            String(current.reschedule_check_in || '') !== String(initial.check_in || '')
            || String(current.reschedule_check_out || '') !== String(initial.check_out || '')
        )) return true;
        return false;
    }

    function sanitizeCustomerMessage(raw, fallback) {
        const text = String(raw || '').trim();
        if (!text) return fallback || CUSTOMER_MESSAGES.action_unavailable;
        const technicalPattern = /(SQLSTATE|PDOException|Stack trace|Illuminate\\|App\\Exceptions|Syntax error|Undefined (array key|variable|property)|Call to a member function|Integrity constraint violation|TBR-[A-Z0-9]{4,})/i;
        if (technicalPattern.test(text)) {
            return fallback || CUSTOMER_MESSAGES.action_unavailable;
        }
        return text;
    }

    function parseApiError(status, body, fallback) {
        const payload = body && typeof body === 'object' ? body : {};
        const code = payload.code || null;
        const fieldErrors = payload.errors && typeof payload.errors === 'object' ? payload.errors : {};

        if (status === 409) {
            if (code === 'stale_quote') {
                return {
                    status,
                    code,
                    message: sanitizeCustomerMessage(
                        payload.message,
                        'Prices or availability changed since your preview. Please review the updated summary and confirm again.'
                    ),
                    quote: payload.quote || null,
                    errors: fieldErrors,
                };
            }
            if (code === 'room_unavailable') {
                return {
                    status,
                    code,
                    message: sanitizeCustomerMessage(
                        payload.message,
                        CUSTOMER_MESSAGES.accommodation_unavailable
                    ),
                    quote: payload.quote || null,
                    errors: fieldErrors,
                };
            }
            if (code === 'duplicate_submission') {
                return {
                    status,
                    code,
                    message: sanitizeCustomerMessage(
                        payload.message,
                        'This request was already submitted. Refreshing your reservation details.'
                    ),
                    quote: null,
                    errors: fieldErrors,
                };
            }
            return {
                status,
                code: code || 'action_unavailable',
                message: sanitizeCustomerMessage(payload.message, CUSTOMER_MESSAGES.action_unavailable),
                quote: payload.quote || null,
                errors: fieldErrors,
            };
        }

        if (status === 422) {
            const firstKey = Object.keys(fieldErrors)[0];
            const firstErr = firstKey
                ? (Array.isArray(fieldErrors[firstKey]) ? fieldErrors[firstKey][0] : String(fieldErrors[firstKey]))
                : payload.message;
            return {
                status,
                code: 'validation_error',
                message: sanitizeCustomerMessage(firstErr, fallback || 'Please review the highlighted fields and try again.'),
                quote: null,
                errors: fieldErrors,
            };
        }

        return {
            status: status || 500,
            code: code || 'error',
            message: sanitizeCustomerMessage(payload.message, fallback || CUSTOMER_MESSAGES.modification_failed),
            quote: null,
            errors: fieldErrors,
        };
    }

    return {
        CUSTOMER_MESSAGES,
        centavosToPesos,
        formatPeso,
        formatCentavos,
        normalizeFinancials,
        formatPendingDiscountSummary,
        reservationStatusMeta,
        paymentStatusMeta,
        cancellationStatusMeta,
        refundStatusMeta,
        validateTransactionReference,
        validateGuestManifest,
        evaluateUnitAvailability,
        generateIdempotencyKey,
        hasModificationChanges,
        sanitizeCustomerMessage,
        parseApiError,
    };
}));
