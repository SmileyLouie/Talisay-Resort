<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Summary &amp; Receipt - {{ $booking->displayReference() }}</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #1e293b; margin: 32px; background: #fff; }
        .doc-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 18px; }
        .doc-btn { display: inline-block; padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #f8fafc; color: #0f172a; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .doc-btn-primary { background: #0284c7; border-color: #0284c7; color: #fff; }
        .header { text-align: center; border-bottom: 3px solid #0ea5e9; padding-bottom: 16px; margin-bottom: 18px; }
        .header h1 { color: #0c4a6e; margin: 0; font-size: 22px; }
        .header p { color: #64748b; margin: 4px 0 0; font-size: 12px; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 14px; margin: 16px 0; }
        .info-item { font-size: 13px; }
        .info-item strong { color: #0c4a6e; }
        table { width: 100%; border-collapse: collapse; margin: 18px 0; }
        th { background: #f0f9ff; color: #0c4a6e; padding: 9px 10px; text-align: left; font-size: 12.5px; }
        td { padding: 9px 10px; border-bottom: 1px solid #e2e8f0; font-size: 12.5px; }
        .total-row { font-weight: bold; font-size: 14.5px; background: #f0f9ff; }
        .balance-row { font-weight: bold; font-size: 14px; color: #b45309; background: #fffbeb; }
        .credit-row { font-weight: bold; font-size: 13.5px; color: #3730a3; background: #eef2ff; }
        .pending-box { margin: 14px 0; padding: 10px 12px; border-radius: 8px; border: 1px solid #fde68a; background: #fffbeb; font-size: 12px; color: #78350f; }
        .footer { margin-top: 28px; text-align: center; color: #64748b; font-size: 11px; border-top: 1px solid #e2e8f0; padding-top: 12px; }
        .status-badges { display: flex; flex-direction: column; align-items: flex-end; gap: 5px; }
        .status-badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .status-confirmed, .status-fully_paid, .status-checked_in { background: #dcfce7; color: #166534; }
        .status-partially_paid { background: #e0f2fe; color: #075985; }
        .status-overpaid { background: #e0e7ff; color: #3730a3; }
        .status-pending, .status-unpaid, .status-pending_verification { background: #fef9c3; color: #854d0e; }
        .status-cancelled, .status-no_show { background: #fee2e2; color: #991b1b; }
        .status-completed { background: #e2e8f0; color: #334155; }
        @media (max-width: 600px) {
            body { margin: 16px; }
            .info-grid { grid-template-columns: 1fr; }
        }
        @media print {
            .doc-toolbar, .no-print { display: none !important; }
            body { margin: 16px; }
        }
    </style>
</head>
<body>
    @php
        if (method_exists($booking, 'groupSiblings')) {
            $groupBookings = new \Illuminate\Database\Eloquent\Collection(
                $booking->groupSiblings()->values()->all()
            );
        } else {
            $groupPayments = $booking->payment ? $booking->payment->groupPayments() : collect();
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
        $groupUnitTitles = $booking->isSpecialResort()
            ? 'Exclusive Full Resort'
            : $groupBookings->map(fn ($gb) => $groupUnitName($gb))->implode(', ');
        $groupGuestsTotal = method_exists($booking, 'groupGuestsCount')
            ? $booking->groupGuestsCount()
            : (int) $groupBookings->sum('guests_count');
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
        $resKey = match (strtolower($rawResStatus)) {
            'paid', 'confirmed' => 'confirmed',
            'checked_in', 'check_in' => 'checked_in',
            'checked_out', 'completed' => 'completed',
            'cancelled' => 'cancelled',
            'no_show' => 'no_show',
            default => 'pending',
        };
        $resLabel = match ($resKey) {
            'confirmed' => 'Confirmed',
            'checked_in' => 'Checked In',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            'no_show' => 'No Show',
            default => 'Pending',
        };

        $allGroupActs = $groupBookings->flatMap(fn ($gb) => $gb->activities ?? collect())->values();
        $legacyActsTotal = round((float) $allGroupActs->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity)), 2);
        $legacyDiscount = round((float) $groupBookings->sum(fn ($gb) => (float) ($gb->discount_amount ?? 0)), 2);
        $legacyTotal = round((float) $groupBookings->sum(fn ($gb) => (float) $gb->total_amount), 2);
        $legacySubtotal = round((float) $groupBookings->sum(fn ($gb) => (float) ($gb->subtotal_amount ?? 0) > 0 ? (float) $gb->subtotal_amount : ((float) $gb->total_amount + (float) ($gb->discount_amount ?? 0))), 2);
        $legacyPaid = round((float) $groupBookings->sum(fn ($gb) => $gb->payment ? (float) $gb->payment->amountCollected() : 0.0), 2);

        $accommSubtotal = $fin && array_key_exists('accommodation_subtotal_centavos', $fin)
            ? ($fromC($fin['accommodation_subtotal_centavos']) ?? 0.0)
            : max(0, round($legacySubtotal - $legacyActsTotal, 2));
        $additionalCharges = $fin && array_key_exists('additional_charges_centavos', $fin)
            ? ($fromC($fin['additional_charges_centavos']) ?? 0.0)
            : $legacyActsTotal;
        $promoDiscount = $fin && array_key_exists('promotion_discount_centavos', $fin)
            ? ($fromC($fin['promotion_discount_centavos']) ?? 0.0)
            : $legacyDiscount;
        $statutoryDiscount = $fin && array_key_exists('statutory_discount_centavos', $fin)
            ? ($fromC($fin['statutory_discount_centavos']) ?? 0.0)
            : 0.0;
        $taxExemption = $fin && array_key_exists('tax_exemption_centavos', $fin) ? ($fromC($fin['tax_exemption_centavos']) ?? 0.0) : 0.0;
        $vatWaived = $fin && array_key_exists('vat_waived_centavos', $fin) ? ($fromC($fin['vat_waived_centavos']) ?? 0.0) : 0.0;
        $vatExemptSales = $fin && array_key_exists('vat_exempt_sales_centavos', $fin) ? ($fromC($fin['vat_exempt_sales_centavos']) ?? 0.0) : 0.0;
        $modFee = $fin && array_key_exists('modification_fee_centavos', $fin) ? ($fromC($fin['modification_fee_centavos']) ?? 0.0) : 0.0;
        $reschedFee = $fin && array_key_exists('reschedule_fee_centavos', $fin) ? ($fromC($fin['reschedule_fee_centavos']) ?? 0.0) : 0.0;
        $cancelSettlement = $fin && array_key_exists('cancellation_settlement_centavos', $fin) ? ($fromC($fin['cancellation_settlement_centavos']) ?? 0.0) : 0.0;

        $bookingTotal = $fin && array_key_exists('booking_total_centavos', $fin)
            ? ($fromC($fin['booking_total_centavos']) ?? 0.0)
            : $legacyTotal;
        $verifiedPayments = $fin && array_key_exists('verified_payments_centavos', $fin)
            ? ($fromC($fin['verified_payments_centavos']) ?? 0.0)
            : $legacyPaid;
        $completedRefunds = $fin && array_key_exists('completed_refunds_centavos', $fin)
            ? ($fromC($fin['completed_refunds_centavos']) ?? 0.0)
            : 0.0;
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
        $groupTaxAmt = round((float) $groupBookings->sum(fn ($gb) => (float) ($gb->tax_amount ?? 0)), 2);
        $groupTaxableAmt = round((float) $groupBookings->sum(fn ($gb) => (float) ($gb->taxable_amount ?? 0)), 2);

        $rawPayStatus = (string) ($payment_status ?? $finSummary['payment_status'] ?? $booking->payment_status ?? '');
        if ($rawPayStatus === '') {
            if ($overpayment > 0.009) $rawPayStatus = 'overpaid';
            elseif ($verifiedPayments > 0.009 && $remainingBalance <= 0.009) $rawPayStatus = 'fully_paid';
            elseif ($verifiedPayments > 0.009) $rawPayStatus = 'partially_paid';
            else $rawPayStatus = 'unpaid';
        }
        $payKey = strtolower($rawPayStatus);
        $payLabel = match ($payKey) {
            'fully_paid' => 'Fully Paid',
            'partially_paid' => 'Partially Paid',
            'overpaid' => 'Overpaid',
            'pending_verification' => 'Pending Verification',
            default => 'Unpaid',
        };
        $isPaymentReceipt = $verifiedPayments > 0.009;

        $taxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
        $snap = is_array($booking->price_breakdown ?? null) ? $booking->price_breakdown : [];
        $taxSnap = is_array($snap['tax'] ?? null) ? $snap['tax'] : [];
        $bizName = $taxSnap['business_name'] ?? ($taxCfg->business_name ?: 'Talisay Beach Resort');
        $bizAddress = $taxSnap['business_address'] ?? ($taxCfg->business_address ?: 'Barangay Maslug, Baybay City, Leyte');
        $tin = $taxSnap['tin'] ?? $taxCfg->tin;
        $regLabel = $taxSnap['registration_label'] ?? $taxCfg->registrationLabel();
        $taxRateLabel = rtrim(rtrim(number_format((float) ($booking->tax_rate_applied ?? 0), 2), '0'), '.');
        $taxIncludedLabel = (($booking->tax_pricing_method ?? '') === 'inclusive') ? ' (included)' : '';
    @endphp

    <div class="doc-toolbar no-print">
        <button type="button" class="doc-btn" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '/tourist/bookings'; }">&larr; Back</button>
        <button type="button" class="doc-btn doc-btn-primary" onclick="window.print()">Print</button>
    </div>

    <div class="header">
        <h1>{{ strtoupper($bizName) }}</h1>
        <p>{{ $bizAddress }}</p>
        <p>{{ $regLabel }}@if($tin) · TIN: {{ $tin }}@endif</p>
        <p>Email: {{ setting('contact_email') ?: setting('resort_email', 'info@talisayresort.com') }} | Phone: {{ setting('contact_phone') ?: setting('resort_phone', '+63 (053) 563-7000') }}</p>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;">
        <div>
            <h2 style="margin:0;color:#0c4a6e;font-size:17px;">{{ $isPaymentReceipt ? 'PAYMENT RECEIPT & BOOKING SUMMARY' : 'BOOKING SUMMARY / STATEMENT OF ACCOUNT' }}</h2>
            <p style="margin:5px 0 0;color:#64748b;font-size:12px;">Reference: {{ $booking->displayReference() }} · Not an official BIR tax invoice</p>
        </div>
        <div class="status-badges">
            <span class="status-badge status-{{ $resKey }}">Reservation: {{ $resLabel }}</span>
            <span class="status-badge status-{{ $payKey }}">Payment: {{ $payLabel }}</span>
        </div>
    </div>

    <div class="info-grid">
        <div class="info-item"><strong>Reservation Holder:</strong> {{ $booking->guest_name ?: ($booking->user->name ?? '—') }}</div>
        <div class="info-item"><strong>Contact:</strong> {{ $booking->guest_contact ?: ($booking->user->email ?? $booking->user->phone ?? '—') }}</div>
        <div class="info-item"><strong>Reservation Dates:</strong>
            @if($booking->isHourly())
                {{ $booking->checkInDate()->format('m/d/Y') }} · {{ $booking->time_slot }}
            @else
                {{ $booking->checkInDate()->format('m/d/Y') }} – {{ $booking->checkOutDate()->format('m/d/Y') }}
            @endif
        </div>
        <div class="info-item"><strong>{{ $isMultiUnitGroup ? 'Accommodations:' : 'Accommodation:' }}</strong> {{ $groupUnitTitles }}</div>
        <div class="info-item"><strong>Guests:</strong> {{ $groupGuestsTotal }}</div>
        @if($booking->payment)
        <div class="info-item"><strong>Payment Method:</strong> {{ ucfirst($booking->payment->gateway) }}</div>
        <div class="info-item"><strong>Transaction Reference Number:</strong> {{ $booking->payment->transaction_id ?? '—' }}</div>
        @endif
    </div>

    <table>
        <thead>
            <tr><th>Description</th><th>Qty / Duration</th><th style="text-align:right;">Rate</th><th style="text-align:right;">Amount</th></tr>
        </thead>
        <tbody>
            @if(!empty($contractLines))
                @foreach($contractLines as $line)
                    @php
                        $lAmt = round(((int) ($line['amount_centavos'] ?? 0)) / 100, 2);
                        $lRate = isset($line['unit_rate_centavos']) && $line['unit_rate_centavos'] !== null ? round(((int) $line['unit_rate_centavos']) / 100, 2) : null;
                        $lKind = (string) ($line['kind'] ?? '');
                        $lBooking = isset($line['booking_id']) ? $groupBookingsById->get((int) $line['booking_id']) : null;
                        $lUnitLabel = $isMultiUnitGroup && $lBooking ? $groupUnitName($lBooking) : null;
                        $isDeduction = $lAmt < 0 || in_array($lKind, ['promotion_discount', 'statutory_discount', 'tax_exemption'], true);
                    @endphp
                    <tr>
                        <td>
                            {{ $line['label'] ?? 'Charge' }}
                            @if($lUnitLabel)
                                <br><small style="color:#64748b;">{{ $lUnitLabel }}</small>
                            @endif
                        </td>
                        <td>{{ $isDeduction ? '—' : ($line['quantity'] ?? '—') }}</td>
                        <td style="text-align:right;">{{ (! $isDeduction && $lRate !== null) ? 'PHP '.number_format($lRate, 2) : '—' }}</td>
                        <td style="text-align:right;">{{ $lAmt < 0 ? '-PHP '.number_format(abs($lAmt), 2) : 'PHP '.number_format($lAmt, 2) }}</td>
                    </tr>
                @endforeach
            @else
                @foreach($groupBookings as $gb)
                    @php
                        $gbActs = (float) ($gb->activities ?? collect())->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
                        $gbSub = (float) ($gb->subtotal_amount ?? 0) > 0 ? (float) $gb->subtotal_amount : ((float) $gb->total_amount + (float) ($gb->discount_amount ?? 0));
                        $gbUnitAmt = max(0, round($gbSub - $gbActs, 2));
                        $rateWord = $gb->accommodationUnit?->ratePeriodWord() ?? 'night';
                    @endphp
                    <tr>
                        <td>{{ $groupUnitName($gb) }}
                            @if($gb->accommodationUnit)
                            <br><small style="color:#64748b;">{{ $gb->accommodationUnit->variant_label }} {{ $gb->accommodationUnit->type_label }}</small>
                            @endif
                        </td>
                        @if($gb->isHourly())
                        <td>{{ $gb->hours_count }} Hour(s)<br><small>{{ $gb->time_slot }}</small></td>
                        <td style="text-align:right;">PHP {{ number_format($gb->accommodationUnit?->hourlyRate() ?? $gbUnitAmt, 2) }}/hour</td>
                        @else
                        <td>{{ $gb->nights_count ?? 1 }} {{ ucfirst($rateWord) }}(s)</td>
                        <td style="text-align:right;">PHP {{ number_format($gb->accommodationUnit->price_per_night ?? $gbUnitAmt, 2) }}{{ $gb->accommodationUnit?->ratePeriodShort() ?? '/night' }}</td>
                        @endif
                        <td style="text-align:right;">PHP {{ number_format($gbUnitAmt, 2) }}</td>
                    </tr>
                @endforeach
                @foreach($allGroupActs as $addon)
                <tr>
                    <td>{{ $addon->title }}<br><small style="color:#64748b;">{{ $booking->isSpecialResort() ? 'Activity · included' : 'Additional service' }}</small></td>
                    <td>{{ $addon->quantity }}</td>
                    <td style="text-align:right;">{{ (float) $addon->price > 0 ? 'PHP '.number_format($addon->price, 2) : 'Included' }}</td>
                    <td style="text-align:right;">{{ $addon->lineTotal() > 0 ? 'PHP '.number_format($addon->lineTotal(), 2) : 'Included' }}</td>
                </tr>
                @endforeach
            @endif
        </tbody>
        <tfoot>
            @if($accommSubtotal > 0.009 || $resKey !== 'cancelled')
            <tr>
                <td colspan="3" style="text-align:right;">Accommodation Subtotal:</td>
                <td style="text-align:right;">PHP {{ number_format($accommSubtotal, 2) }}</td>
            </tr>
            @endif
            @if($additionalCharges > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">Additional Services:</td>
                <td style="text-align:right;">PHP {{ number_format($additionalCharges, 2) }}</td>
            </tr>
            @endif
            @if($promoDiscount > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">Applied Promotion{{ $booking->discount_label ? ' ('.$booking->discount_label.')' : '' }}:</td>
                <td style="text-align:right;">-PHP {{ number_format($promoDiscount, 2) }}</td>
            </tr>
            @endif
            @if($taxExemption > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">VAT Exemption:</td>
                <td style="text-align:right;">-PHP {{ number_format($taxExemption, 2) }}</td>
            </tr>
            @elseif($vatWaived > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">VAT Exemption (VAT-exclusive):</td>
                <td style="text-align:right;">PHP {{ number_format($vatWaived, 2) }} waived</td>
            </tr>
            @endif
            @if($statutoryDiscount > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">Approved Statutory Discount:</td>
                <td style="text-align:right;">-PHP {{ number_format($statutoryDiscount, 2) }}</td>
            </tr>
            @endif
            @if($vatExemptSales > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">VAT-Exempt Sales:</td>
                <td style="text-align:right;">PHP {{ number_format($vatExemptSales, 2) }}</td>
            </tr>
            @endif
            @if($groupTaxAmt > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">VATable Sales:</td>
                <td style="text-align:right;">PHP {{ number_format($groupTaxableAmt, 2) }}</td>
            </tr>
            <tr>
                <td colspan="3" style="text-align:right;">{{ $taxSnap['name'] ?? 'VAT' }} ({{ $taxRateLabel }}%){{ $taxIncludedLabel }}:</td>
                <td style="text-align:right;">PHP {{ number_format($groupTaxAmt, 2) }}</td>
            </tr>
            @endif
            @if($modFee > 0.009)
            <tr><td colspan="3" style="text-align:right;">Modification Fee:</td><td style="text-align:right;">PHP {{ number_format($modFee, 2) }}</td></tr>
            @endif
            @if($reschedFee > 0.009)
            <tr><td colspan="3" style="text-align:right;">Rescheduling Fee:</td><td style="text-align:right;">PHP {{ number_format($reschedFee, 2) }}</td></tr>
            @endif
            @if($cancelSettlement > 0.009)
            <tr><td colspan="3" style="text-align:right;">Cancellation Settlement Charge:</td><td style="text-align:right;">PHP {{ number_format($cancelSettlement, 2) }}</td></tr>
            @endif
            @if($bookingTotal > 0 || $resKey === 'cancelled')
            @php
                $pdfFinAdj = is_array($fin['financial_adjustments'] ?? null) ? $fin['financial_adjustments'] : [];
                $pdfOrigTotal = isset($fin['original_booking_total_centavos']) ? round(((int) $fin['original_booking_total_centavos']) / 100, 2) : $bookingTotal;
            @endphp
            @if(!empty($pdfFinAdj) || abs($pdfOrigTotal - $bookingTotal) > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;color:#475569;">Original Booking Total:</td>
                <td style="text-align:right;color:#475569;">PHP {{ number_format($pdfOrigTotal, 2) }}</td>
            </tr>
            @foreach($pdfFinAdj as $adj)
                @php $pdfAdjD = (int) ($adj['delta_centavos'] ?? 0); @endphp
                <tr>
                    <td colspan="3" style="text-align:right;color:#475569;">Adjustment · {{ $adj['label'] ?? 'Adjustment' }}:</td>
                    <td style="text-align:right;color:#475569;">{{ $pdfAdjD >= 0 ? '+' : '-' }}PHP {{ number_format(abs($pdfAdjD) / 100, 2) }}</td>
                </tr>
            @endforeach
            @endif
            @endif
            <tr class="total-row">
                <td colspan="3" style="text-align:right;">{{ $resKey === 'cancelled' ? 'FINAL SETTLEMENT:' : (!empty($pdfFinAdj ?? []) ? 'UPDATED BOOKING TOTAL:' : 'BOOKING TOTAL:') }}</td>
                <td style="text-align:right;">PHP {{ number_format($bookingTotal, 2) }}</td>
            </tr>
            <tr>
                <td colspan="3" style="text-align:right;">Total Verified Payments:</td>
                <td style="text-align:right;">PHP {{ number_format($verifiedPayments, 2) }}</td>
            </tr>
            @if($completedRefunds > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">Completed Refunds:</td>
                <td style="text-align:right;">-PHP {{ number_format($completedRefunds, 2) }}</td>
            </tr>
            <tr>
                <td colspan="3" style="text-align:right;">Net Payments:</td>
                <td style="text-align:right;">PHP {{ number_format($netPayments, 2) }}</td>
            </tr>
            @endif
            <tr class="balance-row">
                <td colspan="3" style="text-align:right;">REMAINING BALANCE:</td>
                <td style="text-align:right;">PHP {{ number_format($remainingBalance, 2) }}</td>
            </tr>
            @if($overpayment > 0.009)
            <tr class="credit-row">
                <td colspan="3" style="text-align:right;">OVERPAYMENT (CUSTOMER CREDIT):</td>
                <td style="text-align:right;">PHP {{ number_format($overpayment, 2) }}</td>
            </tr>
            @endif
            @if($refundDue > 0.009)
            <tr class="credit-row">
                <td colspan="3" style="text-align:right;">OUTSTANDING REFUND DUE:</td>
                <td style="text-align:right;">PHP {{ number_format($refundDue, 2) }}</td>
            </tr>
            @endif
        </tfoot>
    </table>

    @if(!empty($pendingDiscounts))
        <div class="pending-box">
            <strong>Pending Discount (Under Review — Not Yet Applied):</strong> Pending discount claims are not approved and are not deducted from your Booking Total until verified by the resort.
            <ul style="margin:6px 0 4px;padding-left:18px;">
                @foreach($pendingDiscounts as $pd)
                    @php
                        $pdSavings = isset($pd['additional_savings_centavos']) && $pd['additional_savings_centavos'] !== null
                            ? round(((int) $pd['additional_savings_centavos']) / 100, 2)
                            : null;
                        $pdClaim = isset($pd['claim_id']) ? $groupClaimsById->get((int) $pd['claim_id']) : null;
                        $pdGuestRow = isset($pd['guest_id']) ? $groupGuestsById->get((int) $pd['guest_id']) : null;
                        $pdBooking = isset($pd['booking_id']) ? $groupBookingsById->get((int) $pd['booking_id']) : null;
                        $pdLabel = $pdClaim
                            ? ($pdClaim->discount_name . ' (' . $pdClaim->formattedValue() . ')')
                            : ('Pending Discount Claim #' . ($pd['claim_id'] ?? ''));
                        $pdMeta = array_filter([
                            $pdGuestRow ? $pdGuestRow['guest']->fullName() : ($pdClaim?->holder_name ?: null),
                            $pdBooking ? $groupUnitName($pdBooking) : null,
                        ]);
                    @endphp
                    <li>
                        <strong>{{ $pdLabel }}</strong>@if(!empty($pdMeta)) ({{ implode(' · ', $pdMeta) }})@endif:
                        {{ $pdSavings !== null ? 'Est. -PHP '.number_format($pdSavings, 2) : 'Under review — amount to be determined upon verification' }}
                    </li>
                @endforeach
            </ul>
            <div><strong>Projected Remaining Balance After Approval:</strong> {{ $projectedBalance !== null ? 'PHP '.number_format($projectedBalance, 2) : 'To be determined after verification (current Remaining Balance remains authoritative)' }}</div>
        </div>
    @endif

    @if($groupGuestsWithUnit->isNotEmpty())
        <h3 style="margin:18px 0 6px;font-size:13.5px;color:#0c4a6e;">Registered Guest List ({{ $groupGuestsWithUnit->count() }})</h3>
        <table style="margin-top:6px;">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Guest Name</th>
                    <th>Accommodation</th>
                    <th>Age / Category</th>
                    <th>Discount Status</th>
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
                    <tr>
                        <td>{{ $gIdx + 1 }}</td>
                        <td>
                            {{ $rg->fullName() }}@if($rg->is_primary) <strong>(Holder)</strong>@endif
                        </td>
                        <td>{{ $gRow['unit_label'] }}</td>
                        <td>{{ $rg->age !== null ? $rg->age . ' yrs' : '—' }} ({{ $rg->categoryLabel() }})</td>
                        <td>
                            @if($rgClaim)
                                <strong>{{ $rgClaim->discount_name }}</strong>
                                @if($rgClaimStatus === 'approved')
                                    — Approved @if($rgClaimAmt > 0.009)(-PHP {{ number_format($rgClaimAmt, 2) }})@else(Non-stacked)@endif
                                @elseif($rgClaimStatus === 'pending')
                                    — Pending Discount (Under Review)
                                @else
                                    — Declined
                                @endif
                            @elseif($rg->discount)
                                {{ $rg->discount->name }}
                            @else
                                Regular
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if(!empty($snap['tax_note']))
        <p style="font-size:11px;color:#64748b;">{{ $snap['tax_note'] }}</p>
    @endif

    @if($booking->special_requests)
    <div style="margin-top:16px;">
        <strong>Special Requests:</strong>
        <p style="color:#64748b;font-size:12px;">{{ $booking->special_requests }}</p>
    </div>
    @endif

    <div class="footer">
        <p>Thank you for choosing {{ $bizName }}!</p>
        <p>Generated on {{ now()->format('m/d/Y \a\t h:i A') }} · Internal reservation summary — not an official BIR tax invoice.</p>
    </div>
</body>
</html>
