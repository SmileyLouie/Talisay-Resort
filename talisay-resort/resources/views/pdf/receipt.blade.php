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

        $legacyActsTotal = (float) $booking->activities->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
        $legacyDiscount = (float) ($booking->discount_amount ?? 0);
        $legacyTotal = (float) $booking->total_amount;
        $legacySubtotal = (float) ($booking->subtotal_amount ?? 0) > 0 ? (float) $booking->subtotal_amount : ($legacyTotal + $legacyDiscount);
        $legacyPaid = $booking->payment ? (float) $booking->payment->amountCollected() : 0.0;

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
        $contractLines = ($fin && is_array($fin['lines'] ?? null)) ? $fin['lines'] : [];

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
        <div class="info-item"><strong>Accommodation:</strong> {{ $booking->accommodationUnit->unit_number ?? 'Exclusive Full Resort' }}</div>
        <div class="info-item"><strong>Guests:</strong> {{ $booking->guests_count }}</div>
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
                    @endphp
                    <tr>
                        <td>{{ $line['label'] ?? 'Charge' }}</td>
                        <td>{{ $line['quantity'] ?? '—' }}</td>
                        <td style="text-align:right;">{{ $lRate !== null ? 'PHP '.number_format($lRate, 2) : '—' }}</td>
                        <td style="text-align:right;">{{ $lAmt < 0 ? '-PHP '.number_format(abs($lAmt), 2) : 'PHP '.number_format($lAmt, 2) }}</td>
                    </tr>
                @endforeach
            @else
                <tr>
                    <td>{{ $booking->accommodationUnit->unit_number ?? 'Full Resort Exclusive' }}
                        @if($booking->accommodationUnit)
                        <br><small style="color:#64748b;">{{ $booking->accommodationUnit->variant_label }} {{ $booking->accommodationUnit->type_label }}</small>
                        @endif
                    </td>
                    @if($booking->isHourly())
                    <td>{{ $booking->hours_count }} Hour(s)<br><small>{{ $booking->time_slot }}</small></td>
                    <td style="text-align:right;">PHP {{ number_format($booking->accommodationUnit?->hourlyRate() ?? $accommSubtotal, 2) }}/hour</td>
                    @else
                    @php $rateWord = $booking->accommodationUnit?->ratePeriodWord() ?? 'night'; @endphp
                    <td>{{ $booking->nights_count ?? 1 }} {{ ucfirst($rateWord) }}(s)</td>
                    <td style="text-align:right;">PHP {{ number_format($booking->accommodationUnit->price_per_night ?? $accommSubtotal, 2) }}{{ $booking->accommodationUnit?->ratePeriodShort() ?? '/night' }}</td>
                    @endif
                    <td style="text-align:right;">PHP {{ number_format($accommSubtotal, 2) }}</td>
                </tr>
                @foreach($booking->activities as $addon)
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
            <tr>
                <td colspan="3" style="text-align:right;">Accommodation Subtotal:</td>
                <td style="text-align:right;">PHP {{ number_format($accommSubtotal, 2) }}</td>
            </tr>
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
            @if($statutoryDiscount > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">Approved Statutory Discount:</td>
                <td style="text-align:right;">-PHP {{ number_format($statutoryDiscount, 2) }}</td>
            </tr>
            @endif
            @if($taxExemption > 0.009)
            <tr>
                <td colspan="3" style="text-align:right;">VAT Exemption:</td>
                <td style="text-align:right;">-PHP {{ number_format($taxExemption, 2) }}</td>
            </tr>
            @endif
            @if((float) ($booking->tax_amount ?? 0) > 0)
            <tr>
                <td colspan="3" style="text-align:right;">VATable Sales:</td>
                <td style="text-align:right;">PHP {{ number_format((float) $booking->taxable_amount, 2) }}</td>
            </tr>
            <tr>
                <td colspan="3" style="text-align:right;">{{ $taxSnap['name'] ?? 'VAT' }} ({{ $taxRateLabel }}%){{ $taxIncludedLabel }}:</td>
                <td style="text-align:right;">PHP {{ number_format($booking->tax_amount, 2) }}</td>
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
            <tr class="total-row">
                <td colspan="3" style="text-align:right;">{{ $resKey === 'cancelled' ? 'FINAL SETTLEMENT:' : 'BOOKING TOTAL:' }}</td>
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
            <strong>Pending Discount (Under Review):</strong> Pending discount claims are not deducted from your Booking Total until verified and approved by the resort.
        </div>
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
