@php
    $bookings = collect($doneBookings ?? [])->filter()->values();
    if ($bookings->count() === 1 && method_exists($bookings->first(), 'groupSiblings')) {
        $expanded = $bookings->first()->groupSiblings();
        if ($expanded->count() > 1) {
            $bookings = $expanded;
        }
    }
    $taxCfg = app(\App\Services\Tax\TaxConfigurationService::class)->current();
@endphp
@if($bookings->isNotEmpty())
@php
    $primary = $bookings->first();
    $pay = $primary->payment;
    $payMeta = is_array($pay?->metadata) ? $pay->metadata : [];
    $finSummary = method_exists($primary, 'financialSummary') ? $primary->financialSummary(true) : null;
    $fin = is_array($finSummary['financials'] ?? null)
        ? $finSummary['financials']
        : (is_array($primary->financials ?? null) ? $primary->financials : null);
    $fromC = fn (?int $c) => $c === null ? null : round($c / 100, 2);

    $rawRes = (string) ($finSummary['reservation_status'] ?? $primary->reservation_status ?? $primary->status ?? 'pending');
    $resKey = match (strtolower($rawRes)) {
        'paid', 'confirmed' => 'confirmed',
        'checked_in', 'check_in' => 'checked_in',
        'checked_out', 'completed' => 'completed',
        'cancelled' => 'cancelled',
        default => 'pending',
    };
    $resLabel = match ($resKey) {
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked In',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        default => 'Pending',
    };

    $methodLabel = match ($pay?->gateway) {
        'gcash' => 'GCash',
        'gotyme' => 'GoTyme',
        'card' => 'Card',
        'cash' => 'Cash on Arrival',
        default => ucfirst((string) ($pay?->gateway ?? '—')),
    };
    $exclusive = $primary->isSpecialResort();
    $unitTitles = $exclusive
        ? 'Exclusive Full Resort'
        : $bookings->map(fn ($b) => $b->accommodationUnit?->unit_number ?? 'Accommodation')->implode(', ');
    $displayRef = method_exists($primary, 'displayReference') ? $primary->displayReference() : $primary->reference_no;
    $allActs = $bookings->flatMap(fn ($b) => $b->activities ?? collect())->values();

    $legacyGrand = round((float) $bookings->sum(fn ($b) => (float) $b->total_amount), 2);
    $legacyDiscount = round((float) $bookings->sum(fn ($b) => (float) ($b->discount_amount ?? 0)), 2);
    $legacyCollected = round((float) ($pay?->groupAmountCollected() ?? 0), 2);

    $bookingTotal = $fin && array_key_exists('booking_total_centavos', $fin) ? ($fromC($fin['booking_total_centavos']) ?? 0.0) : $legacyGrand;
    $promoDiscount = $fin && array_key_exists('promotion_discount_centavos', $fin) ? ($fromC($fin['promotion_discount_centavos']) ?? 0.0) : $legacyDiscount;
    $statutoryDiscount = $fin && array_key_exists('statutory_discount_centavos', $fin) ? ($fromC($fin['statutory_discount_centavos']) ?? 0.0) : 0.0;
    $verifiedPayments = $fin && array_key_exists('verified_payments_centavos', $fin) ? ($fromC($fin['verified_payments_centavos']) ?? 0.0) : $legacyCollected;
    $completedRefunds = $fin && array_key_exists('completed_refunds_centavos', $fin) ? ($fromC($fin['completed_refunds_centavos']) ?? 0.0) : 0.0;
    $netPayments = $fin && array_key_exists('net_payments_centavos', $fin) ? ($fromC($fin['net_payments_centavos']) ?? 0.0) : round($verifiedPayments - $completedRefunds, 2);
    $remainingBalance = $fin && array_key_exists('remaining_balance_centavos', $fin) ? ($fromC($fin['remaining_balance_centavos']) ?? 0.0) : round(max(0, $bookingTotal - $netPayments), 2);
    $overpayment = $fin && array_key_exists('overpayment_centavos', $fin) ? ($fromC($fin['overpayment_centavos']) ?? 0.0) : round(max(0, $netPayments - $bookingTotal), 2);
    $pendingDiscounts = ($fin && is_array($fin['pending_discounts'] ?? null)) ? $fin['pending_discounts'] : [];

    $subtotalBase = round($bookingTotal + $promoDiscount + $statutoryDiscount, 2);
    $hasProof = (bool) ($pay?->proof_path) || (trim((string) ($pay?->transaction_id ?? '')) !== '' && ! preg_match('/^(TXN|CASH|MNL)-/', (string) $pay->transaction_id));
    $rawPayStatus = (string) ($finSummary['payment_status'] ?? $primary->payment_status ?? '');
    if ($rawPayStatus === '') {
        if ($overpayment > 0.009) $rawPayStatus = 'overpaid';
        elseif ($verifiedPayments > 0.009 && $remainingBalance <= 0.009) $rawPayStatus = 'fully_paid';
        elseif ($verifiedPayments > 0.009) $rawPayStatus = 'partially_paid';
        elseif ($hasProof && ($pay?->status ?? 'pending') === 'pending') $rawPayStatus = 'pending_verification';
        else $rawPayStatus = 'unpaid';
    }
    $payLabel = match (strtolower($rawPayStatus)) {
        'fully_paid' => 'Fully Paid',
        'partially_paid' => 'Partially Paid',
        'overpaid' => 'Overpaid',
        'pending_verification' => 'Pending Verification',
        default => 'Unpaid',
    };
    $isPaymentReceipt = $verifiedPayments > 0.009;

    $taxRate = (float) ($primary->tax_rate_applied ?? ($taxCfg->vat_rate ?? 12));
    $taxMethod = $primary->tax_pricing_method ?? ($taxCfg->pricing_method ?? 'inclusive');
    $taxAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->tax_amount ?? 0)), 2);
    $taxableAmt = round((float) $bookings->sum(fn ($b) => (float) ($b->taxable_amount ?? 0)), 2);
    $taxRateLabel = rtrim(rtrim(number_format($taxRate, 2), '0'), '.');
    $taxIncludedLabel = $taxMethod === 'inclusive' ? ' · included' : '';

    $allCottages = ! $exclusive && $bookings->every(fn ($b) => $b->accommodationUnit?->unit_type === 'cottage');
    $stayPeriodWord = $allCottages
        ? (($primary->nights_count ?? 1) === 1 ? 'day' : 'days')
        : (($primary->nights_count ?? 1) === 1 ? 'night' : 'nights');
    $totalGuests = (int) $bookings->sum('guests_count');
    $cleanNote = trim((string) preg_replace('/\s*Booked together with [^.]+\.?/i', '', (string) ($primary->special_requests ?? '')));
    $cardBg = $remainingBalance <= 0.009 && $isPaymentReceipt
        ? 'background:#ecfdf5;border:1px solid #a7f3d0;'
        : 'background:#fffbeb;border:1px solid #fde68a;';
    $kickerColor = $remainingBalance <= 0.009 && $isPaymentReceipt ? '#047857' : '#92400e';
