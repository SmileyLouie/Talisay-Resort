@extends('layouts.public')

@section('title', 'Booking summary & receipt – '.$resortInfo['name'])

@push('styles')
<style>
    .rc-page { max-width: 680px; margin: 0 auto; padding: 0 16px 70px; }
    .rc-top-bar {
        display: flex; align-items: center; justify-content: space-between; gap: 10px;
        margin: -1.5rem 0 0.85rem; position: relative; z-index: 2;
    }
    .rc-back-btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 0.5rem 0.9rem; border-radius: 0.85rem;
        background: #fff; color: #0f172a; border: 1px solid #cbd5e1;
        font-size: 0.8rem; font-weight: 700; text-decoration: none; cursor: pointer;
        box-shadow: 0 4px 12px rgba(15,23,42,.08);
    }
    .rc-back-btn:hover { background: #f8fafc; border-color: #94a3b8; color: #0f172a; }
    .rc-sheet {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 1.5rem;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.12);
        overflow: hidden;
        position: relative;
        z-index: 1;
    }
    .rc-head {
        display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap;
        padding: 1.2rem 1.35rem;
        border-bottom: 1px solid #f1f5f9;
        background: #f8fafc;
    }
    .rc-head h1 { margin: 0; font-size: 1.25rem; font-weight: 800; color: #0f172a; }
    .rc-head p { margin: 0.2rem 0 0; font-size: 0.74rem; color: #64748b; line-height: 1.45; }
    .rc-doc-pill {
        display: inline-flex; align-items: center; gap: 5px;
        margin-top: 0.45rem; padding: 0.22rem 0.65rem; border-radius: 999px;
        font-size: 0.68rem; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase;
        background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;
    }
    .rc-status-group { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
    .rc-badge {
        flex-shrink: 0;
        display: inline-flex; align-items: center; gap: 4px;
        padding: 0.28rem 0.72rem;
        border-radius: 999px;
        font-size: 0.66rem;
        font-weight: 800;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        border: 1px solid transparent;
    }
    .rc-badge.is-pending, .rc-badge.is-unpaid, .rc-badge.is-pending_verification { background: #fef9c3; color: #854d0e; border-color: #fde68a; }
    .rc-badge.is-confirmed, .rc-badge.is-fully_paid, .rc-badge.is-checked_in { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
    .rc-badge.is-partially_paid { background: #e0f2fe; color: #075985; border-color: #bae6fd; }
    .rc-badge.is-overpaid { background: #e0e7ff; color: #3730a3; border-color: #c7d2fe; }
    .rc-badge.is-cancelled, .rc-badge.is-no_show, .rc-badge.is-failed, .rc-badge.is-expired { background: #fee2e2; color: #991b1b; border-color: #fecaca; }
    .rc-badge.is-completed { background: #e2e8f0; color: #334155; border-color: #cbd5e1; }
    .rc-body { padding: 1.15rem 1.35rem 1.35rem; display: grid; gap: 0.85rem; }
    .rc-ref {
        display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
        padding: 0.7rem 0.9rem;
        border-radius: 0.85rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
    }
    .rc-ref strong { font-size: 0.62rem; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b; display: block; }
    .rc-ref span { font-size: 0.95rem; font-weight: 800; color: #0284c7; letter-spacing: 0.02em; }
    .rc-card {
        margin: 0;
        padding: 0.95rem 1rem;
        border: 1.5px solid #e2e8f0;
        border-radius: 0.95rem;
        background: #fff;
    }
    .rc-card.is-sky { border-color: #bae6fd; background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); }
    .rc-card.is-due { border-color: #fcd34d; background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); }
    .rc-card.is-ok { border-color: #6ee7b7; background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%); }
    .rc-card.is-credit { border-color: #c7d2fe; background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%); }
    .rc-kicker {
        display: block;
        font-size: 0.64rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #64748b;
        margin-bottom: 0.45rem;
    }
    .rc-card.is-due .rc-kicker { color: #92400e; }
    .rc-card.is-ok .rc-kicker { color: #166534; }
    .rc-card.is-credit .rc-kicker { color: #3730a3; }
    .rc-facts {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.7rem 0.85rem;
    }
    .rc-fact strong {
        display: block;
        font-size: 0.62rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #64748b;
        margin-bottom: 0.15rem;
    }
    .rc-fact span { font-size: 0.85rem; font-weight: 700; color: #0f172a; line-height: 1.35; }
    .rc-fact small { display: block; margin-top: 0.12rem; font-size: 0.7rem; font-weight: 600; color: #64748b; }
    .rc-line {
        display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;
        padding: 0.52rem 0;
        border-bottom: 1px solid rgba(15,23,42,.06);
    }
    .rc-line:last-of-type { border-bottom: 0; }
    .rc-line .desc { font-size: 0.84rem; font-weight: 700; color: #0f172a; }
    .rc-line .desc small { display: block; margin-top: 0.15rem; font-size: 0.7rem; font-weight: 600; color: #64748b; }
    .rc-line .amt { font-size: 0.86rem; font-weight: 800; color: #0f172a; white-space: nowrap; }
    .rc-line .amt.is-deduct { color: #047857; }
    .rc-totals { display: grid; gap: 0.42rem; margin-top: 0.45rem; padding-top: 0.75rem; border-top: 1px solid rgba(15,23,42,.1); }
    .rc-totals .row { display: flex; justify-content: space-between; gap: 12px; font-size: 0.82rem; color: #334155; font-weight: 700; }
    .rc-totals .row.grand { font-size: 1.05rem; font-weight: 900; color: #0f172a; padding-top: 0.35rem; border-top: 1px solid rgba(15,23,42,.08); }
    .rc-totals .row.due { color: #b45309; font-size: 0.96rem; font-weight: 900; }
    .rc-totals .row.ok { color: #047857; }
    .rc-totals .row.credit { color: #3730a3; font-weight: 800; }
    .rc-note { margin: 0; font-size: 0.75rem; color: #64748b; line-height: 1.48; }
    .rc-disclaimer {
        padding: 0.65rem 0.85rem; border-radius: 0.75rem;
        background: #f8fafc; border: 1px dashed #cbd5e1;
        font-size: 0.72rem; color: #475569; text-align: center; font-weight: 600;
    }
    .rc-actions { display: flex; flex-wrap: wrap; gap: 0.55rem; margin-top: 0.25rem; }
    .rc-actions .lp-btn {
        flex: 1;
        min-width: 120px;
        justify-content: center;
        text-align: center;
        border-radius: 0.9rem;
        font-weight: 800;
        padding: 0.7rem 1rem;
    }
    .rc-flash {
        margin: 1rem 0 1.25rem;
        padding: 0.85rem 1rem;
        border-radius: 0.95rem;
        font-size: 0.82rem;
        font-weight: 700;
        line-height: 1.4;
        display: flex; gap: 0.55rem; align-items: flex-start;
    }
    .rc-flash.ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
    .rc-flash.bad { background: #fff1f2; border: 1px solid #fecdd3; color: #9f1239; }
    @media (max-width: 560px) {
        .rc-facts { grid-template-columns: 1fr; }
        .rc-status-group { align-items: flex-start; }
    }
    @media print {
        .rc-top-bar, .rc-actions, .lp-banner, nav, footer, .lp-chat, [data-live-modal], .rc-flash, .no-print { display: none !important; }
        .rc-page { padding: 0; max-width: none; }
        .rc-sheet { box-shadow: none; border: 1px solid #cbd5e1; border-radius: 0; }
        body { background: #fff !important; }
    }
</style>
@endpush

@section('content')
@php
    $pay = $payment;
    if (method_exists($booking, 'groupSiblings')) {
        $groupBookings = new \Illuminate\Database\Eloquent\Collection(
            $booking->groupSiblings()->values()->all()
        );
    } else {
        $groupPayments = $pay ? $pay->groupPayments() : collect();
        $groupBookings = new \Illuminate\Database\Eloquent\Collection(
            collect([$booking])
                ->merge($groupPayments->map(fn ($p) => $p->booking)->filter())
                ->unique('id')
                ->values()
                ->all()
        );
    }
    $groupBookings->loadMissing(['accommodationUnit', 'activities', 'payment', 'discountClaims']);
    $groupBookingsById = $groupBookings->keyBy('id');
    $groupUnitName = fn ($gb) => $gb?->isSpecialResort()
        ? 'Exclusive Full Resort'
        : ($gb?->accommodationUnit?->unit_number ?? 'Accommodation');
    $isMultiUnitGroup = $groupBookings->count() > 1;
    $groupGuestsWithUnit = \App\Models\BookingGuest::ready()
        ? $groupBookings->flatMap(function ($gb) use ($groupUnitName) {
            $unitLabel = $groupUnitName($gb);
            return $gb->guests()
                ->with(['discount', 'discountClaim'])
                ->orderBy('guest_index')
                ->orderBy('id')
                ->get()
                ->map(fn ($guest) => [
                    'guest' => $guest,
                    'booking_id' => $gb->id,
                    'unit_label' => $unitLabel,
                ]);
        })->values()
        : collect();
    $groupGuestsById = $groupGuestsWithUnit->keyBy(fn ($row) => $row['guest']->id);
    $groupClaimsById = $groupBookings->flatMap(fn ($gb) => $gb->discountClaims ?? collect())->keyBy('id');

    // Prefer authoritative backend `financials` / `Booking::financialSummary()` contract when available; fall back safely to legacy fields.
    $finSummary = (! is_array($financials ?? null) && method_exists($booking, 'financialSummary'))
        ? $booking->financialSummary(true)
        : null;
    $fin = is_array($financials ?? null)
        ? $financials
        : (is_array($finSummary['financials'] ?? null)
            ? $finSummary['financials']
            : (is_array($booking->financials ?? null) ? $booking->financials : null));
    $fromC = fn (?int $c) => $c === null ? null : round($c / 100, 2);

    $rawResStatus = (string) ($reservation_status ?? $finSummary['reservation_status'] ?? $booking->reservation_status ?? $booking->status ?? 'pending');
    $resStatusKey = match (strtolower($rawResStatus)) {
        'paid', 'confirmed' => 'confirmed',
        'checked_in', 'check_in' => 'checked_in',
        'checked_out', 'completed' => 'completed',
        'cancelled' => 'cancelled',
        'no_show' => 'no_show',
        'expired' => 'expired',
        default => 'pending',
    };
    $resStatusLabel = match ($resStatusKey) {
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked In',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'no_show' => 'No Show',
        'expired' => 'Expired',
        default => 'Pending',
    };

    $payStatusRaw = $pay?->status ?? 'pending';
    $methodLabel = match ($pay?->gateway) {
        'gcash' => 'GCash',
        'gotyme' => 'GoTyme',
        'card' => 'Card',
        'cash' => 'Cash on Arrival',
        default => ucfirst((string) ($pay?->gateway ?? '—')),
    };

    $allActs = $groupBookings->flatMap(fn ($b) => $b->activities ?? collect())->values();
    $legacyActsTotal = round((float) $allActs->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity)), 2);
    $legacyGrandTotal = round((float) $groupBookings->sum(fn ($b) => (float) $b->total_amount), 2);
    $legacyDiscountTotal = round((float) $groupBookings->sum(fn ($b) => (float) ($b->discount_amount ?? 0)), 2);
    $legacyCollected = round((float) $groupBookings->sum(fn ($b) => $b->payment ? (float) $b->payment->amountCollected() : 0.0), 2);
    $legacyRefunded = 0.0;
    if (\App\Models\RefundRequest::ready()) {
        $legacyRefunded = round((float) \App\Models\RefundRequest::query()
            ->whereIn('booking_id', $groupBookings->pluck('id')->all())
            ->whereIn('status', ['refunded', 'completed'])
            ->sum('refund_amount'), 2);
    }

    $accommSubtotal = $fin && array_key_exists('accommodation_subtotal_centavos', $fin)
        ? ($fromC($fin['accommodation_subtotal_centavos']) ?? 0.0)
        : max(0, round($legacyGrandTotal + $legacyDiscountTotal - $legacyActsTotal, 2));
    $additionalCharges = $fin && array_key_exists('additional_charges_centavos', $fin)
        ? ($fromC($fin['additional_charges_centavos']) ?? 0.0)
        : $legacyActsTotal;
    $promoDiscount = $fin && array_key_exists('promotion_discount_centavos', $fin)
        ? ($fromC($fin['promotion_discount_centavos']) ?? 0.0)
        : $legacyDiscountTotal;
    $statutoryDiscount = $fin && array_key_exists('statutory_discount_centavos', $fin)
        ? ($fromC($fin['statutory_discount_centavos']) ?? 0.0)
        : 0.0;
    $taxAdded = $fin && array_key_exists('tax_added_centavos', $fin) ? ($fromC($fin['tax_added_centavos']) ?? 0.0) : 0.0;
    $taxExemption = $fin && array_key_exists('tax_exemption_centavos', $fin) ? ($fromC($fin['tax_exemption_centavos']) ?? 0.0) : 0.0;
    $vatWaived = $fin && array_key_exists('vat_waived_centavos', $fin) ? ($fromC($fin['vat_waived_centavos']) ?? 0.0) : 0.0;
    $vatExemptSales = $fin && array_key_exists('vat_exempt_sales_centavos', $fin) ? ($fromC($fin['vat_exempt_sales_centavos']) ?? 0.0) : 0.0;
    $modFee = $fin && array_key_exists('modification_fee_centavos', $fin) ? ($fromC($fin['modification_fee_centavos']) ?? 0.0) : 0.0;
    $reschedFee = $fin && array_key_exists('reschedule_fee_centavos', $fin) ? ($fromC($fin['reschedule_fee_centavos']) ?? 0.0) : 0.0;
    $cancelSettlement = $fin && array_key_exists('cancellation_settlement_centavos', $fin) ? ($fromC($fin['cancellation_settlement_centavos']) ?? 0.0) : 0.0;

    $bookingTotal = $fin && array_key_exists('booking_total_centavos', $fin)
        ? ($fromC($fin['booking_total_centavos']) ?? 0.0)
        : $legacyGrandTotal;
    $requiredDeposit = $fin && array_key_exists('required_deposit_centavos', $fin)
        ? $fromC($fin['required_deposit_centavos'])
        : null;
    $verifiedPayments = $fin && array_key_exists('verified_payments_centavos', $fin)
        ? ($fromC($fin['verified_payments_centavos']) ?? 0.0)
        : $legacyCollected;
    $completedRefunds = $fin && array_key_exists('completed_refunds_centavos', $fin)
        ? ($fromC($fin['completed_refunds_centavos']) ?? 0.0)
        : $legacyRefunded;
    $netPayments = $fin && array_key_exists('net_payments_centavos', $fin)
        ? ($fromC($fin['net_payments_centavos']) ?? 0.0)
        : round($verifiedPayments - $completedRefunds, 2);
    $remainingBalance = $fin && array_key_exists('remaining_balance_centavos', $fin)
        ? ($fromC($fin['remaining_balance_centavos']) ?? 0.0)
        : round(max(0, $bookingTotal - $netPayments), 2);
    $overpayment = $fin && array_key_exists('overpayment_centavos', $fin)
        ? ($fromC($fin['overpayment_centavos']) ?? 0.0)
        : round(max(0, $netPayments - $bookingTotal), 2);
    $refundDue = $fin && array_key_exists('refund_due_centavos', $fin)
        ? ($fromC($fin['refund_due_centavos']) ?? 0.0)
        : 0.0;
    $pendingDiscounts = ($fin && is_array($fin['pending_discounts'] ?? null)) ? $fin['pending_discounts'] : [];
    $projectedBalance = ($fin && array_key_exists('projected_remaining_balance_centavos', $fin))
        ? $fromC($fin['projected_remaining_balance_centavos'])
        : null;
    $contractLines = ($fin && is_array($fin['lines'] ?? null)) ? $fin['lines'] : [];

    $hasProofSubmitted = $pay && ((bool) $pay->proof_path || (trim((string) ($pay->transaction_id ?? '')) !== '' && ! preg_match('/^(TXN|CASH|MNL)-/', (string) $pay->transaction_id)));

    $rawPayStatus = (string) ($payment_status ?? $finSummary['payment_status'] ?? $booking->payment_status ?? '');
    if ($rawPayStatus === '') {
        if ($overpayment > 0.009) {
            $rawPayStatus = 'overpaid';
        } elseif ($verifiedPayments > 0.009 && $remainingBalance <= 0.009) {
            $rawPayStatus = 'fully_paid';
        } elseif ($verifiedPayments > 0.009) {
            $rawPayStatus = 'partially_paid';
        } elseif ($hasProofSubmitted && $payStatusRaw === 'pending') {
            $rawPayStatus = 'pending_verification';
        } else {
            $rawPayStatus = 'unpaid';
        }
    }
    $payStatusKey = strtolower($rawPayStatus);
    $payStatusLabel = match ($payStatusKey) {
        'fully_paid' => 'Fully Paid',
        'partially_paid' => 'Partially Paid',
        'overpaid' => 'Overpaid',
        'pending_verification' => 'Pending Verification',
        default => 'Unpaid',
    };

    $isPaymentReceipt = $verifiedPayments > 0.009;
    $docTitle = $isPaymentReceipt ? 'Payment Receipt & Booking Summary' : 'Booking Summary / Statement of Account';

    $unitName = $booking->isSpecialResort()
        ? 'Exclusive Full Resort'
        : $groupBookings->map(fn ($b) => $b->accommodationUnit?->unit_number ?? 'Accommodation')->implode(', ');
    $unitMeta = $groupBookings->count() === 1 && $booking->accommodationUnit
        ? trim(($booking->accommodationUnit->variant_label ?? '').' '.($booking->accommodationUnit->type_label ?? ''))
        : '';
    $stayLabel = $booking->isHourly()
        ? ($booking->checkInDate()->format('m/d/Y').' · '.$booking->time_slot)
        : ($booking->checkInDate()->format('m/d/Y').' – '.$booking->checkOutDate()->format('m/d/Y').' · '.($booking->nights_count ?? 1).' '.(($booking->nights_count ?? 1) === 1 ? 'night' : 'nights'));

    $canContinuePay = $pay
        && $pay->status === 'pending'
        && ! ($pay->is_cash_on_arrival || $pay->gateway === 'cash')
        && $remainingBalance > 0.009
        && ! $hasProofSubmitted
        && $resStatusKey !== 'cancelled';

    $taxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
    $snap = is_array($booking->price_breakdown ?? null) ? $booking->price_breakdown : [];
    $taxSnap = is_array($snap['tax'] ?? null) ? $snap['tax'] : [];
    $bizName = $taxSnap['business_name'] ?? ($taxCfg->business_name ?: ($resortInfo['name'] ?? 'Talisay Beach Resort'));
    $bizAddress = $taxSnap['business_address'] ?? ($taxCfg->business_address ?: ($resortInfo['address'] ?? 'Barangay Maslug, Baybay City, Leyte'));
    $bizTin = $taxSnap['tin'] ?? $taxCfg->tin;
    $regLabel = $taxSnap['registration_label'] ?? $taxCfg->registrationLabel();
    $taxAmt = round((float) $groupBookings->sum(fn ($b) => (float) ($b->tax_amount ?? 0)), 2);
    $taxableAmt = round((float) $groupBookings->sum(fn ($b) => (float) ($b->taxable_amount ?? 0)), 2);
    $taxRateVal = (float) ($booking->tax_rate_applied ?? ($taxCfg->vat_rate ?? 0));
    $taxPricing = (string) ($booking->tax_pricing_method ?? '');
    $taxRateLabel = rtrim(rtrim(number_format($taxRateVal, 2), '0'), '.');
    $taxNote = is_array($booking->price_breakdown ?? null) ? ($booking->price_breakdown['tax_note'] ?? null) : null;
@endphp

<section class="lp-banner lp-banner-book" style="background-image:url('/images/hero-landing.jpg')">
    <div class="lp-banner-box">
        <div class="lp-eyebrow">{{ $isPaymentReceipt ? 'Payment Receipt' : 'Booking Summary' }}</div>
        <h1>{{ $docTitle }}</h1>
        <p>{{ $booking->displayReference() }} · {{ $unitName }}</p>
    </div>
</section>

<section class="lp-book-page">
    <div class="rc-page">
        @if(session('success'))
            <p class="rc-flash ok"><i class="bi bi-check-circle-fill"></i><span>{{ session('success') }}</span></p>
        @endif
        @if(session('error'))
            <p class="rc-flash bad"><i class="bi bi-exclamation-triangle-fill"></i><span>{{ session('error') }}</span></p>
        @endif

        <div class="rc-top-bar no-print">
            <button type="button" class="rc-back-btn" id="receiptBackBtn" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = @js(route('tourist.bookings')); }">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Back
            </button>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <a class="rc-back-btn" href="{{ route('tourist.bookings.receipt.pdf', $booking) }}" style="text-decoration:none;background:#0284c7;color:#fff;border-color:#0284c7;">
                    <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Download PDF
                </a>
                <button type="button" class="rc-back-btn" onclick="window.print()">
                    <i class="bi bi-printer" aria-hidden="true"></i> Print
                </button>
            </div>
        </div>

        <article class="rc-sheet">
            <header class="rc-head">
                <div>
                    <h1>{{ $bizName }}</h1>
                    <p>
                        {{ $bizAddress }}
                        @if(!empty($resortInfo['email']) || setting('contact_email', ''))
                            · {{ $resortInfo['email'] ?? setting('contact_email', '') }}
                        @endif
                        @if(!empty($resortInfo['phone']) || setting('contact_phone', ''))
                            · {{ $resortInfo['phone'] ?? setting('contact_phone', '') }}
                        @endif
                    </p>
                    <p style="margin-top:.2rem;font-weight:700;color:#0369a1;">
                        {{ $regLabel }}@if($bizTin) · TIN: {{ $bizTin }}@endif
                    </p>
                    <span class="rc-doc-pill">
                        <i class="bi {{ $isPaymentReceipt ? 'bi-receipt' : 'bi-file-earmark-text' }}" aria-hidden="true"></i>
                        {{ $docTitle }}
                    </span>
                </div>
                <div class="rc-status-group">
                    <span class="rc-badge is-{{ $resStatusKey }}">Reservation: {{ $resStatusLabel }}</span>
                    <span class="rc-badge is-{{ $payStatusKey }}">Payment: {{ $payStatusLabel }}</span>
                </div>
            </header>

            <div class="rc-body">
                <div class="rc-ref">
                    <div>
                        <strong>Reservation Reference</strong>
                        <span>{{ $booking->displayReference() }}</span>
                    </div>
                    <div style="text-align:right;">
                        <strong>Generated</strong>
                        <span style="color:#334155;font-size:0.78rem;">{{ now()->format('m/d/Y · g:i A') }}</span>
                    </div>
                </div>

                <div class="rc-card">
                    <span class="rc-kicker">Reservation Details</span>
                    <div class="rc-facts">
                        <div class="rc-fact"><strong>Reservation Holder</strong><span>{{ $booking->guest_name ?: ($booking->user->name ?? '—') }}</span></div>
                        <div class="rc-fact"><strong>Contact</strong><span>{{ $booking->guest_contact ?: ($booking->user->email ?? $booking->user->phone ?? '—') }}</span></div>
                        <div class="rc-fact">
                            <strong>Accommodations</strong>
                            <span>{{ $unitName }}@if($unitMeta)<small>{{ $unitMeta }}</small>@endif</span>
                        </div>
                        <div class="rc-fact"><strong>Guests</strong><span>{{ $booking->groupGuestsCount() }}</span></div>
                        <div class="rc-fact" style="grid-column: 1 / -1;"><strong>Reservation Dates</strong><span>{{ $stayLabel }}</span></div>
                    </div>
                </div>

                <div class="rc-card {{ $isPaymentReceipt ? 'is-ok' : 'is-sky' }}">
                    <span class="rc-kicker">Payment Summary</span>
                    <div class="rc-facts">
                        <div class="rc-fact"><strong>Payment Method</strong><span>{{ $methodLabel }}</span></div>
                        @php
                            $customDepositPercent = (int) ($pay?->metadata['down_payment_percent'] ?? 0);
                        @endphp
                        @if(!empty($pay?->metadata['custom_downpayment']) && $customDepositPercent > 0 && $customDepositPercent < 100)
                            <div class="rc-fact"><strong>Payment Plan</strong><span>Custom Down Payment ({{ $customDepositPercent }}%)</span></div>
                        @endif
                        <div class="rc-fact"><strong>Payment Status</strong><span>{{ $payStatusLabel }}</span></div>
                        <div class="rc-fact"><strong>Transaction Reference Number</strong><span>{{ $pay?->transaction_id ?: '—' }}</span></div>
                        <div class="rc-fact"><strong>Verified Payments</strong><span>₱{{ number_format($verifiedPayments, 2) }}</span></div>
                    </div>
                </div>

                <div class="rc-card {{ $overpayment > 0.009 ? 'is-credit' : ($remainingBalance > 0.009 ? 'is-due' : 'is-ok') }}">
                    <span class="rc-kicker">Financial Breakdown</span>

                    @if(!empty($contractLines))
                        @foreach($contractLines as $line)
                            @php
                                $lAmt = round(((int) ($line['amount_centavos'] ?? 0)) / 100, 2);
                                $lRate = isset($line['unit_rate_centavos']) && $line['unit_rate_centavos'] !== null
                                    ? round(((int) $line['unit_rate_centavos']) / 100, 2)
                                    : null;
                                $lQty = $line['quantity'] ?? null;
                                $lKind = (string) ($line['kind'] ?? '');
                                $lBooking = isset($line['booking_id']) ? $groupBookingsById->get((int) $line['booking_id']) : null;
                                $lUnitLabel = $isMultiUnitGroup && $lBooking ? $groupUnitName($lBooking) : null;
                                $isDeductionLine = $lAmt < 0 || in_array($lKind, ['promotion_discount', 'statutory_discount', 'tax_exemption'], true);
                                $showQtyRate = ! $isDeductionLine && $lQty !== null && $lRate !== null && $lRate > 0;
                            @endphp
                            <div class="rc-line">
                                <div class="desc">
                                    {{ $line['label'] ?? 'Charge' }}
                                    @if($showQtyRate || $lUnitLabel)
                                        <small>
                                            @if($lUnitLabel){{ $lUnitLabel }}@if($showQtyRate) · @endif @endif
                                            @if($showQtyRate){{ $lQty }} × ₱{{ number_format($lRate, 2) }}@endif
                                        </small>
                                    @endif
                                </div>
                                <div class="amt {{ $lAmt < 0 ? 'is-deduct' : '' }}">
                                    {{ $lAmt < 0 ? '−₱'.number_format(abs($lAmt), 2) : '₱'.number_format($lAmt, 2) }}
                                </div>
                            </div>
                        @endforeach
                    @else
                        @foreach($groupBookings as $gb)
                            @php
                                $gbActs = (float) ($gb->activities ?? collect())->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
                                $gbRawSub = (float) ($gb->subtotal_amount ?? 0) > 0 ? (float) $gb->subtotal_amount : (float) $gb->total_amount;
                                $gbExpectedSub = round((float) $gb->total_amount + (float) ($gb->discount_amount ?? 0), 2);
                                $gbSub = abs($gbRawSub - $gbExpectedSub) > 0.05 && $gb->tax_pricing_method !== 'exclusive' ? $gbExpectedSub : $gbRawSub;
                                $gbUnitAmt = max(0, $gbSub - $gbActs);
                                $gbIsCottage = ! $gb->isSpecialResort() && ($gb->accommodationUnit?->unit_type === 'cottage');
                                $gbUnitMeta = $gb->accommodationUnit
                                    ? trim(($gb->accommodationUnit->variant_label ?? '').' '.($gb->accommodationUnit->type_label ?? ''))
                                    : '';
                                $gbRate = $gb->isHourly()
                                    ? ($gb->accommodationUnit?->hourlyRate() ?? 0)
                                    : (float) ($gb->accommodationUnit?->price_per_night ?? 0);
                            @endphp
                            <div class="rc-line">
                                <div class="desc">
                                    {{ $gb->isSpecialResort() ? 'Exclusive Full Resort' : ($gb->accommodationUnit?->unit_number ?? 'Accommodation') }}
                                    <small>
                                        @if($gb->isHourly())
                                            {{ $gb->hours_count }} hour(s)@if($gbRate > 0) · ₱{{ number_format($gbRate, 2) }}/hr @endif
                                        @else
                                            {{ $gb->nights_count ?? 1 }} {{ $gbIsCottage ? 'day(s)' : 'night(s)' }}@if($gbRate > 0) · ₱{{ number_format($gbRate, 2) }}/{{ $gbIsCottage ? 'day' : 'night' }} @endif
                                        @endif
                                        @if($gbUnitMeta) · {{ $gbUnitMeta }} @endif
                                    </small>
                                </div>
                                <div class="amt">₱{{ number_format($gbUnitAmt, 2) }}</div>
                            </div>
                        @endforeach
                        @foreach($allActs as $addon)
                            <div class="rc-line">
                                <div class="desc">
                                    {{ $addon->title }}
                                    <small>Qty {{ $addon->quantity }}@if((float) $addon->price > 0) · ₱{{ number_format((float) $addon->price, 2) }} each @endif</small>
                                </div>
                                <div class="amt">{{ $addon->lineTotal() > 0 ? '₱'.number_format($addon->lineTotal(), 2) : 'Included' }}</div>
                            </div>
                        @endforeach
                    @endif

                    <div class="rc-totals">
                        @if($accommSubtotal > 0.009 || $resStatusKey !== 'cancelled')
                            <div class="row"><span>Accommodation Subtotal</span><span>₱{{ number_format($accommSubtotal, 2) }}</span></div>
                        @endif
                        @if($additionalCharges > 0.009)
                            <div class="row"><span>Additional Services / Activities</span><span>₱{{ number_format($additionalCharges, 2) }}</span></div>
                        @endif
                        @if($promoDiscount > 0.009)
                            <div class="row ok">
                                <span>Applied Promotion{{ $booking->discount_label ? ' ('.$booking->discount_label.')' : '' }}</span>
                                <span>−₱{{ number_format($promoDiscount, 2) }}</span>
                            </div>
                        @endif
                        @if($taxExemption > 0.009)
                            <div class="row ok"><span>VAT Exemption</span><span>−₱{{ number_format($taxExemption, 2) }}</span></div>
                        @elseif($vatWaived > 0.009)
                            <div class="row ok"><span>VAT Exemption (VAT-exclusive)</span><span>₱{{ number_format($vatWaived, 2) }} waived</span></div>
                        @endif
                        @if($statutoryDiscount > 0.009)
                            <div class="row ok">
                                <span>Approved Statutory Discount</span>
                                <span>−₱{{ number_format($statutoryDiscount, 2) }}</span>
                            </div>
                        @endif
                        @if($vatExemptSales > 0.009)
                            <div class="row"><span>VAT-Exempt Sales</span><span>₱{{ number_format($vatExemptSales, 2) }}</span></div>
                        @endif
                        @if($taxAdded > 0.009)
                            <div class="row"><span>Applicable Tax ({{ $taxRateLabel }}%)</span><span>₱{{ number_format($taxAdded, 2) }}</span></div>
                        @elseif($taxAmt > 0.009)
                            <div class="row"><span>VATable Sales</span><span>₱{{ number_format($taxableAmt, 2) }}</span></div>
                            <div class="row">
                                <span>{{ $taxSnap['name'] ?? 'VAT' }} ({{ $taxRateLabel }}%){{ $taxPricing === 'inclusive' ? ' · Included' : '' }}</span>
                                <span>₱{{ number_format($taxAmt, 2) }}</span>
                            </div>
                        @endif
                        @if($modFee > 0.009)
                            <div class="row"><span>Modification Fee</span><span>₱{{ number_format($modFee, 2) }}</span></div>
                        @endif
                        @if($reschedFee > 0.009)
                            <div class="row"><span>Rescheduling Fee</span><span>₱{{ number_format($reschedFee, 2) }}</span></div>
                        @endif
                        @if($cancelSettlement > 0.009)
                            <div class="row"><span>Cancellation Settlement Charge</span><span>₱{{ number_format($cancelSettlement, 2) }}</span></div>
                        @endif

                        <div class="row grand">
                            <span>{{ $resStatusKey === 'cancelled' ? 'Final Cancellation Settlement' : 'Booking Total' }}</span>
                            <span>₱{{ number_format($bookingTotal, 2) }}</span>
                        </div>

                        @if($requiredDeposit !== null && $requiredDeposit > 0.009 && $resStatusKey !== 'cancelled')
                            <div class="row"><span>Required Down Payment</span><span>₱{{ number_format($requiredDeposit, 2) }}</span></div>
                        @endif

                        <div class="row ok"><span>Total Verified Payments</span><span>₱{{ number_format($verifiedPayments, 2) }}</span></div>
                        @if($completedRefunds > 0.009)
                            <div class="row"><span>Completed Refunds</span><span>−₱{{ number_format($completedRefunds, 2) }}</span></div>
                            <div class="row"><span>Net Payments</span><span>₱{{ number_format($netPayments, 2) }}</span></div>
                        @endif

                        <div class="row {{ $remainingBalance > 0.009 ? 'due' : 'ok' }}">
                            <span>Remaining Balance</span>
                            <span>₱{{ number_format($remainingBalance, 2) }}</span>
                        </div>

                        @if($overpayment > 0.009)
                            <div class="row credit"><span>Overpayment (Customer Credit)</span><span>₱{{ number_format($overpayment, 2) }}</span></div>
                        @endif
                        @if($refundDue > 0.009)
                            <div class="row credit"><span>Outstanding Refund Due</span><span>₱{{ number_format($refundDue, 2) }}</span></div>
                        @endif

                        @if($taxNote)
                            <p class="rc-note" style="margin-top:0.3rem;">{{ $taxNote }}</p>
                        @endif
                    </div>
                </div>

                @php
                    $rcFundedIds = app(\App\Services\Pricing\BookingFinancials::class)->fundedBookingIds($booking, true, $groupBookings->pluck('id')->all());
                    $rcAllPayments = \App\Models\Payment::whereIn('booking_id', $rcFundedIds)->orderBy('id')->get();
                    $rcFinAdj = is_array($fin['financial_adjustments'] ?? null) ? $fin['financial_adjustments'] : [];
                    $rcOrigTotalCents = isset($fin['original_booking_total_centavos']) ? (int) $fin['original_booking_total_centavos'] : null;
                    $rcOrigTotal = $rcOrigTotalCents !== null ? round($rcOrigTotalCents / 100, 2) : $bookingTotal;
                @endphp
                @if(!empty($rcFinAdj) || abs($rcOrigTotal - $bookingTotal) > 0.009)
                    <div class="rc-card">
                        <span class="rc-kicker">Original Billing &amp; Financial Adjustments</span>
                        <div class="rc-line">
                            <div class="desc">Original Booking Total</div>
                            <div class="amt">₱{{ number_format($rcOrigTotal, 2) }}</div>
                        </div>
                        @foreach($rcFinAdj as $adj)
                            @php $adjD = (int) ($adj['delta_centavos'] ?? 0); @endphp
                            <div class="rc-line">
                                <div class="desc">
                                    {{ $adj['label'] ?? 'Financial adjustment' }}
                                    <small>₱{{ number_format(((int) ($adj['previous']['booking_total_centavos'] ?? 0)) / 100, 2) }} → ₱{{ number_format(((int) ($adj['updated']['booking_total_centavos'] ?? 0)) / 100, 2) }}@if(!empty($adj['reason'])) · {{ $adj['reason'] }}@endif</small>
                                </div>
                                <div class="amt">{{ $adjD >= 0 ? '+' : '−' }}₱{{ number_format(abs($adjD) / 100, 2) }}</div>
                            </div>
                        @endforeach
                        <div class="rc-line">
                            <div class="desc"><strong>Updated Booking Total</strong></div>
                            <div class="amt"><strong>₱{{ number_format($bookingTotal, 2) }}</strong></div>
                        </div>
                    </div>
                @endif
                @php
                    $rcTxList = is_array($fin['payment_transactions'] ?? null) ? $fin['payment_transactions'] : [];
                @endphp
                @if(count($rcTxList) > 1)
                    <div class="rc-card">
                        <span class="rc-kicker">Individual Payment Transactions</span>
                        @foreach($rcTxList as $rcTx)
                            @php
                                $rcTxKind = match ($rcTx['kind'] ?? '') {
                                    'modification_deposit' => 'Modification Deposit',
                                    'balance_payment' => 'Balance Payment',
                                    default => 'Reservation Payment',
                                };
                                $rcTxStatus = match ($rcTx['status'] ?? '') {
                                    'verified' => 'Verified',
                                    'declined' => 'Declined',
                                    'awaiting_verification' => 'Awaiting Verification',
                                    default => 'Pending',
                                };
                                $rcTxAmtCents = ((int) ($rcTx['collected_centavos'] ?? 0)) > 0
                                    ? (int) $rcTx['collected_centavos']
                                    : (int) ($rcTx['amount_centavos'] ?? 0);
                                $rcTxRef = $rcTx['reference'] ?? null;
                                $rcTxWhen = ! empty($rcTx['created_at'])
                                    ? \Carbon\Carbon::parse($rcTx['created_at'])->timezone(config('app.timezone'))->format('m/d/Y g:i A')
                                    : '';
                            @endphp
                            <div class="rc-line">
                                <div class="desc">
                                    {{ $rcTxKind }} ({{ strtoupper((string) ($rcTx['gateway'] ?? '')) }})
                                    <small>{{ $rcTxRef ? 'Ref '.$rcTxRef.' · ' : '' }}{{ $rcTxWhen ? $rcTxWhen.' · ' : '' }}{{ $rcTxStatus }}</small>
                                </div>
                                <div class="amt">₱{{ number_format($rcTxAmtCents / 100, 2) }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if(!empty($pendingDiscounts))
                    <div class="rc-card" style="border-color:#fde68a;background:#fffbeb;">
                        <span class="rc-kicker" style="color:#92400e;">Pending Discount (Under Review — Not Yet Applied)</span>
                        <p class="rc-note" style="color:#78350f;margin-bottom:0.45rem;">
                            Your discount request is under review. Pending discounts are not approved and are not deducted from your Booking Total until verified by the resort.
                        </p>
                        @foreach($pendingDiscounts as $pd)
                            @php
                                $pdSavings = isset($pd['additional_savings_centavos']) && $pd['additional_savings_centavos'] !== null
                                    ? round(((int) $pd['additional_savings_centavos']) / 100, 2)
                                    : null;
                                $pdClaim = isset($pd['claim_id']) ? $groupClaimsById->get((int) $pd['claim_id']) : null;
                                $pdGuestRow = isset($pd['guest_id']) ? $groupGuestsById->get((int) $pd['guest_id']) : null;
                                $pdBooking = isset($pd['booking_id']) ? $groupBookingsById->get((int) $pd['booking_id']) : null;
                                $pdTitle = $pdClaim
                                    ? ($pdClaim->discount_name . ' (' . $pdClaim->formattedValue() . ')')
                                    : ('Pending Discount Claim #' . ($pd['claim_id'] ?? ''));
                                $pdMetaParts = array_filter([
                                    $pdGuestRow ? $pdGuestRow['guest']->fullName() : ($pdClaim?->holder_name ?: null),
                                    $pdBooking ? $groupUnitName($pdBooking) : null,
                                ]);
                            @endphp
                            <div class="rc-line" style="padding:0.35rem 0;">
                                <div class="desc" style="font-size:0.78rem;">
                                    {{ $pdTitle }}
                                    @if(!empty($pdMetaParts))
                                        <small>{{ implode(' · ', $pdMetaParts) }}</small>
                                    @endif
                                </div>
                                <div class="amt" style="font-size:0.78rem;color:#92400e;text-align:right;">
                                    {{ $pdSavings !== null ? 'Est. −₱'.number_format($pdSavings, 2) : 'Under review — amount to be determined upon verification' }}
                                </div>
                            </div>
                        @endforeach
                        <div class="rc-totals" style="margin-top:0.35rem;padding-top:0.45rem;">
                            <div class="row">
                                <span>Projected Remaining Balance After Approval</span>
                                <span style="color:#92400e;">{{ $projectedBalance !== null ? '₱'.number_format($projectedBalance, 2) : 'To be determined after verification' }}</span>
                            </div>
                        </div>
                    </div>
                @endif

                @if($groupGuestsWithUnit->isNotEmpty())
                <div class="rc-card">
                    <span class="rc-kicker">Registered Guest List ({{ $groupGuestsWithUnit->count() }})</span>
                    <div style="margin-top:6px;overflow-x:auto;">
                        <table style="width:100%;border-collapse:collapse;font-size:.8rem;">
                            <thead>
                                <tr style="border-bottom:1px solid #e2e8f0;color:#64748b;text-align:left;">
                                    <th style="padding:5px 6px;">#</th>
                                    <th style="padding:5px 6px;">Guest Name</th>
                                    <th style="padding:5px 6px;">Accommodation</th>
                                    <th style="padding:5px 6px;">Age / Category</th>
                                    <th style="padding:5px 6px;">Discount Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($groupGuestsWithUnit as $gIdx => $gRow)
                                @php
                                    $rg = $gRow['guest'];
                                    $rgClaim = $rg->discountClaim;
                                    $rgClaimStatus = $rgClaim ? strtolower((string) $rgClaim->status) : null;
                                    $rgClaimAmt = $rgClaim ? round((float) ($rgClaim->computed_amount ?? 0), 2) : 0.0;
                                @endphp
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:6px;font-weight:700;color:#64748b;">{{ $gIdx + 1 }}</td>
                                    <td style="padding:6px;font-weight:600;color:#0f172a;">
                                        {{ $rg->fullName() }}
                                        @if($rg->is_primary)
                                            <span style="font-size:.66rem;background:#e0f2fe;color:#0369a1;padding:1px 6px;border-radius:999px;font-weight:700;">Holder</span>
                                        @endif
                                    </td>
                                    <td style="padding:6px;font-weight:600;color:#0369a1;">{{ $gRow['unit_label'] }}</td>
                                    <td style="padding:6px;color:#334155;">
                                        {{ $rg->age !== null ? $rg->age . ' yrs' : '—' }}
                                        <span style="font-size:.68rem;color:#64748b;">({{ $rg->categoryLabel() }})</span>
                                    </td>
                                    <td style="padding:6px;color:#334155;">
                                        @if($rgClaim)
                                            <strong>{{ $rgClaim->discount_name }}</strong>
                                            @if($rgClaimStatus === 'approved')
                                                <span style="font-size:.68rem;background:#dcfce7;color:#166534;padding:1px 6px;border-radius:999px;font-weight:700;">Approved</span>
                                                @if($rgClaimAmt > 0.009)
                                                    <span style="font-size:.7rem;color:#047857;font-weight:700;">(−₱{{ number_format($rgClaimAmt, 2) }})</span>
                                                @else
                                                    <span style="font-size:.68rem;color:#64748b;">(Non-stacked — stronger discount applied)</span>
                                                @endif
                                            @elseif($rgClaimStatus === 'pending')
                                                <span style="font-size:.68rem;background:#fef3c7;color:#92400e;padding:1px 6px;border-radius:999px;font-weight:700;">Pending Discount · Under Review</span>
                                            @else
                                                <span style="font-size:.68rem;background:#fee2e2;color:#991b1b;padding:1px 6px;border-radius:999px;font-weight:700;">Declined</span>
                                            @endif
                                        @elseif($rg->discount)
                                            {{ $rg->discount->name }}
                                        @else
                                            <span style="color:#94a3b8;">Regular</span>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
                @endif

                @if($booking->special_requests)
                <div class="rc-card">
                    <span class="rc-kicker">Notes</span>
                    <p class="rc-note">{{ $booking->special_requests }}</p>
                </div>
                @endif

                @if($payStatusKey === 'pending_verification')
                    <p class="rc-note">Your payment has been submitted for verification. Verified payments will update your remaining balance once confirmed by the resort.</p>
                @elseif($resStatusKey === 'confirmed' && $remainingBalance > 0.009)
                    <p class="rc-note">Your reservation is confirmed. Please settle your remaining balance according to the payment policy.</p>
                @elseif(($pay?->is_cash_on_arrival || $pay?->gateway === 'cash') && $remainingBalance > 0.009)
                    <p class="rc-note">Please settle your remaining balance at the front desk upon arrival and present this booking summary.</p>
                @endif

                <div class="rc-disclaimer">
                    {{ $isPaymentReceipt
                        ? 'Payment Receipt & Booking Summary — For reservation records only. This is not an official BIR VAT / tax invoice.'
                        : 'Booking Summary / Statement of Account — Not a payment receipt and not an official BIR VAT / tax invoice.' }}
                </div>

                <div class="rc-actions no-print">
                    <button type="button" class="lp-btn lp-btn-outline" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = @js(route('tourist.bookings')); }">
                        <i class="bi bi-arrow-left" aria-hidden="true"></i> Back
                    </button>
                    <a class="lp-btn lp-btn-sand" href="{{ route('tourist.bookings') }}">My Bookings</a>
                    <a class="lp-btn lp-btn-navy" href="{{ route('tourist.bookings.receipt.pdf', $booking) }}">
                        <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Download PDF
                    </a>
                    <button type="button" class="lp-btn lp-btn-outline" onclick="window.print()">
                        <i class="bi bi-printer" aria-hidden="true"></i> Print
                    </button>
                    @if($canContinuePay)
                        <a class="lp-btn lp-btn-navy" href="{{ route('tourist.payments.checkout', $pay) }}">Continue Payment</a>
                    @endif
                </div>
            </div>
        </article>
    </div>
</section>
@endsection