@endphp
<div class="lp-confirm-receipts">
    <article class="lp-confirm-receipt">
        <div class="lp-confirm-receipt-head">
            <div>
                <h3>{{ $unitTitles }}</h3>
                <p>{{ $isPaymentReceipt ? 'Payment Receipt & Booking Summary' : 'Booking Summary / Statement of Account' }} · Reference <strong>{{ $displayRef }}</strong></p>
                <p style="font-size:11.5px;color:#64748b;margin-top:2px;">
                    {{ $taxCfg->business_name ?: 'Talisay Beach Resort' }}
                    @if($taxCfg->tin) · TIN {{ $taxCfg->tin }} @endif
                    · Not an official BIR tax invoice
                </p>
            </div>
            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">
                <span class="lp-confirm-badge">Reservation: {{ $resLabel }}</span>
                <span class="lp-confirm-badge" style="background:#e0f2fe;color:#075985;">Payment: {{ $payLabel }}</span>
            </div>
        </div>

        <div class="lp-confirm-meta">
            <div><strong>Reservation Holder</strong>{{ $primary->guest_name ?: ($primary->user?->name ?? 'Guest') }}</div>
            <div><strong>Reservation Dates</strong>
                @if($exclusive)
                    {{ $primary->checkInDate()->format('m/d/Y') }} – {{ $primary->checkOutDate()->format('m/d/Y') }}
                    ({{ $primary->nights_count ?? 1 }} {{ ($primary->nights_count ?? 1) === 1 ? 'night' : 'nights' }} · exclusive)
                @elseif($primary->isHourly())
                    {{ $primary->checkInDate()->format('m/d/Y') }} · {{ $primary->time_slot }}
                @else
                    {{ $primary->checkInDate()->format('m/d/Y') }} – {{ $primary->checkOutDate()->format('m/d/Y') }}
                    ({{ $primary->nights_count ?? 1 }} {{ $stayPeriodWord }})
                @endif
            </div>
            <div><strong>Guests</strong>{{ $totalGuests }}</div>
            <div><strong>Payment Method</strong>{{ $methodLabel }} · {{ $payLabel }}</div>
            @if($pay?->transaction_id)
                <div><strong>Transaction Reference Number</strong>{{ $pay->transaction_id }}</div>
            @endif
            @if($pay?->proof_path && $rawPayStatus === 'pending_verification')
                <div><strong>Verification</strong>Your payment has been submitted for verification.</div>
            @endif
        </div>

        <div style="border-radius:14px;padding:14px 16px;margin-top:14px;{{ $cardBg }}">
            <div style="font-size:10.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:{{ $kickerColor }};margin-bottom:8px;">
                Financial Summary
            </div>
            @foreach($bookings as $booking)
                @php
                    $bActsTotal = (float) ($booking->activities ?? collect())->sum(fn ($row) => (float) $row->price * max(1, (int) $row->quantity));
                    $bExpectedSub = round((float) $booking->total_amount + (float) ($booking->discount_amount ?? 0), 2);
                    $bUnitAmt = max(0, round($bExpectedSub - $bActsTotal, 2));
                    $bIsCottage = ! $booking->isSpecialResort() && ($booking->accommodationUnit?->unit_type === 'cottage');
                    $bUnitMeta = $booking->accommodationUnit
                        ? trim(($booking->accommodationUnit->variant_label ?? '') . ' ' . ($booking->accommodationUnit->type_label ?? ''))
                        : '';
                @endphp
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:7px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                    <div>
                        <div style="font-size:13.5px;font-weight:700;color:#0f172a;">
                            {{ $booking->isSpecialResort() ? 'Exclusive Full Resort' : ($booking->accommodationUnit->unit_number ?? 'Accommodation') }}
                        </div>
                        <div style="font-size:11.5px;color:#64748b;margin-top:1px;">
                            @if($booking->isHourly())
                                {{ $booking->hours_count }} hour(s)
                            @else
                                {{ $booking->nights_count ?? 1 }} {{ $bIsCottage ? 'day(s)' : 'night(s)' }}
                            @endif
                            @if($bUnitMeta) · {{ $bUnitMeta }} @endif
                        </div>
                    </div>
                    <strong style="font-size:13.5px;font-weight:700;color:#0f172a;white-space:nowrap;">₱{{ number_format($bUnitAmt, 2) }}</strong>
                </div>
            @endforeach
            @foreach($allActs as $addon)
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:7px 0;border-bottom:1px solid rgba(148,163,184,0.22);">
                    <div>
                        <div style="font-size:13.5px;font-weight:700;color:#0f172a;">{{ $addon->title }}</div>
                        <div style="font-size:11.5px;color:#64748b;margin-top:1px;">Qty {{ $addon->quantity }}</div>
                    </div>
                    <strong style="font-size:13.5px;font-weight:700;color:#0f172a;white-space:nowrap;">{{ $addon->lineTotal() > 0 ? '₱'.number_format($addon->lineTotal(), 2) : 'Included' }}</strong>
                </div>
            @endforeach
            <div style="padding-top:9px;display:flex;flex-direction:column;gap:4px;font-size:12.5px;color:#334155;">
                <div style="display:flex;justify-content:space-between;">
                    <span>Subtotal</span>
                    <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($subtotalBase, 2) }}</strong>
                </div>
                @if($promoDiscount > 0.009)
                    <div style="display:flex;justify-content:space-between;color:#047857;">
                        <span>Applied Promotion{{ $primary->discount_label ? ' (' . $primary->discount_label . ')' : '' }}</span>
                        <strong>−₱{{ number_format($promoDiscount, 2) }}</strong>
                    </div>
                @endif
                @if($statutoryDiscount > 0.009)
                    <div style="display:flex;justify-content:space-between;color:#047857;">
                        <span>Approved Statutory Discount</span>
                        <strong>−₱{{ number_format($statutoryDiscount, 2) }}</strong>
                    </div>
                @endif
                @if($taxAmt > 0.009)
                    <div style="display:flex;justify-content:space-between;">
                        <span>VATable Sales</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($taxableAmt, 2) }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;">
                        <span>VAT ({{ $taxRateLabel }}%){{ $taxIncludedLabel }}</span>
                        <strong style="font-weight:600;color:#0f172a;">₱{{ number_format($taxAmt, 2) }}</strong>
                    </div>
                @endif
                <div style="display:flex;justify-content:space-between;padding-top:4px;border-top:1px solid rgba(148,163,184,0.22);font-size:14px;">
                    <strong style="color:#0f172a;">Booking Total</strong>
                    <strong style="color:#0f172a;">₱{{ number_format($bookingTotal, 2) }}</strong>
                </div>
                <div style="display:flex;justify-content:space-between;color:#047857;font-weight:700;">
                    <span>Total Verified Payments</span>
                    <span>₱{{ number_format($verifiedPayments, 2) }}</span>
                </div>
                @if($completedRefunds > 0.009)
                    <div style="display:flex;justify-content:space-between;color:#334155;font-weight:700;">
                        <span>Completed Refunds</span>
                        <span>−₱{{ number_format($completedRefunds, 2) }}</span>
                    </div>
                @endif
                <div style="display:flex;justify-content:space-between;font-size:14.5px;font-weight:800;color:{{ $remainingBalance > 0.009 ? '#b45309' : '#047857' }};">
                    <span>Remaining Balance</span>
                    <span>₱{{ number_format($remainingBalance, 2) }}</span>
                </div>
                @if($overpayment > 0.009)
                    <div style="display:flex;justify-content:space-between;font-weight:800;color:#3730a3;">
                        <span>Overpayment</span>
                        <span>₱{{ number_format($overpayment, 2) }}</span>
                    </div>
                @endif
                @if(!empty($pendingDiscounts))
                    <p style="margin:6px 0 0;font-size:11.5px;color:#92400e;font-weight:700;">
                        Pending Discount: Your discount request is under review and will update your balance once approved.
                    </p>
                @endif
            </div>
        </div>

        @php
            $confirmGuests = \App\Models\BookingGuest::ready()
                ? $bookings->flatMap(fn ($b) => $b->guests()->with(['discount', 'discountClaim'])->get())
                : collect();
        @endphp
        @if($confirmGuests->isNotEmpty())
            <div style="margin-top:12px;padding:10px 12px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;">
                <div style="font-size:11.5px;font-weight:800;color:#0f172a;text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px;">
                    Registered Guests ({{ $confirmGuests->count() }})
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:6px;font-size:12px;">
                    @foreach($confirmGuests as $cg)
                        <div style="padding:6px 8px;border-radius:8px;background:#fff;border:1px solid #e2e8f0;">
                            <div style="font-weight:700;color:#0f172a;">#{{ $cg->guest_index }} {{ $cg->fullName() }}</div>
                            <div style="font-size:11px;color:#64748b;">
                                {{ $cg->age !== null ? $cg->age . ' yrs · ' : '' }}{{ $cg->categoryLabel() }}
                                @if($cg->discountClaim)
                                    · <strong style="color:#0369a1;">{{ $cg->discountClaim->discount_name }} ({{ $cg->discountClaim->status === 'pending' ? 'Pending Discount' : ucfirst($cg->discountClaim->status) }})</strong>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($cleanNote !== '')
            <p class="lp-confirm-note"><strong>Special request:</strong> {{ $cleanNote }}</p>
        @endif
        <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;">
            <a class="lp-btn lp-btn-outline" href="{{ route('tourist.bookings.receipt', $primary) }}" style="font-size:13px;padding:8px 14px;display:inline-flex;align-items:center;gap:6px;">
                <i class="bi bi-receipt" style="font-size:15px;margin:0;display:inline;color:inherit;"></i> Open Printable Summary &amp; Receipt
            </a>
        </div>
    </article>
</div>
@endif
